@extends(\App\Support\SiteAccess::layout())
@section('title', 'Site')

@section('content')
<x-ins.page title="Site" :eyebrow="auth()->user()->role === 'admin' ? 'Projects' : 'Site diary'" :printable="false"
            subtitle="Today on every running site - daily report, check-in, snags and late activities.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="ins-grid ins-g-3">
        @forelse($projects as $p)
            @php $dpr = $dprToday[$p->id] ?? null; $in = $checkedIn[$p->id] ?? null; @endphp
            <x-ins.panel :title="$p->name" :sub="$p->project_id . ' · ' . ($p->location ?? '') . ' · ' . $p->progress . '% done'">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="os-pill is-{{ $dpr ? ($dpr->status === 'draft' ? 'warn' : 'pos') : 'neg' }}">DPR {{ $dpr ? ($dpr->status === 'draft' ? 'draft' : 'submitted') : 'not started' }}</span>
                    @if($in)<span class="os-pill is-pos">Checked in {{ $in->check_in_at?->timezone('Asia/Kolkata')->format('h:i A') }}</span>@endif
                    @if($openSnags[$p->id] ?? 0)<span class="os-pill is-warn">{{ $openSnags[$p->id] }} open snags</span>@endif
                    @if($late[$p->id] ?? 0)<span class="os-pill is-neg">{{ $late[$p->id] }} late activities</span>@endif
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="{{ route('site.dpr.edit', $p) }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-clipboard-list"></i> Today's report</a>
                    <a href="{{ route('site.hub', $p) }}" class="ins-btn">Open site</a>
                </div>
            </x-ins.panel>
        @empty
            <div class="ins-empty">No running projects are assigned to you.</div>
        @endforelse
    </div>
</x-ins.page>
@endsection
