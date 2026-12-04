<?php

namespace App\Http\Controllers\WebAdmin;

use App\Http\Controllers\Controller;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\WebEntry;
use App\Support\WebsiteEnquiries;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $counts = WebEntry::select('type', DB::raw('count(*) n'), DB::raw('sum(is_published) live'))->groupBy('type')->get()->keyBy('type');
        $enquiries = WebsiteEnquiries::query();

        return view('webadmin.dashboard', [
            'counts' => $counts,
            'enq30' => (clone $enquiries)->where('leads.created_at', '>=', now()->subDays(30))->count(),
            'enqToday' => (clone $enquiries)->whereDate('leads.created_at', today())->count(),
            'recent' => (clone $enquiries)->latest('leads.id')->take(6)->get(),
            'newApps' => JobApplication::where('status', 'new')->count(),
            'openJobs' => JobOpening::where('is_open', true)->count(),
            'updated' => WebEntry::latest('updated_at')->take(6)->get(),
        ]);
    }
}
