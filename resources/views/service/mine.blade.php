@extends(\App\Support\SiteAccess::layout())
@section('title', 'My service visits')

@section('content')
<x-ins.page title="My service visits" eyebrow="After-sales" :printable="false" subtitle="Requests assigned to you. Record each visit, the parts used and whether it is fixed.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    <div style="display:grid;gap:12px">
        @forelse($tickets as $t)
            <x-ins.panel :title="$t->ticket_no . ' · ' . $t->title" :sub="($t->client?->user?->name ?? '') . ($t->project ? ' · ' . $t->project->name : '') . ($t->scheduled_for ? ' · visit ' . $t->scheduled_for->format('D d M') : '') . ' · ' . $t->coverage">
                <x-slot:head><span class="os-pill is-{{ \App\Models\ServiceTicket::TONES[$t->status] }}">{{ \App\Models\ServiceTicket::STATUSES[$t->status] }}</span></x-slot:head>
                <div class="mb-2" style="white-space:pre-line">{{ $t->description }}</div>
                @if($t->photos->isNotEmpty())<div class="d-flex gap-2 mb-2">@foreach($t->photos as $ph)<a href="{{ route('tech.photo', $ph) }}" target="_blank"><img src="{{ route('tech.photo', $ph) }}" style="width:90px;height:68px;object-fit:cover;border-radius:6px" alt="photo"></a>@endforeach</div>@endif
                @foreach($t->visits as $v)<div class="os-step-comment mb-1">{{ $v->visit_date->format('d M') }} · {{ (float) $v->hours }}h · {{ $v->notes }}</div>@endforeach
                @if($t->status !== 'resolved')
                    <details><summary class="ins-btn d-inline-block mt-1">Record visit</summary><div class="mt-2" style="max-width:520px">@include('service._visit-form', ['action' => route('tech.visit', $t)])</div></details>
                @else<div class="os-muted">Waiting for the client's feedback.</div>@endif
            </x-ins.panel>
        @empty
            <div class="ins-empty">Nothing assigned to you.</div>
        @endforelse
    </div>
    @if($done->isNotEmpty())
        <x-ins.panel title="Recently closed" :flush="true"><table class="ins-table"><tbody>
            @foreach($done as $t)<tr><td>{{ $t->ticket_no }} · {{ $t->title }}</td><td class="text-end ins-warn">{{ $t->feedback_rating ? str_repeat('★', $t->feedback_rating) : '' }}</td></tr>@endforeach
        </tbody></table></x-ins.panel>
    @endif
</x-ins.page>
@endsection
