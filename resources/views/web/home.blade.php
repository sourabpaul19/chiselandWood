@extends('web.layout')
@php use App\Support\Website; @endphp
@section('description', 'Chisel & Wood designs and builds complete interiors - modular kitchens, wardrobes, designer furniture and turnkey execution with a 25-year warranty. Book a free consultation.')

@section('content')
<section class="hero">
    <div class="hero-media" aria-hidden="true">
        <img class="on" src="{{ asset('build/assets/images/site/hero-1.jpg') }}" alt="" fetchpriority="high">
        <img src="{{ asset('build/assets/images/site/hero-2.jpg') }}" alt="" loading="lazy">
    </div>
    <div class="wrap">
        <div>
            <span class="eyebrow">Interior design · Furniture · Turnkey</span>
            <h1>{{ Website::get('web_hero_title') }}</h1>
            <p>{{ Website::get('web_hero_text') }}</p>
            <div class="hero-actions">
                <a class="btn btn-primary" href="{{ route('web.get-a-quote') }}" data-consult="Free consultation">Book a free consultation</a>
                <a class="btn btn-light" href="{{ route('web.estimator', 'home') }}"><i class="fa-solid fa-calculator"></i> Estimate my home</a>
            </div>
        </div>
        <div class="hero-card">
            <h3>Designs for every budget</h3>
            <p>Tell us about your space - a designer will call you back.</p>
            @include('web.partials.form', ['form' => 'quote', 'button' => 'Get a free quote', 'id' => 'hero', 'city' => false])
        </div>
    </div>
</section>

<section class="section tight">
    <div class="wrap">
        <div class="stats">
            <div class="stat reveal"><b data-count="{{ Website::get('web_stat_homes') }}">{{ Website::get('web_stat_homes') }}</b><span>Homes &amp; spaces delivered</span></div>
            <div class="stat reveal"><b data-count="{{ Website::get('web_stat_designers') }}">{{ Website::get('web_stat_designers') }}</b><span>In-house design experts</span></div>
            <div class="stat reveal"><b data-count="{{ Website::get('web_stat_cities') }}">{{ Website::get('web_stat_cities') }}</b><span>Cities served</span></div>
            <div class="stat reveal"><b data-count="{{ Website::get('web_stat_years') }}">{{ Website::get('web_stat_years') }}</b><span>Year warranty on our furniture</span></div>
        </div>
    </div>
</section>

<section class="section bg-cream">
    <div class="wrap">
        <div class="head">
            <div><span class="eyebrow">What we offer</span><h2>Everything your home needs, from one team</h2></div>
            <a class="link" href="{{ route('web.studio.index') }}">All design services <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="grid g3">
            @foreach([
                ['fa-kitchen-set', 'Modular kitchens & wardrobes', 'Bespoke layouts in laminate, acrylic, veneer or lacquer, with branded hardware.'],
                ['fa-couch', 'Designer furniture', 'Premium wooden and modular furniture made to fit your room and your style.'],
                ['fa-lightbulb', 'Furnishings, lighting & décor', 'Curtains, rugs, lights and accents chosen to finish every room.'],
                ['fa-paint-roller', 'Wall finishes', 'Luxury paints, textures, panelling and wallpaper applied by our own crew.'],
                ['fa-ruler-combined', 'Civil, ceiling & electrical', 'False ceilings, flooring, electrical and civil work planned with the design.'],
                ['fa-key', 'Design to handover', 'One contract, one project manager, from the first drawing to move-in day.'],
            ] as [$i, $t, $d])
                <div class="tile reveal"><i class="fa-solid {{ $i }}"></i><h3>{{ $t }}</h3><p>{{ $d }}</p></div>
            @endforeach
        </div>
    </div>
</section>

@if($studio->count())
<section class="section">
    <div class="wrap">
        <div class="head">
            <div><span class="eyebrow">Interior design studio</span><h2>Spaces designed around the way you live</h2></div>
            <a class="link" href="{{ route('web.studio.index') }}">Explore the studio <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="grid g3">@foreach($studio->take(3) as $e) @include('web.partials.card', ['e' => $e]) @endforeach</div>
    </div>
</section>
@endif

