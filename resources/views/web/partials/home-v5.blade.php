{{--
    Home page below the banner - laid out like the "index-5" reference, filled with Chisel & Wood content.
    Variables come from SiteController@home: $studio, $ideas, $testimonials, $products, $catalogues, $posts.
--}}
@php
    use App\Support\Website;
    $logos = Website::blocks('partners') ?: [];
    $gallery = Website::blocks('portfolio.gallery') ?: [];
    $wwdGallery = Website::blocks('what_we_do.gallery') ?: [];
    // every heading, text and image below is editable in the website admin (Sections); config/website_sections.php holds the defaults
    $aboutImgs = Website::blocks('home.about.images') ?: array_slice(array_values(array_filter(array_merge($gallery, $wwdGallery))), 0, 3);
    $stats = Website::rows('stats');
    $projects = $ideas->filter(fn ($e) => $e->coverUrl())->take(4)->values();
    $services = $studio->take(6)->values();
    $expert = array_slice(Website::rows('offer_steps'), 0, 4);
    $plans = Website::rows('home.estimate.plans');
    $faqs = array_values(array_filter(Website::rows('home.faq.items'), fn ($f) => ! empty($f['q'])));
    $latest = ($posts->count() ? $posts : $products->concat($catalogues))->take(3)->values();
    $nlMine = old('form') === 'quote';
    $nlSent = session('enquiry_sent') && session('enquiry_form') === 'quote';
@endphp

{{-- WordPress: "Why Chisel and Wood" - same layout as the old site: split heading, eight numbered cards with gold icon tiles --}}
@if($why = Website::blocks('why'))
<section class="section v5-why" id="why-chisel">
    <div class="wrap">
        <div class="why-head">
            <div>
                <span class="tag" data-anim="up">Why choose us</span>
                <h2 data-anim="up" style="--d:.1s">Why Chisel and <span class="hl">Wood</span></h2>
            </div>
            <p data-anim="up" style="--d:.2s">Craftsmanship, honest pricing and a team that stays with you long after installation - here is what every Chisel &amp; Wood home comes with.</p>
        </div>
        <div class="why-grid">
            @foreach($why as $i => $w)
                <div class="why-card" data-anim="up" style="--d:{{ ($i % 4) * .08 }}s">
                    <span class="why-ico">@if(! empty($w['icon']))<img src="{{ Website::img($w['icon']) }}" alt="" loading="lazy">@endif</span>
                    <h3><em>{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}.</em> {{ $w['title'] }}</h3>
                    {{-- same numbering as "How we work": gold "01." before the title + a large faint number in the corner --}}
                    <span class="why-big" aria-hidden="true">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- 2. about: heading + 3 tall staggered photos --}}
<section class="section v5-about">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => Website::text('home.about.tag'), 'title' => Website::text('home.about.title'), 'text' => Website::blocks('about.text')])
        @if($aboutImgs)
            <div class="v5-about-grid" data-stagger="up">
                @foreach($aboutImgs as $img)<a class="v5-about-item" href="{{ route('web.project.index') }}"><img src="{{ Website::img($img) }}" alt="A space designed by Chisel & Wood" loading="lazy"><span><i class="fa-solid fa-arrow-right"></i></span></a>@endforeach
            </div>
        @endif
    </div>
</section>

{{-- 3. counters --}}
@if($stats)
<section class="v5-counters">
    <div class="wrap">
        <div class="v5-counter-grid" data-stagger="up">
            @foreach($stats as $i => $s)
                <div class="v5-counter">
                    <h3><span data-count="{{ (int) $s['value'] }}" data-suffix="">{{ number_format((int) $s['value']) }}</span>@if(! empty($s['plus']))<i>+</i>@endif</h3>
                    <h4>{{ $s['label'] }}</h4>
                    <p>{{ $s['text'] ?? '' }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- WordPress: "What we do" - dark split: dimmed photo behind, heading + two-column tick list on the left, large rounded photo on the right --}}
