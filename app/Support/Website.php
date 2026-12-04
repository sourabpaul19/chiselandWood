<?php

namespace App\Support;

/**
 * Public-website settings (edited in Admin → Website → Site details) and the enquiry forms it offers.
 * Values live in the settings table under "web_*" keys; the defaults below show until someone saves.
 */
class Website
{
    public const DEFAULTS = [
        // contact details as published on the old website (imported into settings by website:import-wp)
        'web_phone'       => '+91 98517 29042',
        'web_phone2'      => '+91 95222 88860',
        'web_whatsapp'    => '919851729042',
        'web_email'       => 'chiselndwood@gmail.com',
        'web_address'     => null,          // falls back to Company address
        'web_hours'       => null,
        'web_facebook'    => null,
        'web_instagram'   => null,
        'web_linkedin'    => null,
        'web_youtube'     => null,
    ];

    /** Fields editable on the Site details tab: key => [label, kind] */
    public const FIELDS = [
        'web_phone' => ['Phone shown on the website', 'text'],
        'web_phone2' => ['Second phone', 'text'],
        'web_whatsapp' => ['WhatsApp number (country code, digits only)', 'text'],
        'web_email' => ['Enquiry email', 'email'],
        'web_address' => ['Office address (blank = company address)', 'textarea'],
        'web_hours' => ['Opening hours (optional)', 'text'],
        'web_facebook' => ['Facebook page URL', 'url'],
        'web_instagram' => ['Instagram URL', 'url'],
        'web_linkedin' => ['LinkedIn URL', 'url'],
        'web_youtube' => ['YouTube URL', 'url'],
    ];

    /** Enquiry forms: key => [label (shown in the lead), project type name, lead type] */
    public const FORMS = [
        'contact'          => ['Contact form', null, 'Residential'],
        'quote'            => ['Get a quote', null, 'Residential'],
        'banner'           => ['Home banner - designs for every budget', null, 'Residential'],
        'consultation'     => ['Free consultation', null, 'Residential'],
        'catalogue'        => ['Catalogue enquiry', null, 'Retail'],
        'studio'           => ['Design studio enquiry', null, 'Residential'],
        'idea'             => ['Living space idea enquiry', null, 'Residential'],
        'estimate-home'    => ['Home price estimator', 'Residential', 'Residential'],
        'estimate-kitchen' => ['Kitchen price estimator', 'Modular Kitchen', 'Residential'],
        'partner'          => ['Partner application', null, 'Partnership'],
    ];

    public const PARTNER_VENDOR = ['Ply, Laminates & Veneers', 'Tiles & Sanitaryware', 'Marble & Granite', 'Paints', 'Electricals', 'Electronics', 'CCTV & Networking',
        'Home Essentials', 'Home Décor', 'Landscaping', 'Outdoor Furniture', 'Indoor Furniture', 'Office Furniture', 'Cane Furniture', 'Sofa', 'Mattress',
        'Soft Furnishings', 'IT Hardware', 'POP & Gypsum Boards', 'Home Automation'];
    public const PARTNER_CONTRACTOR = ['Furniture Contractor', 'Furniture Installation', 'Home Cleaning', 'False Ceiling', 'Electrical', 'Civil Work', 'Painting', 'Wood Polishing'];
    public const PARTNER_PROFESSIONAL = ['Architect', 'Interior Designer', 'Real-estate Developer', 'Dealer / Showroom'];

    /** Page sections imported from the old site (php artisan website:import-wp): data_get-style key, e.g. blocks('stats'). */
    public static function blocks(?string $key = null, $default = null)
    {
        // decoded once per saved value (re-read as soon as the setting changes)
        static $raw = null, $b = [];
        $now = (string) setting('web_blocks');
        if ($now !== $raw) { $raw = $now; $b = json_decode($now, true) ?: []; }

        return $key === null ? $b : (data_get($b, $key) ?? $default);
    }

