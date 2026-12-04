<?php

namespace Tests\Feature\Erp;

use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\Lead;
use App\Models\WebEntry;
use App\Support\WebHtml;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Phase 9 - public website: pages, forms → leads, careers → HR, admin content management. */
class WebsiteTest extends TestCase
{
    private function form(array $over = []): array
    {
        return $over + ['form' => 'contact', 'name' => 'Test Visitor', 'phone' => '+91 98300 11122', 'email' => 'visitor@example.com', 'message' => 'Need a 3BHK done', '_t' => time() - 30];
    }

    public function test_every_public_page_renders(): void
    {
        foreach (['/', '/about', '/why-us', '/partner-with-us', '/contact', '/get-a-quote', '/privacy-policy', '/interior-design-studio', '/living-space-ideas',
                     '/portfolio', '/catalogues', '/blog', '/careers', '/price-estimator/home', '/price-estimator/kitchen', '/sitemap.xml'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/price-estimator/garage')->assertNotFound();
    }

    /** Header and footer menus mirror the old WordPress site; its page sections exist in the new design. */
    public function test_menus_and_sections_match_the_wordpress_site(): void
    {
        $home = $this->get('/')->assertOk();
        $home->assertSeeInOrder(['Interior Design Studio', 'Be a Perfect Partner', 'Living Space Ideas', 'Product', 'Company', 'Contact Us']);
        $home->assertSeeInOrder(['About Us', 'Why us', 'Blogs', 'Career']);
        $home->assertSeeInOrder(['Quick Links', 'Privacy Policy', 'Our Catalogues', 'Visit Us At']);
        if ($cat = WebEntry::live('catalogue')->ordered()->first()) {
            $home->assertSee($cat->url(), false);          // Product drop-down lists the catalogues
        }

        // home page carries the WordPress home sections, in the same order
        $home->assertSeeInOrder(['Why Chisel and <span class="hl">Wood</span>', 'Every detail of your space', 'Spaces we have', 'End-to-end design',
            'Creative spaces that', 'Price estimator for', 'interior guide'], false);

        $this->get('/get-a-quote')->assertSee('interior solutions', false);
        $this->get('/about')->assertSee('every budget', false);
        $this->get('/partner-with-us')->assertSee('our clients', false);
    }

    public function test_entry_pages_show_only_published_content(): void
    {
        $live = WebEntry::create(['type' => 'idea', 'title' => 'Test Lounge Idea', 'body' => 'A calm lounge.', 'is_published' => true]);
        $hidden = WebEntry::create(['type' => 'idea', 'title' => 'Secret Draft Idea', 'is_published' => false]);

        $this->get('/living-space-ideas')->assertSee('Test Lounge Idea')->assertDontSee('Secret Draft Idea');
        $this->get('/living-space-ideas/' . $live->slug)->assertOk()->assertSee('A calm lounge.');
        $this->get('/living-space-ideas/' . $hidden->slug)->assertNotFound();
        $this->get('/portfolio/' . $live->slug)->assertNotFound();            // another type's address does not leak it
    }

    public function test_html_is_cleaned_of_scripts_and_unsafe_links(): void
    {
        $e = WebEntry::create(['type' => 'post', 'title' => 'Clean me', 'body' => '<p onclick="x()">Hi <a href="javascript:alert(1)">bad</a> <a href="https://ok.example">ok</a></p><script>alert(1)</script><iframe src="//evil"></iframe>']);
        $this->assertStringNotContainsString('script', $e->body);
        $this->assertStringNotContainsString('onclick', $e->body);
        $this->assertStringNotContainsString('javascript:', $e->body);
        $this->assertStringNotContainsString('iframe', $e->body);
        $this->assertStringContainsString('href="https://ok.example"', $e->body);
        $this->assertSame('<p>One</p>' . "\n" . '<p>Two</p>', WebHtml::clean("One\n\nTwo"));
    }

    public function test_contact_form_creates_a_website_lead(): void
    {
        $this->from('/contact')->post('/enquiry', $this->form())->assertRedirect('/contact')->assertSessionHas('enquiry_sent');
        $lead = Lead::where('phone', '+919830011122')->latest('id')->first();
        $this->assertNotNull($lead);
        $this->assertSame('Website', \Illuminate\Support\Facades\DB::table('lead_sources')->where('id', $lead->lead_source_id)->value('name'));
        $this->assertStringContainsString('Need a 3BHK done', $lead->requirements);
        $this->assertStringContainsString('Website form: Contact form', $lead->notes);
    }

    public function test_home_banner_form_creates_a_hot_lead(): void
    {
        $this->get('/')->assertOk()->assertSee('Designs for every budget')->assertSee('name="form" value="banner"', false);
        $this->from('/')->post('/enquiry', $this->form(['form' => 'banner', 'phone' => '9830077788', 'pincode' => '700156', 'subject' => 'Home banner', 'message' => null]))
            ->assertRedirect('/')->assertSessionHas('enquiry_form', 'banner');
        $lead = Lead::where('phone', '9830077788')->latest('id')->firstOrFail();
        $this->assertSame('hot', $lead->priority);
        $this->assertSame('700156', $lead->pincode);
        $this->assertStringContainsString('Website form: Home banner', $lead->notes);
        $this->get('/')->assertSee('We have your details');   // the banner shows the thank-you message after sending
    }

    public function test_estimator_details_reach_the_lead_and_double_sends_are_ignored(): void
    {
        $data = $this->form(['form' => 'estimate-kitchen', 'layout' => 'L-shaped', 'walls' => ['A' => 10, 'B' => 8], 'package' => 'Premium', 'property' => 'Sunrise Towers', 'message' => null]);
        $this->post('/enquiry', $data)->assertSessionHasNoErrors();
        $this->post('/enquiry', $data);
        $leads = Lead::where('phone', '+919830011122')->where('created_at', '>=', now()->subMinute())->get();
        $this->assertCount(1, $leads);
        $this->assertStringContainsString('L-shaped · walls 10 ft + 8 ft', $leads[0]->requirements);
        $this->assertStringContainsString('Package: Premium', $leads[0]->requirements);
        $this->assertSame('hot', $leads[0]->priority);
    }

    public function test_bots_are_turned_away_silently(): void
    {
        $before = Lead::count();
        $this->post('/enquiry', $this->form(['website' => 'http://spam.example']))->assertSessionHas('enquiry_sent');
        $this->post('/enquiry', $this->form(['_t' => time()]))->assertSessionHas('enquiry_sent');   // sent back instantly
        $this->assertSame($before, Lead::count());
    }

    public function test_bad_input_is_rejected(): void
    {
        $this->post('/enquiry', $this->form(['phone' => 'call me']))->assertSessionHasErrors('phone');
        $this->post('/enquiry', $this->form(['form' => 'partner']))->assertSessionHasErrors('partner_kind');
        $this->post('/enquiry', $this->form(['form' => 'nonsense']))->assertNotFound();
    }

    public function test_career_application_lands_in_hr_with_a_private_cv(): void
    {
        Storage::fake('secure');
        $job = JobOpening::create(['title' => 'Test Site Supervisor', 'employment_type' => 'Full time', 'is_open' => true]);
        $this->get('/careers')->assertSee('Test Site Supervisor');
        $this->get('/careers/' . $job->slug)->assertOk();

        $this->post('/careers/apply', ['job_opening_id' => $job->id, 'name' => 'Asha Applicant', 'email' => 'asha@example.com', 'phone' => '9830099999',
            '_t' => time() - 60, 'resume' => UploadedFile::fake()->create('cv.pdf', 120, 'application/pdf')])->assertSessionHas('applied');
        $app = JobApplication::where('email', 'asha@example.com')->firstOrFail();
        Storage::disk('secure')->assertExists($app->resume);
        $this->assertContains($this->get('/storage/' . $app->resume)->status(), [403, 404]);   // CVs are never public

        $this->post('/careers/apply', ['name' => 'X', 'email' => 'x@example.com', 'phone' => '9830099998', '_t' => time() - 60,
            'resume' => UploadedFile::fake()->create('cv.exe', 10)])->assertSessionHasErrors('resume');

        $this->as('admin@test.com')->get('/admin/careers/applications')->assertOk()->assertSee('Asha Applicant');
        $this->get('/admin/careers/applications/' . $app->id . '/cv')->assertOk();
        $this->put('/admin/careers/applications/' . $app->id, ['status' => 'shortlisted'])->assertRedirect();
        $this->assertSame('shortlisted', $app->fresh()->status);
    }

    public function test_admin_manages_website_content(): void
    {
        Storage::fake('public');
        $this->as('admin@test.com')->get('/admin/website?type=catalogue')->assertOk();
        $this->get('/admin/website/create?type=project')->assertOk();
        $this->get('/admin/website/site-details')->assertOk();

        $this->post('/admin/website', ['type' => 'project', 'title' => 'Test Villa Project', 'body' => 'Four bedrooms.', 'is_published' => 1,
            'cover' => UploadedFile::fake()->image('cover.jpg', 1400, 900), 'gallery_add' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $e = WebEntry::where('title', 'Test Villa Project')->firstOrFail();
        $this->assertCount(2, $e->gallery);
        Storage::disk('public')->assertExists($e->cover);
        $this->get('/portfolio/' . $e->slug)->assertOk()->assertSee('Four bedrooms.');

        $this->put('/admin/website/' . $e->id, ['title' => 'Test Villa Project', 'gallery_keep' => [$e->gallery[0]]])->assertRedirect();
        $this->assertCount(1, $e->fresh()->gallery);
        $this->assertFalse($e->fresh()->is_published);
        $this->get('/portfolio/' . $e->slug)->assertNotFound();

        $this->put('/admin/website/site-details', ['web_phone' => '+91 90000 12345', 'web_whatsapp' => '919000012345'])->assertSessionHasNoErrors();
        $this->get('/contact')->assertSee('+91 90000 12345');
        $this->put('/admin/website/site-details', ['web_whatsapp' => 'abc'])->assertSessionHasErrors('web_whatsapp');
    }

    public function test_people_without_permission_cannot_manage_the_website(): void
    {
        // pages bounce back to the dashboard with a note; changes are refused outright
        $this->as('purchase@test.com')->get('/admin/website')->assertRedirect(route('admin.dashboard'));
        $this->get('/admin/careers/applications')->assertRedirect(route('admin.dashboard'));
        $this->post('/admin/website', ['type' => 'post', 'title' => 'Nope'])->assertForbidden();
        $this->put('/admin/website/site-details', ['web_phone' => '1'])->assertForbidden();
        $this->assertFalse(WebEntry::where('title', 'Nope')->exists());
    }

    public function test_old_wordpress_addresses_redirect(): void
    {
        $this->get('/about-us')->assertRedirect('/about')->assertStatus(301);
        $this->get('/our-catalouges')->assertRedirect('/catalogues');
        $this->get('/living_space_idea/kitchen')->assertRedirect('/living-space-ideas/kitchen');
    }
}
