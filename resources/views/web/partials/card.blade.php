{{-- Content card for any web entry. @include('web.partials.card', ['e' => $entry]) --}}
<a class="card" href="{{ $e->url() }}">
    <div class="card-img">
        @if($src = $e->coverUrl())<img src="{{ $src }}" alt="{{ $e->title }}" loading="lazy">@else<div class="ph">{{ mb_substr($e->title, 0, 1) }}</div>@endif
        @if($e->category)<span class="pill">{{ $e->category }}</span>@endif
    </div>
    <div class="card-body">
        @if($e->type === 'post' && $e->published_at)<small class="muted">{{ $e->published_at->format('d M Y') }}</small>@endif
        <h3>{{ $e->title }}</h3>
        @if($s = $e->summary(110))<p>{{ $s }}</p>@endif
        <span class="link">{{ in_array($e->type, ['catalogue', 'product']) ? 'View collection' : ($e->type === 'post' ? 'Read more' : 'Explore') }} <i class="fa-solid fa-arrow-right"></i></span>
    </div>
</a>
