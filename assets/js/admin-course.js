/**
 * Course editor: friendly repeaters for Sessions, Lessons and Quiz.
 * The original JSON textareas stay in the form (hidden) and are kept in sync,
 * so saving works exactly as before.
 */
(function () {
  'use strict';

  var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

  function el(tag, attrs, children) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'text') n.textContent = attrs[k];
      else if (k === 'className') n.className = attrs[k];
      else n.setAttribute(k, attrs[k]);
    });
    (children || []).forEach(function (c) { if (c) n.appendChild(c); });
    return n;
  }

  function parse(textarea) {
    try {
      var v = JSON.parse(textarea.value || '[]');
      return Array.isArray(v) ? v : [];
    } catch (e) {
      return null;
    }
  }

  // "2026-12-23" <-> "23 Dec 2026"
  function isoToLabel(iso) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || '');
    return m ? (parseInt(m[3], 10) + ' ' + MONTHS[parseInt(m[2], 10) - 1] + ' ' + m[1]) : (iso || '');
  }
  function labelToIso(label) {
    var m = /^(\d{1,2})\s+([A-Za-z]{3})[a-z]*\s+(\d{4})$/.exec((label || '').trim());
    if (!m) return '';
    var mi = MONTHS.indexOf(m[2].charAt(0).toUpperCase() + m[2].slice(1, 3).toLowerCase());
    if (mi < 0) return '';
    return m[3] + '-' + String(mi + 1).padStart(2, '0') + '-' + String(m[1]).padStart(2, '0');
  }

  function field(label, input, wide) {
    return el('label', { className: 'mdv-rep-field' + (wide ? ' is-wide' : '') }, [el('span', { text: label }), input]);
  }

  function input(type, value, placeholder) {
    var i = el('input', { type: type, className: 'widefat' });
    i.value = value == null ? '' : value;
    if (placeholder) i.placeholder = placeholder;
    return i;
  }

  function buildRepeater(cfg) {
    var textarea = document.getElementById(cfg.textareaId);
    if (!textarea) return;
    var items = parse(textarea);
    if (items === null) {
      // Leave invalid JSON visible so nothing is lost.
      var warn = el('p', { className: 'mdv-rep-warn', text: 'This field contains invalid data. Fix the text below (or clear it to "[]") to use the visual editor.' });
      textarea.parentNode.insertBefore(warn, textarea);
      return;
    }

    var wrap = el('div', { className: 'mdv-rep' });
    var list = el('div', { className: 'mdv-rep-list' });
    var addBtn = el('button', { type: 'button', className: 'button button-secondary', text: cfg.addLabel });
    var toggle = el('button', { type: 'button', className: 'button-link mdv-rep-json-toggle', text: 'Advanced: edit raw data' });
    wrap.appendChild(list);
    wrap.appendChild(el('p', {}, [addBtn, document.createTextNode(' '), toggle]));
    textarea.parentNode.insertBefore(wrap, textarea);
    textarea.style.display = 'none';

    toggle.addEventListener('click', function () {
      var show = textarea.style.display === 'none';
      textarea.style.display = show ? '' : 'none';
      toggle.textContent = show ? 'Hide raw data' : 'Advanced: edit raw data';
    });

    function sync() {
      var out = [];
      list.querySelectorAll('.mdv-rep-row').forEach(function (row) {
        var item = row._read();
        if (item) out.push(item);
      });
      textarea.value = JSON.stringify(out, null, 2);
    }

    function addRow(data) {
      var row = el('div', { className: 'mdv-rep-row' });
      var body = el('div', { className: 'mdv-rep-body' });
      var head = el('div', { className: 'mdv-rep-head' });
      var title = el('strong', { text: cfg.rowTitle(list.children.length + 1) });
      var up = el('button', { type: 'button', className: 'button-link', 'aria-label': 'Move up', text: '↑' });
      var down = el('button', { type: 'button', className: 'button-link', 'aria-label': 'Move down', text: '↓' });
      var del = el('button', { type: 'button', className: 'button-link mdv-rep-del', text: 'Remove' });
      head.appendChild(title);
      head.appendChild(el('span', { className: 'mdv-rep-actions' }, [up, down, del]));
      row.appendChild(head);
      row.appendChild(body);
      row._read = cfg.render(body, data || {}, sync);
      list.appendChild(row);

      function renumber() {
        list.querySelectorAll('.mdv-rep-row').forEach(function (r, i) {
          r.querySelector('.mdv-rep-head strong').textContent = cfg.rowTitle(i + 1);
        });
      }
      del.addEventListener('click', function () {
        if (!window.confirm('Remove this item?')) return;
        row.remove(); renumber(); sync();
      });
      up.addEventListener('click', function () {
        if (row.previousElementSibling) { list.insertBefore(row, row.previousElementSibling); renumber(); sync(); }
      });
      down.addEventListener('click', function () {
        if (row.nextElementSibling) { list.insertBefore(row.nextElementSibling, row); renumber(); sync(); }
      });
      body.addEventListener('input', sync);
      body.addEventListener('change', sync);
      renumber();
    }

    items.forEach(addRow);
    addBtn.addEventListener('click', function () { addRow(cfg.blank ? cfg.blank() : {}); sync(); });
    // Keep textarea correct even if nothing is edited (normalises legacy data).
    textarea.form && textarea.form.addEventListener('submit', sync);
  }

  // ---------- Sessions ----------
  buildRepeater({
    textareaId: 'mdv_sessions',
    addLabel: '+ Add session date',
    rowTitle: function (n) { return 'Session ' + n; },
    blank: function () { return { seats: 10 }; },
    render: function (body, d) {
      var date = input('date', labelToIso(d.date));
      var time = input('text', d.time, '09:00-13:00');
      var loc = input('text', d.location, 'Training Centre, Room A / Live online (Zoom)');
      var seats = input('number', d.seats == null ? 10 : d.seats);
      seats.min = '0';
      body.appendChild(field('Date', date));
      body.appendChild(field('Time', time));
      body.appendChild(field('Location', loc, true));
      body.appendChild(field('Seats left', seats));
      return function () {
        if (!date.value && !time.value && !loc.value) return null;
        return { date: isoToLabel(date.value) || d.date || '', time: time.value.trim(), location: loc.value.trim(), seats: Math.max(0, parseInt(seats.value, 10) || 0) };
      };
    }
  });

  // ---------- Lessons ----------
  var lessonCounter = 0;
  buildRepeater({
    textareaId: 'mdv_lessons',
    addLabel: '+ Add module / lesson',
    rowTitle: function (n) { return 'Module ' + n; },
    blank: function () { return { id: 'm' + Date.now().toString(36) }; },
    render: function (body, d) {
      var id = d.id || ('m' + Date.now().toString(36) + (lessonCounter++));
      var title = input('text', d.title, 'Module 1 · Foundations');
      var duration = input('text', d.duration, '12:30');
      var video = input('url', d.videoUrl, 'https://… (.mp4)');
      var pick = el('button', { type: 'button', className: 'button', text: 'Choose / upload video' });
      var topics = el('textarea', { rows: '3', className: 'widefat', placeholder: 'One topic per line (shown as bullet points on the course page)' });
      topics.value = Array.isArray(d.topics) ? d.topics.join('\n') : (d.topics || '');
      body.appendChild(field('Title', title, true));
      body.appendChild(field('Duration (mm:ss)', duration));
      var vf = field('Video URL (pre-recorded courses)', video, true);
      vf.appendChild(pick);
      body.appendChild(vf);
      body.appendChild(field('Topics covered', topics, true));
      pick.addEventListener('click', function () {
        if (!window.wp || !window.wp.media) { window.alert('Media library is not available on this screen.'); return; }
        var frame = window.wp.media({ title: 'Select lesson video', library: { type: 'video' }, button: { text: 'Use this video' }, multiple: false });
        frame.on('select', function () {
          var a = frame.state().get('selection').first().toJSON();
          video.value = a.url;
          if (!duration.value && a.fileLength) duration.value = a.fileLength;
          video.dispatchEvent(new Event('change', { bubbles: true }));
        });
        frame.open();
      });
      return function () {
        if (!title.value.trim()) return null;
        var t = topics.value.split('\n').map(function (s) { return s.trim(); }).filter(Boolean);
        var out = { id: id, title: title.value.trim(), duration: duration.value.trim(), videoUrl: video.value.trim() };
        if (t.length) out.topics = t;
        return out;
      };
    }
  });

  // ---------- Quiz ----------
  buildRepeater({
    textareaId: 'mdv_quiz',
    addLabel: '+ Add quiz question',
    rowTitle: function (n) { return 'Question ' + n; },
    blank: function () { return { options: ['', '', '', ''], correct: 0 }; },
    render: function (body, d) {
      var name = 'mdvq_' + Math.random().toString(36).slice(2);
      var q = input('text', d.question, 'Question text');
      body.appendChild(field('Question', q, true));
      var opts = (Array.isArray(d.options) && d.options.length ? d.options : ['', '', '', '']).slice();
      while (opts.length < 4) opts.push('');
      var rows = [];
      var box = el('div', { className: 'mdv-rep-options is-wide' }, [el('span', { text: 'Answers (select the correct one)' })]);
      opts.forEach(function (o, i) {
        var radio = el('input', { type: 'radio', name: name, value: String(i) });
        if (i === (parseInt(d.correct, 10) || 0)) radio.checked = true;
        var t = input('text', o, 'Answer ' + (i + 1));
        rows.push({ radio: radio, text: t });
        box.appendChild(el('div', { className: 'mdv-rep-option' }, [radio, t]));
      });
      body.appendChild(box);
      return function () {
        if (!q.value.trim()) return null;
        var options = [];
        var correct = 0;
        rows.forEach(function (r) {
          if (r.text.value.trim()) {
            if (r.radio.checked) correct = options.length;
            options.push(r.text.value.trim());
          }
        });
        if (options.length < 2) return null;
        return { question: q.value.trim(), options: options, correct: correct };
      };
    }
  });
})();

