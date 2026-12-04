<?php

/*
 * Editable sections of the public website, shown in the website admin (/website-admin/sections).
 *
 * Every field key is a dot path inside the "web_blocks" setting (App\Support\Website::blocks()).
 * Field: [type, label, optional extras]
 *   type    text | textarea | html | number | bool | image | images | lines | list
 *   default value used until someone saves the section (also what the page shows meanwhile)
 *   item    for list: the fields of one row, same format
 *   help    a hint under the field
 *   fill    for list: per-row defaults for fields older rows may lack, e.g. ['text' => ['row 1', 'row 2']]
 * In headings, *words between asterisks* show in gold.
 */
return [

    /* ----------------------------- Home ----------------------------- */
    'home-banner' => ['page' => 'Home', 'label' => 'Banner slides & quote form', 'fields' => [
        'slides' => ['list', 'Slides', 'item' => [
            'eyebrow' => ['text', 'Small label'], 'title' => ['text', 'Headline'], 'text' => ['textarea', 'Text'], 'image' => ['image', 'Photo (wide, 1920px)'],
        ]],
        'home.banner.form_title' => ['text', 'Quote bar title', 'default' => 'Designs for every budget'],
        'home.banner.form_text' => ['text', 'Quote bar subtitle', 'default' => 'A designer will call you back'],
    ]],
    'home-logos' => ['page' => 'Home', 'label' => 'Partner logo strip', 'fields' => [
        'partners' => ['images', 'Logos', 'help' => 'Transparent PNG logos work best.'],
    ]],
    'home-about' => ['page' => 'Home', 'label' => 'About (3 tall photos)', 'fields' => [
        'home.about.tag' => ['text', 'Label', 'default' => 'About Chisel & Wood'],
        'home.about.title' => ['text', 'Heading', 'default' => 'We shape *interior designs, crafting* timeless and inspiring spaces'],
        'about.text' => ['textarea', 'Text'],
        'home.about.images' => ['images', 'Photos (3)', 'help' => 'Leave empty to use the first portfolio photos.'],
    ]],
    'home-counters' => ['page' => 'Home', 'label' => 'Counters', 'fields' => [
        'stats' => ['list', 'Counters', 'item' => [
            'value' => ['number', 'Number'], 'plus' => ['bool', 'Show “+”'], 'label' => ['text', 'Label'], 'text' => ['text', 'Short line'],
        ], 'fill' => ['text' => ['Homes designed and furnished by our teams.', 'Designers and craftspeople working with us.', 'Cities where we design and deliver.', 'Countries our work has reached.']]],
    ]],
    'home-services' => ['page' => 'Home', 'label' => 'Services list heading', 'fields' => [
        'home.services.tag' => ['text', 'Label', 'default' => 'Our services'],
        'home.services.title' => ['text', 'Heading', 'default' => 'Explore our *comprehensive interior design* services'],
    ], 'note' => 'The rows come from Content → Design studio services.'],
    'home-expertise' => ['page' => 'Home', 'label' => 'Our expertise (dark section)', 'fields' => [
        'home.expertise.tag' => ['text', 'Label', 'default' => 'Our expertise'],
        'home.expertise.title' => ['text', 'Heading', 'default' => 'Curating the perfect *pieces to complete* your space'],
        'home.expertise.image' => ['image', 'Top image (isometric render)'],
        'offer_steps' => ['list', 'Cards (first 4 show on the home page)', 'item' => [
            'title' => ['text', 'Title'], 'text' => ['text', 'Short line'], 'image' => ['image', 'Photo'], 'icon' => ['image', 'Icon'],
        ], 'fill' => ['text' => ['See every room laid out in 3D before a single wall is touched.', 'Furniture sized and placed for how you actually use each room.',
            'Touch and compare real finishes, laminates and fabrics first.', 'Choices planned around your budget, with an itemised estimate.',
            'Our own factory and site teams build what you approved.', 'Every room checked and handed over with warranty cards.']]],
    ]],
    'home-estimates' => ['page' => 'Home', 'label' => 'Price estimate cards', 'fields' => [
        'home.estimate.tag' => ['text', 'Label', 'default' => 'Price estimator'],
        'home.estimate.title' => ['text', 'Heading', 'default' => 'Design your *space, know* the cost'],
        'home.estimate.card_title' => ['text', 'Photo card text', 'default' => "Your dreams, *our mission, let's* make it happen."],
        'home.estimate.image' => ['image', 'Photo card image'],
        'home.estimate.plans' => ['list', 'Cards', 'item' => [
            'title' => ['text', 'Title'], 'text' => ['text', 'Text'], 'price' => ['text', 'Big word (e.g. Free)'], 'price_note' => ['text', 'Small word (e.g. estimate)'],
            'kind' => ['text', 'Estimator (home or kitchen)'], 'features' => ['lines', 'Features (one per line)'],
        ], 'default' => [
            ['title' => 'Full home', 'text' => 'An approximate cost for complete home interiors, from 1 BHK to 5 BHK.', 'price' => 'Free', 'price_note' => 'estimate', 'kind' => 'home',
                'features' => ['1 to 5 BHK homes', 'Choose the rooms to design', 'Essentials, Premium or Luxury package', 'Layouts and 3D views from a designer', 'Itemised estimate within a working day']],
            ['title' => 'Modular kitchen', 'text' => 'An approximate cost for your modular kitchen in four quick steps.', 'price' => 'Free', 'price_note' => 'estimate', 'kind' => 'kitchen',
                'features' => ['L-shaped, straight, U-shaped or parallel', 'Your own wall measurements', 'Essentials, Premium or Luxury package', 'Branded hardware and finishes', 'Itemised estimate within a working day']],
        ]],
    ]],
    'home-testimonials' => ['page' => 'Home', 'label' => 'Testimonials heading', 'fields' => [
        'home.testi.tag' => ['text', 'Label', 'default' => 'Our clients say'],
        'home.testi.title' => ['text', 'Heading', 'default' => "Here's what *warm words our clients* say"],
        'home.testi.intro' => ['text', 'Line next to the rating', 'default' => 'From concept to reality, our team turns your vision into a stunning, livable space.'],
        'home.testi.image' => ['image', 'Photo (left half)'],
    ], 'note' => 'The reviews come from Content → Testimonials.'],
    'home-faq' => ['page' => 'Home', 'label' => 'FAQ', 'fields' => [
        'home.faq.tag' => ['text', 'Label', 'default' => 'Popular queries'],
        'home.faq.title' => ['text', 'Heading', 'default' => 'Quick and clear *answers to your key* questions'],
        'home.faq.items' => ['list', 'Questions', 'item' => ['q' => ['text', 'Question'], 'a' => ['textarea', 'Answer']], 'default' => [
            ['q' => 'How does a Chisel & Wood project work?', 'a' => 'You meet a designer, we prepare layouts, 3D views and an estimate, our teams build and install, and you move in. One project manager stays with you from start to finish.'],
            ['q' => 'How do the payments work?', 'a' => 'You pay in stages as the work progresses: 5% to book your designer, 50% when execution begins and the balance at final installation.'],
            ['q' => 'Is there a warranty?', 'a' => 'Yes - 25 Years Warranty on the furniture and modular work we make, plus post-installation service whenever you need it.'],
            ['q' => 'How long does a typical project take?', 'a' => 'Most projects are delivered in 50 -60 Days from the approved design. Your designer shares a fixed schedule before work starts.'],
            ['q' => 'Can I see the design before work starts?', 'a' => 'Yes. You get layouts, 3D views and an itemised estimate to approve first - in our studio, at your home or over a video call.'],
            ['q' => 'Which cities do you work in?', 'a' => 'We design and deliver in Kolkata, New Delhi, Mumbai, Bangalore, Hydrabad, Chennai, Pune, Kanpur, Jaipur, Bhopal, Chandigarh, Lucknow and Gurgaon.'],
        ]],
        'home.faq.card_title' => ['text', 'Side card title', 'default' => 'Still looking for answers or need a chat?'],
        'home.faq.card_text' => ['textarea', 'Side card text', 'default' => 'Our team will guide you through your design process, project specifications and cost estimate.'],
        'home.faq.card_image' => ['image', 'Side card photo'],
    ]],
    'home-cta' => ['page' => 'Home', 'label' => 'Call to action', 'fields' => [
        'home.cta.tag' => ['text', 'Label', 'default' => 'Your best choice'],
        'home.cta.title' => ['text', 'Heading', 'default' => "Let's start *your new dream* project"],
        'home.cta.button' => ['text', 'Round button text', 'default' => 'Get a quote'],
        'home.cta.image' => ['image', 'Background photo'],
    ]],
    'home-latest' => ['page' => 'Home', 'label' => 'Latest collections / blog heading', 'fields' => [
        'home.latest.tag' => ['text', 'Label', 'default' => 'Latest collections'],
        'home.latest.title' => ['text', 'Heading', 'default' => 'Take a look at our *latest furniture* collections'],
    ], 'note' => 'Shows the 3 newest blog posts, or furniture & catalogues when there are no posts.'],
    'home-callback' => ['page' => 'Home', 'label' => 'Call-back form', 'fields' => [
        'home.news.tag' => ['text', 'Label', 'default' => 'Free design call'],
        'home.news.title' => ['text', 'Heading', 'default' => 'Join *our clients, start* your project'],
        'home.news.text' => ['textarea', 'Text', 'default' => 'Leave your name and number - a designer will call you back within one working day.'],
    ]],

    /* ----------------------------- Shared / company ----------------------------- */
    'tagline' => ['page' => 'Whole site', 'label' => 'Tagline (footer, banners)', 'fields' => [
        'tagline.title' => ['text', 'Tagline', 'default' => 'Luxury that defines you'],
        'tagline.sub' => ['text', 'Sub-line'],
        'tagline.text' => ['textarea', 'Short paragraph'],
    ]],
    'why' => ['page' => 'Why us / Get a quote', 'label' => 'Why Chisel & Wood', 'fields' => [
        'why' => ['list', 'Reasons', 'item' => ['title' => ['text', 'Title'], 'icon' => ['image', 'Icon']]],
    ]],
    'what-we-do' => ['page' => 'Why us', 'label' => 'What we do', 'fields' => [
        'what_we_do.text' => ['textarea', 'Text'],
        'what_we_do.items' => ['list', 'Items', 'item' => ['title' => ['text', 'Title'], 'icon' => ['image', 'Icon']]],
        'what_we_do.gallery' => ['images', 'Photos'],
    ]],
    'offer' => ['page' => 'Why us', 'label' => 'What we offer (intro)', 'fields' => [
        'offer.text' => ['textarea', 'Intro text'],
        'offer.items' => ['list', 'Offers', 'item' => ['title' => ['text', 'Title'], 'icon' => ['image', 'Icon'], 'image' => ['image', 'Photo']]],
    ]],
    'steps' => ['page' => 'Why us', 'label' => 'How we work (steps)', 'fields' => [
        'steps' => ['list', 'Steps', 'item' => ['title' => ['text', 'Title'], 'note' => ['text', 'Payment note (e.g. 5% payment)'], 'icon' => ['image', 'Icon']]],
    ]],
    'about-page' => ['page' => 'About', 'label' => 'About blocks', 'fields' => [
        'about_page' => ['list', 'Blocks', 'item' => ['title' => ['text', 'Title'], 'text' => ['textarea', 'Text'], 'image' => ['image', 'Photo']]],
        'promises' => ['list', 'Promises (dark strip)', 'item' => ['title' => ['text', 'Text'], 'icon' => ['image', 'Icon']]],
    ]],
    'solutions' => ['page' => 'About', 'label' => 'End-to-end interior solutions', 'fields' => [
        'solutions' => ['list', 'Solutions', 'item' => ['title' => ['text', 'Title'], 'image' => ['image', 'Icon']]],
    ]],
    'safe' => ['page' => 'About', 'label' => 'Design virtually', 'fields' => [
        'safe.title' => ['text', 'Heading'],
        'safe.items' => ['list', 'Cards', 'item' => ['title' => ['text', 'Title'], 'text' => ['textarea', 'Text'], 'image' => ['image', 'Icon']]],
    ]],
    'partner-types' => ['page' => 'Partner with us', 'label' => 'Partner types', 'fields' => [
        'partner_types' => ['list', 'Partner types', 'item' => ['title' => ['text', 'Title'], 'sub' => ['textarea', 'Intro'], 'text' => ['html', 'Details'], 'image' => ['image', 'Photo']]],
    ]],
    'highlights' => ['page' => 'Get a quote', 'label' => 'Design highlights (tabs)', 'fields' => [
        'highlights' => ['list', 'Tabs', 'item' => ['title' => ['text', 'Tab name'], 'images' => ['images', 'Photos']]],
    ]],
    'portfolio' => ['page' => 'Portfolio', 'label' => 'Portfolio intro & gallery', 'fields' => [
        'portfolio.title' => ['text', 'Heading'],
        'portfolio.text' => ['textarea', 'Text'],
        'portfolio.gallery' => ['images', 'Gallery photos'],
    ]],
    'careers' => ['page' => 'Careers', 'label' => 'Careers intro', 'fields' => [
        'career.text' => ['textarea', 'Intro text'],
    ]],
    'cities' => ['page' => 'Contact', 'label' => 'Cities we work in', 'fields' => [
        'cities' => ['lines', 'Cities (one per line)'],
    ]],
    'video' => ['page' => 'Other pages', 'label' => 'Video consultation band', 'fields' => [
        'video_consult.eyebrow' => ['text', 'Label'], 'video_consult.title' => ['text', 'Heading'],
        'video_consult.text' => ['textarea', 'Text'], 'video_consult.image' => ['image', 'Background photo'],
    ]],
    'estimators' => ['page' => 'Other pages', 'label' => 'Estimator cards (Why us page)', 'fields' => [
        'estimators' => ['list', 'Cards', 'item' => ['title' => ['text', 'Title'], 'text' => ['text', 'Text'], 'icon' => ['image', 'Icon'], 'link' => ['text', 'Link (e.g. price-estimator/home)']]],
    ]],
];
