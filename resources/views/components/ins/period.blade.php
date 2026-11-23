@props(['period', 'presets' => null])
@php
    $presets = $presets ?? \App\Support\ReportPeriod::PRESETS;
    $keep = request()->except(['period', 'from', 'to', 'page']);
@endphp
<form method="GET" class="ins-period" role="search" aria-label="Report period">
    @foreach($keep as $k => $v)
        @if(!is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
    @endforeach
    <div class="ins-chips">
        @foreach($presets as $key => $label)
            <a href="{{ request()->fullUrlWithQuery(['period' => $key, 'from' => null, 'to' => null, 'page' => null]) }}"
               class="ins-chip {{ $period->key === $key ? 'is-active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>
    <div class="ins-period-custom">
        <span class="ins-period-label">Showing <strong>{{ $period->label() }}</strong></span>
        <input type="date" name="from" value="{{ $period->from->toDateString() }}" aria-label="From date">
        <span class="ins-period-label">to</span>
        <input type="date" name="to" value="{{ $period->to->toDateString() }}" aria-label="To date">
        <button class="ins-btn ins-btn-primary" type="submit">Apply</button>
    </div>
</form>
