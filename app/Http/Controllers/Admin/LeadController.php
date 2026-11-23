<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LeadController extends Controller
{
    /* ------------------------------------------------------------------ list */

    public function index(Request $request)
    {
        $stages = LeadStatus::pipeline();

        $query = Lead::with(['leadStatus', 'leadSource', 'staff.user'])
            ->withCount(['activities as touchpoints' => fn ($q) => $q->whereIn('type', array_keys(LeadActivity::LOGGABLE))]);

        if ($request->filled('stage')) {
            $request->stage === 'open'
                ? $query->whereIn('lead_status_id', $stages->where('is_won', false)->where('is_lost', false)->pluck('id'))
                : $query->where('lead_status_id', $request->stage);
        }
        foreach (['lead_source_id', 'staff_id', 'priority'] as $f) {
            if ($request->filled($f)) {
                $request->$f === 'none' ? $query->whereNull($f) : $query->where($f, $request->$f);
            }
        }
        if ($request->filled('follow_up')) {
            $closed = $stages->filter(fn ($s) => $s->is_won || $s->is_lost)->pluck('id');
            $query->whereNotIn('lead_status_id', $closed);
            match ($request->follow_up) {
                'overdue' => $query->where('follow_up_date', '<', now()),
                'today'   => $query->whereDate('follow_up_date', today()),
                'week'    => $query->whereBetween('follow_up_date', [now(), now()->addDays(7)->endOfDay()]),
                'none'    => $query->whereNull('follow_up_date'),
                default   => null,
            };
        }
        if ($request->filled('from_date') && $request->filled('to_date')) {
            $query->whereBetween('inquiry_date', [$request->from_date, $request->to_date]);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn ($q) => $q->where('lead_id', 'like', "%{$s}%")->orWhere('name', 'like', "%{$s}%")
                ->orWhere('company_name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")
                ->orWhere('email', 'like', "%{$s}%")->orWhere('city', 'like', "%{$s}%"));
        }

        $sort = $request->input('sort', 'follow_up');
        match ($sort) {
            'newest' => $query->latest(),
            'budget' => $query->orderByRaw("CAST(REGEXP_REPLACE(COALESCE(budget_expectation,''), '[^0-9.]', '') AS DECIMAL(14,2)) DESC"),
            default  => $query->orderByRaw('follow_up_date IS NULL, follow_up_date')->latest(),
        };

        $leads = $query->paginate(15)->withQueryString();

        // ---- pipeline summary (whole book, not just this page) ----
        $openIds = $stages->where('is_won', false)->where('is_lost', false)->pluck('id');
        $countsByStage = DB::table('leads')->whereNull('deleted_at')->groupBy('lead_status_id')
            ->selectRaw('lead_status_id, COUNT(*) n')->pluck('n', 'lead_status_id');
        $openLeads = Lead::whereIn('lead_status_id', $openIds)->get(['budget_expectation', 'follow_up_date']);
        $won = (int) $countsByStage->only($stages->where('is_won', true)->pluck('id')->all())->sum();
        $lost = (int) $countsByStage->only($stages->where('is_lost', true)->pluck('id')->all())->sum();

        $stats = [
            'open'      => $openLeads->count(),
            'pipeline'  => $openLeads->sum(fn ($l) => $l->budgetValue()),
            'overdue'   => $openLeads->filter(fn ($l) => $l->follow_up_date && $l->follow_up_date->isPast())->count(),
            'today'     => $openLeads->filter(fn ($l) => $l->follow_up_date && $l->follow_up_date->isToday())->count(),
            'new_month' => Lead::where('inquiry_date', '>=', now()->startOfMonth()->toDateString())->count(),
            'win_rate'  => ($won + $lost) ? round($won / ($won + $lost) * 100) : null,
        ];

        return view('admin.leads.index', [
            'leads'         => $leads,
            'stages'        => $stages,
            'countsByStage' => $countsByStage,
            'stats'         => $stats,
            'leadSources'   => LeadSource::where('status', 'active')->get(),
            'staffs'        => Staff::with('user')->where('status', 'active')->get(),
            'sort'          => $sort,
        ]);
    }

    /* ------------------------------------------------------------------ create / edit */

    public function create()
    {
        return view('admin.leads.create', $this->formData(new Lead([
            'inquiry_date' => today(), 'priority' => 'warm',
            'lead_status_id' => LeadStatus::pipeline()->first()->id ?? null,
        ])));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $lead = Lead::create($data + ['status' => 'active']);

        return redirect()->route('leads.show', $lead)->with('lead_status', 'Lead created. Log your first call or schedule a follow-up below.');
    }

    public function edit(Lead $lead)
    {
        return view('admin.leads.edit', $this->formData($lead));
    }

    public function update(Request $request, Lead $lead)
    {
        $data = $this->validated($request, $lead);
        $before = $lead->only(['name', 'phone', 'email', 'budget_expectation', 'requirements', 'property_type', 'area_sqft']);
        $lead->update($data);

        $changed = array_keys(array_diff_assoc(array_map('strval', $lead->only(array_keys($before))), array_map('strval', $before)));
        if ($changed) {
            LeadActivity::log($lead->id, 'updated', null, 'Updated ' . implode(', ', str_replace('_', ' ', $changed)));
        }

        return redirect()->route('leads.show', $lead)->with('lead_status', 'Lead updated.');
    }

    public function show(Lead $lead)
    {
        return redirect()->route('leads.show', $lead);
    }

    /* ------------------------------------------------------------------ status / trash */

    public function toggleStatus(Lead $lead)
    {
        $lead->update(['status' => $lead->status === 'active' ? 'inactive' : 'active']);

        return back()->with('success', 'Status updated');
    }

    public function destroy(Lead $lead)
    {
        $lead->delete();

        return redirect()->route('admin.leads.index')->with('success', 'Lead moved to trash');
    }

    public function trash()
    {
        $leads = Lead::onlyTrashed()->with('leadStatus')->latest('deleted_at')->get();

        return view('admin.leads.trash', compact('leads'));
    }

    public function restore($id)
    {
        Lead::onlyTrashed()->findOrFail($id)->restore();

        return back()->with('success', 'Lead restored');
    }

    public function force($id)
    {
        // Permanently delete a trashed lead and its activity history.
        $lead = Lead::onlyTrashed()->findOrFail($id);
        $lead->forceDelete();

        return back()->with('success', 'Lead permanently deleted');
    }

    /* ------------------------------------------------------------------ helpers */

    private function formData(Lead $lead): array
    {
        return [
            'lead'     => $lead,
            'sources'  => LeadSource::where('status', 'active')->get(),
            'statuses' => LeadStatus::pipeline()->where('is_won', false),
            'staffs'   => Staff::with('user')->where('status', 'active')->get(),
            'clients'  => \App\Models\Client::with('user:id,name')->orderBy('company_name')->get(['id', 'user_id', 'company_name']),
        ];
    }

    private function validated(Request $request, ?Lead $lead = null): array
    {
        $data = $request->validate([
            'name'                => 'required|string|max:255',
            'company_name'        => 'nullable|string|max:255',
            'email'               => 'nullable|email|max:255',
            'phone'               => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'alternate_phone'     => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'address'             => 'nullable|string|max:500',
            'city'                => 'nullable|string|max:100',
            'state'               => 'nullable|string|max:50',
            'pincode'             => ['nullable', 'regex:/^[1-9][0-9]{5}$/'],
            'lead_source_id'      => 'required|exists:lead_sources,id',
            'lead_type'           => ['nullable', Rule::in(Lead::LEAD_TYPES)],
            'property_type'       => ['nullable', Rule::in(Lead::PROPERTY_TYPES)],
            'area_sqft'           => 'nullable|integer|min:1|max:1000000',
            'requirements'        => 'nullable|string|max:5000',
            'expected_start_date' => 'nullable|date',
            'inquiry_date'        => 'nullable|date|before_or_equal:today',
            'budget_expectation'  => 'nullable|string|max:50',
            'lead_status_id'      => 'required|exists:lead_statuses,id',
            'priority'            => ['required', Rule::in(array_keys(Lead::PRIORITIES))],
            'follow_up_date'      => 'nullable|date',
            'staff_id'            => 'nullable|exists:staff,id',
            'notes'               => 'nullable|string|max:5000',
            'client_id'           => 'nullable|exists:clients,id',
            'project_name'        => 'nullable|string|max:255',
            'sector'              => ['nullable', Rule::in(Lead::SECTORS)],
            'referred_by'         => 'nullable|string|max:255',
            'estimated_value'     => 'nullable|numeric|min:0|max:99999999999',
            'expected_completion_date' => 'nullable|date|after_or_equal:expected_start_date',
            'competition'         => 'nullable|string|max:500',
            'probability'         => 'nullable|integer|min:0|max:100',
            'next_action'         => 'nullable|string|max:255',
        ], [
            'expected_completion_date.after_or_equal' => 'Completion cannot be before the start.',
            'phone.regex'   => 'Enter a valid phone number.',
            'pincode.regex' => 'Enter a valid 6-digit PIN code.',
        ]);

        $stage = LeadStatus::find($data['lead_status_id']);
        if ($stage?->is_won && !($lead?->converted_at)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'lead_status_id' => 'To mark a lead as won, open it and use “Convert” - that creates the client or vendor account.',
            ]);
        }
        $data['lead_type'] = $data['lead_type'] ?? '';

        return $data;
    }
}
