<figure class="quote">
    <div class="stars" aria-label="{{ (int) $t->meta('rating', 5) }} out of 5">{{ str_repeat('★', (int) $t->meta('rating', 5)) }}</div>
    @if($t->meta('name') && $t->meta('name') !== $t->title)<h3 style="font-size:20px;margin:0">{{ $t->title }}</h3>@endif
    <blockquote>“{{ \App\Support\WebHtml::text($t->body ?: $t->excerpt, 320) }}”</blockquote>
    <footer>
        @if($t->cover)<img src="{{ $t->coverUrl() }}" alt="" loading="lazy">@else<span class="avatar">{{ mb_substr($t->meta('name') ?: $t->title, 0, 1) }}</span>@endif
        <div><b>{{ $t->meta('name') ?: $t->title }}</b>@if($t->meta('role'))<small>{{ $t->meta('role') }}</small>@endif</div>
    </footer>
</figure>
