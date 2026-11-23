@extends('layouts.client')
@section('title', 'Approvals & drawings')

@section('content')
<x-ins.page title="Approvals & drawings" eyebrow="Your home" :printable="false" subtitle="Approve the materials our designer has picked, and download the latest approved drawings.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <x-ins.panel title="Waiting for your approval" :sub="$pending->count() ? $pending->count() . ' material' . ($pending->count() > 1 ? 's' : '') . ' - we order only after you approve' : 'Nothing waiting'">
        @forelse($pending as $m)
            <div class="d-flex gap-3 py-3 flex-wrap" style="border-bottom:1px solid var(--ins-line)">
                @if($m->photos->isNotEmpty())<a href="{{ route('client.samples.photo', $m->photos->first()) }}" target="_blank"><img src="{{ route('client.samples.photo', $m->photos->first()) }}" alt="Sample" style="width:120px;height:90px;object-fit:cover;border-radius:8px"></a>
                @else<div style="width:120px;height:90px;border-radius:8px;background:var(--ins-canvas)" class="d-grid" ><i class="fa-solid fa-swatchbook m-auto os-muted fa-2x"></i></div>@endif
                <div style="flex:1;min-width:220px">
                    <div><b>{{ $m->material }}</b>{{ $m->brand ? ' · ' . $m->brand : '' }} <span class="os-muted">{{ $m->ma_no }}</span></div>
                    <div class="os-muted">{{ $m->project?->name }}{{ $m->location_use ? ' · ' . $m->location_use : '' }}</div>
                    @if($m->specification)<div>{{ $m->specification }}</div>@endif
                    @if($m->designer_comment)<div class="os-step-comment mt-1">Designer: {{ $m->designer_comment }}</div>@endif
                    <form method="POST" action="{{ route('client.approvals.decide', $m) }}" class="d-flex gap-2 mt-2 flex-wrap">@csrf
                        <input name="comment" class="form-control form-control-sm" style="max-width:280px" placeholder="Comment (needed if you want a change)">
                        <button name="decision" value="approve" class="ins-btn ins-btn-primary"><i class="fa-solid fa-check"></i> Approve</button>
                        <button name="decision" value="reject" class="ins-btn os-btn-danger">Ask for alternative</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="ins-empty">You are all caught up.</div>
        @endforelse
    </x-ins.panel>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Current drawings" sub="Only the latest approved revision is shown" :flush="true">
            <table class="ins-table"><thead><tr><th>Drawing</th><th>Project</th><th>Revision</th><th></th></tr></thead><tbody>
            @forelse($drawings as $d)
                <tr><td><b>{{ $d->drawing_no }}</b> {{ $d->title }}<div class="os-muted">{{ $d->discipline }}</div></td><td>{{ $d->project?->name }}</td>
                    <td>Rev {{ $d->current->revision }}<div class="os-muted">{{ $d->current->revision_date?->format('d M Y') }}</div></td>
                    <td class="text-end"><a href="{{ route('client.drawings.download', $d) }}" class="ins-btn"><i class="fa-solid fa-download"></i> Download</a></td></tr>
            @empty
                <tr><td colspan="4"><div class="ins-empty">No drawings shared yet.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="Your decisions" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($decided as $m)
                <tr><td><b>{{ $m->material }}</b><div class="os-muted">{{ $m->client_at?->timezone('Asia/Kolkata')->format('d M Y') }}{{ $m->client_comment ? ' · “' . $m->client_comment . '”' : '' }}</div></td>
                    <td class="text-end"><span class="os-pill is-{{ $m->status === 'client_approved' ? 'pos' : 'neg' }}">{{ $m->status === 'client_approved' ? 'Approved' : 'Changed' }}</span></td></tr>
            @empty
                <tr><td><div class="ins-empty">None yet.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection
