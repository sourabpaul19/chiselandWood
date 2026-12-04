<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Setting;
use App\Models\WebEntry;
use App\Support\Website;
use Illuminate\Http\Request;

/**
 * Saving website content and site details - shared by the portal's Website screens and the separate
 * website admin (/website-admin), so both validate and store things the same way.
 */
trait ManagesWebsite
{
    protected function saveEntry(Request $r, WebEntry $e): void
    {
        $d = $r->validate([
            'title' => 'required|string|max:200',
            'slug' => ['nullable', 'string', 'max:200', 'regex:/^[a-z0-9-]*$/'],
            'category' => 'nullable|string|max:80',
            'excerpt' => 'nullable|string|max:400',
            'body' => 'nullable|string|max:60000',
            'sort' => 'nullable|integer|min:0|max:9999',
            'published_at' => 'nullable|date',
            'meta.name' => 'nullable|string|max:120', 'meta.role' => 'nullable|string|max:120', 'meta.rating' => 'nullable|integer|min:1|max:5',
            'cover' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:6144',
            'gallery_add' => 'nullable|array|max:30', 'gallery_add.*' => 'image|mimes:jpg,jpeg,png,webp|max:6144',
            'gallery_keep' => 'nullable|array', 'gallery_keep.*' => 'string',
            'file' => 'nullable|file|mimes:pdf|max:61440',
        ], ['slug.regex' => 'Address may only use lower-case letters, numbers and dashes.']);

        $dir = 'website/' . $e->type;
        $e->fill([
            'title' => $d['title'], 'slug' => $d['slug'] ?? null, 'category' => $d['category'] ?? null, 'excerpt' => $d['excerpt'] ?? null,
            'body' => $d['body'] ?? null, 'sort' => $d['sort'] ?? 0, 'published_at' => $d['published_at'] ?? $e->published_at,
            'is_published' => $r->boolean('is_published'), 'is_featured' => $r->boolean('is_featured'),
            'meta' => array_filter($d['meta'] ?? [], fn ($v) => $v !== null && $v !== '') ?: null,
        ]);
        if ($r->hasFile('cover')) {
            $e->cover = $r->file('cover')->store($dir, 'public');
        } elseif ($r->boolean('remove_cover')) {
            $e->cover = null;
        }
        // keep only the existing gallery photos still ticked, then add new uploads
        $keep = array_values(array_intersect($e->gallery ?? [], $d['gallery_keep'] ?? []));
        foreach ($r->file('gallery_add', []) as $f) {
            $keep[] = $f->store($dir, 'public');
        }
        $e->gallery = $keep ?: null;
        if ($r->hasFile('file')) {
            $e->file = $r->file('file')->store($dir . '/pdf', 'public');
        } elseif ($r->boolean('remove_file')) {
            $e->file = null;
        }
        $e->save();
    }

    protected function saveSiteDetails(Request $r): void
    {
        $rules = collect(Website::FIELDS)->mapWithKeys(fn ($f, $k) => [$k => match ($f[1]) {
            'email' => 'nullable|email|max:150', 'url' => 'nullable|url|max:255', 'textarea' => 'nullable|string|max:600', default => 'nullable|string|max:150',
        }])->all();
        $rules['web_whatsapp'] = 'nullable|regex:/^[0-9]{10,15}$/';
        $d = $r->validate($rules, ['web_whatsapp.regex' => 'WhatsApp number: digits only, with country code (e.g. 919830000000).']);
        foreach ($d as $k => $v) {
            Setting::set($k, $v, 'website');
        }
    }
}
