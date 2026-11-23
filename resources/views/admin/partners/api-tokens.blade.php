@extends('layouts.admin')
@section('title', 'API tokens')

@section('content')
@php $u = auth()->user(); $new = session('token'); @endphp
<x-ins.page title="API tokens" eyebrow="Setup · Integrations" :printable="false"
            subtitle="Keys for the website, mobile apps and BI tools. Each token acts as a user and can only do what its abilities allow.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @if($new)
        <div class="alert alert-warning">
            <b>Copy the token for "{{ $new['name'] }}" now - it will not be shown again.</b>
            <div class="d-flex gap-2 mt-2"><input class="form-control font-monospace" id="newTok" value="{{ $new['plain'] }}" readonly onclick="this.select()">
                <button type="button" class="ins-btn" onclick="navigator.clipboard.writeText(document.getElementById('newTok').value); this.textContent='Copied'">Copy</button></div>
        </div>
    @endif

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Tokens" :flush="true">
            <table class="ins-table">
                <thead><tr><th>Name</th><th>Acts as</th><th>Abilities</th><th>Last used</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($tokens as $t)
                    <tr>
                        <td><b>{{ $t->name }}</b><div class="os-muted font-monospace">cw_…{{ $t->token_hint }}</div></td>
                        <td>{{ $t->user?->name }}</td>
                        <td class="small">{{ collect($t->abilities)->map(fn ($a) => \App\Models\ApiToken::ABILITIES[$a] ?? $a)->join(', ') }}</td>
                        <td class="text-nowrap">{{ $t->last_used_at ? $t->last_used_at->diffForHumans() : 'never' }}<div class="os-muted">{{ $t->last_ip }}</div></td>
                        <td>@if($t->revoked_at)<span class="os-pill is-muted">revoked</span>@elseif(!$t->isLive())<span class="os-pill is-warn">expired</span>@else<span class="os-pill is-pos">live</span>@endif
                            @if($t->expires_at && $t->isLive())<div class="os-muted">till {{ $t->expires_at->format('d M Y') }}</div>@endif</td>
                        <td class="text-end">@if($t->isLive() && $u->hasPermission('integrations.delete'))
                            <form method="POST" action="{{ route('admin.api-tokens.revoke', $t) }}" onsubmit="return confirm('Revoke {{ $t->name }}? Anything using it stops working.')">@csrf<button class="ins-btn ins-btn-sm">Revoke</button></form>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="ins-empty">No tokens yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </x-ins.panel>
        <div class="d-grid gap-3">
            @if($u->hasPermission('integrations.create'))
            <x-ins.panel title="Issue a token">
                <form method="POST" action="{{ route('admin.api-tokens.store') }}" class="d-grid gap-2">@csrf
                    <input name="name" class="form-control" required placeholder="e.g. Website enquiry form">
                    <select name="user_id" class="form-select" title="Records made through the token are attributed to this user">@foreach($users as $x)<option value="{{ $x->id }}" @selected($x->id === $u->id)>{{ $x->name }}</option>@endforeach</select>
                    @foreach(\App\Models\ApiToken::ABILITIES as $k => $l)<label class="form-check mb-0"><input type="checkbox" name="abilities[]" value="{{ $k }}" class="form-check-input"> {{ $l }} <span class="os-muted small">{{ $k }}</span></label>@endforeach
                    <div><label class="form-label small mb-0">Expires (optional)</label><input type="date" name="expires_at" class="form-control" min="{{ today()->addDay()->toDateString() }}"></div>
                    <button class="ins-btn ins-btn-primary">Issue</button>
                </form>
            </x-ins.panel>
            @endif
            <x-ins.panel title="Using the API">
                <div class="small">
                    <p class="mb-1">Send the token as <code>Authorization: Bearer cw_…</code> (or <code>X-Api-Token</code>).</p>
                    <p class="mb-1">Base address: <code>{{ url('/api') }}</code></p>
                    <ul class="mb-1 ps-3">
                        <li><code>GET …/v1/projects</code>, <code>…/v1/projects/{id}</code></li>
                        <li><code>GET …/v1/catalogue?q=&amp;sku=</code></li>
                        <li><code>POST …/v1/leads</code> · <code>POST …/v1/walk-ins</code></li>
                        <li><code>GET …/v1/metrics</code></li>
                        <li><code>POST …/leads/cf7</code> (Contact Form 7 webhook)</li>
                    </ul>
                    <p class="mb-0 os-muted">401 = missing / wrong / revoked token · 403 = the token lacks that ability · 429 = too many requests.</p>
                </div>
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection
