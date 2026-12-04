<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\JobOpening;
use App\Models\WebEntry;
use Illuminate\Http\Request;

/** The public Chisel & Wood website (replaces WordPress). Content is managed in Admin → Website. */
class SiteController extends Controller
{
    public function home()
    {
        $q = fn (string $type, int $n) => WebEntry::live($type)->ordered()->take($n)->get();

        return view('web.home', [
            'studio' => $q('studio', 12), 'ideas' => $q('idea', 12), 'projects' => $q('project', 6),
            'catalogues' => $q('catalogue', 8), 'products' => $q('product', 4), 'testimonials' => $q('testimonial', 8), 'posts' => $q('post', 3), 'team' => $q('team', 6),
        ]);
    }

    public function page(string $page)
    {
        $data = match ($page) {
            'about' => ['team' => WebEntry::live('team')->ordered()->get(), 'testimonials' => WebEntry::live('testimonial')->ordered()->take(8)->get()],
            'why-us', 'get-a-quote' => ['testimonials' => WebEntry::live('testimonial')->ordered()->take(8)->get()],
            'partner-with-us' => [],
            default => [],
        };

        return view('web.pages.' . $page, $data);
    }

    /** Listing for a content type (studio, ideas, portfolio, catalogues, blog). */
    public function index(Request $r, string $type)
    {
        $q = WebEntry::live($type)->ordered();
        $categories = WebEntry::live($type)->whereNotNull('category')->distinct()->orderBy('category')->pluck('category');
        if ($r->filled('category') && $categories->contains($r->category)) {
            $q->where('category', $r->category);
        }

        return view('web.list', ['type' => $type, 'meta' => WebEntry::TYPES[$type], 'items' => $q->paginate(12)->withQueryString(), 'categories' => $categories]);
    }

    public function show(Request $r, string $slug)
    {
        $type = $r->route('type');               // a route default; route values reach the method by position, so read it by name
        $item = WebEntry::live($type)->where('slug', $slug)->firstOrFail();
        $more = WebEntry::live($type)->where('id', '!=', $item->id)->ordered()->take(3)->get();

        return view('web.show', ['type' => $type, 'meta' => WebEntry::TYPES[$type], 'item' => $item, 'more' => $more]);
    }

    public function careers()
    {
        return view('web.careers', ['jobs' => JobOpening::open()->get()]);
    }

    public function job(string $slug)
    {
        $job = JobOpening::where('slug', $slug)->where('is_open', true)->firstOrFail();

        return view('web.job', ['job' => $job, 'others' => JobOpening::open()->where('id', '!=', $job->id)->take(4)->get()]);
    }

    public function estimator(string $kind)
    {
        return view('web.estimator', ['kind' => $kind]);
    }

    public function sitemap()
    {
        $urls = collect(['/', 'about', 'why-us', 'interior-design-studio', 'living-space-ideas', 'portfolio', 'catalogues', 'blog', 'careers',
            'partner-with-us', 'contact', 'get-a-quote', 'price-estimator/home', 'price-estimator/kitchen', 'privacy-policy'])->map(fn ($p) => url($p));
        WebEntry::live()->whereIn('type', ['studio', 'idea', 'project', 'catalogue', 'post'])->get()->each(fn ($e) => $urls->push($e->url()));
        JobOpening::open()->get()->each(fn ($j) => $urls->push(url('careers/' . $j->slug)));

        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            . $urls->filter()->unique()->map(fn ($u) => '<url><loc>' . e($u) . '</loc></url>')->join('') . '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}