@php $wwd = Website::blocks('what_we_do', []); $wg = $wwd['gallery'] ?? []; @endphp
@if(! empty($wwd['items']))
<section class="wwd">
    <img class="wwd-bg" src="{{ Website::img($wg[4] ?? null, 'hero-2.jpg') }}" alt="" loading="lazy">
    <span class="wwd-word" aria-hidden="true">design</span>
    <span class="wwd-dot" aria-hidden="true"></span>
    <div class="wrap wwd-grid">
        <div class="wwd-text">
            <span class="tag" data-anim="up">What we do</span>
            <h2 data-anim="up" style="--d:.1s">Every detail of your space, <span class="hl">planned and crafted</span></h2>
            <ul class="wwd-list" data-stagger="up">
                @foreach($wwd['items'] as $it)<li><i class="fa-solid fa-check" aria-hidden="true"></i>{{ $it['title'] }}</li>@endforeach
            </ul>
            @if(! empty($wwd['text']))<p data-anim="up">{{ $wwd['text'] }}</p>@endif
            <a class="btn btn-line" href="{{ route('web.get-a-quote') }}" data-consult="Talk to a designer" data-anim="up">Talk to a designer <i class="arr fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="wwd-img" data-anim="zoom"><img src="{{ Website::img($wg[2] ?? null, 'hero-2.jpg') }}" alt="A living room designed by Chisel & Wood" loading="lazy"></div>
    </div>
</section>
@endif

{{-- 4. projects: full-screen cards that stack as you scroll --}}
@if($projects->count())
<section class="v5-projects">
    <div class="wrap v5-projects-head">@include('web.partials.shead', ['tag' => 'Our projects', 'title' => 'Spaces we have *crafted*'])</div>
    @foreach($projects as $i => $e)
        <a class="v5-project" href="{{ $e->url() }}" style="--i: {{ $i }}">
            <img src="{{ $e->coverUrl() }}" alt="{{ $e->title }}" loading="lazy">
            <ul><li>{{ $e->category ?: 'Living space' }}</li><li>Chisel &amp; Wood</li></ul>
            <span class="v5-project-num">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
            <div class="v5-project-text">
                <h3>{{ $e->title }}</h3>
                <p>{{ $e->label() }}<br>{{ Website::blocks('cities.0') ?: 'Kolkata' }}</p>
            </div>
        </a>
    @endforeach
</section>
@endif

{{-- 5. services: numbered rows, a photo follows the cursor --}}
@if($services->count())
<section class="section v5-services">
    <span class="v5-services-word" aria-hidden="true">services</span>
    <div class="wrap">
        @include('web.partials.shead', ['tag' => Website::text('home.services.tag'), 'title' => Website::text('home.services.title')])
        <div class="v5-svc-list" data-reveal>
            @foreach($services as $i => $e)
                <a class="v5-svc" href="{{ $e->url() }}" data-img="{{ $e->coverUrl() }}" data-anim="up">
                    <span class="v5-svc-num">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                    <div class="v5-svc-text"><h3>{{ $e->title }}</h3><p>{{ $e->summary(140) }}</p></div>
                    <span class="v5-svc-arrow"><i class="fa-solid fa-arrow-right"></i></span>
                </a>
            @endforeach
            <div class="v5-reveal" aria-hidden="true"><img alt=""></div>
        </div>
    </div>
</section>
@endif

{{-- WordPress: "What we offer" 01-06 - hover a row to change the photo --}}
@php $offer = Website::blocks('offer', []); @endphp
@if(! empty($offer['items']))
<section class="section v5-offer">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'What we offer', 'title' => 'End-to-end design, *products* and execution', 'text' => $offer['text'] ?? null])
        <div class="v5-offer-grid">
            <ul class="v5-offer-list" data-swap="offer-media" data-anim="up">
                @foreach($offer['items'] as $i => $it)
                    <li tabindex="0"><small>{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</small><b>{{ $it['title'] }}</b><i class="fa-solid fa-arrow-right"></i></li>
                @endforeach
            </ul>
            <div class="v5-offer-media" id="offer-media" data-anim="left">
                @foreach($offer['items'] as $it)<img src="{{ Website::img($it['image'] ?? null, 'hero-2.jpg') }}" alt="{{ $it['title'] }}" loading="lazy">@endforeach
            </div>
        </div>
        <p class="v5-offer-cta" data-anim="up"><a class="btn btn-gold" href="{{ route('web.get-a-quote') }}" data-consult="What we offer">Book free consultation <i class="arr fa-solid fa-arrow-right"></i></a></p>
    </div>
</section>
@endif

{{-- WordPress: "Creative Spaces That Define Living" - studio and partner cards --}}
@if($creative = Website::blocks('services'))
<section class="section bg-2 v5-creative">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Studio & partners', 'title' => 'Creative spaces that *define living*'])
        <div class="v5-creative-grid" data-stagger="up">
            @foreach($creative as $i => $c)
                @php $href = $i === 0 ? route('web.studio.index') : route('web.partner-with-us'); @endphp
                <a class="v5-creative-card" href="{{ $href }}">
                    <div class="v5-creative-img">@if(! empty($c['image']))<img src="{{ Website::img($c['image']) }}" alt="{{ $c['title'] }}" loading="lazy">@endif</div>
                    <div class="v5-creative-body">
                        <h3>{{ $c['title'] }}</h3>
                        <p>{{ \Illuminate\Support\Str::limit($c['text'] ?? '', 230) }}</p>
                        <span class="link">{{ $i === 0 ? 'Enquire now' : 'Partner with us' }} <i class="fa-solid fa-arrow-right"></i></span>
                    </div>
                </a>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- WordPress: video consultation, then "How we work" --}}