/* Tabs in the "Course details" box. */
(function () {
  var box = document.querySelector('.mdvc');
  if (!box) return;
  var tabs = box.querySelectorAll('.mdvc-tab'), panels = box.querySelectorAll('.mdvc-panel');
  function show(key) {
    tabs.forEach(function (t) { var on = t.dataset.tab === key; t.classList.toggle('is-active', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
    panels.forEach(function (p) { var on = p.dataset.panel === key; p.hidden = !on; p.classList.toggle('is-active', on); });
    try { sessionStorage.setItem('mdvc_tab', key); } catch (e) {}
  }
  tabs.forEach(function (t) { t.addEventListener('click', function () { show(t.dataset.tab); }); });
  try { var last = sessionStorage.getItem('mdvc_tab'); if (last && box.querySelector('[data-panel="' + last + '"]')) show(last); } catch (e) {}
  // Show/hide the live link and dim "Dates & seats" depending on the delivery type.
  var fmt = document.getElementById('mdv_format');
  if (fmt) fmt.addEventListener('change', function () { box.dataset.format = fmt.value; });
  // If WordPress flags an invalid field on save, open the tab that holds it.
  box.addEventListener('invalid', function (e) { var p = e.target.closest('.mdvc-panel'); if (p) show(p.dataset.panel); }, true);
})();
