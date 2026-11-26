<?php

use App\Http\Controllers\Web\EnquiryController;
use App\Http\Controllers\Web\SiteController;
use Illuminate\Support\Facades\Route;

/*
 * Public Chisel & Wood website. No sign-in needed; content comes from Admin → Website, forms create Leads.
 */
Route::controller(SiteController::class)->group(function () {
    Route::get('/', 'home')->name('home');

    foreach (['about', 'why-us', 'partner-with-us', 'contact', 'get-a-quote', 'privacy-policy'] as $p) {
        Route::get($p, 'page')->defaults('page', $p)->name('web.' . $p);
    }

    foreach (['studio' => 'interior-design-studio', 'idea' => 'living-space-ideas', 'project' => 'portfolio', 'catalogue' => 'catalogues', 'product' => 'furniture', 'post' => 'blog'] as $type => $path) {
        Route::get($path, 'index')->defaults('type', $type)->name("web.{$type}.index");
        Route::get($path . '/{slug}', 'show')->defaults('type', $type)->where('slug', '[a-z0-9-]+')->name("web.{$type}.show");
    }

    Route::get('careers', 'careers')->name('web.careers');
    Route::get('careers/{slug}', 'job')->where('slug', '[a-z0-9-]+')->name('web.job');
    Route::get('price-estimator/{kind}', 'estimator')->whereIn('kind', ['home', 'kitchen'])->name('web.estimator');
    Route::get('sitemap.xml', 'sitemap')->name('web.sitemap');
});

Route::post('enquiry', [EnquiryController::class, 'store'])->middleware('throttle:8,1')->name('web.enquiry');
Route::post('careers/apply', [EnquiryController::class, 'apply'])->middleware('throttle:4,1')->name('web.apply');

// Old WordPress addresses keep working (search engines and shared links) - permanent redirects to the new pages.
$old = [
    'about-us' => 'about', 'why-us2' => 'why-us', 'contact-us' => 'contact', 'connect-with-us' => 'contact', 'enquiry-form' => 'get-a-quote',
    'career' => 'careers', 'blogs' => 'blog', 'our-catalouges' => 'catalogues', 'perfect-partner' => 'partner-with-us', 'collaboration-form' => 'partner-with-us',
    'home-interior-price-calculator' => 'price-estimator/home', 'kitchen-price-calculator' => 'price-estimator/kitchen',
    'sofa' => 'furniture/sofa', 'sofa-tables' => 'furniture/sofa-tables', 'sl-high-back' => 'furniture/sl-high-back', 'home' => '/',
];
foreach ($old as $from => $to) {
    Route::permanentRedirect($from, '/' . ltrim($to, '/'));
}
foreach (['our_catalogue' => 'catalogues', 'living_space_idea' => 'living-space-ideas', 'design_studio' => 'interior-design-studio', 'projects' => 'portfolio', 'jobs' => 'careers'] as $from => $to) {
    Route::get($from . '/{slug?}', fn (?string $slug = null) => redirect('/' . $to . ($slug ? '/' . $slug : ''), 301))->where('slug', '[A-Za-z0-9-]+')->name('web.legacy.' . $from);
}