@include('web.partials.sections', ['only' => ['video', 'steps']])

{{-- 6. our expertise: isometric render overlapping a dark section, 4 staggered cards --}}
@if($expert)
<section class="v5-exp">
    <div class="v5-exp-top"><img src="{{ Website::img(Website::blocks('home.expertise.image'), 'design.jpg') }}" alt="An isometric view of a home designed by Chisel & Wood" loading="lazy" data-anim="zoom"></div>
    <div class="wrap">
        <div class="v5-exp-head">
            <span class="tag" data-anim="up">{{ Website::text('home.expertise.tag') }}</span>
            <h2 data-anim="up" style="--d:.1s">{!! Website::heading('home.expertise.title') !!}</h2>
        </div>
        <div class="v5-exp-grid" data-stagger="up">
            @foreach($expert as $o)
                <div class="v5-exp-item">
                    <div class="v5-exp-img">@if(! empty($o['image']))<img src="{{ Website::img($o['image']) }}" alt="{{ $o['title'] }}" loading="lazy">@endif</div>
                    <h3>{{ $o['title'] }}</h3>
                    <span class="v5-line"></span>
                    <p>{{ $o['text'] ?? '' }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- 7. estimates (pricing-plan layout): photo card + home and kitchen estimators --}}
<section class="section v5-pricing sk sk-house-wide">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => Website::text('home.estimate.tag'), 'title' => Website::text('home.estimate.title')])
        <div class="v5-price-grid" data-stagger="up">
            <div class="v5-price-img">
                <img src="{{ Website::img(Website::blocks('home.estimate.image'), 'hero-2.jpg') }}" alt="" loading="lazy">
                <h3>{!! str_replace('class="hl"', '', Website::heading('home.estimate.card_title')) !!}</h3>
            </div>
            @foreach($plans as $pl)
                @php $feat = is_array($pl['features'] ?? null) ? $pl['features'] : preg_split('/\r?\n/', (string) ($pl['features'] ?? '')); $kind = in_array($pl['kind'] ?? '', ['home', 'kitchen'], true) ? $pl['kind'] : 'home'; @endphp
                <div class="v5-price">
                    <h3>{{ $pl['title'] ?? '' }}</h3>
                    <p>{{ $pl['text'] ?? '' }}</p>
                    <h4>{{ $pl['price'] ?? 'Free' }} <span>{{ $pl['price_note'] ?? '' }}</span></h4>
                    <ul>@foreach(array_filter(array_map('trim', $feat)) as $li)<li><i class="fa-solid fa-circle-check"></i> {{ $li }}</li>@endforeach</ul>
                    <a class="btn btn-ghost" href="{{ route('web.estimator', $kind) }}">Get estimate <i class="arr fa-solid fa-arrow-right"></i></a>
                </div>
            @endforeach
        </div>
        @if($est = Website::blocks('estimators'))
            <div class="v5-est-row" data-anim="up">
                <span class="v5-est-label">Price estimator for</span>
                @foreach($est as $e)
                    @php $k = strtolower($e['title']); $href = in_array($k, ['home', 'kitchen'], true) ? route('web.estimator', $k) : null; @endphp
                    <a class="v5-est-chip" href="{{ $href ?: route('web.get-a-quote') }}" @unless($href) data-consult="{{ $e['title'] }} estimate" @endunless>@if(! empty($e['icon']))<img src="{{ Website::img($e['icon']) }}" alt="" loading="lazy">@endif{{ $e['title'] }}</a>
                @endforeach
            </div>
        @endif
    </div>
