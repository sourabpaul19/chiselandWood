@props([
    'label',
    'value',
    'icon'  => 'fa-chart-line',
    'tone'  => null,     // pos | neg | warn | info | hero
    'delta' => null,     // percentage change vs comparison period (null = hide)
    'deltaLabel' => 'vs prev.',
    'invertDelta' => false, // true when "down" is good (e.g. expenses)
    'href'  => null,
    'spark' => null,     // array of numbers for a sparkline
])
@php
    $tag = $href ? 'a' : 'div';
    $sparkId = $spark ? 'spark-' . \Illuminate\Support\Str::random(8) : null;
    $deltaClass = '';
    if ($delta !== null) {
        $good = $invertDelta ? $delta < 0 : $delta > 0;
        $deltaClass = abs($delta) < 0.05 ? '' : ($good ? 'is-up' : 'is-down');
    }
@endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif class="ins-kpi {{ $tone ? 'is-' . $tone : '' }}">
    <div class="ins-kpi-top">
        <span class="ins-kpi-label">{{ $label }}</span>
        <span class="ins-kpi-icon"><i class="fa-solid {{ $icon }}"></i></span>
    </div>
    {{-- escaped (Phase 8 security fix: names typed by users reach this tile); pass an HtmlString for deliberate markup --}}
    <div class="ins-kpi-value" title="{{ strip_tags((string) $value) }}">{{ $value }}</div>
    @if($spark)
        <div class="ins-kpi-spark"><canvas id="{{ $sparkId }}" aria-hidden="true"></canvas></div>
    @endif
    <div class="ins-kpi-foot">
        @if($delta !== null)
            <span class="ins-delta {{ $deltaClass }}">
                <i class="fa-solid {{ $delta >= 0 ? 'fa-arrow-trend-up' : 'fa-arrow-trend-down' }}"></i>
                {{ $delta >= 0 ? '+' : '' }}{{ number_format($delta, 1) }}%
            </span>
            <span>{{ $deltaLabel }}</span>
        @endif
        {{ $slot }}
    </div>
</{{ $tag }}>
@if($spark)
    @push('scripts')
    <script>Insights.spark('{{ $sparkId }}', @json(array_values($spark)), null, {{ $tone === 'hero' ? 'true' : 'false' }});</script>
    @endpush
@endif
