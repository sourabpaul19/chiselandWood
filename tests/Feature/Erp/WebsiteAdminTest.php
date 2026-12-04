<?php

namespace Tests\Feature\Erp;

use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\WebAdmin;
use App\Models\WebEntry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The separate website admin at /website-admin: own accounts, sections, content, enquiries, careers, settings, SEO, users. */
class WebsiteAdminTest extends TestCase
{
    private function admin(string $role = 'admin', array $over = []): WebAdmin
    {
        return WebAdmin::create($over + ['name' => 'Test ' . ucfirst($role), 'email' => $role . uniqid() . '@example.test', 'password' => 'Secret12345', 'role' => $role, 'is_active' => true]);
    }

    private function signIn(?WebAdmin $a = null)
    {
        return $this->actingAs($a ?? $this->admin(), 'webadmin');
    }

    public function test_guests_and_portal_users_are_sent_to_the_website_admin_login(): void
    {
        $this->get('/website-admin')->assertRedirect(route('webadmin.login'));
        $this->get('/website-admin/sections')->assertRedirect(route('webadmin.login'));
        // a signed-in ERP portal admin is not a website admin
        $portal = \App\Models\User::where('email', 'admin@test.com')->first();
        $this->actingAs($portal)->get('/website-admin')->assertRedirect(route('webadmin.login'));
    }

    public function test_sign_in_works_only_for_active_accounts_with_the_right_password(): void
    {
        $a = $this->admin();
        $this->post('/website-admin/login', ['email' => $a->email, 'password' => 'wrong-pass1'])->assertSessionHasErrors('email');
        $this->assertGuest('webadmin');
        $this->post('/website-admin/login', ['email' => $a->email, 'password' => 'Secret12345'])->assertRedirect(route('webadmin.dashboard'));
        $this->assertAuthenticatedAs($a, 'webadmin');
        $this->assertNotNull($a->fresh()->last_login_at);

        $this->post('/website-admin/logout')->assertRedirect(route('webadmin.login'));
        $off = $this->admin('editor', ['is_active' => false]);
        $this->post('/website-admin/login', ['email' => $off->email, 'password' => 'Secret12345'])->assertSessionHasErrors('email');
        $this->assertGuest('webadmin');
    }

    public function test_every_screen_renders(): void
    {
        $this->signIn();
        foreach (['/website-admin', '/website-admin/sections', '/website-admin/content', '/website-admin/content?type=testimonial', '/website-admin/content/create?type=catalogue',
                     '/website-admin/enquiries', '/website-admin/careers', '/website-admin/careers/create', '/website-admin/careers/applications',
                     '/website-admin/settings', '/website-admin/seo', '/website-admin/account', '/website-admin/users'] as $u) {
            $this->get($u)->assertOk();
        }
        foreach (array_keys(config('website_sections')) as $key) {
            $this->get('/website-admin/sections/' . $key)->assertOk();
        }
        $this->get('/website-admin/sections/nope')->assertNotFound();
    }

