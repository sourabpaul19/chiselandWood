/* Chisel & Wood public website - small, dependency-free behaviour. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  // sticky header shadow
  var header = $('.site-header');
  var onScroll = function () { if (header) header.classList.toggle('is-scrolled', window.scrollY > 10); };
  window.addEventListener('scroll', onScroll, { passive: true }); onScroll();

  // mobile drawer
  var drawer = $('#drawer');
  $$('[data-drawer]').forEach(function (b) {
    b.addEventListener('click', function () {
      var open = !drawer.classList.contains('open');
      drawer.classList.toggle('open', open);
      drawer.setAttribute('aria-hidden', open ? 'false' : 'true');
      document.body.style.overflow = open ? 'hidden' : '';
    });
  });
  if (drawer) drawer.addEventListener('click', function (e) { if (e.target === drawer) $('[data-drawer]', drawer).click(); });

  // dropdowns open on click too (touch screens)
  $$('.dd > button').forEach(function (b) {
    b.addEventListener('click', function (e) {
      e.stopPropagation();
      var dd = b.parentElement, open = !dd.classList.contains('open');
      $$('.dd.open').forEach(function (d) { d.classList.remove('open'); });
      dd.classList.toggle('open', open); b.setAttribute('aria-expanded', open);
    });
  });
  document.addEventListener('click', function () { $$('.dd.open').forEach(function (d) { d.classList.remove('open'); }); });

  // hero slideshow
  var slides = $$('.hero-media img');
  if (slides.length > 1 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    var i = 0;
    setInterval(function () { slides[i].classList.remove('on'); i = (i + 1) % slides.length; slides[i].classList.add('on'); }, 7000);
  }

  // reveal on scroll
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } }); }, { rootMargin: '0px 0px -8% 0px' });
    $$('.reveal').forEach(function (el) { io.observe(el); });
  } else { $$('.reveal').forEach(function (el) { el.classList.add('in'); }); }

  // count-up stats
  $$('[data-count]').forEach(function (el) {
    var raw = el.getAttribute('data-count'), n = parseInt(raw, 10), suffix = raw.replace(/^[0-9]+/, '');
    if (!n || !('IntersectionObserver' in window)) return;
    el.textContent = '0' + suffix;
    var ob = new IntersectionObserver(function (es) {
      if (!es[0].isIntersecting) return; ob.disconnect();
      var t0 = performance.now();
      (function tick(t) { var p = Math.min(1, (t - t0) / 1200); el.textContent = Math.round(n * (1 - Math.pow(1 - p, 3))) + suffix; if (p < 1) requestAnimationFrame(tick); })(t0);
    });
    ob.observe(el);
  });

  // consultation dialog
  var dlg = $('#consult');
  $$('[data-consult]').forEach(function (b) {
    b.addEventListener('click', function (e) {
      if (!dlg || !dlg.showModal) return; e.preventDefault();
      var s = $('input[name=subject]', dlg); if (s) s.value = b.getAttribute('data-consult') || '';
      dlg.showModal();
    });
  });
  if (dlg) dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });

  // gallery lightbox
  var lb = $('#lb');
  if (lb) {
    var imgs = [], at = 0, view = $('img', lb);
    var show = function (k) { at = (k + imgs.length) % imgs.length; view.src = imgs[at]; };
    $$('[data-lb]').forEach(function (a, k, all) {
      a.addEventListener('click', function (e) {
        e.preventDefault(); imgs = all.filter(function (x) { return x.getAttribute('data-lb') === a.getAttribute('data-lb'); }).map(function (x) { return x.href; });
        show(imgs.indexOf(a.href)); lb.classList.add('open'); $('.x', lb).focus();
      });
    });
    $('.x', lb).onclick = function () { lb.classList.remove('open'); };
    $('.prev', lb).onclick = function () { show(at - 1); };
    $('.next', lb).onclick = function () { show(at + 1); };
    document.addEventListener('keydown', function (e) {
      if (!lb.classList.contains('open')) return;
      if (e.key === 'Escape') lb.classList.remove('open'); if (e.key === 'ArrowLeft') show(at - 1); if (e.key === 'ArrowRight') show(at + 1);
    });
  }

  // partner form: category list follows the kind
  $$('[data-partner-kind]').forEach(function (r) {
    r.addEventListener('change', function () {
      $$('[data-partner-cats]').forEach(function (s) {
        var on = s.getAttribute('data-partner-cats') === r.value;
        s.hidden = !on; $('select', s).disabled = !on;
      });
    });
  });

  // stamp each form with the time it was shown (bots fill instantly)
  $$('input[name=_t]').forEach(function (i) { i.value = Math.floor(Date.now() / 1000); });

  // estimator wizard
  var est = $('[data-estimator]');
  if (est) {
    var panes = $$('.est-pane', est), marks = $$('.est-steps li'), cur = 0;
    var go = function (k) {
      cur = k;
      panes.forEach(function (p, j) { p.classList.toggle('on', j === k); });
      marks.forEach(function (m, j) { m.classList.toggle('on', j === k); m.classList.toggle('done', j < k); });
      var top = est.getBoundingClientRect().top + window.scrollY - 110; if (window.scrollY > top) window.scrollTo({ top: top });
    };
    var valid = function (pane) {
      var ok = true;
      $$('[data-need]', pane).forEach(function (g) {
        var name = g.getAttribute('data-need'), visible = !g.closest('[hidden]');
        var has = $$('[name="' + name + '"]', pane).some(function (x) { return (x.type === 'radio' ? x.checked : x.value !== '') && !x.disabled; });
        var err = $('.err', g); if (err) err.hidden = has || !visible;
        if (visible && !has) ok = false;
      });
      return ok;
    };
    est.addEventListener('change', function (e) {               // answering a question clears its "please choose" note
      var g = e.target.closest('[data-need]'); if (g) { var er = $('.err', g); if (er) er.hidden = true; }
    });
    $$('[data-next]', est).forEach(function (b) { b.addEventListener('click', function () { if (valid(panes[cur])) go(cur + 1); }); });
    $$('[data-prev]', est).forEach(function (b) { b.addEventListener('click', function () { go(cur - 1); }); });
    // conditional blocks (e.g. size for a BHK, wall sizes for a kitchen layout)
    $$('[data-show-for]', est).forEach(function (blk) {
      var src = blk.getAttribute('data-show-src');
      var sync = function () {
        var v = ($('[name="' + src + '"]:checked', est) || {}).value || '';
        var on = blk.getAttribute('data-show-for').split('|').indexOf(v) !== -1;
        blk.hidden = !on; $$('input,select', blk).forEach(function (x) { x.disabled = !on; });
      };
      $$('[name="' + src + '"]', est).forEach(function (x) { x.addEventListener('change', sync); }); sync();
    });
    $$('.counter', est).forEach(function (c) {
      var inp = $('input', c), out = $('output', c);
      $$('button', c).forEach(function (b) {
        b.addEventListener('click', function () {
          var v = Math.max(0, Math.min(6, (parseInt(inp.value, 10) || 0) + parseInt(b.getAttribute('data-d'), 10)));
          inp.value = v; out.textContent = v;
        });
      });
    });
    go(0);
  }
})();
