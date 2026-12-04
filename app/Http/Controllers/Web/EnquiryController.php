<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\Lead;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\Website;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Website forms. Every enquiry becomes a Lead (source "Website") that the sales team sees in the portal straight away;
 * career applications land in HR → Careers. Bots are turned away by a hidden field and a minimum fill time.
 */
class EnquiryController extends Controller
{
    public function store(Request $r)
    {
        $form = (string) $r->input('form');
        abort_unless(isset(Website::FORMS[$form]), 404);
        if ($this->isBot($r)) {
            return $this->done($r, $form);                       // look successful, store nothing
        }

        $d = $r->validate([
            'name' => 'required|string|max:120',
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{8,20}$/'],
            'email' => 'nullable|email:rfc|max:150',
            'city' => 'nullable|string|max:60',
            'pincode' => 'nullable|digits:6',
            'message' => 'nullable|string|max:2000',
            'property' => 'nullable|string|max:120',
            'subject' => 'nullable|string|max:150',           // e.g. the catalogue / idea / studio service the visitor was looking at
            // estimators
            'bhk' => 'nullable|in:1 BHK,2 BHK,3 BHK,4 BHK,5 BHK',
            'size' => 'nullable|in:Compact,Large',
            'rooms' => 'nullable|array', 'rooms.*' => 'nullable|integer|min:0|max:6',
            'package' => 'nullable|in:Essentials,Premium,Luxury',
            'layout' => 'nullable|in:L-shaped,Straight,U-shaped,Parallel',
            'walls' => 'nullable|array', 'walls.*' => 'nullable|integer|min:1|max:30',
            // partner
            'partner_kind' => 'nullable|in:Supplier,Contractor,Professional',
            'partner_category' => 'nullable|string|max:80',
            'firm' => 'nullable|string|max:120',
        ], ['phone.regex' => 'Please enter a valid phone number.']);

        if ($form === 'partner' && empty($d['partner_kind'])) {
            throw ValidationException::withMessages(['partner_kind' => 'Please choose how you would like to partner with us.']);
        }

        [$label, $projectType, $leadType] = Website::FORMS[$form];
        $details = $this->details($form, $d);

        // Same person, same form, within 15 minutes = a double click or a re-send: keep the first lead.
        $phone = preg_replace('/[^0-9+]/', '', $d['phone']);
        $recent = Lead::where('phone', $phone)->where('created_at', '>=', now()->subMinutes(15))->where('notes', 'like', '%Website form: ' . $label . '%')->first();
        if ($recent) {
            return $this->done($r, $form);
        }

        $lead = DB::transaction(fn () => Lead::create([
            'name' => $d['name'],
            'phone' => $phone,
            'email' => $d['email'] ?? null,
            'city' => $d['city'] ?? null,
            'pincode' => $d['pincode'] ?? null,
            'company_name' => $d['firm'] ?? null,
            'project_name' => $d['property'] ?? null,
            'requirements' => $details,
            'lead_source_id' => DB::table('lead_sources')->where('name', 'Website')->value('id') ?? DB::table('lead_sources')->orderBy('id')->value('id'),
            'lead_status_id' => DB::table('lead_statuses')->where('name', 'New')->value('id') ?? DB::table('lead_statuses')->orderBy('id')->value('id'),
            'lead_type' => $projectType === 'Modular Kitchen' ? 'Modular Kitchen' : $leadType,
            'inquiry_date' => today(),
            'priority' => str_starts_with($form, 'estimate') || in_array($form, ['quote', 'banner'], true) ? 'hot' : 'warm',
            'status' => 'active',
            'notes' => 'Website form: ' . $label . ' · page ' . mb_strimwidth((string) $r->headers->get('referer', url('/')), 0, 180),
        ]));

        try {
            User::where('role', 'admin')->get()->filter(fn ($u) => $u->hasPermission('leads.view'))
                ->each(fn ($u) => $u->notify(new AppNotification('lead', 'New website lead: ' . $lead->name, $label . ' · ' . $lead->phone, route('leads.show', $lead))));
        } catch (\Throwable $e) {
            Log::warning('Website lead notification failed: ' . $e->getMessage());
        }

        return $this->done($r, $form);
    }

    public function apply(Request $r)
    {
        if ($this->isBot($r)) {
            return back()->with('applied', true);
        }
        $d = $r->validate([
            'job_opening_id' => 'nullable|integer|exists:job_openings,id',
            'name' => 'required|string|max:120',
            'email' => 'required|email:rfc|max:150',
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{8,20}$/'],
            'message' => 'nullable|string|max:2000',
            'resume' => 'required|file|mimes:pdf,doc,docx|max:5120',
        ], ['phone.regex' => 'Please enter a valid phone number.', 'resume.mimes' => 'Please attach your CV as PDF or Word.']);

        $job = isset($d['job_opening_id']) ? JobOpening::find($d['job_opening_id']) : null;
        $path = $r->file('resume')->store('careers/' . now()->format('Y/m'), 'secure');

        $app = JobApplication::create(['job_opening_id' => $job?->id, 'name' => $d['name'], 'email' => $d['email'],
            'phone' => preg_replace('/[^0-9+]/', '', $d['phone']), 'message' => $d['message'] ?? null, 'resume' => $path]);

        try {
            User::where('role', 'admin')->get()->filter(fn ($u) => $u->hasPermission('hr.view'))
                ->each(fn ($u) => $u->notify(new AppNotification('info', 'New job application: ' . $app->name, $job?->title ?? 'General application', route('admin.careers.applications'))));
        } catch (\Throwable $e) {
            Log::warning('Career notification failed: ' . $e->getMessage());
        }

        return back()->with('applied', true);
    }

    /** Hidden "website" field filled in, or the form sent back in under 3 seconds = a bot. */
    private function isBot(Request $r): bool
    {
        if (filled($r->input('website'))) {
            return true;
        }
        $t = (int) $r->input('_t', 0);

        return $t > 0 && (time() - $t) < 3;
    }

    private function done(Request $r, string $form)
    {
        $msg = str_starts_with($form, 'estimate')
            ? 'Thank you! A designer will send your estimate and call you within one working day.'
            : ($form === 'partner' ? 'Thank you! Our partnerships team will get in touch shortly.' : 'Thank you! We have your details and will call you within one working day.');

        return $r->expectsJson() ? response()->json(['ok' => true, 'message' => $msg]) : back()->with('enquiry_sent', $msg)->with('enquiry_form', $form);
    }

    private function details(string $form, array $d): string
    {
        $lines = [];
        if (! empty($d['subject'])) $lines[] = 'Interested in: ' . $d['subject'];
        if ($form === 'estimate-home') {
            $lines[] = 'Home: ' . ($d['bhk'] ?? '-') . (! empty($d['size']) ? ' (' . $d['size'] . ')' : '');
            $rooms = array_filter($d['rooms'] ?? [], fn ($n) => (int) $n > 0);
            if ($rooms) $lines[] = 'Rooms: ' . collect($rooms)->map(fn ($n, $k) => $n . ' × ' . str_replace('_', ' ', $k))->join(', ');
        }
        if ($form === 'estimate-kitchen') {
            $walls = array_filter($d['walls'] ?? []);
            $lines[] = 'Kitchen: ' . ($d['layout'] ?? '-') . ($walls ? ' · walls ' . implode(' + ', array_map(fn ($w) => $w . ' ft', $walls)) : '');
        }
        if (! empty($d['package'])) $lines[] = 'Package: ' . $d['package'];
        if (! empty($d['property'])) $lines[] = 'Property: ' . $d['property'];
        if ($form === 'partner') $lines[] = 'Partner as: ' . $d['partner_kind'] . (! empty($d['partner_category']) ? ' - ' . $d['partner_category'] : '');
        if (! empty($d['message'])) $lines[] = trim($d['message']);

        return implode("\n", $lines) ?: 'Enquiry from the website';
    }
}
