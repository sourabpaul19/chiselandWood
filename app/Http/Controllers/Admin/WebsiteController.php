<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\WebEntry;
use App\Support\Website;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Admin → Website: everything the public website shows (permission module "website"). */
class WebsiteController extends Controller
{
    public function index(Request $r)
    {
        $type = $r->query('type', 'studio');
        abort_unless(isset(WebEntry::TYPES[$type]), 404);
        $q = WebEntry::where('type', $type)->orderByDesc('is_featured')->orderBy('sort')->orderByDesc('id');
        if ($r->filled('q')) {
            $q->where('title', 'like', '%' . $r->q . '%');
        }
        $counts = WebEntry::select('type', DB::raw('count(*) n'))->groupBy('type')->pluck('n', 'type');
        $leadSource = DB::table('lead_sources')->where('name', 'Website')->value('id');

        return view('admin.website.index', [
            'type' => $type, 'items' => $q->paginate(25)->withQueryString(), 'counts' => $counts,
            'webLeads' => $leadSource ? DB::table('leads')->where('lead_source_id', $leadSource)->where('created_at', '>=', now()->subDays(30))->count() : 0,
            'leadSource' => $leadSource,
        ]);
    }

    public function create(Request $r)
    {
        $type = $r->query('type', 'studio');
        abort_unless(isset(WebEntry::TYPES[$type]), 404);

        return view('admin.website.form', ['e' => new WebEntry(['type' => $type, 'is_published' => true])]);
    }

    public function store(Request $r)
    {
        $e = new WebEntry(['type' => $r->input('type')]);
        abort_unless(isset(WebEntry::TYPES[$e->type]), 404);
        $this->save($r, $e);

        return redirect()->route('admin.website.index', ['type' => $e->type])->with('success', '"' . $e->title . '" added to the website.');
    }

    public function edit(WebEntry $entry)
    {
        return view('admin.website.form', ['e' => $entry]);
    }

    public function update(Request $r, WebEntry $entry)
    {
        $this->save($r, $entry);

        return redirect()->route('admin.website.index', ['type' => $entry->type])->with('success', '"' . $entry->title . '" saved.');
    }

    public function destroy(WebEntry $entry)
    {
        $entry->delete();   // soft delete: files stay, so it can be restored from the database if needed

        return back()->with('success', '"' . $entry->title . '" removed from the website.');
    }

    public function settings()
    {
        return view('admin.website.settings', ['values' => collect(Website::FIELDS)->mapWithKeys(fn ($f, $k) => [$k => setting($k)])]);
    }

    public function saveSettings(Request $r)
    {
        $rules = collect(Website::FIELDS)->mapWithKeys(fn ($f, $k) => [$k => match ($f[1]) {
            'email' => 'nullable|email|max:150', 'url' => 'nullable|url|max:255', 'textarea' => 'nullable|string|max:600', default => 'nullable|string|max:150',
        }])->all();
        $rules['web_whatsapp'] = 'nullable|regex:/^[0-9]{10,15}$/';
        $d = $r->validate($rules, ['web_whatsapp.regex' => 'WhatsApp number: digits only, with country code (e.g. 919830000000).']);
        foreach ($d as $k => $v) {
            Setting::set($k, $v, 'website');
        }

        return back()->with('success', 'Website details saved.');
    }

    private function save(Request $r, WebEntry $e): void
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
}
