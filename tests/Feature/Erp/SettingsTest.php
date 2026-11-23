<?php

namespace Tests\Feature\Erp;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    private function base(array $over = []): array
    {
        return $over + ['company_name' => 'ChiselWood Interiors Pvt. Ltd.', 'admin_email' => 'admin@test.com', 'company_state' => 'WB',
            'company_address' => '42 Park Street, Kolkata', 'pincode' => '700016', 'gstin' => '19AAHCC4821K1Z3', 'gst_rate' => 18, 'cess' => 0,
            'invoice_prefix' => 'INV-', 'smtp_encryption' => 'tls'];
    }

    public function test_page_renders_and_never_shows_the_smtp_password(): void
    {
        Setting::set('smtp_password', Crypt::encryptString('S3cret-Mail-Pass'), 'email');
        $html = $this->as('admin@test.com')->get('/admin/settings')->assertOk()->assertSee('Registered company name')->assertSee('Save settings')->getContent();
        $this->assertStringNotContainsString('S3cret-Mail-Pass', $html);
        $this->assertStringNotContainsString(setting('smtp_password'), $html);
    }

    public function test_valid_changes_are_saved(): void
    {
        $this->as('admin@test.com')->post('/admin/settings', $this->base(['company_address' => 'New address, Kolkata', 'smtp_host' => 'smtp.example.in', 'smtp_port' => 587]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('New address, Kolkata', setting('company_address'));
        $this->assertSame('smtp.example.in', setting('smtp_host'));
    }

    public function test_bad_gstin_or_wrong_state_is_rejected_and_nothing_saved(): void
    {
        $this->as('admin@test.com')->post('/admin/settings', $this->base(['gstin' => '19ABC', 'company_address' => 'SHOULD NOT SAVE']))->assertSessionHasErrors('gstin');
        $this->post('/admin/settings', $this->base(['company_state' => 'MH', 'company_address' => 'SHOULD NOT SAVE']))->assertSessionHasErrors('gstin');   // 19 = West Bengal
        $this->assertNotSame('SHOULD NOT SAVE', setting('company_address'));
    }

    public function test_smtp_password_is_encrypted_kept_when_blank_and_clearable(): void
    {
        $this->as('admin@test.com')->post('/admin/settings', $this->base(['smtp_password' => 'Mail-Pass-1']))->assertSessionHasNoErrors();
        $stored = Setting::where('key', 'smtp_password')->value('value');
        $this->assertNotSame('Mail-Pass-1', $stored);
        $this->assertSame('Mail-Pass-1', Crypt::decryptString($stored));

        $this->post('/admin/settings', $this->base(['smtp_password' => '']));
        $this->assertSame('Mail-Pass-1', Crypt::decryptString(Setting::where('key', 'smtp_password')->value('value')), 'blank must keep the saved password');

        $this->post('/admin/settings', $this->base(['smtp_password_clear' => 1]));
        $this->assertNull(Setting::where('key', 'smtp_password')->value('value'));
    }

    public function test_only_images_are_accepted_for_branding(): void
    {
        Storage::fake('public');
        $this->as('admin@test.com')->post('/admin/settings', $this->base(['logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg onload="alert(1)"></svg>')]))
            ->assertSessionHasErrors('logo');
        $this->post('/admin/settings', $this->base(['logo' => UploadedFile::fake()->image('logo.png', 600, 200)]))->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists(setting('logo'));
    }

    public function test_people_without_edit_rights_cannot_change_settings(): void
    {
        $this->as('pm@test.com')->post('/admin/settings', $this->base(['company_address' => 'PM WAS HERE']));
        $this->assertNotSame('PM WAS HERE', setting('company_address'));
    }
}
