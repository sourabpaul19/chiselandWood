@props([
    'title',
    'subtitle' => null,
    'eyebrow'  => 'Reports',
    'period'   => null,      // App\Support\ReportPeriod - shows the period picker
    'export'   => null,      // id of the table to export as CSV, or true for the first table[data-export]
    'printable' => true,
])
<div class="ins">
    <div class="ins-print-head">
        <div><strong>{{ setting('company_name', 'ChiselWood Interiors') }}</strong><br>{{ $title }}</div>
        <div style="text-align:right">
            @if($period) {{ $period->label() }}<br>@endif
            Generated {{ now()->format('d M Y, h:i A') }}
        </div>
    </div>

    <div class="ins-head">
        <div>
            <div class="ins-eyebrow">
                @if($eyebrow === 'Reports')
                    <a href="{{ route('admin.reports') }}">Reports</a>
                @else
                    {{ $eyebrow }}
                @endif
            </div>
            <h1 class="ins-title">{{ $title }}</h1>
            @if($subtitle)<p class="ins-sub">{{ $subtitle }}</p>@endif
        </div>
        <div class="ins-actions">
            {{ $actions ?? '' }}
            @if($export)
                <button type="button" class="ins-btn" data-ins-export="{{ $export === true ? '' : $export }}"
                        data-filename="{{ \Illuminate\Support\Str::slug($title) }}{{ $period ? '-' . $period->from->format('Ymd') . '-' . $period->to->format('Ymd') : '' }}">
                    <i class="fa-solid fa-file-csv"></i> Export CSV
                </button>
            @endif
            @if($printable)
                <button type="button" class="ins-btn" data-ins-print><i class="fa-solid fa-print"></i> Print / PDF</button>
            @endif
        </div>
    </div>

    @if($period)
        <x-ins.period :period="$period" />
    @endif

    {{ $slot }}
</div>
