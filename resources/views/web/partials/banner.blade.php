{{-- Inner page banner. @include('web.partials.banner', ['title' => ..., 'text' => ..., 'image' => url, 'crumbs' => [[label, url], ...]]) --}}
<section class="banner">
    <img src="{{ $image ?? asset('build/assets/images/site/hero-2.jpg') }}" alt="" fetchpriority="high">
    <div class="wrap">
        <h1 data-anim="up">{{ $title }}</h1>
        @if(! empty($text))<p data-anim="up" style="--d:.1s">{{ $text }}</p>@endif
        <div class="crumbs" data-anim="up" style="--d:.2s">
            <a href="{{ route('home') }}">Home</a>
            @foreach($crumbs ?? [] as [$l, $u])<i class="fa-solid fa-chevron-right"></i>@if($u)<a href="{{ $u }}">{{ $l }}</a>@else<span>{{ $l }}</span>@endif @endforeach
            <i class="fa-solid fa-chevron-right"></i><span style="color:var(--gold)">{{ $current ?? $title }}</span>
        </div>
    </div>
</section>
