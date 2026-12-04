<?php

namespace App\Http\Controllers\WebAdmin;

use App\Http\Controllers\Concerns\ManagesWebsite;
use App\Http\Controllers\Controller;
use App\Models\WebEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Content items shown on the website: studio services, ideas, portfolio, catalogues, furniture, blog, testimonials, team. */
class ContentController extends Controller
{
    use ManagesWebsite;

    public function index(Request $r)
    {
        $type = $r->query('type', 'studio');
        abort_unless(isset(WebEntry::TYPES[$type]), 404);
        $q = WebEntry::where('type', $type)->orderByDesc('is_featured')->orderBy('sort')->orderByDesc('id');
        if ($r->filled('q')) {
            $q->where('title', 'like', '%' . $r->q . '%');
        }
        if ($r->query('status') === 'live') {
            $q->where('is_published', true);
        } elseif ($r->query('status') === 'hidden') {
            $q->where('is_published', false);
        }

        return view('webadmin.content.index', [
            'type' => $type, 'items' => $q->paginate(20)->withQueryString(),
            'counts' => WebEntry::select('type', DB::raw('count(*) n'))->groupBy('type')->pluck('n', 'type'),
        ]);
    }

    public function create(Request $r)
    {
        $type = $r->query('type', 'studio');
        abort_unless(isset(WebEntry::TYPES[$type]), 404);

        return view('webadmin.content.form', ['e' => new WebEntry(['type' => $type, 'is_published' => true])]);
    }

    public function store(Request $r)
    {
        $e = new WebEntry(['type' => $r->input('type')]);
        abort_unless(isset(WebEntry::TYPES[$e->type]), 404);
        $this->saveEntry($r, $e);

        return redirect()->route('webadmin.content.index', ['type' => $e->type])->with('success', '"' . $e->title . '" added to the website.');
    }

    public function edit(WebEntry $entry)
    {
        return view('webadmin.content.form', ['e' => $entry]);
    }

    public function update(Request $r, WebEntry $entry)
    {
        $this->saveEntry($r, $entry);

        return redirect()->route('webadmin.content.edit', $entry)->with('success', '"' . $entry->title . '" saved.');
    }

    public function destroy(WebEntry $entry)
    {
        $entry->delete();   // soft delete: kept in the database, files stay

        return redirect()->route('webadmin.content.index', ['type' => $entry->type])->with('success', '"' . $entry->title . '" removed from the website.');
    }
}
