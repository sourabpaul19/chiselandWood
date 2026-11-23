{{-- Content card for any web entry. @include('web.partials.card', ['e' => $entry]) --}}
<a class="card reveal" href="{{ $e->url() }}">
    <div class="card-img">
        @if($src = $e->coverUrl())<img src="{{ $src }}" alt="{{ $e->title }}" loading="lazy">@else<div class="ph">{{ mb_substr($e->title, 0, 1) }}</div>@endif
        @if($e->category)<span class="tag">{{ $e->category }}</span>@endif
    </div>
    <div class="card-body">
        <h3>{{ $e->title }}</h3>
        @if($s = $e->summary(110))<p>{{ $s }}</p>@endif
        <span class="link">{{ $e->type === 'catalogue' ? 'View catalogue' : ($e->type === 'post' ? 'Read article' : 'Explore') }} <i class="fa-solid fa-arrow-right"></i></span>
    </div>
</a>
