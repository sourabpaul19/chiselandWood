@extends('layouts.staff')
@section('title', 'My leads')

@section('content')
@php
    $statusTone = ['New' => 'is-info', 'Ongoing' => 'is-brand', 'Converted' => 'is-pos', 'Lost' => 'is-neg'];
    $open = $leads->whereNotIn('status_name', ['Converted', 'Lost']);
@endphp
<x-ins.page title="My leads" eyebrow="Sales" :printable="false" export="staff-leads"
            subtitle="Enquiries assigned to you, next follow-up first. Ask an admin to update a lead's status or details.">

    <div class="ins-grid ins-g-3">
        <x-ins.kpi label="Open leads" :value="$open->count()" icon="fa-user-group" tone="hero">
            <span>{{ inr_short($open->sum(fn ($l) => (float) $l->budget_expectation)) }} in expected budgets</span>
        </x-ins.kpi>
        <x-ins.kpi label="Follow-ups due" :value="$open->filter(fn ($l) => $l->follow_up_date && $l->follow_up_date <= now()->endOfDay()->toDateTimeString())->count()" icon="fa-phone" tone="warn">
            <span>today or earlier</span>
        </x-ins.kpi>
        <x-ins.kpi label="Converted" :value="$leads->where('status_name', 'Converted')->count()" icon="fa-trophy" tone="pos">
            <span>of {{ $leads->count() }} assigned</span>
        </x-ins.kpi>
    </div>

    <x-ins.panel flush>
        <div class="ins-table-wrap">
            <table class="ins-table" id="staff-leads" data-export="my-leads">
                <thead><tr><th>Lead</th><th>Contact</th><th>Type</th><th>Source</th><th class="num">Budget</th><th>Status</th><th>Next follow-up</th></tr></thead>
                <tbody>
                    @forelse($leads as $l)
                        @php $fd = $l->follow_up_date ? \Carbon\Carbon::parse($l->follow_up_date) : null; $due = $fd && $fd->lte(now()->endOfDay()) && !in_array($l->status_name, ['Converted', 'Lost']); @endphp
                        <tr>
                            <td class="name"><a href="{{ route('leads.show', $l->id) }}" style="font-weight:700;color:var(--ins-ink)">{{ $l->name }}</a><small>{{ $l->lead_id }} · enquired {{ $l->inquiry_date ? \Carbon\Carbon::parse($l->inquiry_date)->format('d M Y') : '-' }}</small></td>
                            <td style="white-space:nowrap">
                                @if($l->phone)<a href="tel:{{ $l->phone }}"><i class="fa-solid fa-phone" style="font-size:11px"></i> {{ $l->phone }}</a><br>@endif
                                @if($l->email)<a href="mailto:{{ $l->email }}" style="font-size:12px">{{ $l->email }}</a>@endif
                            </td>
                            <td>{{ $l->lead_type ?: '-' }}</td>
                            <td class="muted">{{ $l->source ?: '-' }}</td>
                            <td class="num">{{ $l->budget_expectation ? inr($l->budget_expectation) : '-' }}</td>
                            <td><span class="ld-stage" style="--st: {{ $l->status_color ?: '#6f6a64' }}">{{ $l->status_name ?: '-' }}</span></td>
                            <td class="{{ $due ? 'ins-neg' : 'muted' }}" style="white-space:nowrap;font-weight:{{ $due ? 700 : 500 }}">
                                {{ $fd ? ($fd->isToday() ? 'Today, ' . $fd->format('h:i A') : $fd->format('d M Y, h:i A')) : '-' }}
                            </td>
                        </tr>
                        @if($l->notes)
                            <tr class="no-export"><td colspan="7" style="padding-top:0;color:var(--ins-muted);font-size:12.5px"><i class="fa-regular fa-note-sticky"></i> {{ $l->notes }}</td></tr>
                        @endif
                    @empty
                        <tr><td colspan="7"><div class="ins-empty"><strong>No leads assigned to you</strong></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection
