@extends('layouts.admin')
@section('title', $e->voucher_no)

@section('content')
<x-ins.page :title="$e->voucher_no" :eyebrow="(\App\Models\JournalEntry::TYPES[$e->voucher_type] ?? $e->voucher_type) . ' voucher'" :printable="true"
            :subtitle="$e->entry_date->format('d M Y') . ($e->project ? ' · ' . $e->project->name : '') . ($e->is_manual ? ' · entered by ' . ($e->creator?->name ?? '') : ' · posted from the source document')">
    <x-slot:actions>
        @if($url = $e->sourceUrl())<a href="{{ $url }}" class="ins-btn"><i class="fa-solid fa-arrow-up-right-from-square"></i> Source document</a>@endif
        <a href="{{ route('admin.journals.index') }}" class="ins-btn">Day book</a>
        @if($e->is_manual && auth()->user()->hasPermission('ledger.delete'))
            <form method="POST" action="{{ route('admin.journals.destroy', $e) }}" class="m-0" onsubmit="return confirm('Delete {{ $e->voucher_no }}?')">@csrf @method('DELETE')<button class="ins-btn os-btn-danger">Delete</button></form>
        @endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <x-ins.panel :title="$e->narration" :flush="true">
        <table class="ins-table">
            <thead><tr><th>Account</th><th>Party</th><th>Project</th><th>Note</th><th class="text-end">Debit</th><th class="text-end">Credit</th></tr></thead>
            <tbody>
            @foreach($e->lines->sortByDesc('debit') as $l)
                <tr><td><a href="{{ route('admin.ledger.index', ['account' => $l->account_id, 'from' => $e->entry_date->copy()->startOfMonth()->toDateString(), 'to' => $e->entry_date->toDateString()]) }}">{{ $l->account->label() }}</a></td>
                    <td>{{ $l->partyName() ?? '—' }}</td><td class="os-muted">{{ $l->project?->name ?? '—' }}</td><td class="os-muted">{{ $l->note }}</td>
                    <td class="text-end">{{ (float) $l->debit ? inr($l->debit, 2) : '' }}</td><td class="text-end">{{ (float) $l->credit ? inr($l->credit, 2) : '' }}</td></tr>
            @endforeach
            </tbody>
            <tfoot><tr><th colspan="4" class="text-end">Total</th><th class="text-end">{{ inr($e->lines->sum('debit'), 2) }}</th><th class="text-end">{{ inr($e->lines->sum('credit'), 2) }}</th></tr></tfoot>
        </table>
    </x-ins.panel>
</x-ins.page>
@endsection
