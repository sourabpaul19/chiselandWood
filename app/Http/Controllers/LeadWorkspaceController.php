<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadStatus;
use App\Models\Staff;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * One page per lead for admin and the staff member who owns it:
 * details, sales pipeline, activity log (calls, visits, notes), follow-ups and conversion.
 */
class LeadWorkspaceController extends Controller
{
    private const CONTACT_TYPES = ['call', 'whatsapp', 'email', 'meeting', 'site_visit'];

    public function show(Lead $lead)
    {
        $this->authorizeLead($lead);

        $lead->load(['leadStatus', 'leadSource', 'staff.user', 'convertedBy', 'contacts', 'client', 'tenders', 'estimates.currentVersion', 'quotations']);
        $activities = LeadActivity::with('user')->where('lead_id', $lead->id)->orderByDesc('created_at')->orderByDesc('id')->get();

        $duplicates = Lead::where('id', '!=', $lead->id)
            ->where(function ($q) use ($lead) {
                if ($lead->phone) $q->orWhere('phone', $lead->phone);
                if ($lead->email) $q->orWhere('email', $lead->email);
            })
            ->when(!$lead->phone && !$lead->email, fn ($q) => $q->whereRaw('1 = 0'))
            ->get(['id', 'lead_id', 'name']);

        return view('leads.workspace', [
            'lead'        => $lead,
            'activities'  => $activities,
            'stages'      => LeadStatus::pipeline(),
            'staffs'      => Staff::with('user')->where('status', 'active')->get(),
            'categories'  => VendorCategory::where('status', 'active')->orderBy('name')->get(),
            'converted'   => $lead->convertedRecord(),
            'isAdmin'     => auth()->user()->role === 'admin',
            'duplicates'  => $duplicates,
            'existingUser'=> $lead->email ? User::where('email', $lead->email)->first(['id', 'name', 'role']) : null,
        ]);
    }

    /** Log a call / meeting / site visit / note, optionally with the next follow-up and a stage move. */
    public function logActivity(Request $request, Lead $lead)
    {
        $this->authorizeLead($lead);

        $data = $request->validate([
            'type'           => ['required', Rule::in(array_keys(LeadActivity::LOGGABLE))],
            'body'           => 'required|string|max:5000',
            'outcome'        => 'nullable|string|max:120',
            'follow_up_date' => 'nullable|date|after:now',
            'lead_status_id' => 'nullable|exists:lead_statuses,id',
        ], ['follow_up_date.after' => 'The next follow-up must be in the future.']);

        DB::transaction(function () use ($data, $lead) {
            LeadActivity::log($lead->id, $data['type'], $data['body'], $data['outcome'] ?? null);

            $changes = [];
            if (in_array($data['type'], self::CONTACT_TYPES, true)) {
                $changes['last_contacted_at'] = now();
            }
            if (!empty($data['follow_up_date'])) {
                $changes['follow_up_date'] = $data['follow_up_date'];
            }
            if (!empty($data['lead_status_id']) && (int) $data['lead_status_id'] !== (int) $lead->lead_status_id) {
                $stage = LeadStatus::find($data['lead_status_id']);
                abort_if($stage->is_won, 422, 'Use “Convert” to mark a lead as won - it creates the client or vendor record.');
                abort_if($stage->is_lost, 422, 'Use “Mark as lost” so a reason is recorded.');
                $changes['lead_status_id'] = $stage->id;
            }
            if ($changes) {
                $lead->update($changes); // stage / follow-up changes are logged by the Lead model
            }
        });

        return redirect()->route('leads.show', $lead)->with('lead_status', LeadActivity::LOGGABLE[$data['type']][1] . ' logged.');
    }

    public function changeStage(Request $request, Lead $lead)
    {
        $this->authorizeLead($lead);
        abort_if($lead->converted_at, 422, 'This lead has already been converted.');

        $data = $request->validate([
            'lead_status_id' => 'required|exists:lead_statuses,id',
            'lost_reason'    => 'nullable|string|max:255',
        ]);
        $stage = LeadStatus::findOrFail($data['lead_status_id']);

        if ($stage->is_won) {
            return back()->withErrors(['lead_status_id' => 'Use “Convert to client / vendor” to win a lead - it creates their account.']);
        }
        if ($stage->is_lost && blank($data['lost_reason'] ?? null)) {
            return back()->withErrors(['lost_reason' => 'Please give a reason the lead was lost - it helps improve future sales.']);
        }

        $lead->update([
            'lost_reason'    => $stage->is_lost ? $data['lost_reason'] : null,
            'lead_status_id' => $stage->id,
            'status'         => $stage->is_lost ? 'inactive' : 'active',
            'follow_up_date' => $stage->is_lost ? null : $lead->follow_up_date,
        ]);

        return back()->with('lead_status', 'Moved to ' . $stage->name . '.');
    }

    public function followUp(Request $request, Lead $lead)
    {
        $this->authorizeLead($lead);
        $data = $request->validate(['follow_up_date' => 'nullable|date|after:now', 'clear' => 'nullable|boolean'],
            ['follow_up_date.after' => 'The follow-up must be in the future.']);

        if ($request->boolean('clear')) {
            $lead->update(['follow_up_date' => null]);
            LeadActivity::log($lead->id, 'follow_up', null, 'Follow-up cleared');

            return back()->with('lead_status', 'Follow-up cleared.');
        }

        abort_if(empty($data['follow_up_date']), 422);
        $lead->update(['follow_up_date' => $data['follow_up_date']]);

        return back()->with('lead_status', 'Follow-up scheduled.');
    }