</section>

{{-- 8. testimonials: half-width photo, rating + rotating quote --}}
@if($testimonials->count())
<section class="v5-testi">
    <div class="v5-testi-bg"><img src="{{ Website::img(Website::blocks('home.testi.image'), 'video-call.jpg') }}" alt="" loading="lazy"></div>
    <div class="wrap">
        <div class="v5-testi-body" data-tq data-anim="right">
            <span class="tag">{{ Website::text('home.testi.tag') }}</span>
            <h2>{!! Website::heading('home.testi.title') !!}</h2>
            <div class="tq-top">
                <div class="tq-score">
                    <b>{{ number_format($testimonials->avg(fn ($t) => (int) $t->meta('rating', 5)), 2) }}</b>
                    <div><span class="tq-stars" aria-label="5 out of 5">@for($s = 0; $s < 5; $s++)<i class="fa-solid fa-star"></i>@endfor</span><small>{{ $testimonials->count() }} reviews</small></div>
                </div>
                <p class="tq-intro">{{ Website::text('home.testi.intro') }}</p>
            </div>
            @foreach($testimonials as $t)
                <figure class="tq-slide">
                    <blockquote>“{{ \App\Support\WebHtml::text($t->body ?: $t->excerpt, 260) }}”</blockquote>
                    <figcaption class="tq-who">
                        @if($t->cover)<img class="tq-av" src="{{ $t->coverUrl() }}" alt="" loading="lazy">@else<span class="tq-av">{{ mb_substr($t->meta('name') ?: $t->title, 0, 1) }}</span>@endif
                        <h4>{{ $t->meta('name') ?: $t->title }}<span>{{ $t->meta('role') ?: ($t->meta('name') && $t->meta('name') !== $t->title ? $t->title : 'Chisel & Wood client') }}</span></h4>
                    </figcaption>
                </figure>
            @endforeach
            <div class="tq-foot">
                <span class="tq-count"></span>
                <div class="tnav"><button class="tq-nav" type="button" data-tq-dir="-1" aria-label="Previous review"><i class="fa-solid fa-arrow-left"></i></button><button class="tq-nav" type="button" data-tq-dir="1" aria-label="Next review"><i class="fa-solid fa-arrow-right"></i></button></div>
            </div>
        </div>
    </div>
</section>
@endif

{{-- partner logos, right below the testimonials --}}
@include('web.partials.sections', ['only' => ['partners']])

