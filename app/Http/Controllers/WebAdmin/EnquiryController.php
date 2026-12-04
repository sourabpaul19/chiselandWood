<?php

namespace App\Http\Controllers\WebAdmin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Support\WebsiteEnquiries;
use Illuminate\Http\Request;

/** Website form submissions. They are portal Leads (source "Website"); the sales team works them in the portal. */
class EnquiryController extends Controller
{
    public function index(Request $r)
    {
        return view('webadmin.enquiries.index', [
            'items' => $this->filtered($r)->latest('leads.id')->paginate(25)->withQueryString(),
            'forms' => WebsiteEnquiries::forms(),
        ]);
    }

    public function show(Lead $lead)
    {
        abort_unless($lead->lead_source_id === WebsiteEnquiries::sourceId(), 404);

        return view('webadmin.enquiries.show', [
            'lead' => WebsiteEnquiries::query()->where('leads.id', $lead->id)->firstOrFail(),
        ]);
    }

    public function export(Request $r)
    {
        $rows = $this->filtered($r)->latest('leads.id')->limit(5000)->get();
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Received', 'Lead no', 'Name', 'Phone', 'Email', 'City', 'Pincode', 'Form', 'Status', 'Requirements', 'Page']);
        foreach ($rows as $l) {
            fputcsv($out, array_map(fn ($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : $v, [   // stop spreadsheet formula injection
                $l->created_at?->format('Y-m-d H:i'), $l->lead_id, $l->name, $l->phone, $l->email, $l->city, $l->pincode,
                WebsiteEnquiries::formOf($l->notes), $l->status_name, $l->requirements, WebsiteEnquiries::pageOf($l->notes),
            ]));
        }
        rewind($out);

        return response(stream_get_contents($out), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="website-enquiries-' . now()->format('Ymd') . '.csv"',
        ]);
    }

    private function filtered(Request $r)
    {
        $q = WebsiteEnquiries::query();
        if ($r->filled('q')) {
            $s = '%' . $r->q . '%';
            $q->where(fn ($w) => $w->where('leads.name', 'like', $s)->orWhere('leads.phone', 'like', $s)->orWhere('leads.email', 'like', $s));
        }
        if ($r->filled('form')) {
            $q->where('leads.notes', 'like', '%Website form: ' . $r->form . '%');
        }
        if ($r->filled('from')) {
            $q->whereDate('leads.created_at', '>=', $r->date('from'));
        }
        if ($r->filled('to')) {
            $q->whereDate('leads.created_at', '<=', $r->date('to'));
        }

        return $q;
    }
}