    public function assign(Request $request, Lead $lead)
    {
        abort_unless(auth()->user()->role === 'admin', 403);
        $data = $request->validate(['staff_id' => 'nullable|exists:staff,id']);
        $lead->update(['staff_id' => $data['staff_id'] ?? null]);

        return back()->with('lead_status', 'Owner updated.');
    }

    public function deleteActivity(LeadActivity $activity)
    {
        $lead = Lead::findOrFail($activity->lead_id);
        $this->authorizeLead($lead);
        abort_unless($activity->isManual(), 403, 'Automatic history entries cannot be deleted.');
        abort_unless((int) $activity->user_id === (int) auth()->id() || auth()->user()->role === 'admin', 403);

        $activity->delete();

        return back()->with('lead_status', 'Entry deleted.');
    }

    /**
     * Turn a lead into a client or vendor: creates their portal login (starting password,
     * must be changed at first sign-in), the client / vendor record, and links it to the lead.
     */
    public function convert(Request $request, Lead $lead)
    {
        abort_unless(auth()->user()->role === 'admin', 403);
        if ($lead->converted_at) {
            return back()->withErrors(['convert' => 'This lead was already converted.']);
        }

        $as = $request->input('convert_to');
        $rules = [
            'convert_to' => 'required|in:client,vendor',
            'name'       => 'required|string|max:255',
            'email'      => 'required|email|max:255|unique:users,email',
            'phone'      => 'nullable|string|max:20',
            'address'    => 'nullable|string|max:500',
            'state'      => 'required|string|max:50',
            'pincode'    => ['required', 'regex:/^[1-9][0-9]{5}$/'],
        ];
        if ($as === 'client') {
            $rules += ['company_name' => 'required|string|max:255', 'budget_range' => 'nullable|string|max:255'];
        } else {
            $rules += ['vendor_category_id' => 'required|exists:vendor_categories,id', 'contact_person' => 'nullable|string|max:255'];
        }
        $data = $request->validateWithBag('convert', $rules, [
            'email.unique'     => 'A user with this email already exists - use a different email, or link the lead manually.',
            'pincode.regex'    => 'Enter a valid 6-digit PIN code.',
        ]);

        $record = DB::transaction(function () use ($data, $lead, $as) {
            $user = User::create([
                'name' => $data['name'], 'email' => $data['email'],
                'password' => Hash::make($as === 'client' ? 'client@123' : 'vendor@123'),
                'role' => $as, 'status' => 'active', 'must_change_password' => true,
            ]);

            if ($as === 'client') {
                $record = Client::create([
                    'user_id' => $user->id, 'company_name' => $data['company_name'], 'phone' => $data['phone'] ?? null,
                    'address' => $data['address'] ?? null, 'client_state' => $data['state'], 'pincode' => $data['pincode'],
                    'budget_range' => $data['budget_range'] ?? null, 'status' => 'active',
                    'notes' => 'Converted from lead ' . $lead->lead_id . ($lead->requirements ? '. Scope: ' . $lead->requirements : ''),
                ]);
                $record->update(['client_id' => 'CLINT' . str_pad($record->id, 5, '0', STR_PAD_LEFT)]);
            } else {
                $record = Vendor::create([
                    'user_id' => $user->id, 'contact_person' => $data['contact_person'] ?? $data['name'], 'phone' => $data['phone'] ?? null,
                    'email' => $data['email'], 'address' => $data['address'] ?? null, 'vendor_category_id' => $data['vendor_category_id'],
                    'vendor_state' => $data['state'], 'pincode' => $data['pincode'], 'status' => 'active',
                    'notes' => 'Converted from lead ' . $lead->lead_id,
                ]);
                // contractor code (CNT00001...) comes from the Vendor model
            }

            $won = LeadStatus::where('is_won', true)->first();
            $lead->update([
                'converted_type' => $as, 'converted_id' => $record->id, 'converted_at' => now(), 'converted_by' => auth()->id(),
                'lead_status_id' => $won->id ?? $lead->lead_status_id, 'follow_up_date' => null, 'lost_reason' => null,
            ]);
            LeadActivity::log($lead->id, 'converted', null, 'Converted to ' . $as . ' ' . ($as === 'client' ? $record->client_id : $record->vendor_id),
                ['type' => $as, 'id' => $record->id]);

            return $record;
        });

        $code = $as === 'client' ? $record->client_id : $record->vendor_id;

        return redirect()->route('leads.show', $lead)->with('lead_status',
            "Converted to {$as} {$code}. Their portal login is {$data['email']} with the starting password " .
            ($as === 'client' ? 'client@123' : 'vendor@123') . ' - they will be asked to change it at first sign-in.');
    }

    private function authorizeLead(Lead $lead): void
    {
        $user = auth()->user();
        if ($user->role === 'admin') {
            return;
        }
        $staffId = $user->role === 'staff' ? Staff::where('user_id', $user->id)->value('id') : null;
        abort_unless($staffId && (int) $lead->staff_id === (int) $staffId, 404);
    }
}