    public function test_a_saved_heading_shows_on_the_home_page_and_html_is_cleaned(): void
    {
        $this->signIn()->put('/website-admin/sections/home-cta', ['f' => ['home.cta.tag' => 'Big day', 'home.cta.title' => 'Build *your dream* <script>alert(1)</script>', 'home.cta.button' => 'Call us', 'home.cta.image' => '']])
            ->assertRedirect()->assertSessionHasNoErrors();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('Build <span class="hl">your dream</span>', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('Call us', $html);
    }

    public function test_list_rows_save_in_order_and_empty_rows_are_dropped(): void
    {
        $this->signIn()->put('/website-admin/sections/home-faq', ['f' => [
            'home.faq.tag' => 'Questions', 'home.faq.title' => 'Answers',
            'home.faq.items' => ['n2' => ['q' => 'Second question?', 'a' => 'B'], 'n1' => ['q' => 'First question?', 'a' => 'A'], 'n3' => ['q' => '', 'a' => '']],
            'home.faq.card_title' => 'Ask us', 'home.faq.card_text' => 'Call', 'home.faq.card_image' => '',
        ]])->assertSessionHasNoErrors();
        $items = data_get(json_decode(setting('web_blocks'), true), 'home.faq.items');
        $this->assertSame(['Second question?', 'First question?'], array_column($items, 'q'));
        $this->get('/')->assertSeeInOrder(['Second question?', 'First question?']);
    }

    public function test_images_upload_only_as_images_and_foreign_paths_are_ignored(): void
    {
        Storage::fake('public');
        $this->signIn()->put('/website-admin/sections/home-cta', ['f' => ['home.cta.image' => ''], 'files' => ['home.cta.image' => UploadedFile::fake()->image('cta.jpg', 1600, 900)]])
            ->assertSessionHasNoErrors();
        $path = data_get(json_decode(setting('web_blocks'), true), 'home.cta.image');
        $this->assertStringStartsWith('website/sections/', $path);
        Storage::disk('public')->assertExists($path);

        $this->put('/website-admin/sections/home-cta', ['f' => ['home.cta.image' => ''], 'files' => ['home.cta.image' => UploadedFile::fake()->create('evil.php', 4, 'application/x-php')]])
            ->assertSessionHasErrors('files');
        // a hand-crafted path pointing outside the website folder is not stored
        $this->put('/website-admin/sections/home-cta', ['f' => ['home.cta.image' => '../../.env']])->assertSessionHasNoErrors();
        $this->assertNull(data_get(json_decode(setting('web_blocks'), true), 'home.cta.image'));
    }

    public function test_content_can_be_added_edited_and_removed(): void
    {
        $this->signIn()->post('/website-admin/content', ['type' => 'post', 'title' => 'Admin Test Post', 'body' => 'Hello readers.', 'is_published' => 1])->assertRedirect();
        $e = WebEntry::where('title', 'Admin Test Post')->firstOrFail();
        $this->get('/blog/' . $e->slug)->assertOk()->assertSee('Hello readers.');
        $this->put('/website-admin/content/' . $e->id, ['title' => 'Admin Test Post', 'body' => 'Changed.'])->assertRedirect();
        $this->get('/blog/' . $e->slug)->assertNotFound();   // saved without "live" = hidden
        $this->delete('/website-admin/content/' . $e->id)->assertRedirect();
        $this->assertSoftDeleted($e);
    }

    public function test_enquiries_list_website_leads_only_and_export_is_formula_safe(): void
    {
        $this->post('/enquiry', ['form' => 'contact', 'name' => '=HYPERLINK("x")', 'phone' => '9830011100', 'message' => 'Kitchen please', '_t' => time() - 30]);
        $lead = Lead::where('phone', '9830011100')->latest('id')->firstOrFail();
        $other = Lead::where('lead_source_id', '!=', DB::table('lead_sources')->where('name', 'Website')->value('id'))->first();

        $this->signIn();
        $this->get('/website-admin/enquiries')->assertOk()->assertSee('Contact form')->assertSee('9830011100');
        $this->get('/website-admin/enquiries/' . $lead->id)->assertOk()->assertSee('Kitchen please');
        if ($other) {
            $this->get('/website-admin/enquiries/' . $other->id)->assertNotFound();
        }
        $csv = $this->get('/website-admin/enquiries/export?q=9830011100')->assertOk()->getContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_careers_openings_and_application_status(): void
    {
        $this->signIn()->post('/website-admin/careers', ['title' => 'Admin Test Designer', 'employment_type' => 'Full time', 'is_open' => 1])->assertRedirect();
        $job = JobOpening::where('title', 'Admin Test Designer')->firstOrFail();
        $this->get('/careers/' . $job->slug)->assertOk();
        $app = JobApplication::create(['job_opening_id' => $job->id, 'name' => 'Asha', 'email' => 'asha@example.test', 'phone' => '9830000001']);
        $this->put('/website-admin/careers/applications/' . $app->id, ['status' => 'interview'])->assertRedirect();
        $this->assertSame('interview', $app->fresh()->status);
    }

    public function test_site_details_and_seo_show_on_the_website(): void
    {
        $this->signIn()->put('/website-admin/settings', ['web_phone' => '+91 90000 77777'])->assertSessionHasNoErrors();
        $this->get('/contact')->assertSee('+91 90000 77777');
        $this->put('/website-admin/seo', ['seo' => ['home' => ['title' => 'Interior designers in Kolkata', 'description' => 'Homes by Chisel & Wood']]])->assertSessionHasNoErrors();
        $this->get('/')->assertSee('<title>Interior designers in Kolkata</title>', false)->assertSee('Homes by Chisel &amp; Wood', false);
        $this->put('/website-admin/seo', ['seo' => ['home' => ['title' => str_repeat('x', 80)]]])->assertSessionHasErrors();
    }

    public function test_only_administrators_manage_users_and_the_last_admin_is_protected(): void
    {
        $editor = $this->admin('editor');
        $this->signIn($editor)->get('/website-admin/users')->assertForbidden();
        $this->post('/website-admin/users', ['name' => 'X', 'email' => 'x@example.test', 'role' => 'admin', 'password' => 'Secret12345', 'password_confirmation' => 'Secret12345'])->assertForbidden();

        WebAdmin::where('role', 'admin')->update(['is_active' => false]);
        $boss = $this->admin('admin');
        $this->signIn($boss)->post('/website-admin/users', ['name' => 'New Editor', 'email' => 'neweditor@example.test', 'role' => 'editor', 'password' => 'Secret12345', 'password_confirmation' => 'Secret12345'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(WebAdmin::where('email', 'neweditor@example.test')->where('role', 'editor')->exists());
        $this->put('/website-admin/users/' . $boss->id, ['name' => $boss->name, 'email' => $boss->email, 'role' => 'editor', 'is_active' => 1])->assertSessionHasErrors('role');
        $this->assertSame('admin', $boss->fresh()->role);
    }

    public function test_changing_your_password_needs_the_current_one(): void
    {
        $a = $this->admin();
        $this->signIn($a)->put('/website-admin/account', ['name' => $a->name, 'current_password' => 'nope', 'password' => 'NewSecret123', 'password_confirmation' => 'NewSecret123'])->assertSessionHasErrors('current_password');
        $this->put('/website-admin/account', ['name' => 'Renamed', 'current_password' => 'Secret12345', 'password' => 'NewSecret123', 'password_confirmation' => 'NewSecret123'])->assertSessionHasNoErrors();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NewSecret123', $a->fresh()->password));
        $this->assertSame('Renamed', $a->fresh()->name);
    }

    public function test_the_command_creates_an_account(): void
    {
        $this->artisan('webadmin:create', ['email' => 'cmd-admin@example.test', '--name' => 'Cmd', '--password' => 'Secret12345'])->assertSuccessful();
        $this->assertTrue(WebAdmin::where('email', 'cmd-admin@example.test')->where('role', 'admin')->exists());
        $this->artisan('webadmin:create', ['email' => 'weak@example.test', '--password' => 'short'])->assertFailed();
    }
}
