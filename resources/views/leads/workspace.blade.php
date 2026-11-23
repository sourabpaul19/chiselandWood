@extends(auth()->user()->role === 'admin' ? 'layouts.admin' : 'layouts.portal')
@section('title', $lead->lead_id . ' · ' . $lead->name)

@section('content')
@php
    $stage = $lead->leadStatus;
    $isLost = (bool) ($stage->is_lost ?? false);
    $isWon = (bool) $lead->converted_at || (bool) ($stage->is_won ?? false);
    $open = !$isLost && !$isWon;
    $steps = $stages->where('is_lost', false)->values();
    $currentPos = $stage->position ?? 0;
    $lostStage = $stages->firstWhere('is_lost', true);
    $digits = preg_replace('/\D/', '', (string) $lead->phone);
    $wa = $digits ? (strlen($digits) === 10 ? '91' . $digits : $digits) : null;
    $prioTone = ['hot' => 'is-neg', 'warm' => 'is-warn', 'cold' => 'is-info'][$lead->priority] ?? '';
    $initials = fn ($n) => \Illuminate\Support\Str::of($n ?: '?')->explode(' ')->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->join('');
    $outcomes = [
        'call' => ['Connected', 'No answer', 'Busy', 'Call back later', 'Wrong number', 'Not interested'],
        'whatsapp' => ['Replied', 'Seen, no reply', 'Sent details'],
        'email' => ['Sent', 'Replied', 'Shared brochure'],
        'meeting' => ['Positive', 'Needs time', 'Price concern', 'Decision maker absent'],
        'site_visit' => ['Measurements taken', 'Rescheduled', 'Client not available'],
        'quotation' => ['Quotation sent', 'Revised quotation sent', 'Quotation accepted', 'Asked for discount'],
        'note' => [],
    ];
    $backUrl = auth()->user()->role === 'admin' ? route('admin.leads.index') : route('staff.leads');
    $converted = $converted ?? null;
@endphp

