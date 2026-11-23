@props([
    'title' => null,
    'sub'   => null,
    'link'  => null,
    'linkText' => 'View all',
    'flush' => false,   // no inner padding (tables, lists)
])
<section {{ $attributes->merge(['class' => 'ins-panel']) }}>
    @if($title || isset($head))
        <div class="ins-panel-head">
            <div>
                @if($title)<h2 class="ins-panel-title">{{ $title }}</h2>@endif
                @if($sub)<p class="ins-panel-sub">{{ $sub }}</p>@endif
            </div>
            @isset($head){{ $head }}@endisset
            @if($link)<a class="ins-panel-link no-print" href="{{ $link }}">{{ $linkText }} <i class="fa-solid fa-arrow-right" style="font-size:11px"></i></a>@endif
        </div>
    @endif
    <div class="ins-panel-body {{ $flush ? 'is-flush' : '' }}">
        {{ $slot }}
    </div>
</section>
