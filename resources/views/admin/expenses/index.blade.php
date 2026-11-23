@extends('layouts.admin')
@section('title', 'Expenses')

@section('content')
<x-ins.page title="Expenses" eyebrow="Accounts" :printable="false" export="expenses-table"
            subtitle="Every rupee spent, tagged to its project, WBS line and cost code - with approval status.">
    <x-slot:actions>
        <a href="{{ route('admin.reports.expense_category') }}" class="ins-btn"><i class="fa-solid fa-chart-pie"></i> By category</a>
        <a href="{{ route('admin.expenses.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> Record expense</a>
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Spent this month" :value="inr_short($stats['month'])" icon="fa-receipt" tone="hero">
            <span>{{ $stats['month_count'] }} expenses · excludes rejected</span>
        </x-ins.kpi>
        <x-ins.kpi label="Awaiting approval" :value="inr_short($stats['pending'])" icon="fa-hourglass-half" :tone="$stats['pending_count'] ? 'warn' : 'pos'"
                   :href="route('admin.expenses.index', ['status' => 'pending'])">
            <span>{{ $stats['pending_count'] }} {{ \Illuminate\Support\Str::plural('expense', $stats['pending_count']) }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Booked to projects" :value="$stats['project_share'] === null ? '–' : $stats['project_share'] . '%'" icon="fa-diagram-project" tone="info">
            <span>of this month's spend</span>
        </x-ins.kpi>
        <x-ins.kpi label="Rejected" :value="$stats['rejected']" icon="fa-circle-xmark" :tone="$stats['rejected'] ? 'neg' : null"
                   :href="route('admin.expenses.index', ['status' => 'rejected'])">
            <span>fix and resubmit</span>
        </x-ins.kpi>
    </div>

    <x-ins.panel :flush="true">
        <x-slot:head>
            <form method="GET" class="os-filters">
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Number or note">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All statuses</option>
                    @foreach(['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $k => $v)
                        <option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>
                    @endforeach
                </select>
                <select name="project" class="form-select form-select-sm">
                    <option value="">All projects</option>
                    <option value="none" @selected(request('project') === 'none')>Overheads (no project)</option>
                    @foreach($projects as $p)<option value="{{ $p->id }}" @selected(request('project') == $p->id)>{{ $p->name }}</option>@endforeach
                </select>
                <select name="cost_code" class="form-select form-select-sm">
                    <option value="">All cost codes</option>
                    @foreach($costCodes as $c)<option value="{{ $c->id }}" @selected(request('cost_code') == $c->id)>{{ $c->label() }}</option>@endforeach
                </select>
                <button class="ins-btn"><i class="fa-solid fa-filter"></i> Filter</button>
                @if(request()->hasAny(['q', 'status', 'project', 'cost_code', 'category']))
                    <a href="{{ route('admin.expenses.index') }}" class="ins-btn">Clear</a>
                @endif
            </form>
        </x-slot:head>

        <div class="ins-table-wrap">
            <table class="ins-table" id="expenses-table">
                <thead>
                <tr>
                    <th>Number</th><th>Date</th><th>Category</th><th>Project / WBS</th><th>Cost code</th>
                    <th class="text-end">Amount</th><th>Approval</th><th class="no-print"></th>
                </tr>
                </thead>
                <tbody>
                @forelse($expenses as $e)
                    @php $req = $requests[$e->id] ?? null; @endphp
                    <tr>
                        <td><a href="{{ route('admin.expenses.edit', $e) }}" class="fw-semibold">{{ $e->expense_number }}</a></td>
                        <td>{{ \Carbon\Carbon::parse($e->expense_date)->format('d M Y') }}</td>
                        <td>{{ $e->category?->name ?? '—' }}</td>
                        <td>
                            @if($e->project)
                                <a href="{{ route('admin.projects.show', $e->project_id) }}">{{ $e->project->name }}</a>
                                @if($e->wbs)<div class="os-muted">{{ $e->wbs->code }} · {{ $e->wbs->name }}</div>@endif
                            @else
                                <span class="os-muted">Overhead</span>
                            @endif
                        </td>
                        <td>{{ $e->costCode ? $e->costCode->code . ' · ' . $e->costCode->name : '—' }}</td>
                        <td class="text-end fw-semibold">{{ inr($e->amount) }}</td>
                        <td>
                            <span class="os-pill is-{{ $e->approval_status }}">{{ ucfirst($e->approval_status) }}</span>
                            @if($e->approval_status === 'pending' && $req && $req->status === 'pending')
                                <div class="os-muted">{{ $req->currentStep()['label'] ?? '' }}</div>
                            @elseif(!$req && $e->approval_status === 'approved')
                                <div class="os-muted">auto (below limit)</div>
                            @endif
                        </td>
                        <td class="no-print text-end">
                            <a href="{{ route('admin.expenses.edit', $e) }}" class="ins-btn" title="Open"><i class="fa-solid fa-arrow-right"></i></a>
                            @if($e->approval_status !== 'approved' || auth()->user()->isSuperAdmin())
                                <form method="POST" action="{{ route('admin.expenses.destroy', $e) }}" class="d-inline" onsubmit="return confirm('Delete {{ $e->expense_number }}? This cannot be undone.')">
                                    @csrf @method('DELETE')
                                    <button class="ins-btn os-btn-danger" title="Delete"><i class="fa-regular fa-trash-can"></i></button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="ins-empty">No expenses match.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $expenses->links() }}</div>
</x-ins.page>
@endsection
