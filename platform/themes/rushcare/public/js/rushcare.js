/* Rush Care storefront interactions. No dependencies beyond what the page
   already loads; every effect respects prefers-reduced-motion. */
(function () {
  'use strict';

  var doc = document.documentElement;
  doc.classList.add('rc-js');
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function $all(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

  /* ---- toasts: front-ecommerce.js reports through window.Theme ---- */
  var toastEl = document.querySelector('[data-rc-toast]');
  var toastTimer;
  function toast(message, isError) {
    if (!toastEl || !message) return;
    toastEl.textContent = message;
    toastEl.hidden = false;
    toastEl.classList.toggle('is-error', !!isError);
    toastEl.classList.remove('is-show');
    void toastEl.offsetWidth;
    toastEl.classList.add('is-show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { toastEl.hidden = true; }, 2700);
  }
  window.Theme = window.Theme || {};
  window.Theme.showSuccess = function (m) { toast(m, false); };
  window.Theme.showError = function (m) { toast(m, true); };
  window.Theme.handleError = function (xhr) {
    var msg = (xhr && xhr.responseJSON && (xhr.responseJSON.message || (xhr.responseJSON.errors && Object.values(xhr.responseJSON.errors)[0]))) || 'Something went wrong. Please try again.';
    toast(Array.isArray(msg) ? msg[0] : msg, true);
  };

  /* ---- cart badge bump ---- */
  document.addEventListener('ecommerce.cart.added', function () {
    $all('.rc-cart-count').forEach(function (el) {
      el.classList.remove('is-bump'); void el.offsetWidth; el.classList.add('is-bump');
    });
  });

  /* ---- header shadow on scroll ---- */
  var header = document.querySelector('[data-rc-header]');
  if (header) {
    var onScroll = function () { header.classList.toggle('is-scrolled', window.scrollY > 8); };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }

  /* ---- drawer ---- */
  var drawer = document.querySelector('[data-rc-drawer]');
  var lastFocus = null;
  function openDrawer() {
    if (!drawer) return;
    lastFocus = document.activeElement;
    drawer.hidden = false;
    requestAnimationFrame(function () { drawer.classList.add('is-open'); });
    document.body.style.overflow = 'hidden';
    var first = drawer.querySelector('button, a');
    if (first) first.focus();
  }
  function closeDrawer() {
    if (!drawer || drawer.hidden) return;
    drawer.classList.remove('is-open');
    document.body.style.overflow = '';
    setTimeout(function () { drawer.hidden = true; }, reduce ? 0 : 320);
    if (lastFocus) lastFocus.focus();
  }
  $all('[data-rc-drawer-open]').forEach(function (b) { b.addEventListener('click', openDrawer); });
  $all('[data-rc-drawer-close]').forEach(function (b) { b.addEventListener('click', closeDrawer); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeDrawer();
    if (e.key === 'Tab' && drawer && !drawer.hidden) {
      var f = $all('a[href], button:not([disabled])', drawer);
      if (!f.length) return;
      if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
      else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
    }
  });

  /* ---- hero carousel ---- */
  $all('[data-rc-carousel]').forEach(function (root) {
    var slides = $all('[data-rc-slide]', root);
    var dots = $all('[data-rc-dot]', root);
    if (slides.length < 2) return;
    var i = 0;

    function show(n) {
      i = (n + slides.length) % slides.length;
      slides.forEach(function (s, k) {
        var on = k === i;
        s.classList.toggle('is-active', on);
        s.setAttribute('aria-hidden', on ? 'false' : 'true');
        $all('a, button', s).forEach(function (el) { if (on) el.removeAttribute('tabindex'); else el.setAttribute('tabindex', '-1'); });
      });
      dots.forEach(function (d, k) {
        d.classList.toggle('is-active', k === i);
        d.setAttribute('aria-selected', k === i ? 'true' : 'false');
      });
    }

    dots.forEach(function (d) { d.addEventListener('click', function () { show(+d.getAttribute('data-rc-dot')); }); });

    var x0 = null;
    root.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
    root.addEventListener('touchend', function (e) {
      if (x0 === null) return;
      var dx = e.changedTouches[0].clientX - x0;
      if (Math.abs(dx) > 40) { show(i + (dx < 0 ? 1 : -1)); }
      x0 = null;
    });
    // No auto-rotation: slides change only when the visitor swipes or picks a dot
    // (auto-advancing content needs a pause control; hiding slides on a timer hurt phones).
    root.classList.add('is-paused');
  });

  /* ---- product rails ---- */
  $all('[data-rc-rail]').forEach(function (rail) {
    var section = rail.closest('section');
    var prev = section && section.querySelector('[data-rc-rail-prev]');
    var next = section && section.querySelector('[data-rc-rail-next]');
    function update() {
      if (prev) prev.disabled = rail.scrollLeft <= 4;
      if (next) next.disabled = rail.scrollLeft + rail.clientWidth >= rail.scrollWidth - 4;
    }
    function go(dir) { rail.scrollBy({ left: dir * rail.clientWidth * 0.9, behavior: reduce ? 'auto' : 'smooth' }); }
    if (prev) prev.addEventListener('click', function () { go(-1); });
    if (next) next.addEventListener('click', function () { go(1); });
    rail.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    update();
  });

  /* ---- scroll rows: mark which edge hides more items (CSS fades it) ---- */
  $all('.rc-catnav__inner, .rc-chips').forEach(function (row) {
    function edges() {
      var max = row.scrollWidth - row.clientWidth;
      row.classList.toggle('has-more-start', row.scrollLeft > 2);
      row.classList.toggle('has-more-end', row.scrollLeft < max - 2);
    }
    var active = row.querySelector('.is-active');
    if (active && active.offsetLeft + active.offsetWidth > row.clientWidth) {
      row.scrollLeft = active.offsetLeft - (row.clientWidth - active.offsetWidth) / 2; // keep the current chip in view
    }
    row.addEventListener('scroll', edges, { passive: true });
    window.addEventListener('resize', edges);
    edges();
  });

  /* ---- reveal on scroll (with per-group stagger) ---- */
  var revealEls = $all('[data-rc-reveal]');
  var stepEls = $all('[data-rc-steps]');
  if ('IntersectionObserver' in window && !reduce) {
    revealEls.forEach(function (el) {
      var siblings = el.parentElement ? $all(':scope > [data-rc-reveal]', el.parentElement) : [];
      var idx = siblings.indexOf(el);
      if (idx > 0) el.style.setProperty('--rc-stagger', Math.min(idx, 8));
    });
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); }
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
    revealEls.concat(stepEls).forEach(function (el) { io.observe(el); });
  } else {
    revealEls.concat(stepEls).forEach(function (el) { el.classList.add('is-in'); });
  }


  /* ---- mega menu (desktop). Mouse: hover with intent delays. Keyboard: ArrowDown
     opens and moves focus in, Escape closes and returns focus. Touch: plain links. ---- */
  (function () {
    var root = document.querySelector('[data-rc-mega-root]');
    var scrim = document.querySelector('[data-rc-mega-scrim]');
    var header = document.querySelector('[data-rc-header]');
    if (!root || !header) return;
    var triggers = $all('[data-rc-mega-trigger]');
    var desktop = window.matchMedia('(min-width: 992px)');
    var current = null, openTimer, closeTimer;

    function panelFor(id) { return root.querySelector('[data-rc-mega-panel="' + id + '"]'); }

    function show(id) {
      clearTimeout(closeTimer);
      if (!desktop.matches || current === id || !panelFor(id)) return;
      var swapping = current !== null;
      root.classList.toggle('is-swapping', swapping);
      $all('[data-rc-mega-panel]', root).forEach(function (p) { p.hidden = p !== panelFor(id); });
      triggers.forEach(function (t) { t.setAttribute('aria-expanded', String(t.getAttribute('data-rc-mega-trigger') === id)); });
      current = id;
      if (!swapping) {
        root.hidden = false; if (scrim) scrim.hidden = false;
        void root.offsetWidth;
        root.classList.add('is-open'); if (scrim) scrim.classList.add('is-open');
      }
    }

    function hide(focusBack) {
      clearTimeout(openTimer); clearTimeout(closeTimer);
      if (current === null) return;
      var trigger = document.querySelector('[data-rc-mega-trigger="' + current + '"]');
      current = null;
      triggers.forEach(function (t) { t.setAttribute('aria-expanded', 'false'); });
      root.classList.remove('is-open', 'is-swapping'); if (scrim) scrim.classList.remove('is-open');
      setTimeout(function () { if (current === null) { root.hidden = true; if (scrim) scrim.hidden = true; } }, reduce ? 0 : 260);
      if (focusBack && trigger) trigger.focus();
    }

    function scheduleClose() { clearTimeout(openTimer); clearTimeout(closeTimer); closeTimer = setTimeout(function () { hide(false); }, 220); }

    triggers.forEach(function (t) {
      var id = t.getAttribute('data-rc-mega-trigger');
      t.addEventListener('pointerenter', function (e) {
        if (e.pointerType !== 'mouse') return;
        clearTimeout(closeTimer); clearTimeout(openTimer);
        // Small delay on first open so sweeping the mouse across the bar doesn't flash the menu.
        openTimer = setTimeout(function () { show(id); }, current === null ? 120 : 0);
      });
      t.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse') scheduleClose(); });
      t.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown') {
          e.preventDefault(); show(id);
          var first = panelFor(id) && panelFor(id).querySelector('a');
          if (first) first.focus();
        }
      });
    });

    root.addEventListener('pointerenter', function () { clearTimeout(closeTimer); });
    root.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse') scheduleClose(); });
    root.addEventListener('focusout', function (e) {
      if (!root.contains(e.relatedTarget) && !(e.relatedTarget && e.relatedTarget.hasAttribute && e.relatedTarget.hasAttribute('data-rc-mega-trigger'))) hide(false);
    });
    if (scrim) scrim.addEventListener('pointerdown', function () { hide(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && current !== null) hide(true); });
    window.addEventListener('scroll', function () { if (current !== null) hide(false); }, { passive: true });
    if (desktop.addEventListener) desktop.addEventListener('change', function () { if (!desktop.matches) hide(false); });
  })();
})();
