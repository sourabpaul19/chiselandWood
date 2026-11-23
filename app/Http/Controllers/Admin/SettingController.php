<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * Company settings: identity, tax, documents, branding and outgoing email.
 * The SMTP password is stored encrypted and never sent back to the browser.
 */
class SettingController extends Controller
{
    /** Indian states / UTs: GST state code => name (the code drives CGST+SGST vs IGST). */
    public const STATES = ['AP' => 'Andhra Pradesh', 'AR' => 'Arunachal Pradesh', 'AS' => 'Assam', 'BR' => 'Bihar', 'CG' => 'Chhattisgarh', 'GA' => 'Goa', 'GJ' => 'Gujarat',
        'HR' => 'Haryana', 'HP' => 'Himachal Pradesh', 'JH' => 'Jharkhand', 'KA' => 'Karnataka', 'KL' => 'Kerala', 'MP' => 'Madhya Pradesh', 'MH' => 'Maharashtra',
        'MN' => 'Manipur', 'ML' => 'Meghalaya', 'MZ' => 'Mizoram', 'NL' => 'Nagaland', 'OR' => 'Odisha', 'PB' => 'Punjab', 'RJ' => 'Rajasthan', 'SK' => 'Sikkim',
        'TN' => 'Tamil Nadu', 'TS' => 'Telangana', 'TR' => 'Tripura', 'UP' => 'Uttar Pradesh', 'UK' => 'Uttarakhand', 'WB' => 'West Bengal',
        'AN' => 'Andaman and Nicobar Islands', 'CH' => 'Chandigarh', 'DN' => 'Dadra and Nagar Haveli and Daman and Diu', 'DL' => 'Delhi',
        'JK' => 'Jammu and Kashmir', 'LA' => 'Ladakh', 'LD' => 'Lakshadweep', 'PY' => 'Puducherry'];

    public function index()
    {
        return view('admin.settings.index', ['states' => self::STATES, 'smtpPasswordSet' => (bool) setting('smtp_password')]);
    }

    public function update(Request $request)
    {
        $d = $request->validate([
            'company_name' => 'required|string|max:255',
            'site_name' => 'nullable|string|max:120',
            'admin_email' => 'required|email|max:255',
            'company_address' => 'nullable|string|max:500',
            'company_state' => ['required', 'in:' . implode(',', array_keys(self::STATES))],
            'pincode' => ['nullable', 'regex:/^\d{6}$/'],
            'gstin' => ['nullable', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/i'],
            'gst_rate' => 'nullable|numeric|min:0|max:28',
            'cess' => 'nullable|numeric|min:0|max:100',
            'invoice_prefix' => 'nullable|string|max:10|regex:/^[A-Za-z0-9\-\/]*$/',
            'invoice_footer' => 'nullable|string|max:1000',
            'smtp_host' => 'nullable|string|max:255',
            'smtp_port' => 'nullable|integer|between:1,65535',
            'smtp_encryption' => 'nullable|in:tls,ssl,none',
            'smtp_username' => 'nullable|string|max:255',
            'smtp_password' => 'nullable|string|max:255',
            'mail_from_address' => 'nullable|email|max:255',
            'mail_from_name' => 'nullable|string|max:120',
            // images only - never svg / html, which could run script from the public folder
            'logo' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:2048',
            'favicon' => 'nullable|file|mimes:png,ico,jpg,jpeg|max:512',
            'signatory' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:1024',
        ], [
            'gstin.regex' => 'That GSTIN does not look right - 15 characters, e.g. 19AAHCC4821K1Z3.',
            'pincode.regex' => 'Pincode is 6 digits.',
            'invoice_prefix.regex' => 'Use letters, numbers, - or / only.',
        ]);

        if (!empty($d['gstin']) && substr($d['gstin'], 0, 2) !== $this->stateGstCode($d['company_state'])) {
            return back()->withInput()->withErrors(['gstin' => 'The GSTIN starts with ' . substr($d['gstin'], 0, 2) . ', but ' . self::STATES[$d['company_state']] . "'s GST code is " . $this->stateGstCode($d['company_state']) . '.']);
        }

        foreach (['company_name', 'site_name', 'admin_email', 'company_address', 'company_state', 'pincode'] as $k) {
            Setting::set($k, $d[$k] ?? null, 'general');
        }
        Setting::set('gstin', isset($d['gstin']) ? strtoupper($d['gstin']) : null, 'tax');
        Setting::set('gst_rate', $d['gst_rate'] ?? null, 'tax');
        Setting::set('cess', $d['cess'] ?? null, 'tax');
        Setting::set('invoice_prefix', $d['invoice_prefix'] ?? null, 'invoice');
        Setting::set('invoice_footer', $d['invoice_footer'] ?? null, 'invoice');
        foreach (['smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'mail_from_address', 'mail_from_name'] as $k) {
            Setting::set($k, $d[$k] ?? null, 'email');
        }
        // blank = keep the saved password; the tick box clears it
        if ($request->boolean('smtp_password_clear')) {
            Setting::set('smtp_password', null, 'email');
        } elseif (!empty($d['smtp_password'])) {
            Setting::set('smtp_password', Crypt::encryptString($d['smtp_password']), 'email');
        }

        foreach (['logo', 'favicon', 'signatory'] as $file) {
            if ($request->hasFile($file)) {
                $old = Setting::get($file);
                if ($old && Storage::disk('public')->exists($old)) {
                    Storage::disk('public')->delete($old);
                }
                Setting::set($file, $request->file($file)->store('settings/branding', 'public'), 'branding');
            } elseif ($request->boolean("remove_$file")) {
                $old = Setting::get($file);
                if ($old && Storage::disk('public')->exists($old)) {
                    Storage::disk('public')->delete($old);
                }
                Setting::set($file, null, 'branding');
            }
        }

        return redirect()->to(route('admin.settings.index') . ($request->input('section') ? '#' . preg_replace('/[^a-z-]/', '', $request->input('section')) : ''))
            ->with('success', 'Settings saved.');
    }

    /** GST state code (first two digits of a GSTIN) for a state abbreviation. */
    private function stateGstCode(string $state): string
    {
        return ['JK' => '01', 'HP' => '02', 'PB' => '03', 'CH' => '04', 'UK' => '05', 'HR' => '06', 'DL' => '07', 'RJ' => '08', 'UP' => '09', 'BR' => '10', 'SK' => '11',
            'AR' => '12', 'NL' => '13', 'MN' => '14', 'MZ' => '15', 'TR' => '16', 'ML' => '17', 'AS' => '18', 'WB' => '19', 'JH' => '20', 'OR' => '21', 'CG' => '22',
            'MP' => '23', 'GJ' => '24', 'DN' => '26', 'MH' => '27', 'KA' => '29', 'GA' => '30', 'LD' => '31', 'KL' => '32', 'TN' => '33', 'PY' => '34', 'AN' => '35',
            'TS' => '36', 'AP' => '37', 'LA' => '38'][$state] ?? '';
    }
}