<x-ins.page :title="$lead->name" :eyebrow="$lead->lead_id . ($lead->company_name ? ' · ' . $lead->company_name : '')" :printable="false">
    <x-slot:actions>
        <a href="{{ $backUrl }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Leads</a>
        @if($lead->phone)<a href="tel:{{ $lead->phone }}" class="ins-btn"><i class="fa-solid fa-phone"></i> Call</a>@endif
        @if($wa)<a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="ins-btn"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a>@endif
        @if($lead->email)<a href="mailto:{{ $lead->email }}" class="ins-btn"><i class="fa-regular fa-envelope"></i> Email</a>@endif
        @if($isAdmin)<a href="{{ route('admin.leads.edit', $lead->id) }}" class="ins-btn"><i class="fa-solid fa-pen"></i> Edit</a>@endif
    </x-slot:actions>

    @if(session('lead_status') || session('success'))<div class="alert alert-success">{{ session('lead_status') ?? session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @if($errors->convert->any())<div class="alert alert-danger"><ul>@foreach($errors->convert->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    {{-- ================= Pipeline ================= --}}
    @if($isWon && $converted)
        <div class="ld-banner is-won">
            <i class="fa-solid fa-trophy"></i>
            <div>
                <strong>Won - converted to {{ $lead->converted_type }} {{ $lead->converted_type === 'client' ? $converted->client_id : $converted->vendor_id }}</strong>
                on {{ $lead->converted_at->format('d M Y') }}{{ $lead->convertedBy ? ' by ' . $lead->convertedBy->name : '' }}.
            </div>
            @if($isAdmin && $converted->user)
                <a class="ins-btn ins-btn-primary ms-auto" href="{{ $lead->converted_type === 'client' ? route('admin.clients.show', $converted->user_id) : route('admin.vendors.show', $converted->user_id) }}">Open {{ $lead->converted_type }}</a>
            @endif
        </div>
    @elseif($isLost)
        <div class="ld-banner is-lost">
            <i class="fa-solid fa-circle-xmark"></i>
            <div><strong>Lost</strong>{{ $lead->lost_reason ? ' - ' . $lead->lost_reason : '' }}</div>
            <form method="POST" action="{{ route('leads.stage', $lead) }}" class="ms-auto">@csrf
                <input type="hidden" name="lead_status_id" value="{{ $stages->firstWhere('position', 2)->id ?? $stages->first()->id }}">
                <button class="ins-btn" type="submit"><i class="fa-solid fa-rotate-left"></i> Reopen lead</button>
            </form>
        </div>
    @endif

    <nav class="ld-pipeline" aria-label="Sales stage">
        @foreach($steps as $s)
            @php $state = $isLost ? 'is-off' : ((int) $s->id === (int) $lead->lead_status_id ? 'is-current' : ($s->position < $currentPos ? 'is-done' : '')); @endphp
            @if($open && !$s->is_won)
                <form method="POST" action="{{ route('leads.stage', $lead) }}" class="ld-step {{ $state }}" style="--st: {{ $s->colorOr() }}">@csrf
                    <input type="hidden" name="lead_status_id" value="{{ $s->id }}">
                    <button type="submit" title="Move to {{ $s->name }}">@if($state === 'is-done')<i class="fa-solid fa-check"></i> @endif{{ $s->name }}</button>
                </form>
            @else
                <div class="ld-step {{ $state }} {{ $s->is_won ? 'is-goal' : '' }}" style="--st: {{ $s->colorOr() }}"><span>@if($state === 'is-done')<i class="fa-solid fa-check"></i> @endif{{ $s->name }}</span></div>
            @endif
        @endforeach
    </nav>

    {{-- Key facts --}}
    <div class="ld-facts">
        <div><small>Priority</small><span class="ins-pill {{ $prioTone }}">{{ \App\Models\Lead::PRIORITIES[$lead->priority] ?? ucfirst($lead->priority) }}</span></div>
        <div><small>Budget</small><strong>{{ $lead->budgetValue() ? inr($lead->budgetValue()) : ($lead->budget_expectation ?: '-') }}</strong></div>
        <div><small>Source</small><strong>{{ $lead->leadSource->name ?? '-' }}</strong></div>
        <div><small>Owner</small><strong>{{ $lead->staff->user->name ?? 'Unassigned' }}</strong></div>
        <div><small>Next follow-up</small>
            <strong class="{{ $lead->isFollowUpOverdue() ? 'ins-neg' : '' }}">
                @if($lead->follow_up_date){{ $lead->follow_up_date->isToday() ? 'Today ' . $lead->follow_up_date->format('h:i A') : $lead->follow_up_date->format('d M, h:i A') }}{{ $lead->isFollowUpOverdue() ? ' (overdue)' : '' }}@else - @endif
            </strong></div>
        <div><small>Last contacted</small><strong>{{ $lead->last_contacted_at ? $lead->last_contacted_at->diffForHumans() : 'Never' }}</strong></div>
        <div><small>Age</small><strong>{{ (int) ($lead->inquiry_date ?? $lead->created_at)->diffInDays(now()) }} days</strong></div>
    </div>

    @if($duplicates->count())
        <div class="ins-note is-warn"><i class="fa-solid fa-clone"></i>
            <div><strong>Possible duplicate:</strong> same phone or email as
                @foreach($duplicates as $d)<a href="{{ route('leads.show', $d->id) }}">{{ $d->lead_id }} ({{ $d->name }})</a>@if(!$loop->last), @endif @endforeach.
            </div>
        </div>
    @endif

    <div class="ins-grid ins-g-main" style="align-items:start">
        {{-- ================= LEFT: log + history ================= --}}
        <div style="display:grid;gap:16px;min-width:0">
            @if(!$isWon)
                <x-ins.panel title="Log an activity" sub="Record every touchpoint so anyone can pick up the conversation">
                    <form method="POST" action="{{ route('leads.activity', $lead) }}" id="ld-log">@csrf
                        <div class="ld-types" role="radiogroup" aria-label="Activity type">
                            @foreach(\App\Models\LeadActivity::LOGGABLE as $key => [$icon, $label])
                                <label class="ld-type {{ old('type', 'call') === $key ? 'is-on' : '' }}">
                                    <input type="radio" name="type" value="{{ $key }}" {{ old('type', 'call') === $key ? 'checked' : '' }}>
                                    <i class="fa-solid {{ $icon }}"></i> {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        <textarea name="body" class="textbox w-100 mt-2" rows="3" required maxlength="5000" aria-label="What happened"
                                  placeholder="What was discussed? e.g. Client wants a modular kitchen + 2 wardrobes, prefers walnut finish, site visit Saturday 11am.">{{ old('body') }}</textarea>
                        <div class="row g-2 mt-1">
                            <div class="col-sm-4">
                                <label class="form-label" for="ld-outcome">Outcome</label>
                                <select name="outcome" id="ld-outcome" class="textbox w-100">
                                    <option value="">-</option>
                                    @foreach($outcomes as $type => $list)
                                        @foreach($list as $o)<option value="{{ $o }}" data-type="{{ $type }}">{{ $o }}</option>@endforeach
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label" for="ld-next">Next follow-up</label>
                                <input type="datetime-local" name="follow_up_date" id="ld-next" class="textbox w-100" min="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('follow_up_date') }}">
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label" for="ld-move">Move to stage</label>
                                <select name="lead_status_id" id="ld-move" class="textbox w-100">
                                    <option value="">Keep {{ $stage->name ?? '' }}</option>
                                    @foreach($steps->where('is_won', false) as $s)
                                        @if((int) $s->id !== (int) $lead->lead_status_id)<option value="{{ $s->id }}">{{ $s->name }}</option>@endif
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="d-flex justify-content-end mt-3"><button class="btn btn-theme" type="submit"><i class="fa-solid fa-check" style="font-size:11px"></i> Save activity</button></div>
                    </form>
                </x-ins.panel>
            @endif

            <x-ins.panel title="History" :sub="$activities->count() . ' ' . \Illuminate\Support\Str::plural('entry', $activities->count())" flush>
                <ol class="ld-history">
                    @php $lastDay = null; @endphp
                    @forelse($activities as $a)
                        @php $day = $a->created_at->isToday() ? 'Today' : ($a->created_at->isYesterday() ? 'Yesterday' : $a->created_at->format('l, d M Y')); @endphp
                        @if($day !== $lastDay)<li class="ld-day">{{ $day }}</li>@php $lastDay = $day; @endphp @endif
                        <li class="ld-entry {{ $a->isManual() ? 'is-manual' : 'is-system' }} t-{{ $a->type }}">
                            <span class="ld-ico"><i class="fa-solid {{ $a->icon() }}"></i></span>
                            <div class="ld-entry-body">
                                <div class="ld-entry-head">
                                    <strong>{{ $a->label() }}</strong>
                                    @if($a->outcome)<span class="ld-outcome">{{ $a->outcome }}</span>@endif
                                    <span class="ld-by">{{ $a->user->name ?? 'System' }} · <time title="{{ $a->created_at->format('d M Y, h:i A') }}">{{ $a->created_at->format('h:i A') }}</time></span>
                                </div>
                                @if($a->body)<p>{{ $a->body }}</p>@endif
                                @if($a->isManual() && ((int) $a->user_id === (int) auth()->id() || $isAdmin))
                                    <form method="POST" action="{{ route('leads.activity.delete', $a->id) }}" onsubmit="return confirm('Delete this entry?')" class="ld-del">@csrf @method('DELETE')
                                        <button type="submit" aria-label="Delete entry"><i class="fa-regular fa-trash-can"></i></button>
                                    </form>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="ld-day">No activity yet</li>
                    @endforelse
                    @if($lead->notes)
                        <li class="ld-day">Original enquiry notes</li>
                        <li class="ld-entry is-system"><span class="ld-ico"><i class="fa-regular fa-note-sticky"></i></span><div class="ld-entry-body"><p>{{ $lead->notes }}</p></div></li>
                    @endif
                </ol>
            </x-ins.panel>
        </div>

        {{-- ================= RIGHT ================= --}}
        <div style="display:grid;gap:16px;min-width:0">
            <x-ins.panel title="Contact">
                <dl class="tw-dl">
                    <dt>Name</dt><dd>{{ $lead->name }}</dd>
                    @if($lead->company_name)<dt>Company</dt><dd>{{ $lead->company_name }}</dd>@endif
                    <dt>Phone</dt><dd>@if($lead->phone)<a href="tel:{{ $lead->phone }}">{{ $lead->phone }}</a>@else - @endif{{ $lead->alternate_phone ? ' / ' . $lead->alternate_phone : '' }}</dd>
                    <dt>Email</dt><dd>@if($lead->email)<a href="mailto:{{ $lead->email }}">{{ $lead->email }}</a>@else - @endif</dd>
                    <dt>Site</dt><dd>{{ collect([$lead->address, $lead->city, $lead->state, $lead->pincode])->filter()->join(', ') ?: '-' }}</dd>
                    <dt>Enquired</dt><dd>{{ ($lead->inquiry_date ?? $lead->created_at)->format('d M Y') }}</dd>
                </dl>
            </x-ins.panel>

            <x-ins.panel title="Requirement">
                <dl class="tw-dl">
                    <dt>Type</dt><dd>{{ $lead->lead_type ?: '-' }}</dd>
                    <dt>Property</dt><dd>{{ $lead->property_type ?: '-' }}{{ $lead->area_sqft ? ' · ' . number_format($lead->area_sqft) . ' sq ft' : '' }}</dd>
                    <dt>Budget</dt><dd>{{ $lead->budgetValue() ? inr($lead->budgetValue()) : ($lead->budget_expectation ?: '-') }}</dd>
                    <dt>Wants to start</dt><dd>{{ $lead->expected_start_date ? $lead->expected_start_date->format('M Y') : '-' }}{{ $lead->expected_completion_date ? ' → ' . $lead->expected_completion_date->format('M Y') : '' }}</dd>
                    @if($lead->project_name)<dt>Project</dt><dd>{{ $lead->project_name }}</dd>@endif
                    @if($lead->sector)<dt>Sector</dt><dd>{{ $lead->sector }}</dd>@endif
                    @if($lead->probability !== null)<dt>Probability</dt><dd>{{ $lead->probability }}% · weighted {{ inr($lead->weightedValue()) }}</dd>@endif
                    @if($lead->referred_by)<dt>Referred by</dt><dd>{{ $lead->referred_by }}</dd>@endif
                    @if($lead->competition)<dt>Competition</dt><dd>{{ $lead->competition }}</dd>@endif
                    @if($lead->next_action)<dt>Next action</dt><dd>{{ $lead->next_action }}{{ $lead->follow_up_date ? ' · ' . $lead->follow_up_date->format('d M') : '' }}</dd>@endif
                    @if($lead->client)<dt>Client</dt><dd>Repeat business · {{ $lead->client->company_name }}</dd>@endif
                </dl>
                @if($lead->requirements)<p class="mt-3 mb-0" style="font-size:13.5px;line-height:1.6;white-space:pre-line">{{ $lead->requirements }}</p>@endif
            </x-ins.panel>

            @include('partials.contacts-panel', ['owner' => $lead, 'storeRoute' => route('admin.lead-contacts.store', $lead), 'canEdit' => $isAdmin && auth()->user()->hasPermission('leads.edit'), 'decisionMakerId' => $lead->decision_maker_id])

            @if($isAdmin && auth()->user()->canModule('tenders', 'estimates', 'quotations'))
                <x-ins.panel title="Pre-sales" sub="Tender, estimate and quotation for this lead">
                    @php $presales = collect()
                        ->merge($lead->tenders->map(fn ($t) => ['icon' => 'fa-file-contract', 'label' => $t->tender_no . ' · ' . $t->title, 'meta' => ucfirst(str_replace('_', '-', $t->decision)) . ' · ' . ucfirst($t->status), 'url' => route('admin.tenders.show', $t)]))
                        ->merge($lead->estimates->map(fn ($e) => ['icon' => 'fa-calculator', 'label' => $e->estimate_no . ' · ' . $e->title, 'meta' => (\App\Models\Estimate::STATUSES[$e->status] ?? $e->status) . ' · ' . inr($e->currentVersion?->selling_value ?? 0), 'url' => route('admin.estimates.show', $e)]))
                        ->merge($lead->quotations->map(fn ($q) => ['icon' => 'fa-file-invoice', 'label' => $q->quotation_no, 'meta' => ucfirst($q->status) . ' · ' . inr($q->grand_total), 'url' => route('admin.quotations.show', $q)])); @endphp
                    @forelse($presales as $p)
                        <a href="{{ $p['url'] }}" class="d-flex gap-2 align-items-start text-decoration-none py-2" style="border-bottom:1px solid var(--ins-line);color:var(--ins-ink)">
                            <i class="fa-solid {{ $p['icon'] }} mt-1" style="color:var(--ins-brand);width:16px"></i>
                            <span><span class="d-block fw-semibold" style="font-size:13.5px">{{ $p['label'] }}</span><span class="os-muted">{{ $p['meta'] }}</span></span>
                        </a>
                    @empty
                        <p class="os-muted mb-2">Nothing yet.</p>
                    @endforelse
                    @if($open)
                        <div class="d-flex gap-2 flex-wrap mt-3">
                            @if(auth()->user()->hasPermission('estimates.create'))<a class="ins-btn ins-btn-primary" href="{{ route('admin.estimates.create', ['lead' => $lead->id]) }}"><i class="fa-solid fa-calculator"></i> New estimate</a>@endif
                            @if(auth()->user()->hasPermission('tenders.create'))<a class="ins-btn" href="{{ route('admin.tenders.create', ['lead' => $lead->id]) }}"><i class="fa-solid fa-file-contract"></i> Register tender</a>@endif
                        </div>
                    @endif
                </x-ins.panel>
            @endif

            @if($open)
                <x-ins.panel title="Follow-up">
                    <form method="POST" action="{{ route('leads.follow-up', $lead) }}" class="d-flex gap-2">@csrf
                        <input type="datetime-local" name="follow_up_date" class="textbox flex-grow-1" min="{{ now()->format('Y-m-d\TH:i') }}" required
                               value="{{ $lead->follow_up_date && $lead->follow_up_date->isFuture() ? $lead->follow_up_date->format('Y-m-d\TH:i') : '' }}" aria-label="Follow-up date and time">
                        <button class="btn" type="submit">Set</button>
                    </form>
                    <div class="ld-quick mt-2">
                        @foreach(['Tomorrow 11 AM' => now()->addDay()->setTime(11, 0), 'In 3 days' => now()->addDays(3)->setTime(11, 0), 'Next week' => now()->addWeek()->setTime(11, 0)] as $label => $when)
                            <form method="POST" action="{{ route('leads.follow-up', $lead) }}">@csrf<input type="hidden" name="follow_up_date" value="{{ $when->format('Y-m-d H:i') }}"><button type="submit">{{ $label }}</button></form>
                        @endforeach
                        @if($lead->follow_up_date)
                            <form method="POST" action="{{ route('leads.follow-up', $lead) }}">@csrf<input type="hidden" name="clear" value="1"><button type="submit" class="is-clear">Clear</button></form>
                        @endif
                    </div>
                </x-ins.panel>

                @if($isAdmin)
                    <x-ins.panel title="Owner">
                        <form method="POST" action="{{ route('leads.assign', $lead) }}">@csrf
                            <select name="staff_id" class="textbox w-100" onchange="this.form.submit()" aria-label="Lead owner">
                                <option value="">Unassigned</option>
                                @foreach($staffs as $s)<option value="{{ $s->id }}" {{ (int) $lead->staff_id === (int) $s->id ? 'selected' : '' }}>{{ $s->user->name ?? '' }}{{ $s->designation ? ' · ' . $s->designation : '' }}</option>@endforeach
                            </select>
                        </form>
                    </x-ins.panel>

                    <x-ins.panel title="Convert" sub="Won the job? Create the client or contractor record and their portal login">
                        @if($existingUser)
                            <div class="ins-note is-warn mb-2" style="margin-bottom:10px"><i class="fa-solid fa-user-check"></i>
                                <div>{{ $lead->email }} already belongs to {{ $existingUser->name }} ({{ $existingUser->role }}). Use a different email to convert.</div></div>
                        @endif
                        <form method="POST" action="{{ route('leads.convert', $lead) }}" id="ld-convert">@csrf
                            <div class="ld-convert-as" role="radiogroup" aria-label="Convert to">
                                @php $asDefault = old('convert_to', $lead->lead_type === 'Supplier / Contractor' ? 'vendor' : 'client'); @endphp
                                <label class="{{ $asDefault === 'client' ? 'is-on' : '' }}"><input type="radio" name="convert_to" value="client" {{ $asDefault === 'client' ? 'checked' : '' }}> <i class="fa-solid fa-user-tie"></i> Client</label>
                                <label class="{{ $asDefault === 'vendor' ? 'is-on' : '' }}"><input type="radio" name="convert_to" value="vendor" {{ $asDefault === 'vendor' ? 'checked' : '' }}> <i class="fa-solid fa-helmet-safety"></i> Contractor</label>
                            </div>
                            <div class="row g-2">
                                <div class="col-12"><label class="form-label">Name</label><input name="name" class="textbox w-100" required value="{{ old('name', $lead->name) }}"></div>
                                <div class="col-12" data-for="client"><label class="form-label">Company / household name</label><input name="company_name" class="textbox w-100" value="{{ old('company_name', $lead->company_name ?: $lead->name . ' Residence') }}"></div>
                                <div class="col-12" data-for="vendor"><label class="form-label">Contractor category</label>
                                    <select name="vendor_category_id" class="textbox w-100">
                                        <option value="">Select category</option>
                                        @foreach($categories as $c)<option value="{{ $c->id }}" {{ old('vendor_category_id') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
                                    </select></div>
                                <div class="col-12"><label class="form-label">Email (portal login)</label><input type="email" name="email" class="textbox w-100" required value="{{ old('email', $lead->email) }}"></div>
                                <div class="col-6"><label class="form-label">Phone</label><input name="phone" class="textbox w-100" value="{{ old('phone', $lead->phone) }}"></div>
                                <div class="col-6"><label class="form-label">PIN code</label><input name="pincode" class="textbox w-100" required inputmode="numeric" maxlength="6" value="{{ old('pincode', $lead->pincode) }}"></div>
                                <div class="col-12"><label class="form-label">Address</label><input name="address" class="textbox w-100" value="{{ old('address', collect([$lead->address, $lead->city])->filter()->join(', ')) }}"></div>
                                <div class="col-6"><label class="form-label">State</label>
                                    <select name="state" class="textbox w-100" required>
                                        @foreach(['WB' => 'West Bengal', 'OR' => 'Odisha', 'JH' => 'Jharkhand', 'BR' => 'Bihar', 'AS' => 'Assam', 'DL' => 'Delhi', 'MH' => 'Maharashtra', 'KA' => 'Karnataka', 'TN' => 'Tamil Nadu', 'UP' => 'Uttar Pradesh', 'TS' => 'Telangana', 'GJ' => 'Gujarat', 'RJ' => 'Rajasthan', 'SK' => 'Sikkim'] as $code => $label)
                                            <option value="{{ $code }}" {{ old('state', $lead->state ?: setting('company_state', 'WB')) === $code ? 'selected' : '' }}>{{ $label }}</option>
                                        @endforeach
                                    </select></div>
                                <div class="col-6" data-for="client"><label class="form-label">Budget range</label><input name="budget_range" class="textbox w-100" value="{{ old('budget_range', $lead->budget_expectation) }}"></div>
                                <div class="col-6" data-for="vendor"><label class="form-label">Contact person</label><input name="contact_person" class="textbox w-100" value="{{ old('contact_person', $lead->name) }}"></div>
                            </div>
                            <button class="btn btn-theme w-100 mt-3" type="submit" onclick="return confirm('Create this account and mark the lead as won?')"><i class="fa-solid fa-trophy" style="font-size:11px"></i> Convert lead</button>
                            <small class="text-muted d-block mt-2">They get a portal login with a starting password and must change it at first sign-in.</small>
                        </form>
                    </x-ins.panel>
                @endif

                @if($lostStage)
                    <x-ins.panel title="Not going ahead?">
                        <form method="POST" action="{{ route('leads.stage', $lead) }}">@csrf
                            <input type="hidden" name="lead_status_id" value="{{ $lostStage->id }}">
                            <select name="lost_reason" class="textbox w-100" required aria-label="Reason lost">
                                <option value="">Why was it lost?</option>
                                @foreach(['Budget too low', 'Chose another designer', 'Project postponed', 'Not responding', 'Location not serviceable', 'Only wanted a quote', 'Other'] as $r)<option>{{ $r }}</option>@endforeach
                            </select>
                            <button class="btn text-danger w-100 mt-2" type="submit"><i class="fa-solid fa-circle-xmark" style="font-size:11px"></i> Mark as lost</button>
                        </form>
                    </x-ins.panel>
                @endif
            @endif
        </div>
    </div>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    // Activity type chips + matching outcomes
    var log = document.getElementById('ld-log');
    if (log) {
        var outcome = document.getElementById('ld-outcome');
        var sync = function () {
            var type = log.querySelector('input[name=type]:checked').value;
            log.querySelectorAll('.ld-type').forEach(function (l) { l.classList.toggle('is-on', l.querySelector('input').checked); });
            outcome.querySelectorAll('option[data-type]').forEach(function (o) { o.hidden = o.dataset.type !== type; });
            if (outcome.selectedOptions[0] && outcome.selectedOptions[0].hidden) outcome.value = '';
        };
        log.addEventListener('change', sync); sync();
    }
    // Convert: show client or contractor fields
    var conv = document.getElementById('ld-convert');
    if (conv) {
        var swap = function () {
            var as = conv.querySelector('input[name=convert_to]:checked').value;
            conv.querySelectorAll('.ld-convert-as label').forEach(function (l) { l.classList.toggle('is-on', l.querySelector('input').checked); });
            conv.querySelectorAll('[data-for]').forEach(function (el) {
                var on = el.dataset.for === as; el.hidden = !on;
                el.querySelectorAll('input, select').forEach(function (i) { i.disabled = !on; });
            });
            conv.querySelector('[name=company_name]').required = as === 'client';
            conv.querySelector('[name=vendor_category_id]').required = as === 'vendor';
        };
        conv.addEventListener('change', swap); swap();
    }
})();
</script>
@endpush
