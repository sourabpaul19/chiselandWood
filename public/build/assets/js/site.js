/* Chisel & Wood public website - behaviour (no dependencies). */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // header turns solid after the hero; back-to-top appears
  var header = $('.site-header'), top = $('.to-top');
  var onScroll = function () {
    var y = window.scrollY;
    if (header) header.classList.toggle('is-solid', y > 60);
    if (top) top.classList.toggle('show', y > 700);
  };
  window.addEventListener('scroll', onScroll, { passive: true }); onScroll();
  if (top) top.addEventListener('click', function () { window.scrollTo({ top: 0 }); });

  // off-canvas panel
  var panel = $('#panel');
  var setPanel = function (open) {
    if (!panel) return;
    panel.classList.toggle('open', open); panel.setAttribute('aria-hidden', open ? 'false' : 'true');
    document.body.style.overflow = open ? 'hidden' : '';
    if (open) { var c = $('.panel-close', panel); if (c) c.focus(); }
  };
  $$('[data-panel]').forEach(function (b) { b.addEventListener('click', function () { setPanel(!panel.classList.contains('open')); }); });
  if (panel) $('.panel-bg', panel).addEventListener('click', function () { setPanel(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && panel && panel.classList.contains('open')) setPanel(false); });

  // dropdowns also open on click (touch)
  $$('.dd > button').forEach(function (b) {
    b.addEventListener('click', function (e) {
      e.stopPropagation();
      var dd = b.parentElement, open = !dd.classList.contains('open');
      $$('.dd.open').forEach(function (d) { d.classList.remove('open'); });
      dd.classList.toggle('open', open); b.setAttribute('aria-expanded', open);
    });
  });
  document.addEventListener('click', function () { $$('.dd.open').forEach(function (d) { d.classList.remove('open'); }); });

  // hero slider
  var slides = $$('.hero .slide'), dots = $$('.hero-dots button'), cur = 0, timer;
  var show = function (k) {
    if (!slides.length) return;
    slides[cur].classList.remove('on'); if (dots[cur]) dots[cur].classList.remove('on');
    cur = (k + slides.length) % slides.length;
    slides[cur].classList.add('on'); if (dots[cur]) dots[cur].classList.add('on');
  };
  var auto = function () { clearInterval(timer); if (slides.length > 1 && !reduce) timer = setInterval(function () { show(cur + 1); }, 7000); };
  dots.forEach(function (d, k) { d.addEventListener('click', function () { show(k); auto(); }); });
  auto();

  // scroll-in motion; children of [data-stagger] get increasing delays
  $$('[data-stagger]').forEach(function (g) {
    $$(':scope > *', g).forEach(function (el, k) {
      if (!el.hasAttribute('data-anim')) el.setAttribute('data-anim', g.getAttribute('data-stagger') || 'up');
      el.style.setProperty('--d', (k % 6) * 0.12 + 's');
    });
  });
  var targets = $$('[data-anim], .reveal-img');
  if ('IntersectionObserver' in window && !reduce) {
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
    }, { rootMargin: '0px 0px -10% 0px', threshold: 0.05 });
    targets.forEach(function (el) { io.observe(el); });
  } else { targets.forEach(function (el) { el.classList.add('in'); }); }

  // counters: data-count="50000" data-suffix="+"
  $$('[data-count]').forEach(function (el) {
    var n = parseInt(el.getAttribute('data-count'), 10), suf = el.getAttribute('data-suffix') || '';
    var fmt = function (v) { return v.toLocaleString('en-IN') + suf; };
    if (!n || reduce || !('IntersectionObserver' in window)) { el.textContent = fmt(n || 0); return; }
    el.textContent = fmt(0);
    var ob = new IntersectionObserver(function (es) {
      if (!es[0].isIntersecting) return; ob.disconnect();
      var t0 = performance.now();
      (function tick(t) { var p = Math.min(1, (t - t0) / 1600); el.textContent = fmt(Math.round(n * (1 - Math.pow(1 - p, 3)))); if (p < 1) requestAnimationFrame(tick); })(t0);
    });
    ob.observe(el);
  });

  // hover lists that swap an image: services ([data-swap] list + [data-swap-media]) and team
  $$('[data-swap]').forEach(function (list) {
    var media = $$('#' + list.getAttribute('data-swap') + ' img'), cap = $('#' + list.getAttribute('data-swap') + ' .cap'), items = $$(':scope > li', list);
    var pick = function (k) {
      items.forEach(function (li, j) { li.classList.toggle('on', j === k); });
      media.forEach(function (im, j) { im.classList.toggle('on', j === k); });
      if (cap && items[k]) cap.textContent = items[k].getAttribute('data-cap') || '';
    };
    items.forEach(function (li, k) { li.addEventListener('mouseenter', function () { pick(k); }); li.addEventListener('focusin', function () { pick(k); }); li.addEventListener('click', function () { pick(k); }); });
    pick(0);
  });

  // testimonial slider arrows
  $$('[data-slider]').forEach(function (s) {
    var track = $('.ttrack', s);
    $$('[data-dir]', s).forEach(function (b) {
      b.addEventListener('click', function () { track.scrollBy({ left: (track.clientWidth / 1.5) * parseInt(b.getAttribute('data-dir'), 10) }); });
    });
  });

  // tabs
  $$('[data-tabs]').forEach(function (t) {
    var btns = $$('.tabs button', t), panes = $$('.tabpane', t);
    btns.forEach(function (b, k) { b.addEventListener('click', function () {
      btns.forEach(function (x, j) { x.classList.toggle('on', j === k); x.setAttribute('aria-selected', j === k); });
      panes.forEach(function (p, j) { p.classList.toggle('on', j === k); });
    }); });
  });

  // consultation dialog
  var dlg = $('#consult');
  $$('[data-consult]').forEach(function (b) {
    b.addEventListener('click', function (e) {
      if (!dlg || !dlg.showModal) return; e.preventDefault(); setPanel(false);
      var s = $('input[name=subject]', dlg); if (s) s.value = b.getAttribute('data-consult') || '';
      dlg.showModal();
    });
  });
  if (dlg) dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });

  // gallery lightbox
  var lb = $('#lb');
  if (lb) {
    var imgs = [], at = 0, view = $('img', lb);
    var go = function (k) { at = (k + imgs.length) % imgs.length; view.src = imgs[at]; };
    $$('[data-lb]').forEach(function (a, k, all) {
      a.addEventListener('click', function (e) {
        e.preventDefault();
        imgs = all.filter(function (x) { return x.getAttribute('data-lb') === a.getAttribute('data-lb'); }).map(function (x) { return x.href; });
        go(imgs.indexOf(a.href)); lb.classList.add('open'); $('.x', lb).focus();
      });
    });
    $('.x', lb).onclick = function () { lb.classList.remove('open'); };
    $('.prev', lb).onclick = function () { go(at - 1); };
    $('.next', lb).onclick = function () { go(at + 1); };
    document.addEventListener('keydown', function (e) {
      if (!lb.classList.contains('open')) return;
      if (e.key === 'Escape') lb.classList.remove('open'); if (e.key === 'ArrowLeft') go(at - 1); if (e.key === 'ArrowRight') go(at + 1);
    });
  }

  // partner form: category list follows the kind
  $$('[data-partner-kind]').forEach(function (r) {
    r.addEventListener('change', function () {
      $$('[data-partner-cats]').forEach(function (s) { var on = s.getAttribute('data-partner-cats') === r.value; s.hidden = !on; $('select', s).disabled = !on; });
    });
  });

  // stamp forms with the time they were shown (bots fill instantly)
  $$('input[name=_t]').forEach(function (i) { i.value = Math.floor(Date.now() / 1000); });

  // estimator wizard
  var est = $('[data-estimator]');
  if (est) {
    var panes = $$('.est-pane', est), marks = $$('.est-steps li'), step = 0;
    var goStep = function (k) {
      step = k;
      panes.forEach(function (p, j) { p.classList.toggle('on', j === k); });
      marks.forEach(function (m, j) { m.classList.toggle('on', j === k); m.classList.toggle('done', j < k); });
      var y = est.getBoundingClientRect().top + window.scrollY - 110; if (window.scrollY > y) window.scrollTo({ top: y });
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
    est.addEventListener('change', function (e) { var g = e.target.closest('[data-need]'); if (g) { var er = $('.err', g); if (er) er.hidden = true; } });
    $$('[data-next]', est).forEach(function (b) { b.addEventListener('click', function () { if (valid(panes[step])) goStep(step + 1); }); });
    $$('[data-prev]', est).forEach(function (b) { b.addEventListener('click', function () { goStep(step - 1); }); });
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
      $$('button', c).forEach(function (b) { b.addEventListener('click', function () {
        var v = Math.max(0, Math.min(6, (parseInt(inp.value, 10) || 0) + parseInt(b.getAttribute('data-d'), 10))); inp.value = v; out.textContent = v;
      }); });
    });
    goStep(0);
  }
})();

