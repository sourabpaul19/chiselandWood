@extends('layouts.portal')
@section('title', 'Requests · ' . setting('company_name'))

@section('content')
@php
    $RS = \App\Models\PartnerRequest::STATUSES; $RT = \App\Models\PartnerRequest::TONES; $RTY = \App\Models\PartnerRequest::TYPES;
    $stages = \App\Models\WalkIn::STAGES;
@endphp
<x-ins.page title="Requests & projects" :eyebrow="$p->label()" :printable="false"
            subtitle="Ask for a quotation, samples or design help, and follow the clients you sent to the experience centre.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Your requests" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($requests as $q)
                <tr><td><b>{{ $q->request_no }}</b> {{ $RTY[$q->type] }} <span class="os-muted">{{ $q->created_at->format('d M') }}</span>
                        <div>{{ $q->project_name }}{{ $q->client_name ? ' · ' . $q->client_name : '' }}</div>
                        @if($q->details)<div class="os-muted small">{{ $q->details }}</div>@endif
                        @if($q->items)<div class="os-muted small">{{ collect($q->items)->map(fn ($i) => $i['qty'] . ' × ' . $i['name'])->join(', ') }}</div>@endif
                        @if($q->response)<div class="mt-1"><i class="fa-solid fa-reply os-muted"></i> {{ $q->response }}</div>@endif</td>
                    <td class="text-end"><span class="os-pill is-{{ $RT[$q->status] }}">{{ $RS[$q->status] }}</span>
                        @if($q->order)<div class="small mt-1">{{ $q->order->order_no }} · {{ inr($q->order->grand_total) }}</div>@endif</td></tr>
            @empty
                <tr><td><div class="ins-empty">No requests yet.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="New request">
            <form method="POST" action="{{ route('partner.requests.store') }}" class="d-grid gap-2">@csrf
                <select name="type" class="form-select" id="rqType">@foreach($RTY as $k => $l)<option value="{{ $k }}" @selected(old('type', 'sample') === $k)>{{ $l }}</option>@endforeach</select>
                <input name="project_name" class="form-control" placeholder="Project" value="{{ old('project_name') }}">
                <input name="client_name" class="form-control" placeholder="Client" value="{{ old('client_name') }}">
                <textarea name="details" class="form-control" rows="3" placeholder="What do you need? e.g. teak & walnut finish samples, a 3D of the living room">{{ old('details') }}</textarea>
                @if($listCount)<label class="form-check mb-0"><input type="checkbox" name="from_list" value="1" class="form-check-input"> Attach my BOQ ({{ $listCount }} products)</label>@endif
                <button class="ins-btn ins-btn-primary">Send</button>
                <div class="os-muted small">Quotations are priced from your BOQ - build it in the <a href="{{ route('partner.catalogue') }}">catalogue</a>.</div>
            </form>
        </x-ins.panel>
    </div>

    @if($p->type !== 'dealer')
        <x-ins.panel title="Clients you referred" sub="Visitors to the experience centre who named you" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($walkIns as $w)
                <tr><td><b>{{ $w->name }}</b> <span class="os-muted">{{ $w->visit_date->format('d M Y') }}</span><div class="os-muted small">{{ \Illuminate\Support\Str::limit($w->requirement, 80) }}</div></td>
                    <td><span class="os-pill is-{{ $w->stage === 'lost' ? 'muted' : ($w->converted() ? 'pos' : 'info') }}">{{ $stages[$w->stage] }}</span></td>
                    <td class="text-end">{{ $w->order ? inr($w->order->taxable_amount) : '—' }}</td></tr>
            @empty
                <tr><td><div class="ins-empty">No referred visits yet.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
    @endif
</x-ins.page>
@endsection