    /** Pages whose browser title and search description can be set in the website admin: route name => [label, path]. */
    public const SEO_PAGES = [
        'home' => ['Home', '/'],
        'web.about' => ['About us', '/about'],
        'web.why-us' => ['Why us', '/why-us'],
        'web.studio.index' => ['Interior design studio', '/interior-design-studio'],
        'web.idea.index' => ['Living space ideas', '/living-space-ideas'],
        'web.project.index' => ['Portfolio', '/portfolio'],
        'web.catalogue.index' => ['Catalogues', '/catalogues'],
        'web.product.index' => ['Furniture', '/furniture'],
        'web.post.index' => ['Blog', '/blog'],
        'web.careers' => ['Careers', '/careers'],
        'web.partner-with-us' => ['Partner with us', '/partner-with-us'],
        'web.contact' => ['Contact', '/contact'],
        'web.get-a-quote' => ['Get a quote', '/get-a-quote'],
        'web.estimator' => ['Price estimators', '/price-estimator/home'],
        'web.privacy-policy' => ['Privacy policy', '/privacy-policy'],
    ];

    /** Saved SEO overrides: route name => [title, description]. */
    public static function seo(?string $route = null): array
    {
        static $raw = null, $s = [];
        $now = (string) setting('web_seo');
        if ($now !== $raw) { $raw = $now; $s = json_decode($now, true) ?: []; }

        return $route === null ? $s : ($s[$route] ?? []);
    }

    /** The field definition for a section path (config/website_sections.php), or null. */
    public static function field(string $path): ?array
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            foreach (config('website_sections', []) as $s) {
                foreach ($s['fields'] as $k => $f) {
                    $map[$k] = $f;
                }
            }
        }

        return $map[$path] ?? null;
    }

    /** A saved section value, else its default from the section schema. Use for headings and texts. */
    public static function text(string $path, ?string $fallback = null): ?string
    {
        $v = self::blocks($path);
        if (is_string($v) && trim($v) !== '') {
            return $v;
        }

        return self::field($path)['default'] ?? $fallback;
    }

    /** A saved list, else its default; rows missing a field get the schema's per-row "fill" value. */
    public static function rows(string $path): array
    {
        $f = self::field($path) ?? [];
        $rows = self::blocks($path);
        $rows = is_array($rows) && $rows ? array_values($rows) : ($f['default'] ?? []);
        foreach ($f['fill'] ?? [] as $key => $values) {
            foreach ($rows as $i => $row) {
                if (! isset($row[$key]) || $row[$key] === '' || $row[$key] === null) {
                    $rows[$i][$key] = $values[$i] ?? null;
                }
            }
        }

        return $rows;
    }

    /** Heading with *gold words*: escaped HTML ready to print with {!! !!}. */
    public static function heading(string $path, ?string $fallback = null): string
    {
        return preg_replace('/\*(.+?)\*/', '<span class="hl">$1</span>', e((string) self::text($path, $fallback)));
    }

    /** Public URL of an imported image (null-safe). */
    public static function img(?string $path, ?string $fallback = null): ?string
    {
        return $path ? \App\Models\WebEntry::media($path) : ($fallback ? asset('build/assets/images/site/' . $fallback) : null);
    }

    public static function get(string $key): ?string
    {
        $v = setting($key);

        return ($v === null || $v === '') ? (self::DEFAULTS[$key] ?? null) : $v;
    }

    public static function address(): ?string
    {
        return self::get('web_address') ?: trim(setting('company_address') . (setting('pincode') ? ' - ' . setting('pincode') : '')) ?: null;
    }

    public static function telHref(): string
    {
        return 'tel:' . preg_replace('/[^0-9+]/', '', (string) self::get('web_phone'));
    }

    public static function whatsappHref(string $text = 'Hi Chisel & Wood, I would like to talk about my interiors.'): ?string
    {
        $n = preg_replace('/\D/', '', (string) self::get('web_whatsapp'));

        return $n ? 'https://wa.me/' . $n . '?text=' . rawurlencode($text) : null;
    }

    public static function socials(): array
    {
        return array_filter(['facebook' => self::get('web_facebook'), 'instagram' => self::get('web_instagram'),
            'linkedin' => self::get('web_linkedin'), 'youtube' => self::get('web_youtube')]);
    }
}