/* testimonial rotator ([data-tq]) and edge-to-edge project slider ([data-car]) */
(function () {
  'use strict';
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  $$('[data-tq]').forEach(function (box) {
    var slides = $$('.tq-slide', box), cnt = box.querySelector('.tq-count'), at = 0, timer;
    if (!slides.length) return;
    var go = function (k) {
      slides[at].classList.remove('on'); at = (k + slides.length) % slides.length; slides[at].classList.add('on');
      if (cnt) cnt.textContent = String(at + 1).padStart(2, '0') + ' / ' + String(slides.length).padStart(2, '0');
    };
    var auto = function () { clearInterval(timer); if (slides.length > 1 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) timer = setInterval(function () { go(at + 1); }, 6500); };
    $$('[data-tq-dir]', box).forEach(function (b) { b.addEventListener('click', function () { go(at + parseInt(b.getAttribute('data-tq-dir'), 10)); auto(); }); });
    go(0); auto();
  });
  $$('[data-car]').forEach(function (wrap) {
    var track = wrap.querySelector('.pcar');
    $$('[data-car-dir]', wrap).forEach(function (b) {
      b.addEventListener('click', function () { var card = track.children[0]; track.scrollBy({ left: (card ? card.getBoundingClientRect().width + 24 : 300) * parseInt(b.getAttribute('data-car-dir'), 10) }); });
    });
    // drag to scroll with a mouse
    var down = false, sx = 0, sl = 0, moved = false;
    track.addEventListener('mousedown', function (e) { down = true; moved = false; sx = e.pageX; sl = track.scrollLeft; track.style.scrollSnapType = 'none'; });
    window.addEventListener('mouseup', function () { if (down) { down = false; track.style.scrollSnapType = ''; } });
    track.addEventListener('mousemove', function (e) { if (!down) return; var d = e.pageX - sx; if (Math.abs(d) > 5) moved = true; track.scrollLeft = sl - d; });
    track.addEventListener('click', function (e) { if (moved) { e.preventDefault(); moved = false; } }, true);
  });
})();

