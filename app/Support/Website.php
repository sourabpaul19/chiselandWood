<?php

namespace App\Support;

/**
 * Public-website settings (edited in Admin → Website → Site details) and the enquiry forms it offers.
 * Values live in the settings table under "web_*" keys; the defaults below show until someone saves.
 */
class Website
{
    public const DEFAULTS = [
        'web_phone'       => '+91 98300 00000',
        'web_whatsapp'    => '919830000000',
        'web_email'       => 'chiselndwood@gmail.com',
        'web_address'     => null,          // falls back to Company address
        'web_hours'       => 'Mon - Sat · 10:30 am - 7:30 pm',
        'web_hero_title'  => 'Interiors made to be lived in.',
        'web_hero_text'   => 'Design, furniture and turnkey execution from one studio - planned with you, built by our own team, and backed by a 25-year warranty.',
        'web_stat_homes'  => '500+',
        'web_stat_designers' => '10+',
        'web_stat_cities' => '6',
        'web_stat_years'  => '25',
        'web_facebook'    => null,
        'web_instagram'   => null,
        'web_linkedin'    => null,
        'web_youtube'     => null,
    ];

    /** Fields editable on the Site details tab: key => [label, kind] */
    public const FIELDS = [
        'web_phone' => ['Phone shown on the website', 'text'],
        'web_whatsapp' => ['WhatsApp number (country code, digits only)', 'text'],
        'web_email' => ['Enquiry email', 'email'],
        'web_address' => ['Studio address (blank = company address)', 'textarea'],
        'web_hours' => ['Opening hours', 'text'],
        'web_hero_title' => ['Home page headline', 'text'],
        'web_hero_text' => ['Home page intro', 'textarea'],
        'web_stat_homes' => ['Stat: homes delivered', 'text'],
        'web_stat_designers' => ['Stat: designers', 'text'],
        'web_stat_cities' => ['Stat: cities', 'text'],
        'web_stat_years' => ['Stat: warranty years', 'text'],
        'web_facebook' => ['Facebook page URL', 'url'],
        'web_instagram' => ['Instagram URL', 'url'],
        'web_linkedin' => ['LinkedIn URL', 'url'],
        'web_youtube' => ['YouTube URL', 'url'],
    ];

    /** Enquiry forms: key => [label (shown in the lead), project type name, lead type] */
    public const FORMS = [
        'contact'          => ['Contact form', null, 'Residential'],
        'quote'            => ['Get a quote', null, 'Residential'],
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
