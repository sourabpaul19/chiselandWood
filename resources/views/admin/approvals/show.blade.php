@extends('layouts.admin')
@section('title', $req->title)

@section('content')
<x-ins.page :title="$req->title" eyebrow="Approvals" :printable="true"
            :subtitle="$req->typeLabel() . ' · ' . inr($req->amount) . ' · raised by ' . ($req->requester?->name ?? 'unknown') . ' on ' . $req->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A')">
    <x-slot:actions>
        <a href="{{ route('admin.approvals.index') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Inbox</a>
        @if($req->documentUrl() && $doc)
            <a href="{{ $req->documentUrl() }}" class="ins-btn"><i class="fa-solid fa-file-lines"></i> Open {{ strtolower($req->typeLabel()) }}</a>
        @endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-main">
        <div>
            <x-ins.panel title="Approval trail" :sub="count($req->steps) . ' ' . \Illuminate\Support\Str::plural('step', count($req->steps)) . ($req->rule ? ' · rule: ' . $req->rule->name : '')">
                <ul class="os-timeline">
                    @foreach($req->actions as $a)
                        <li>
                            <span class="os-step-dot" style="{{ $a->action === 'approved' ? 'background:var(--ins-pos);color:#fff;border-color:var(--ins-pos)' : ($a->action === 'rejected' ? 'background:var(--ins-neg);color:#fff;border-color:var(--ins-neg)' : '') }}">
                                <i class="fa-solid {{ ['approved' => 'fa-check', 'rejected' => 'fa-xmark', 'submitted' => 'fa-paper-plane', 'cancelled' => 'fa-ban'][$a->action] }}"></i>
                            </span>
                            <div>
                                <div class="os-step-label">
                                    {{ $a->user?->name ?? 'System' }}
                                    {{ ['approved' => 'approved', 'rejected' => 'rejected', 'submitted' => 'sent it for approval', 'cancelled' => 'withdrew the request'][$a->action] }}
                                    @if($a->step > 0 && in_array($a->action, ['approved', 'rejected']))
                                        <span class="os-muted">· {{ collect($req->steps)->firstWhere('sequence', $a->step)['label'] ?? 'step ' . $a->step }}</span>
                                    @endif
                                    @if($a->is_override)<span class="os-tag">override</span>@endif
                                </div>
                                <div class="os-muted">{{ $a->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} · {{ $a->created_at->diffForHumans() }}</div>
                                @if($a->comment)<div class="os-step-comment">“{{ $a->comment }}”</div>@endif
                            </div>
                        </li>
                    @endforeach
                    @if($req->status === 'pending')
                        @foreach($req->steps as $s)
                            @continue($s['sequence'] < $req->current_step)
                            <li>
                                <span class="os-step-dot" style="{{ $s['sequence'] == $req->current_step ? 'background:var(--ins-warn-bg);color:var(--ins-warn);border-color:var(--ins-warn)' : '' }}">{{ $s['sequence'] }}</span>
                                <div>
                                    <div class="os-step-label">{{ $s['label'] }}</div>
                                    <div class="os-muted">
                                        @if($s['sequence'] == $req->current_step)
                                            Waiting now ·
                                            @if(!empty($s['user_id'])) {{ $users[$s['user_id']] ?? 'a specific person' }}
                                            @else anyone with the {{ $roles[$s['role_id']] ?? '' }} role @endif
                                        @else
                                            Next
                                        @endif
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    @endif
                </ul>
            </x-ins.panel>

            @if($req->status === 'pending' && ($canAct || $canOverride))
                <x-ins.panel :title="$canAct ? 'Your decision' : 'Super Admin override'" :sub="$canAct ? 'You are an approver for this step.' : 'This step is waiting for someone else. Deciding now is recorded as an override.'">
                    <form method="POST" action="{{ route('admin.approvals.decide', $req) }}" class="d-grid gap-2">
                        @csrf
                        <textarea name="comment" rows="3" class="form-control" maxlength="1000" placeholder="Comment - required if you reject">{{ old('comment') }}</textarea>
                        <div class="d-flex gap-2 justify-content-end">
                            <button name="decision" value="rejected" class="ins-btn os-btn-danger"><i class="fa-solid fa-xmark"></i> Reject</button>
                            <button name="decision" value="approved" class="ins-btn ins-btn-primary"><i class="fa-solid fa-check"></i> Approve</button>
                        </div>
                    </form>
                </x-ins.panel>
            @endif

            @if($req->status === 'pending' && ($req->requested_by === auth()->id() || $canOverride))
                <form method="POST" action="{{ route('admin.approvals.cancel', $req) }}" onsubmit="return confirm('Withdraw this approval request?')" class="no-print">
                    @csrf<button class="ins-btn os-btn-danger"><i class="fa-solid fa-ban"></i> Withdraw request</button>
                </form>
            @endif
        </div>

        <div>
            <x-ins.panel title="Summary">
                <dl class="os-kv">
                    <dt>Status</dt><dd><span class="os-pill is-{{ $req->status }}">{{ ucfirst($req->status) }}</span></dd>
                    <dt>Amount</dt><dd class="fw-semibold">{{ inr($req->amount) }}</dd>
                    <dt>Company</dt><dd>{{ $req->company ? $req->company->code . ' · ' . $req->company->displayName() : '—' }}</dd>
                    <dt>Raised by</dt><dd>{{ $req->requester?->name ?? '—' }}</dd>
                    <dt>Raised</dt><dd>{{ $req->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</dd>
                    @if($req->decided_at)<dt>Decided</dt><dd>{{ $req->decided_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</dd>@endif
                </dl>
            </x-ins.panel>

            @if($doc)
                <x-ins.panel :title="$req->typeLabel() . ' details'">
                    <dl class="os-kv">
                        @if($req->document_type === 'work_order')
                            <dt>Work order</dt><dd>{{ $doc->wo_no }} · {{ $doc->title }}</dd>
                            <dt>Contractor</dt><dd>{{ $doc->vendor?->displayName() }}</dd>
                            <dt>Project</dt><dd>{{ $doc->project?->name }}</dd>
                            <dt>Value</dt><dd class="fw-semibold">{{ inr($doc->value) }} + GST {{ (float) $doc->gst_rate }}%</dd>
                            <dt>Lines</dt><dd>{{ $doc->items->count() }}</dd>
                            <dt>Terms</dt><dd>Advance {{ (float) $doc->advance_pct }}% · retention {{ (float) $doc->retention_pct }}% · TDS {{ (float) $doc->tds_rate }}%</dd>
                            <dt>Period</dt><dd>{{ $doc->start_date?->format('d M') }} → {{ $doc->end_date?->format('d M Y') }}</dd>
                        @elseif($req->document_type === 'indent')
                            <dt>Indent</dt><dd>{{ $doc->indent_no }} · {{ $doc->priority === 'urgent' ? 'URGENT' : 'normal' }}</dd>
                            <dt>Project</dt><dd>{{ $doc->project?->name ?? 'Stock / overhead' }}</dd>
                            <dt>Needed by</dt><dd>{{ $doc->required_by?->format('d M Y') ?? '—' }}</dd>
                            <dt>Lines</dt><dd>{{ $doc->items->count() }}{{ $doc->items->where('over_budget', true)->count() ? ' · ' . $doc->items->where('over_budget', true)->count() . ' over budget' : '' }}</dd>
                            <dt>Est. value</dt><dd class="fw-semibold">{{ inr($doc->estimated_value) }}</dd>
                            @if($doc->over_budget_reason)<dt>Why over budget</dt><dd>{{ $doc->over_budget_reason }}</dd>@endif
                        @elseif($req->document_type === 'vendor_bill')
                            <dt>Bill</dt><dd>{{ $doc->bill_no }} · supplier inv {{ $doc->vendor_invoice_no }}</dd>
                            <dt>Supplier</dt><dd>{{ $doc->vendor?->displayName() }}</dd>
                            <dt>PO</dt><dd>{{ $doc->purchaseOrder?->po_number ?? '—' }}</dd>
                            <dt>Total</dt><dd class="fw-semibold">{{ inr($doc->total) }}</dd>
                            <dt>Net payable</dt><dd>{{ inr($doc->net_payable) }}{{ (float) $doc->tds_amount ? ' after ' . inr($doc->tds_amount) . ' TDS' : '' }}</dd>
                            <dt>3-way match</dt><dd><span class="os-pill is-{{ ['matched' => 'pos', 'mismatch' => 'neg', 'not_applicable' => 'muted'][$doc->match_status] }}">{{ ucfirst(str_replace('_', ' ', $doc->match_status)) }}</span></dd>
                            @if($doc->mismatch_reason)<dt>Why accept</dt><dd>{{ $doc->mismatch_reason }}</dd>@endif
                        @elseif($req->document_type === 'variation')
                            <dt>Variation</dt><dd>{{ $doc->variation_no }} · {{ $doc->title }}</dd>
                            <dt>Contract</dt><dd>{{ $doc->contract?->contract_no }} · {{ $doc->contract?->title }}</dd>
                            <dt>Project</dt><dd>{{ $doc->project?->name ?? '—' }}</dd>
                            <dt>Reason</dt><dd>{{ \App\Models\Variation::REASONS[$doc->reason] ?? $doc->reason }}</dd>
                            <dt>Amount</dt><dd class="fw-semibold">{{ (float) $doc->amount < 0 ? '−' : '+' }}{{ inr(abs($doc->amount)) }}</dd>
                            <dt>Our cost</dt><dd>{{ $doc->cost_estimate !== null ? inr($doc->cost_estimate) . ($doc->marginPct() !== null ? ' (' . $doc->marginPct() . '% margin)' : '') : '—' }}</dd>
                            <dt>Time impact</dt><dd>{{ $doc->time_impact_days ? $doc->time_impact_days . ' days' : 'none' }}</dd>
                            <dt>Client OK</dt><dd>{{ $doc->client_approved ? 'Yes' . ($doc->client_approval_ref ? ' · ' . $doc->client_approval_ref : '') : 'Not yet' }}</dd>
                            <dt>Contract value</dt><dd>{{ inr($doc->contract?->contract_value ?? 0) }} → {{ inr(($doc->contract?->revisedValue() ?? 0) + ($doc->status === 'approved' ? 0 : (float) $doc->amount)) }} if approved</dd>
                        @elseif($req->document_type === 'estimate')
                            <dt>Estimate</dt><dd>{{ $doc->estimate->estimate_no }} · V{{ $doc->version_no }}</dd>
                            <dt>Title</dt><dd>{{ $doc->estimate->title }}</dd>
                            <dt>For</dt><dd>{{ $doc->estimate->partyLabel() }}</dd>
                            <dt>Lines</dt><dd>{{ $doc->items()->count() }}</dd>
                            <dt>Cost</dt><dd>{{ inr($doc->total_cost) }}</dd>
                            <dt>Selling</dt><dd class="fw-semibold">{{ inr($doc->selling_value) }}</dd>
                            <dt>Margin</dt><dd>{{ inr($doc->marginAmount()) }} ({{ $doc->marginPct() ?? 0 }}%)</dd>
                            <dt>Overheads</dt><dd>site {{ (float) $doc->site_overhead_pct }}% · corporate {{ (float) $doc->corporate_overhead_pct }}% · contingency {{ (float) $doc->contingency_pct }}%</dd>
                            @if($doc->reason)<dt>Revision reason</dt><dd>{{ $doc->reason }}</dd>@endif
                        @elseif($req->document_type === 'purchase_order')
                            <dt>PO number</dt><dd>{{ $doc->po_number }}</dd>
                            <dt>Supplier</dt><dd>{{ $doc->vendor?->user?->name ?? '—' }}</dd>
                            <dt>Order date</dt><dd>{{ \Carbon\Carbon::parse($doc->order_date)->format('d M Y') }}</dd>
                            <dt>Taxable</dt><dd>{{ inr($doc->taxable_amount) }}</dd>
                            <dt>GST</dt><dd>{{ inr($doc->tax_amount) }}</dd>
                            <dt>Total</dt><dd class="fw-semibold">{{ inr($doc->total_amount) }}</dd>
                            <dt>Lines</dt><dd>{{ $doc->items()->count() }}</dd>
                        @else
                            <dt>Number</dt><dd>{{ $doc->expense_number }}</dd>
                            <dt>Category</dt><dd>{{ $doc->category?->name ?? '—' }}</dd>
                            <dt>Date</dt><dd>{{ \Carbon\Carbon::parse($doc->expense_date)->format('d M Y') }}</dd>
                            <dt>Paid by</dt><dd>{{ $doc->payment_method ?: '—' }}</dd>
                            @if($doc->note)<dt>Note</dt><dd>{{ $doc->note }}</dd>@endif
                        @endif
                        @if(!in_array($req->document_type, ['estimate', 'variation', 'indent', 'vendor_bill', 'work_order'], true))
                            <dt>Project</dt><dd>{{ $doc->project?->name ?? 'Overhead' }}</dd>
                            <dt>WBS</dt><dd>{{ $doc->wbs?->label() ?? '—' }}</dd>
                            <dt>Cost code</dt><dd>{{ $doc->costCode?->label() ?? '—' }}</dd>
                        @endif
                    </dl>
                </x-ins.panel>
            @else
                <div class="ins-note">The {{ strtolower($req->typeLabel()) }} for this request no longer exists.</div>
            @endif

            @if($approvers->isNotEmpty())
                <x-ins.panel title="Who can approve now">
                    <ul class="ins-list mb-0">@foreach($approvers as $u)<li>{{ $u->name }} <span class="os-muted">{{ $u->accessRole?->name }}</span></li>@endforeach</ul>
                </x-ins.panel>
            @endif
        </div>
    </div>
</x-ins.page>
@endsection
