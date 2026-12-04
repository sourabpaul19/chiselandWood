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
    use \App\Http\Controllers\Concerns\ManagesWebsite;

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
        $this->saveEntry($r, $e);

        return redirect()->route('admin.website.index', ['type' => $e->type])->with('success', '"' . $e->title . '" added to the website.');
    }

    public function edit(WebEntry $entry)
    {
        return view('admin.website.form', ['e' => $entry]);
    }

    public function update(Request $r, WebEntry $entry)
    {
        $this->saveEntry($r, $entry);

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
        $this->saveSiteDetails($r);

        return back()->with('success', 'Website details saved.');
    }
}
