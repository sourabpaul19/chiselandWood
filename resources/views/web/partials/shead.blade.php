{{-- Split section head: pill label | heading with gold words. Wrap gold words in *asterisks*.
     @include('web.partials.shead', ['tag' => 'Who we are', 'title' => 'Experience the *art* of interiors', 'text' => '...']) --}}
@php $h = preg_replace('/\*(.+?)\*/', '<span class="hl">$1</span>', e($title)); @endphp
@if($center ?? false)
<div class="chead">
    <span class="tag" data-anim="up">{{ $tag }}</span>
    <h2 data-anim="up" style="--d:.1s">{!! $h !!}</h2>
    @if(! empty($text))<p data-anim="up" style="--d:.2s">{{ $text }}</p>@endif
</div>
@else
<div class="shead">
    <div data-anim="left"><span class="tag">{{ $tag }}</span></div>
    <div>
        <h2 data-anim="up">{!! $h !!}</h2>
        @if(! empty($text))<p data-anim="up" style="--d:.12s">{{ $text }}</p>@endif
        @isset($slot2){!! $slot2 !!}@endisset
    </div>
</div>
@endif
