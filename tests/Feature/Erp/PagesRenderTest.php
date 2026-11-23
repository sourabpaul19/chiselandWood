<?php

namespace Tests\Feature\Erp;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Every screen opens for the people who use it - no server errors anywhere. */
class PagesRenderTest extends TestCase
{
    public function test_every_admin_page_renders_for_the_super_admin(): void
    {
        $failures = [];
        foreach (Route::getRoutes() as $r) {
            $uri = $r->uri();
            if (!in_array('GET', $r->methods(), true) || !str_starts_with((string) $r->getName(), 'admin.') || str_contains($uri, '{')
                || preg_match('/export|pdf|download|json|print|logout|gstr1/', $uri)) {
                continue;
            }
            $code = $this->statusAs('admin@test.com', '/' . $uri);
            if ($code >= 500) {
                $failures[] = "/$uri ($code)";
            }
        }
        $this->assertSame([], $failures, 'Admin pages with server errors');
    }

    public function test_bootstrap_js_is_loaded_once_so_dropdowns_open(): void
    {
        // two copies register every dropdown twice: the notification bell opened and closed on the same click
        $html = $this->as('accounts@test.com')->get('/admin/collections')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'bootstrap.bundle.min.js'));
        $this->assertStringContainsString('aria-label="Notifications"', $html);
    }

    /** @dataProvider roleScreens */
    public function test_role_screens_render(string $email, array $urls): void
    {
        foreach ($urls as $url) {
            $this->assertLessThan(500, $this->statusAs($email, $url), "$email: $url");
        }
    }

    public static function roleScreens(): array
    {
        $retail = ['/admin/retail', '/admin/retail/walk-ins', '/admin/retail/pos', '/admin/retail/orders', '/admin/partners'];

        return [
            'director' => ['director@test.com', ['/admin/morning', '/admin/control-tower', '/admin/project-pl', '/admin/cash-flow', ...$retail]],
            'accounts' => ['accounts@test.com', ['/admin/collections', '/admin/accounts/profit-loss', '/admin/accounts/balance-sheet', '/admin/payables', ...$retail]],
            'project manager' => ['pm@test.com', ['/admin/dashboard', '/admin/projects', '/admin/production', '/admin/service']],
            'sales' => ['sales@test.com', ['/admin/dashboard', '/admin/leads', ...$retail]],
            'hr' => ['hr@test.com', ['/admin/hr', '/admin/payroll', '/admin/incentives']],
            'experience centre' => ['ec@test.com', $retail],
            'client' => ['rohan.mukherjee@example.com', ['/client/dashboard', '/client/projects', '/client/invoices', '/client/service']],
            'vendor' => ['kolkata.woodcraft.works@example.com', ['/vendor/dashboard', '/vendor/work-orders']],
            'staff' => ['vikram.das@example.com', ['/staff/dashboard', '/me', '/tech/service', '/site']],
            'dealer' => ['sharma.decor@example.com', ['/partner/dashboard', '/partner/catalogue', '/partner/list', '/partner/orders', '/partner/requests']],
            'architect' => ['priya.architect@example.com', ['/partner/dashboard', '/partner/catalogue', '/partner/list', '/partner/requests']],
        ];
    }
}
