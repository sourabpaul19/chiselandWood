<?php

namespace App\Http\Controllers\WebAdmin;

use App\Http\Controllers\Concerns\ManagesWebsite;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Website;
use Illuminate\Http\Request;

/** Contact details & social links, and per-page SEO titles / descriptions. */
class SettingController extends Controller
{
    use ManagesWebsite;

    public function edit()
    {
        return view('webadmin.settings', ['values' => collect(Website::FIELDS)->mapWithKeys(fn ($f, $k) => [$k => setting($k)])]);
    }

    public function update(Request $r)
    {
        $this->saveSiteDetails($r);

        return back()->with('success', 'Site details saved.');
    }

    public function seo()
    {
        return view('webadmin.seo', ['pages' => Website::SEO_PAGES, 'seo' => Website::seo()]);
    }

    public function saveSeo(Request $r)
    {
        $d = $r->validate(['seo' => 'array', 'seo.*.title' => 'nullable|string|max:70', 'seo.*.description' => 'nullable|string|max:170'],
            ['seo.*.title.max' => 'Keep page titles to 70 characters or less.', 'seo.*.description.max' => 'Keep descriptions to 170 characters or less.']);
        $clean = [];
        foreach (array_keys(Website::SEO_PAGES) as $route) {
            $t = trim((string) ($d['seo'][$route]['title'] ?? ''));
            $ds = trim((string) ($d['seo'][$route]['description'] ?? ''));
            if ($t !== '' || $ds !== '') {
                $clean[$route] = array_filter(['title' => $t, 'description' => $ds]);
            }
        }
        Setting::set('web_seo', json_encode($clean, JSON_UNESCAPED_UNICODE), 'website');

        return back()->with('success', 'SEO saved.');
    }
}
