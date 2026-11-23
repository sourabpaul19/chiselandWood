<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <!-- <title>{{ config('app.name', 'Laravel') }}</title> -->
  <title>@yield('title', 'Office Portal')</title>
  {{-- Installable app (PWA) --}}
  <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
  <meta name="theme-color" content="#8a5a3b">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="C&amp;W OS">
  <link rel="apple-touch-icon" href="{{ asset('icons/icon-192.png') }}">
  <link rel="icon" href="{{ setting('favicon') ? asset('storage/' . setting('favicon')) : asset('build/assets/images/favicon.png') }}">{{-- Settings → Branding --}}
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
  <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
  <link rel="stylesheet" href="{{ asset('build/assets/css/style.css') }}?v={{ filemtime(public_path('build/assets/css/style.css')) }}">
  <link rel="stylesheet" href="{{ asset('build/assets/css/responsive.css') }}?v={{ filemtime(public_path('build/assets/css/responsive.css')) }}">
  <link rel="stylesheet" href="{{ asset('build/assets/css/theme.css') }}?v={{ filemtime(public_path('build/assets/css/theme.css')) }}">
  <link rel="stylesheet" href="{{ asset('build/assets/css/insights.css') }}?v={{ filemtime(public_path('build/assets/css/insights.css')) }}">
  <link rel="stylesheet" href="{{ asset('build/assets/css/os.css') }}?v={{ filemtime(public_path('build/assets/css/os.css')) }}">
  <style>
    .card {
      border: none;
      border-radius: 10px;
      box-shadow: 0 4px 12px rgba(0,0,0,0.05);
      transition: all 0.3s ease;
    }
    .stat-icon { font-size: 2rem; opacity: 0.9; }
    .section-divider {
      border-bottom: 1px solid #e9ecef;
      margin: 2rem 0 1rem;
      padding-bottom: .5rem;
    }
  </style>
  @stack('styles')
</head>
<body>
<main>
    @yield('body')
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="{{ asset('build/assets/js/custom.js') }}" defer></script>
{{-- Bootstrap is loaded once, above. A second copy registered every dropdown twice, so menus (e.g. the notification bell) opened and closed on the same click. --}}
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="{{ asset('build/assets/js/insights.js') }}?v={{ filemtime(public_path('build/assets/js/insights.js')) }}"></script>

<script>
function confirmDelete(id) {
    if (confirm('Move this record to the trash? You can restore it from the Trash list later.')) {
        document.getElementById('delete-form-' + id).submit();
    }
}

// Any table not already inside a scrolling box gets one, so a wide table scrolls on its own instead of pushing the page sideways.
(function () {
    document.querySelectorAll('.content_area table').forEach(function (t) {
        for (var p = t.parentElement; p && !p.classList.contains('content_area'); p = p.parentElement) {
            var o = getComputedStyle(p).overflowX;
            if (o === 'auto' || o === 'scroll' || p.classList.contains('modal-body') || p.classList.contains('dropdown-menu')) return;
        }
        var w = document.createElement('div'), cs = getComputedStyle(t);
        w.className = 'table-scroll';
        // the table's own outer spacing moves to the wrapper, so the gap to the next block stays outside the scroll box
        w.style.marginTop = cs.marginTop; w.style.marginBottom = cs.marginBottom;
        t.parentNode.insertBefore(w, t);
        w.appendChild(t);
        t.style.marginTop = '0'; t.style.marginBottom = '0';
    });
})();

// Highlight the current page in the sidebar (works even if jQuery fails to load).
(function () {
    // Shared lead / task pages live outside /admin - highlight their admin menu section.
    // Works at the domain root or in a sub-folder (e.g. /portal/public).
    var base = {!! json_encode(rtrim(parse_url(url('/'), PHP_URL_PATH) ?? '', '/')) !!};
    var rel = location.pathname.indexOf(base) === 0 ? location.pathname.slice(base.length) : location.pathname;
    var path = base + rel.replace(/^\/leads\/\d+.*/, '/admin/leads').replace(/^\/tasks\/\d+.*/, '/admin/tasks');
    var here = location.origin + path;
    var best = null, bestLen = 0;
    document.querySelectorAll('aside .sub_menu a[href], aside .side_menu > li > a[href]').forEach(function (a) {
        var raw = a.getAttribute('href') || '';
        if (raw === '' || raw.charAt(0) === '#' || raw.indexOf('javascript:') === 0) return; // menu toggles, not pages
        var href = a.href.split('#')[0].split('?')[0];
        if (!href || href === location.origin + '/' || href === location.origin + base + '/' || href === location.origin + base) return;
        if ((here === href || here.indexOf(href + '/') === 0) && href.length > bestLen) { best = a; bestLen = href.length; }
    });
    if (!best) return;
    var li = best.closest('li');
    if (best.closest('.sub_menu')) {
        li.classList.add('is-current');
        best.setAttribute('aria-current', 'page');
        var parent = best.closest('.sub_menu').closest('li');
        if (parent) parent.classList.add('active');
    } else if (li) {
        li.classList.add('active');
    }
})();
</script>
@stack('scripts')
<script>
// Phase 8: links that change data (data-method="post") are sent as a CSRF-protected POST, never a GET.
document.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-method]');
    if (!a || e.defaultPrevented) return;      // an inline confirm() that was cancelled stops here
    e.preventDefault();
    var f = document.createElement('form');
    f.method = 'POST'; f.action = a.href; f.style.display = 'none';
    f.innerHTML = '<input type="hidden" name="_token" value="' + document.querySelector('meta[name=csrf-token]').content + '">';
    document.body.appendChild(f); HTMLFormElement.prototype.submit.call(f);
});
</script>
<script>if ('serviceWorker' in navigator) { window.addEventListener('load', () => navigator.serviceWorker.register('{{ asset('sw.js') }}').catch(() => {})); }</script>
</body>
</html>