/* services list: a photo follows the cursor ([data-reveal]); FAQ accordion ([data-faq]) */
(function () {
  'use strict';
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  $$('[data-reveal]').forEach(function (list) {
    var box = list.querySelector('.v5-reveal'), img = box && box.querySelector('img');
    if (!box || !window.matchMedia('(hover: hover) and (min-width: 993px)').matches) return;
    var x = 0, y = 0, tx = 0, ty = 0, raf = null;
    var loop = function () {
      x += (tx - x) * 0.18; y += (ty - y) * 0.18;
      box.style.left = x + 'px'; box.style.top = y + 'px';
      raf = (Math.abs(tx - x) > 0.5 || Math.abs(ty - y) > 0.5) ? requestAnimationFrame(loop) : null;
    };
    list.addEventListener('mousemove', function (e) {
      var r = list.getBoundingClientRect(); tx = e.clientX - r.left + 170; ty = e.clientY - r.top;
      if (!raf) raf = requestAnimationFrame(loop);
    });
    $$('.v5-svc', list).forEach(function (row) {
      row.addEventListener('mouseenter', function () { var src = row.getAttribute('data-img'); if (!src) return; img.src = src; box.classList.add('on'); });
      row.addEventListener('mouseleave', function () { box.classList.remove('on'); });
    });
  });
  $$('[data-faq]').forEach(function (list) {
    $$('.v5-faq-item > button', list).forEach(function (btn) {
      btn.addEventListener('click', function () {
        var item = btn.parentElement, open = !item.classList.contains('open');
        $$('.v5-faq-item', list).forEach(function (i) { i.classList.remove('open'); i.querySelector('button').setAttribute('aria-expanded', 'false'); });
        item.classList.toggle('open', open); btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    });
  });
})();
