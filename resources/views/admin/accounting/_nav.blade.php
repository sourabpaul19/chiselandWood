{{-- Accounting tabs + period / entity filter. $active, $from, $to, $companies, $companyScope; optional $extra (HTML for more filters), $noPeriod --}}
@php
    $tabs = ['journals.index' => ['Day book', 'fa-book'], 'ledger.index' => ['Ledger', 'fa-book-open'], 'financials.trial-balance' => ['Trial balance', 'fa-scale-balanced'],
        'financials.profit-loss' => ['Profit & loss', 'fa-chart-line'], 'financials.balance-sheet' => ['Balance sheet', 'fa-landmark'], 'bank-book.index' => ['Bank & cash', 'fa-building-columns'],
        'chart-of-accounts.index' => ['Chart of accounts', 'fa-sitemap']];
    $scopeVal = request('company', $companyScope === null ? 'all' : ($companyScope[0] ?? ''));
    $lock = setting('books_locked_until');
@endphp
<nav class="os-tabs" style="margin-top:0">
    @foreach($tabs as $r => [$label, $icon])
        <a href="{{ route('admin.' . $r, request()->only(['from', 'to', 'company'])) }}" class="{{ $active === $r ? 'is-on' : '' }}"><i class="fa-solid {{ $icon }}"></i> {{ $label }}</a>
    @endforeach
</nav>
@if(empty($noFilter))
<form method="GET" class="d-flex gap-2 flex-wrap align-items-end mb-3 acc-filter">
    @foreach(request()->except(['from', 'to', 'company', 'page']) as $k => $v)@if(!is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
    {!! $extra ?? '' !!}
    @if(empty($noPeriod))
        @if(empty($asOf))
            <div><label class="form-label mb-0 os-muted" style="font-size:12px">From</label><input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control form-control-sm"></div>
            <div><label class="form-label mb-0 os-muted" style="font-size:12px">To</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control form-control-sm"></div>
        @else
            <div><label class="form-label mb-0 os-muted" style="font-size:12px">As at</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control form-control-sm"></div>
        @endif
    @endif
    @if($companies->isNotEmpty())
        <div><label class="form-label mb-0 os-muted" style="font-size:12px">Entity</label>
            <select name="company" class="form-select form-select-sm">
                <option value="all" @selected($scopeVal === 'all')>All entities (consolidated)</option>
                @foreach($companies as $co)<option value="{{ $co->id }}" @selected((string) $scopeVal === (string) $co->id)>{{ $co->code }} · {{ $co->trade_name ?: $co->legal_name }}</option>@endforeach
            </select></div>
    @endif
    <button class="ins-btn">Apply</button>
    @if($lock)<span class="os-pill is-warn ms-auto" title="Entries on or before this date cannot change"><i class="fa-solid fa-lock"></i> Books locked to {{ \Carbon\Carbon::parse($lock)->format('d M Y') }}</span>@endif
</form>
@endif
