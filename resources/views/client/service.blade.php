@extends('layouts.client')
@section('title', 'Service & warranty')

@section('content')
@php $label = ['open' => 'Received', 'assigned' => 'Technician assigned', 'scheduled' => 'Visit scheduled', 'in_progress' => 'Being fixed', 'resolved' => 'Fixed - please confirm', 'closed' => 'Closed', 'cancelled' => 'Cancelled']; @endphp
<x-ins.page title="Service & warranty" eyebrow="After-sales" :printable="false" subtitle="Something not right after handover? Tell us here - we track it until you confirm it is fixed.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-main" style="align-items:start">
        <div style="display:grid;gap:12px">
            @forelse($tickets as $t)
                <div class="os-card" style="padding:14px 16px">
                    <div class="d-flex justify-content-between flex-wrap gap-2">
                        <div><b>{{ $t->ticket_no }}</b> · {{ $t->title }}<div class="os-muted">{{ $t->project?->name ?? 'General' }} · {{ $t->created_at->timezone('Asia/Kolkata')->format('d M Y') }} · {{ $t->coverage === 'chargeable' ? 'chargeable' : 'covered under ' . ($t->coverage === 'amc' ? 'AMC' : 'warranty') }}</div></div>
                        <span class="os-pill is-{{ \App\Models\ServiceTicket::TONES[$t->status] }}">{{ $label[$t->status] }}</span>
                    </div>
                    @if($t->technician)<div class="mt-1">Technician: <b>{{ $t->technician->name() }}</b>{{ $t->scheduled_for ? ' · visit on ' . $t->scheduled_for->format('D, d M') : '' }}</div>@endif
                    @foreach($t->visits as $v)<div class="os-step-comment mt-1">{{ $v->visit_date->format('d M') }}: {{ $v->notes }}</div>@endforeach
                    @if($t->status === 'resolved')
                        <form method="POST" action="{{ route('client.service.feedback', $t) }}" class="mt-2 d-grid gap-2" style="max-width:460px">@csrf
                            <div class="d-flex gap-1 align-items-center">Rate us:
                                @for($i = 1; $i <= 5; $i++)<label class="ms-1"><input type="radio" name="feedback_rating" value="{{ $i }}" class="form-check-input" @checked($i === 5)> {{ $i }}★</label>@endfor</div>
                            <input name="comment" class="form-control form-control-sm" placeholder="Comment (needed if it is still not right)">
                            <div class="d-flex gap-2"><button name="decision" value="close" class="ins-btn ins-btn-primary">Yes, it's fixed</button><button name="decision" value="reopen" class="ins-btn os-btn-danger">Still not right</button></div>
                        </form>
                    @elseif($t->feedback_rating)<div class="ins-warn mt-1">{{ str_repeat('★', $t->feedback_rating) }}</div>@endif
                </div>
            @empty
                <div class="ins-empty">No service requests. We hope everything is perfect!</div>
            @endforelse
        </div>
        <div style="display:grid;gap:12px">
            <x-ins.panel title="Raise a request">
                <form method="POST" action="{{ route('client.service.raise') }}" enctype="multipart/form-data" class="d-grid gap-2">@csrf
                    <select name="project_id" class="form-select"><option value="">Which project?</option>@foreach($projects as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                    <select name="category" class="form-select">@foreach(\App\Models\ServiceTicket::CATEGORIES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    <input name="title" class="form-control" required maxlength="255" placeholder="What's wrong, in a few words">
                    <textarea name="description" rows="3" class="form-control" required placeholder="Where it is and what happens"></textarea>
                    <input type="file" name="photo" accept="image/*" capture="environment" class="form-control">
                    <button class="ins-btn ins-btn-primary">Send</button>
                </form>
            </x-ins.panel>
            <x-ins.panel title="Your cover">
                @forelse($warranties as $w)<div class="py-1">{{ $w->project?->name ?? $w->title }}<div class="os-muted">Warranty {{ $w->isActive() ? 'till ' : 'ended ' }}{{ $w->ends_on->format('d M Y') }}</div></div>@empty<div class="os-muted">No warranty yet - it starts at handover.</div>@endforelse
                @foreach($amcs as $a)<div class="py-1">AMC {{ $a->amc_no }}<div class="os-muted">{{ $a->starts_on->format('d M Y') }} - {{ $a->ends_on->format('d M Y') }} · {{ $a->visits_included }} visits</div></div>@endforeach
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection
