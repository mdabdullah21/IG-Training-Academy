/* I&G custom dropdowns: replaces the browser's plain <select> menu with a styled, keyboard-friendly list.
   The real <select> stays in the page (hidden) so forms, filters and onchange handlers keep working. */
(function () {
  'use strict';
  var uid = 0;
  var CHEVRON = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
  var CHECK = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';

  function enhance(sel) {
    if (sel.dataset.igSelect || sel.multiple || sel.size > 1 || sel.closest('[data-native-select], #wpadminbar')) return;
    sel.dataset.igSelect = '1';
    var id = 'ig-sel-' + (++uid);

    // Keep the spacing the real <select> had (e.g. the gap under its label).
    var cs = window.getComputedStyle(sel);
    var wrap = document.createElement('div');
    wrap.className = 'ig-select' + (sel.classList.contains('ig-input-field') ? ' is-field' : '');
    wrap.style.marginTop = cs.marginTop;
    wrap.style.marginBottom = cs.marginBottom;
    if (sel.style.maxWidth) wrap.style.maxWidth = sel.style.maxWidth;
    if (sel.style.width) wrap.style.width = sel.style.width;
    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(sel);
    sel.classList.add('ig-select-native');
    sel.tabIndex = -1;
    sel.setAttribute('aria-hidden', 'true');

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'ig-select-btn';
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-expanded', 'false');
    btn.setAttribute('aria-controls', id);
    var label = sel.getAttribute('aria-label') || (sel.labels && sel.labels[0] ? sel.labels[0].textContent.trim() : '');
    if (label) btn.setAttribute('aria-label', label);
    btn.innerHTML = '<span class="ig-select-value"></span><span class="ig-select-chev">' + CHEVRON + '</span>';
    wrap.appendChild(btn);

    var list = document.createElement('ul');
    list.className = 'ig-select-list';
    list.id = id;
    list.setAttribute('role', 'listbox');
    list.tabIndex = -1;
    wrap.appendChild(list);

    var active = -1, typed = '', typedTimer;

    function opts() { return Array.prototype.filter.call(sel.options, function (o) { return !o.hidden; }); }
    function build() {
      list.innerHTML = '';
      opts().forEach(function (o, i) {
        var li = document.createElement('li');
        li.setAttribute('role', 'option');
        li.id = id + '-' + i;
        li.dataset.index = String(o.index);
        li.className = 'ig-select-opt' + (o.disabled ? ' is-disabled' : '');
        li.setAttribute('aria-selected', o.selected ? 'true' : 'false');
        li.innerHTML = '<span></span>' + CHECK;
        li.firstChild.textContent = o.textContent;
        li.addEventListener('mousedown', function (e) { e.preventDefault(); });
        li.addEventListener('click', function () { if (!o.disabled) choose(o.index); });
        li.addEventListener('mousemove', function () { setActive(i); });
        list.appendChild(li);
      });
    }
    function sync() {
      var o = sel.options[sel.selectedIndex];
      btn.querySelector('.ig-select-value').textContent = o ? o.textContent : '';
      btn.classList.toggle('is-placeholder', !!o && o.value === '' && sel.options.length > 1);
      btn.disabled = sel.disabled;
    }
    function setActive(i) {
      var items = list.children;
      if (!items.length) return;
      active = Math.max(0, Math.min(items.length - 1, i));
      Array.prototype.forEach.call(items, function (li, k) { li.classList.toggle('is-active', k === active); });
      list.setAttribute('aria-activedescendant', items[active].id);
      var li = items[active], top = li.offsetTop, bottom = top + li.offsetHeight;
      if (top < list.scrollTop) list.scrollTop = top - 4;
      else if (bottom > list.scrollTop + list.clientHeight) list.scrollTop = bottom - list.clientHeight + 4;
    }
    function open() {
      if (sel.disabled || wrap.classList.contains('is-open')) return;
      document.querySelectorAll('.ig-select.is-open').forEach(function (w) { if (w !== wrap && w._close) w._close(); });
      build();
      // Open upwards when there is no room below.
      var r = btn.getBoundingClientRect();
      wrap.classList.toggle('is-up', window.innerHeight - r.bottom < 260 && r.top > window.innerHeight - r.bottom);
      // Keep a wide list inside the screen: open it towards the left when the button is near the right edge.
      wrap.classList.toggle('is-align-right', r.left + Math.min(352, window.innerWidth - 32) > window.innerWidth - 16);
      wrap.classList.add('is-open');
      float();
      btn.setAttribute('aria-expanded', 'true');
      var idx = opts().indexOf(sel.options[sel.selectedIndex]);
      setActive(idx < 0 ? 0 : idx);
      list.focus({ preventScroll: true });
    }
    // The open list lives on <body> as a fixed layer, so a card, section or footer can never cover or cut it.
    function place() {
      var r = btn.getBoundingClientRect(), vw = document.documentElement.clientWidth, vh = window.innerHeight;
      list.style.minWidth = r.width + 'px';
      var w = list.offsetWidth, h = list.offsetHeight;
      var up = vh - r.bottom < h + 12 && r.top > vh - r.bottom;
      var left = Math.min(r.left, vw - w - 12);
      list.style.left = Math.max(12, left) + 'px';
      list.style.top = (up ? r.top - h - 6 : r.bottom + 6) + 'px';
      list.classList.toggle('is-up', up);
      if (r.bottom < 0 || r.top > vh) close(false);
    }
    function float() {
      list.classList.add('is-floating');
      document.body.appendChild(list);
      place();
      requestAnimationFrame(function () { list.classList.add('is-shown'); });
      window.addEventListener('scroll', place, true);
      window.addEventListener('resize', place);
    }
    function unfloat() {
      window.removeEventListener('scroll', place, true);
      window.removeEventListener('resize', place);
      list.classList.remove('is-shown');
      setTimeout(function () {
        if (!wrap.classList.contains('is-open')) { list.classList.remove('is-floating'); wrap.appendChild(list); }
      }, 200);
    }
    function close(focusBtn) {
      if (!wrap.classList.contains('is-open')) return;
      unfloat();
      wrap.classList.remove('is-open');
      btn.setAttribute('aria-expanded', 'false');
      if (focusBtn) btn.focus({ preventScroll: true });
    }
    wrap._close = close;
    wrap._list = list;
    function choose(index) {
      var changed = sel.selectedIndex !== index;
      sel.selectedIndex = index;
      sync();
      close(true);
      if (changed) {
        sel.dispatchEvent(new Event('input', { bubbles: true }));
        sel.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }
    function pickActive() {
      var li = list.children[active];
      if (li && !li.classList.contains('is-disabled')) choose(parseInt(li.dataset.index, 10));
    }
    function typeahead(ch) {
      clearTimeout(typedTimer);
      typed += ch.toLowerCase();
      typedTimer = setTimeout(function () { typed = ''; }, 600);
      var items = Array.prototype.slice.call(list.children);
      for (var k = 0; k < items.length; k++) {
        if (items[k].textContent.trim().toLowerCase().indexOf(typed) === 0) { setActive(k); return true; }
      }
      return false;
    }

    btn.addEventListener('click', function () { wrap.classList.contains('is-open') ? close(true) : open(); });
    btn.addEventListener('keydown', function (e) {
      if (['ArrowDown', 'ArrowUp', 'Enter', ' '].indexOf(e.key) > -1) { e.preventDefault(); open(); }
      else if (e.key.length === 1 && /\S/.test(e.key)) {
        build();
        if (typeahead(e.key)) { var li = list.children[active]; if (li) choose(parseInt(li.dataset.index, 10)); }
      }
    });
    list.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); setActive(active + 1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(active - 1); }
      else if (e.key === 'Home') { e.preventDefault(); setActive(0); }
      else if (e.key === 'End') { e.preventDefault(); setActive(list.children.length - 1); }
      else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pickActive(); }
      else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(true); }
      else if (e.key === 'Tab') { close(false); }
      else if (e.key.length === 1 && /\S/.test(e.key)) { typeahead(e.key); }
    });
    list.addEventListener('blur', function () { setTimeout(function () { if (!wrap.contains(document.activeElement) && !list.contains(document.activeElement)) close(false); }, 0); });

    // Keep in step when code or a form reset changes the real <select>.
    sel.addEventListener('change', sync);
    var form = sel.form;
    if (form) form.addEventListener('reset', function () { setTimeout(sync, 0); });
    new MutationObserver(function () { sync(); }).observe(sel, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled'] });
    sel.addEventListener('invalid', function () { wrap.classList.add('is-invalid'); });
    sel.addEventListener('change', function () { wrap.classList.remove('is-invalid'); });
    sync();
  }

  document.addEventListener('click', function (e) {
    document.querySelectorAll('.ig-select.is-open').forEach(function (w) { if (!w.contains(e.target) && !(w._list && w._list.contains(e.target)) && w._close) w._close(false); });
  });

  function scan(root) {
    (root || document).querySelectorAll('select').forEach(enhance);
  }
  function boot() {
    scan();
    // Selects added later (dialogs, dashboards) are enhanced too.
    new MutationObserver(function (muts) {
      muts.forEach(function (m) {
        m.addedNodes.forEach(function (n) {
          if (n.nodeType !== 1) return;
          if (n.tagName === 'SELECT') enhance(n); else if (n.querySelectorAll) scan(n);
        });
      });
    }).observe(document.body, { childList: true, subtree: true });
  }
  window.igSelectRefresh = scan;
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