{{-- 9. FAQ: numbered accordion + "still have questions" card --}}
@if($faqs)
<section class="section v5-faq">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => Website::text('home.faq.tag'), 'title' => Website::text('home.faq.title')])
        <div class="v5-faq-grid">
            <div class="v5-faq-list" data-faq>
                @foreach($faqs as $i => $faq) @php $q = $faq['q']; $a = $faq['a'] ?? ''; @endphp
                    <div class="v5-faq-item {{ $i === 0 ? 'open' : '' }}" data-anim="up">
                        <button type="button" aria-expanded="{{ $i === 0 ? 'true' : 'false' }}" aria-controls="faq-{{ $i }}"><span>{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span> {{ $q }}<i aria-hidden="true"></i></button>
                        <div class="v5-faq-a" id="faq-{{ $i }}" role="region"><p>{{ $a }}</p></div>
                    </div>
                @endforeach
            </div>
            <aside class="v5-faq-card" data-anim="right">
                <div class="v5-faq-img"><img src="{{ Website::img(Website::blocks('home.faq.card_image'), 'consult.jpg') }}" alt="" loading="lazy"></div>
                <h3>{{ Website::text('home.faq.card_title') }}</h3>
                <p>{{ Website::text('home.faq.card_text') }}</p>
                <a class="link" href="{{ route('web.contact') }}" style="margin-top:14px">Contact us <i class="fa-solid fa-arrow-right"></i></a>
            </aside>
        </div>
    </div>
</section>
@endif

{{-- WordPress: "Download interior guide" (the old site had no file behind the button, so a designer sends it) --}}
<section class="section tight v5-guide">
    <div class="wrap">
        <div class="v5-guide-box" data-anim="up">
            <span class="v5-guide-ico" aria-hidden="true"><i class="fa-regular fa-file-lines"></i></span>
            <div>
                <h2>Download <span class="hl">interior guide</span></h2>
                <p>Don't forget to consider these fundamental design guidelines before you start interior designing!</p>
            </div>
            <a class="btn btn-gold" href="{{ route('web.get-a-quote') }}" data-consult="Interior guide request">Get the guide <i class="arr fa-solid fa-arrow-right"></i></a>
        </div>
    </div>
</section>

{{-- 10. call to action --}}
<section class="v5-cta">
    <img class="v5-cta-bg" src="{{ Website::img(Website::blocks('home.cta.image'), 'furniture.jpg') }}" alt="" loading="lazy">
    <div class="wrap">
        <span class="tag" data-anim="up">{{ Website::text('home.cta.tag') }}</span>
        <h2 data-anim="up" style="--d:.1s">{!! Website::heading('home.cta.title') !!}</h2>
        <a class="v5-cta-btn" href="{{ route('web.get-a-quote') }}" data-consult="Dream project" data-anim="zoom" style="--d:.2s">{{ Website::text('home.cta.button') }}</a>
    </div>
</section>

{{-- 11. latest collections (article layout: one large card + two side cards) --}}
@if($latest->count())
<section class="section v5-blog">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => $posts->count() ? 'From the blog' : Website::text('home.latest.tag'), 'title' => $posts->count() ? 'Take a look at our *latest blog* & articles' : Website::text('home.latest.title')])
        <div class="v5-blog-grid">
            @foreach($latest as $i => $e)
                <a class="v5-post {{ $i === 0 ? 'big' : '' }}" href="{{ $e->url() }}" data-anim="{{ $i === 0 ? 'left' : 'right' }}" style="--d: {{ $i * .1 }}s">
                    <div class="v5-post-img">@if($e->coverUrl())<img src="{{ $e->coverUrl() }}" alt="{{ $e->title }}" loading="lazy">@endif<span class="pill">{{ $e->category ?: $e->label() }}</span></div>
                    <div class="v5-post-text">
                        <small>{{ optional($e->published_at)->format('M d, Y') }} · Chisel &amp; Wood</small>
                        <h3>{{ $e->title }}</h3>
                        <p>{{ $e->summary(120) }}</p>
                    </div>
                </a>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- 12. newsletter-style call-back --}}
<section class="section v5-news sk sk-city">
    <div class="wrap">
        <div class="center">
            <span class="tag" data-anim="up">{{ Website::text('home.news.tag') }}</span>
            <h2 data-anim="up" style="--d:.1s;margin-top:18px">{!! Website::heading('home.news.title') !!}</h2>
            <p data-anim="up" style="max-width:560px;margin:0 auto">{{ Website::text('home.news.text') }}</p>
        </div>
        @if($nlSent)
            <div class="alert alert-ok" role="status" style="max-width:560px;margin:30px auto 0;justify-content:center"><i class="fa-solid fa-circle-check"></i> {{ session('enquiry_sent') }}</div>
        @else
            <form class="v5-news-form" method="POST" action="{{ route('web.enquiry') }}" data-anim="up" novalidate>
                @csrf
                <input type="hidden" name="form" value="quote"><input type="hidden" name="subject" value="Home page call-back"><input type="hidden" name="_t" value="">
                <div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
                <input name="name" placeholder="Your name" aria-label="Your name" required autocomplete="name" value="{{ $nlMine ? old('name') : '' }}">
                <input name="phone" type="tel" placeholder="Phone number" aria-label="Phone number" required autocomplete="tel" value="{{ $nlMine ? old('phone') : '' }}">
                <button type="submit" aria-label="Request a call back"><i class="fa-solid fa-arrow-right"></i></button>
                @if($nlMine && $errors->any())<p class="v5-news-err" role="alert">{{ $errors->first() }}</p>@endif
            </form>
        @endif
    </div>
</section>