<section class="section bg-dark">
    <div class="wrap">
        <div class="head center" style="justify-content:center"><div><span class="eyebrow">How we work</span><h2 style="color:#fff">Five clear steps to your new home</h2></div></div>
        <div class="steps">
            <div class="step reveal"><h3 style="color:#fff">Meet a designer</h3><p>Share your needs, budget and floor plan - in our studio, at home or on a video call.</p></div>
            <div class="step reveal"><h3 style="color:#fff">Design &amp; estimate</h3><p>Layouts, 3D views and a detailed estimate before any work begins.</p><em>5% to book</em></div>
            <div class="step reveal"><h3 style="color:#fff">Execution begins</h3><p>Our factory and site teams start, with a single project manager for you.</p><em>50% at order</em></div>
            <div class="step reveal"><h3 style="color:#fff">Final installation</h3><p>Furniture, finishes and services installed and checked room by room.</p><em>100% at install</em></div>
            <div class="step reveal"><h3 style="color:#fff">Move in</h3><p>Handover with warranty cards - and after-sales service when you need it.</p></div>
        </div>
    </div>
</section>

@if($ideas->count())
<section class="section">
    <div class="wrap">
        <div class="head">
            <div><span class="eyebrow">Living space ideas</span><h2>Find ideas for every room</h2></div>
            <a class="link" href="{{ route('web.idea.index') }}">All ideas <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="grid g3">@foreach($ideas as $e) @include('web.partials.card', ['e' => $e]) @endforeach</div>
    </div>
</section>
@endif

<section class="section bg-cream">
    <div class="wrap split">
        <div class="reveal">
            <span class="eyebrow">Price estimator</span>
            <h2>What will my interiors cost?</h2>
            <p class="lead">Answer four quick questions about your home or kitchen and a designer will send you an approximate cost - free, within one working day.</p>
            <div class="hero-actions">
                <a class="btn btn-dark" href="{{ route('web.estimator', 'home') }}"><i class="fa-solid fa-house"></i> Full home</a>
                <a class="btn btn-ghost" href="{{ route('web.estimator', 'kitchen') }}"><i class="fa-solid fa-kitchen-set"></i> Kitchen</a>
            </div>
        </div>
        <div class="photo reveal"><img src="{{ asset('build/assets/images/site/materials.jpg') }}" alt="Material samples and drawings" loading="lazy"></div>
    </div>
</section>

@if($projects->count())
<section class="section">
    <div class="wrap">
        <div class="head">
            <div><span class="eyebrow">Portfolio</span><h2>Recently delivered</h2></div>
            <a class="link" href="{{ route('web.project.index') }}">See the portfolio <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="grid g3">@foreach($projects->take(3) as $e) @include('web.partials.card', ['e' => $e]) @endforeach</div>
    </div>
</section>
@endif

<section class="section">
    <div class="wrap split wide-l">
        <div class="photo reveal"><img src="{{ asset('build/assets/images/site/video-call.jpg') }}" alt="Design consultation on a video call" loading="lazy"></div>
        <div class="reveal">
            <span class="eyebrow">Staying indoors?</span>
            <h2>Design consultation over a video call</h2>
            <p class="lead">Finalise layouts, 3D views, estimates and drawings before site work begins - all from home.</p>
            <ul class="ticks"><li>Free first consultation</li><li>3D views of every room</li><li>Detailed, itemised estimate</li></ul>
            <a class="btn btn-primary" href="{{ route('web.get-a-quote') }}" data-consult="Video consultation">Book a video consultation</a>
        </div>
    </div>
</section>

@if($testimonials->count())
<section class="section bg-cream">
    <div class="wrap">
        <div class="head"><div><span class="eyebrow">Client diaries</span><h2>In our clients' words</h2></div></div>
        <div class="quotes">
            @foreach($testimonials as $t) @include('web.partials.quote', ['t' => $t]) @endforeach
        </div>
    </div>
</section>
@endif

@if($catalogues->count())
<section class="section">
    <div class="wrap">
        <div class="head">
            <div><span class="eyebrow">Catalogues</span><h2>Browse our furniture collections</h2></div>
            <a class="link" href="{{ route('web.catalogue.index') }}">All catalogues <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="grid g4">@foreach($catalogues as $e) @include('web.partials.card', ['e' => $e]) @endforeach</div>
    </div>
</section>
@endif

<section class="section tight">
    <div class="wrap">
        <div class="cta-band">
            <span class="eyebrow">Partner with us</span>
            <h2>Supplier, contractor or architect?</h2>
            <p>We work with trusted partners across materials, furniture and site services. Tell us what you do.</p>
            <div class="hero-actions"><a class="btn btn-light" href="{{ route('web.partner-with-us') }}">Become a partner</a></div>
        </div>
    </div>
</section>

@if($posts->count())
<section class="section">
    <div class="wrap">
        <div class="head"><div><span class="eyebrow">From the blog</span><h2>Ideas &amp; guides</h2></div><a class="link" href="{{ route('web.post.index') }}">All articles <i class="fa-solid fa-arrow-right"></i></a></div>
        <div class="grid g3">@foreach($posts as $e) @include('web.partials.card', ['e' => $e]) @endforeach</div>
    </div>
</section>
@endif
@endsection
