<?php

namespace Tests\Feature\Erp;

use App\Models\ApiToken;
use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    public function test_every_route_needs_a_login_or_a_token(): void
    {
        $open = [];
        foreach (Route::getRoutes() as $r) {
            $mw = implode(',', $r->gatherMiddleware());
            $uri = $r->uri();
            // the public website (routes/website.php) is meant to be open: its pages are named web.*, plus the old WordPress redirects
            $public = str_starts_with((string) $r->getName(), 'web.') || $r->getName() === 'home'
                || str_contains((string) $r->getActionName(), 'RedirectController');
            if (!preg_match('/auth|api\.token|guest|signed|webadmin/', $mw) && !$public && !in_array($uri, ['up', 'admin/logout'], true) && !str_starts_with($uri, 'storage/')) {
                $open[] = $uri;
            }
        }
        $this->assertSame([], $open, 'Routes reachable without signing in');
    }

    /** The only public routes that accept data are the website's two forms, and both are rate-limited. */
    public function test_public_website_forms_are_throttled(): void
    {
        foreach (['web.enquiry', 'web.apply'] as $name) {
            $this->assertMatchesRegularExpression('/throttle:/', implode(',', Route::getRoutes()->getByName($name)->gatherMiddleware()), $name);
        }
        $posts = collect(Route::getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'web.') && in_array('POST', $r->methods(), true))->map->getName()->sort()->values()->all();
        $this->assertSame(['web.apply', 'web.enquiry'], $posts);
    }

    public function test_no_get_route_changes_data(): void
    {
        $bad = [];
        foreach (Route::getRoutes() as $r) {
            if (in_array('GET', $r->methods(), true) && preg_match('#/(delete|destroy|force|restore)(/|$)#', '/' . $r->uri())) {
                $bad[] = $r->uri();
            }
        }
        $this->assertSame([], $bad, 'GET routes that change data are open to cross-site requests');
    }

    public function test_admin_routes_without_a_permission_are_only_the_reviewed_ones(): void
    {
        $reviewed = ['admin.contacts.destroy', 'admin.contacts.update', 'admin.approvals.index', 'admin.approvals.show', 'admin.approvals.cancel', 'admin.approvals.decide',
            'admin.notifications.index', 'admin.notifications.open', 'admin.notifications.read-all', 'admin.payroll.claims.receipt', 'admin.company.switch', 'admin.logout'];
        $open = [];
        foreach (Route::getRoutes() as $r) {
            $n = (string) $r->getName();
            if (str_starts_with($n, 'admin.') && Access::permissionForRoute($n, in_array('GET', $r->methods(), true) ? 'GET' : 'POST') === null && !in_array($n, $reviewed, true)) {
                $open[] = $n;
            }
        }
        $this->assertSame([], $open, 'New admin routes with no permission check - map them in config/permissions.php');
    }

    public function test_public_sign_up_is_closed(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'Password-123', 'password_confirmation' => 'Password-123'])->assertStatus(404);
        $this->assertFalse(User::where('email', 'x@example.com')->exists());
    }

    public function test_security_headers_are_sent(): void
    {
        $r = $this->get('/login');
        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Referrer-Policy');
    }

    public function test_kpi_tiles_escape_what_users_type(): void
    {
        $html = view('components.ins.kpi', ['label' => 'x', 'value' => '<script>alert(1)</script>', 'icon' => 'fa-x', 'tone' => null, 'href' => null, 'spark' => null, 'sparkId' => null, 'slot' => ''])->render();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_api_tokens_and_abilities(): void
    {
        $u = User::where('email', 'sales@test.com')->first();
        [, $cat] = ApiToken::issue('test catalogue', $u, ['catalogue.read']);
        [$t, $rev] = ApiToken::issue('test revoked', $u, ['catalogue.read']);
        $t->update(['revoked_at' => now()]);

        $this->getJson('/api/v1/projects')->assertStatus(401);
        $this->getJson('/api/v1/projects', ['Authorization' => 'Bearer cw_wrong'])->assertStatus(401);
        $this->getJson('/api/v1/catalogue', ['Authorization' => "Bearer $rev"])->assertStatus(401);
        $this->getJson('/api/v1/projects', ['Authorization' => "Bearer $cat"])->assertStatus(403);
        $this->getJson('/api/v1/catalogue', ['X-Api-Token' => $cat])->assertOk()->assertJsonStructure(['data' => [['sku', 'name', 'mrp', 'in_stock']]]);
        $this->postJson('/api/leads/cf7', ['name' => 'x'])->assertStatus(401);
    }

    public function test_api_creates_a_lead(): void
    {
        [, $plain] = ApiToken::issue('test leads', User::where('email', 'sales@test.com')->first(), ['leads.create']);
        $this->postJson('/api/v1/leads', ['name' => 'Test Lead'], ['Authorization' => "Bearer $plain"])->assertStatus(422);
        $this->postJson('/api/v1/leads', ['name' => 'Test Lead', 'phone' => '9000000001'], ['Authorization' => "Bearer $plain"])->assertCreated()->assertJsonPath('data.lead_id', fn ($v) => str_starts_with($v, 'LEAD'));
    }
}
