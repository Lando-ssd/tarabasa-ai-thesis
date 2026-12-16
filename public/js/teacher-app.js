/*
 * The Teacher app's behavior. Pages are rendered by the server; this file only adds what a page
 * cannot do on its own:
 *   - windows: every action opens in a native <dialog> (data-open, data-close, data-goto)
 *   - the Activities board: filtering and paging in place, drag and drop, undo
 *   - the Generate window: a counter for each level, word ranges, what you already have
 *   - the class window: search, assigning an activity, the find box
 *   - small helpers: toast, a busy state on submit, pickers that filter a list as you type
 * Everything is driven by data-* attributes, so the Blade views stay the source of truth.
 */
(function () {
  'use strict';

  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var esc = function (t) { return String(t == null ? '' : t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var meta = $('meta[name="csrf-token"]');
  var csrf = meta ? meta.getAttribute('content') : '';
  var TB = window.TB = {};

  function readJson(id) {
    var el = document.getElementById(id);
    if (!el) { return null; }
    try { return JSON.parse(el.textContent); } catch (e) { return null; }
  }

  /* ---------- toast (a popover, so it shows above an open window) ---------- */
  var toastTimer, undoFn = null;
  function toast(msg, undo) {
    var t = $('#toast'); if (!t) { return; }
    t.textContent = msg; undoFn = undo || null;
    if (undo) {
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'toast-btn'; b.setAttribute('data-toast-undo', ''); b.textContent = undo.label || 'Undo';
      t.appendChild(b);
    }
    try { if (t.matches(':popover-open')) { t.hidePopover(); } t.showPopover(); } catch (x) { t.classList.add('on'); }
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { try { t.hidePopover(); } catch (x) { /* fine */ } t.classList.remove('on'); undoFn = null; }, undo ? 7000 : 4200);
  }
  TB.toast = toast;

  function post(url, body) {
    return fetch(url, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(body || {})
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, status: r.status, json: j }; });
    });
  }

  /* ---------- windows ---------- */
  function openDlg(d) {
    if (!d) { return; }
    if (!d.open) { d.showModal(); }
    revealTab($('.win-view:not([hidden])', d));
    var af = $('[data-af]:not([hidden])', d); if (af && !af.closest('[hidden]')) { af.focus(); }
  }
  function closeDlg(d) { if (d && d.open) { d.close(); } }
  // On a small phone the tabs of a window sit in one row that can slide sideways, so the chosen tab must be in view.
  function revealTab(view) {
    var strip = view && $('.win-tabs .chips', view), on = strip && $('[aria-pressed="true"]', strip);
    if (on && strip.scrollWidth > strip.clientWidth) { strip.scrollLeft = on.getBoundingClientRect().left - strip.getBoundingClientRect().left + strip.scrollLeft - 8; }
  }
  TB.open = function (id) { openDlg(document.getElementById(id)); };

  // Show one named view of a window (a window can hold several: a class has Learners, Activities,
  // Add learner, Edit and one per learner).
  function goto(scope, name) {
    $$(':scope > .win-view', scope).forEach(function (v) { v.hidden = v.getAttribute('data-view') !== name; });
    var shown = $(':scope > .win-view[data-view="' + name + '"]', scope);
    if (shown) {
      var body = $('.win-body', shown); if (body) { body.scrollTop = 0; }
      revealTab(shown);
      var af = $('[data-af]', shown); if (af) { af.focus(); }
    }
  }
  TB.goto = goto;

  document.addEventListener('click', function (e) {
    var t = e.target;
    if (t.tagName === 'DIALOG' && t.classList.contains('win')) { closeDlg(t); return; }

    var opener = t.closest('[data-open]');
    if (opener) {
      e.preventDefault();
      var d = document.getElementById(opener.getAttribute('data-open'));
      var fill = opener.getAttribute('data-fill');
      if (fill && TB.fill[fill]) { TB.fill[fill](d, opener); }
      // A class window always opens on its learners, not on whichever view it was left on.
      if (d && d.id.indexOf('class-') === 0) { goto($('.win-in', d), 'learners'); }
      warm(d);
      openDlg(d);
      return;
    }

    var closer = t.closest('[data-close]');
    if (closer) { closeDlg(closer.closest('dialog')); return; }

    var go = t.closest('[data-goto]');
    if (go) { e.preventDefault(); goto(go.closest('.win-in'), go.getAttribute('data-goto')); return; }

    if (t.closest('[data-toast-undo]')) {
      var fn = undoFn; undoFn = null;
      try { $('#toast').hidePopover(); } catch (x) { $('#toast').classList.remove('on'); }
      if (fn && fn.run) { fn.run(); }
    }
  });
  TB.fill = {};

  // A busy state on a submit, so a second tap cannot send it twice (only after the browser has
  // accepted the form, so a missing required field is still reported normally).
  document.addEventListener('submit', function (e) {
    var f = e.target;
    var label = f.getAttribute('data-busy');
    if (!label || !f.checkValidity()) { return; }
    var b = e.submitter || $('[type="submit"]', f);
    if (b) { setTimeout(function () { b.disabled = true; b.setAttribute('data-was', b.textContent); b.textContent = label; }, 0); }
  });

  document.addEventListener('change', function (e) {
    var t = e.target;
    if (t.hasAttribute && t.hasAttribute('data-autosubmit') && t.form) { t.form.submit(); }
  });

  // Filter a list as you type: <input data-filter="#listId">, items carry data-search text.
  document.addEventListener('input', function (e) {
    var t = e.target;
    var sel = t.getAttribute && t.getAttribute('data-filter');
    if (!sel) { return; }
    var box = $(sel); if (!box) { return; }
    var q = t.value.trim().toLowerCase(), any = false, limit = parseInt(t.getAttribute('data-limit') || '0', 10), shown = 0;
    $$('[data-search]', box).forEach(function (it) {
      var ok = !q || it.getAttribute('data-search').indexOf(q) > -1;
      if (limit && !q && shown >= limit) { ok = false; }
      it.hidden = !ok; if (ok) { any = true; shown++; }
    });
    var empty = $('[data-empty]', box.parentNode); if (empty) { empty.hidden = any; }
  });

  // Deleting a class that still has learners: the button wakes up only when the class name is typed. The input carries the real name
  // (data-confirm-name) and the button's selector (data-confirm-btn). Capital letters and extra spaces do not matter, as on the server,
  // which checks it again whatever this page says.
  document.addEventListener('input', function (e) {
    var t = e.target;
    var want = t.getAttribute && t.getAttribute('data-confirm-name');
    if (want === null || want === undefined) { return; }
    var clean = function (s) { return String(s).replace(/\s+/g, ' ').trim().toLowerCase(); };
    var btn = $(t.getAttribute('data-confirm-btn'));
    if (btn) { btn.disabled = !(clean(t.value) !== '' && clean(t.value) === clean(want)); }
  });

  // The Generate window's AI service sleeps when idle; ask it to wake as the window opens.
  var warmed = false;
  function warm(d) {
    var url = d && d.getAttribute('data-warm-url');
    if (!url || warmed) { return; }
    warmed = true;
    try { fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }); } catch (x) { /* fine */ }
    // A request from this app's own server cannot wake a sleeping Render service (it is turned away at once), but one
    // from the teacher's browser can: ask the generator's public health page from here. Nothing is sent but the request.
    var direct = d.getAttribute('data-wake-direct');
    if (direct) { try { fetch(direct, { mode: 'no-cors', cache: 'no-store', credentials: 'omit', referrerPolicy: 'no-referrer' }).catch(function () {}); } catch (x) { /* fine */ } }
  }

  window.addEventListener('DOMContentLoaded', function () {
    var t = $('#toast');
    if (t && t.getAttribute('data-flash')) { toast(t.getAttribute('data-flash')); }
    $$('dialog[data-autoopen]').forEach(function (d) {
      var view = d.getAttribute('data-autoview');
      if (view) { goto($('.win-in', d), view); }
      if (view === 'assign' && TB.buildAssign) { TB.buildAssign($('.win-view[data-view="assign"]', d)); }
      warm(d);
      openDlg(d);
    });
  });

  /* =====================================================
     Activities: the board and the list
     ===================================================== */
  var main = $('#actMain');
  if (main) {
    var indexUrl = main.getAttribute('data-url');
    var state = readJson('actState') || {};

    var syncChips = function () {
      $$('[data-load][aria-pressed], [data-load][aria-selected]').forEach(function (c) {
        var p; try { p = JSON.parse(c.getAttribute('data-load')); } catch (x) { return; }
        var on = Object.keys(p).every(function (k) { return String(state[k] == null ? '' : state[k]) === String(p[k]); });
        c.setAttribute(c.hasAttribute('aria-selected') ? 'aria-selected' : 'aria-pressed', on ? 'true' : 'false');
      });
      $$('[data-load-toggle]').forEach(function (c) { c.setAttribute('aria-pressed', state[c.getAttribute('data-load-toggle')] ? 'true' : 'false'); });
    };

    var load = function (patch) {
      Object.keys(patch || {}).forEach(function (k) { state[k] = patch[k]; });
      var q = new URLSearchParams();
      Object.keys(state).forEach(function (k) { if (state[k] !== '' && state[k] !== null && state[k] !== undefined && state[k] !== 'All') { q.set(k, state[k]); } });
      var plain = indexUrl + (q.toString() ? '?' + q.toString() : '');
      q.set('fragment', '1');
      return fetch(indexUrl + '?' + q.toString(), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { if (!r.ok) { throw new Error('bad'); } return r.text(); })
        .then(function (html) { main.innerHTML = html; try { history.replaceState(null, '', plain); } catch (x) { /* fine */ } syncChips(); })
        .catch(function () { toast('Could not refresh the list. Reload the page and try again.'); });
    };
    TB.loadActivities = load;

    document.addEventListener('click', function (e) {
      var c = e.target.closest('[data-load]');
      if (!c || c.disabled) { return; }
      e.preventDefault();
      try { load(JSON.parse(c.getAttribute('data-load'))); } catch (x) { /* fine */ }
    });
    // A chip that switches one filter on and off (Not assigned yet), and a select that sets one.
    document.addEventListener('click', function (e) {
      var t = e.target.closest('[data-load-toggle]');
      if (!t) { return; }
      var key = t.getAttribute('data-load-toggle'), patch = { page: 0 };
      patch[key] = state[key] ? '' : 1;
      load(patch);
    });
    document.addEventListener('change', function (e) {
      var s = e.target, key = s.getAttribute && s.getAttribute('data-load-select');
      if (!key) { return; }
      var patch = { page: 0 }; patch[key] = s.value; load(patch);
    });

    var qBox = $('#actQ'), qTimer;
    if (qBox) { qBox.addEventListener('input', function () { clearTimeout(qTimer); qTimer = setTimeout(function () { load({ q: qBox.value.trim(), page: 0, tray: 0 }); }, 220); }); }
    var gBox = $('#actGrade');
    if (gBox) { gBox.addEventListener('change', function () { load({ grade: gBox.value, page: 0, tray: 0 }); }); }

    // Put an activity in a level (or reject it): drag and drop, the "Move to" menu, or Approve.
    var place = function (url, body) {
      return post(url, body).then(function (r) {
        if (!r.ok) { toast((r.json && r.json.message) || 'That could not be done.'); return load({}); }
        var undo = r.json.undo ? { label: r.json.undo.label, run: function () { post(r.json.undo.url, {}).then(function (u) { toast((u.json && u.json.message) || 'Restored.'); load({}); }); } } : null;
        toast(r.json.message || 'Done.', undo);
        return load({});
      });
    };

    var dragged = null;
    document.addEventListener('dragstart', function (e) {
      var c = e.target.closest ? e.target.closest('.rvcard[draggable="true"], .bcard[draggable="true"]') : null;
      if (!c) { return; }
      dragged = { url: c.getAttribute('data-place-url'), status: c.getAttribute('data-status') };
      try { e.dataTransfer.setData('text/plain', dragged.url); e.dataTransfer.effectAllowed = 'move'; } catch (x) { /* fine */ }
      c.classList.add('drag');
    });
    document.addEventListener('dragend', function () { dragged = null; $$('.drag, .over').forEach(function (n) { n.classList.remove('drag', 'over'); }); });
    document.addEventListener('dragover', function (e) {
      var z = e.target.closest ? e.target.closest('[data-drop]') : null;
      if (!z || !dragged) { return; }
      var to = z.getAttribute('data-drop');
      if (to === 'tray' || (to === 'reject' && dragged.status !== 'Draft')) { return; }
      e.preventDefault();
      $$('.over').forEach(function (n) { if (n !== z) { n.classList.remove('over'); } });
      z.classList.add('over');
    });
    document.addEventListener('drop', function (e) {
      var z = e.target.closest ? e.target.closest('[data-drop]') : null;
      if (!z || !dragged) { return; }
      e.preventDefault();
      var d = dragged; dragged = null; $$('.over').forEach(function (n) { n.classList.remove('over'); });
      var to = z.getAttribute('data-drop');
      if (to !== 'tray') { place(d.url, { level: to }); }
    });
    document.addEventListener('change', function (e) {
      var s = e.target;
      if (s.tagName === 'SELECT' && s.getAttribute('data-place-url') && s.value) { var v = s.value; s.value = ''; place(s.getAttribute('data-place-url'), { level: v }); }
    });
    // The Easy, Medium, Hard and Reject buttons on a draft card place it (placing also approves).
    document.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-place-url][data-level]');
      if (!b || b.disabled) { return; }
      e.preventDefault();
      place(b.getAttribute('data-place-url'), { level: b.getAttribute('data-level') });
    });
    // A plain button that posts in the background (Approve on a row, Restore).
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-post]');
      if (!b || b.disabled) { return; }
      e.preventDefault();
      var body = {}; try { body = JSON.parse(b.getAttribute('data-body') || '{}'); } catch (x) { /* fine */ }
      place(b.getAttribute('data-post'), body);
    });
  }

  // An activity's window is fetched when a card opens (so the page stays small).
  document.addEventListener('click', function (e) {
    var c = e.target.closest('[data-window-url]');
    if (!c) { return; }
    var inner = e.target.closest('button, a, select, input, textarea, form');
    if (inner && inner !== c) { return; }
    e.preventDefault();
    showWindow(c.getAttribute('data-window-url'));
  });
  function showWindow(url) {
    fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { if (!r.ok) { throw new Error('bad'); } return r.text(); })
      .then(function (html) { var d = $('#dlg'); d.innerHTML = html; openDlg(d); })
      .catch(function () { toast('Could not open that. Please try again.'); });
  }
  /* ---------- a teacher's own picture: choose, move and zoom in a square, agree, send a small copy ---------- */
  var VIEW = 260, own = null;   // own = { form, img, w, h, base, zoom, x, y, dw, dh }

  function ownSay(form, text) {
    var e = $('[data-own-error]', form);
    e.textContent = text || ''; e.hidden = !text;
  }
  function ownStep(form, name) {
    $$('[data-own-step]', form).forEach(function (el) { el.hidden = el.getAttribute('data-own-step') !== name; });
    var view = form.closest('.win-view');
    $$('[data-pic-foot="own"]', view).forEach(function (b) { b.hidden = name !== 'frame'; });
  }
  function ownClamp(d) {
    d.x = d.dw <= VIEW + 0.5 ? (VIEW - d.dw) / 2 : Math.min(0, Math.max(VIEW - d.dw, d.x));
    d.y = d.dh <= VIEW + 0.5 ? (VIEW - d.dh) / 2 : Math.min(0, Math.max(VIEW - d.dh, d.y));
  }
  function ownPaint(d) {
    var css = 'width:' + (d.dw / VIEW * 100) + '%;left:' + (d.x / VIEW * 100) + '%;top:' + (d.y / VIEW * 100) + '%';
    $$('[data-own-img], [data-own-prev]', d.form).forEach(function (i) { i.style.cssText = css; });
  }
  function ownZoom(d, zoom) {
    var cx = (VIEW / 2 - d.x) / d.dw, cy = (VIEW / 2 - d.y) / d.dh, k = d.base * zoom;
    d.zoom = zoom; d.dw = d.w * k; d.dh = d.h * k;
    d.x = VIEW / 2 - cx * d.dw; d.y = VIEW / 2 - cy * d.dh;
    ownClamp(d); ownPaint(d);
  }
  function ownPick(input) {
    var form = input.closest('[data-own]'), file = input.files && input.files[0];
    if (!file) { return; }
    input.value = '';
    ownSay(form, '');
    var maxMb = parseInt(form.getAttribute('data-max-mb'), 10), min = parseInt(form.getAttribute('data-min'), 10);
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { ownSay(form, 'Use a JPG, PNG or WebP picture. Animated pictures and SVG drawings are not allowed.'); return; }
    if (file.size > maxMb * 1024 * 1024) { ownSay(form, 'That file is ' + Math.round(file.size / 1048576) + ' MB. Choose a picture under ' + maxMb + ' MB.'); return; }
    var url = URL.createObjectURL(file), img = new Image();
    img.onload = function () {
      var w = img.naturalWidth, h = img.naturalHeight;
      if (Math.min(w, h) < min) { ownSay(form, 'That picture is only ' + w + ' by ' + h + ' pixels. Choose one at least ' + min + ' pixels on its short side.'); URL.revokeObjectURL(url); return; }
      var base = VIEW / Math.max(w, h);
      own = { form: form, img: img, w: w, h: h, base: base, zoom: 1, dw: w * base, dh: h * base };
      own.x = (VIEW - own.dw) / 2; own.y = (VIEW - own.dh) / 2;
      $$('[data-own-img], [data-own-prev]', form).forEach(function (i) { i.src = url; });
      $('[data-own-zoom]', form).value = 1;
      $('[data-own-agree]', form).checked = false;
      $('[data-own-use]', form.closest('.win-view')).disabled = true;
      ownPaint(own);
      ownStep(form, 'frame');
    };
    img.onerror = function () { URL.revokeObjectURL(url); ownSay(form, 'That picture could not be read. Try a JPG or PNG.'); };
    img.src = url;
  }
  // What the square shows, drawn at its real size and sent as a small JPEG.
  function ownSend(d, button) {
    var k = d.w / d.dw;
    var left = Math.max(0, d.x), top = Math.max(0, d.y), right = Math.min(VIEW, d.x + d.dw), bottom = Math.min(VIEW, d.y + d.dh);
    var sx = (left - d.x) * k, sy = (top - d.y) * k, sw = (right - left) * k, sh = (bottom - top) * k;
    var side = parseInt(d.form.getAttribute('data-side'), 10), min = parseInt(d.form.getAttribute('data-min'), 10);
    var scale = Math.min(1, side / Math.max(sw, sh));
    if (Math.min(sw, sh) * scale < min) { scale = min / Math.min(sw, sh); }
    var canvas = document.createElement('canvas'), ctx = canvas.getContext('2d');
    canvas.width = Math.ceil(sw * scale); canvas.height = Math.ceil(sh * scale);
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(d.img, sx, sy, sw, sh, 0, 0, canvas.width, canvas.height);
    button.disabled = true; button.textContent = 'Saving';
    canvas.toBlob(function (blob) {
      try {
        var box = new DataTransfer();
        box.items.add(new File([blob], 'picture.jpg', { type: 'image/jpeg' }));
        $('[data-own-send]', d.form).files = box.files;
        d.form.submit();
      } catch (e) {
        button.disabled = false; button.textContent = 'Use this picture';
        ownSay(d.form, 'This browser could not prepare the picture. Try a newer browser.');
      }
    }, 'image/jpeg', 0.85);
  }
  function picTab(view, name) {
    $$('[data-pic-tab]', view).forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-pic-tab') === name ? 'true' : 'false'); });
    $$('[data-pic-pane]', view).forEach(function (p) { p.hidden = p.getAttribute('data-pic-pane') !== name; });
    var form = $('[data-own]', view);
    var framing = form && !$('[data-own-step="frame"]', form).hidden;
    $$('[data-pic-foot]', view).forEach(function (b) { b.hidden = b.getAttribute('data-pic-foot') !== name || (name === 'own' && !framing); });
  }
  document.addEventListener('click', function (e) {
    var t = e.target;
    var tab = t.closest('[data-pic-tab]');
    if (tab) { picTab(tab.closest('.win-view'), tab.getAttribute('data-pic-tab')); return; }
    var start = t.closest('[data-pic-start]');
    if (start) { picTab($(':scope > .win-view[data-view="picture"]', start.closest('.win-in')), start.getAttribute('data-pic-start')); return; }
    var use = t.closest('[data-own-use]');
    if (use && own) { ownSend(own, use); return; }
    var again = t.closest('[data-own-again]');
    if (again) { var form = $('[data-own]', again.closest('.win-view')); ownSay(form, ''); ownStep(form, 'choose'); }
  });
  document.addEventListener('change', function (e) {
    var t = e.target;
    if (!t.hasAttribute) { return; }
    if (t.hasAttribute('data-own-pick')) { ownPick(t); }
    if (t.hasAttribute('data-own-agree')) { $('[data-own-use]', t.closest('.win-view')).disabled = !t.checked; }
  });
  document.addEventListener('input', function (e) {
    var t = e.target;
    if (t.hasAttribute && t.hasAttribute('data-own-zoom') && own) { ownZoom(own, parseFloat(t.value)); }
  });
  var drag = null;
  document.addEventListener('pointerdown', function (e) {
    var crop = e.target.closest ? e.target.closest('[data-own-crop]') : null;
    if (!crop || !own) { return; }
    e.preventDefault();
    drag = { crop: crop, x: e.clientX, y: e.clientY, ox: own.x, oy: own.y };
    crop.setPointerCapture(e.pointerId);
  });
  document.addEventListener('pointermove', function (e) {
    if (!drag || !own) { return; }
    var k = VIEW / drag.crop.getBoundingClientRect().width;
    own.x = drag.ox + (e.clientX - drag.x) * k; own.y = drag.oy + (e.clientY - drag.y) * k;
    ownClamp(own); ownPaint(own);
  });
  ['pointerup', 'pointercancel'].forEach(function (n) { document.addEventListener(n, function () { drag = null; }); });
  document.addEventListener('keydown', function (e) {
    if (!own || !e.target.hasAttribute || !e.target.hasAttribute('data-own-crop')) { return; }
    var move = { ArrowLeft: [-8, 0], ArrowRight: [8, 0], ArrowUp: [0, -8], ArrowDown: [0, 8] }[e.key];
    if (!move) { return; }
    e.preventDefault();
    own.x += move[0]; own.y += move[1]; ownClamp(own); ownPaint(own);
  });

  // After a change made inside a window (its picture), the server asks for the same window again.
  var again = document.querySelector('[data-auto-window]');
  if (again) { showWindow(again.getAttribute('data-auto-window')); }

  // Assign (inside an activity's window): choose a class, a group or one learner.
  function syncAssign(form) {
    var active = $('[data-assign-type][aria-pressed="true"]', form).getAttribute('data-assign-type');
    $$('[data-panel]', form).forEach(function (p) {
      var on = p.getAttribute('data-panel') === active;
      p.hidden = !on;
      $$('input', p).forEach(function (i) { if (i.type === 'radio') { i.disabled = !on; if (!on) { i.checked = false; } } });
    });
    var go = $('[data-assign-go]', form.closest('.win-view') || document);
    var picked = $('input[type="radio"]:checked:not(:disabled)', form);
    var verdict = picked ? picked.getAttribute('data-fit') : '', note = picked ? picked.getAttribute('data-fit-note') : '';
    var box = $('[data-fit-box]', form);
    if (box) {
      box.innerHTML = (picked && (verdict === 'blocked' || verdict === 'caution') && note)
        ? '<div class="fit ' + esc(verdict) + '" role="' + (verdict === 'blocked' ? 'alert' : 'status') + '"><b>' + (verdict === 'blocked' ? 'This activity cannot be assigned here' : 'This activity is a stretch here') + '</b>' + esc(note) + '</div>'
        : '';
    }
    // Too long for the learners it is going to: the button stays off (the server refuses it too).
    if (go) { go.disabled = !picked || verdict === 'blocked'; }
  }
  document.addEventListener('click', function (e) {
    var chip = e.target.closest('[data-assign-type]');
    if (!chip) { return; }
    var form = chip.closest('form'); if (!form) { return; }
    $$('[data-assign-type]', form).forEach(function (c) { c.setAttribute('aria-pressed', c === chip ? 'true' : 'false'); });
    syncAssign(form);
  });
  document.addEventListener('change', function (e) {
    var r = e.target;
    if (r.type === 'radio' && r.closest('[data-panel]')) { syncAssign(r.closest('form')); }
    if (r.name === 'price_type' && r.form) {
      var f = $('[data-price-field]', r.form); var inp = f && $('input', f);
      if (f) { f.hidden = r.value !== 'Paid'; if (inp) { inp.disabled = r.value !== 'Paid'; if (r.value === 'Paid') { inp.focus(); } } }
    }
  });

  /* =====================================================
     The "Generate activities" notice. A request is written in the background (it takes a minute
     to several minutes), so this follows it: it asks how far it has got every few seconds, shows
     the time so far, and when it ends says how, and refreshes the board.
     ===================================================== */
  var gs = $('#genStatus');
  if (gs) {
    var gsStarted = parseInt(gs.getAttribute('data-started') || '0', 10);
    var gsSprite = gs.getAttribute('data-sprite') || '';
    var gsTimer = null, gsClock = null;
    var gsFmt = function (sec) { sec = Math.max(0, sec); var m = Math.floor(sec / 60), s = sec % 60; return m + ':' + (s < 10 ? '0' : '') + s; };
    var gsTick = function () { var el = $('[data-gs-elapsed]', gs); if (el) { el.textContent = gsFmt(Math.floor(Date.now() / 1000) - gsStarted); } };
    var gsIcon = function (name) {
      $('[data-gs-ico]', gs).innerHTML = name === 'spin'
        ? '<span class="spin light"></span>'
        : '<svg class="ico" viewBox="0 0 256 256" aria-hidden="true" focusable="false"><use href="' + gsSprite + '#ph-' + name + '"></use></svg>';
    };
    var gsShow = function (kind, title, text) {
      gs.classList.toggle('blue', kind === 'work'); gs.classList.toggle('green', kind === 'done');
      $('[data-gs-title]', gs).textContent = title;
      $('[data-gs-text]', gs).textContent = text;
      $('[data-gs-elapsed]', gs).hidden = kind !== 'work';
      $('[data-gs-retry]', gs).hidden = kind !== 'fail';
      var d = $('[data-gs-dismiss]', gs); d.hidden = kind === 'work'; d.textContent = kind === 'done' ? 'Got it' : 'Dismiss';
      gsIcon(kind === 'work' ? 'spin' : (kind === 'done' ? 'check' : 'x'));
    };
    var gsStop = function () { clearTimeout(gsTimer); clearInterval(gsClock); };

    var gsApply = function (s) {
      if (s.startedAt) { gsStarted = s.startedAt; }
      gs.setAttribute('data-state', s.status);
      if (s.active) { return true; }
      gsStop();
      if (s.status === 'Done') {
        gsShow('done', 'Your activities are ready', s.message || 'Your activities were added to To review.');
        toast(s.message || 'Your activities are ready.');
        if (TB.loadActivities) { TB.loadActivities({}); }
      } else {
        gsShow('fail', 'The AI could not finish', s.message || 'Nothing was charged. Please try again.');
      }
      return false;
    };

    var gsPoll = function () {
      fetch(gs.getAttribute('data-url'), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { if (!r.ok) { throw new Error('bad'); } return r.json(); })
        .then(function (s) { if (gsApply(s)) { gsTimer = setTimeout(gsPoll, 4000); } })
        .catch(function () { gsTimer = setTimeout(gsPoll, 8000); });
    };

    document.addEventListener('click', function (e) {
      if (!e.target.closest('[data-gs-dismiss]') || !gs.contains(e.target)) { return; }
      post(gs.getAttribute('data-dismiss-url'), {});
      gs.hidden = true;
    });

    if (gs.getAttribute('data-state') === 'Queued' || gs.getAttribute('data-state') === 'Running') {
      gsTick(); gsClock = setInterval(gsTick, 1000); gsPoll();
    }
  }

  /* =====================================================
     Generate window (approved 2026-12-05): the grade decides the skills (Grade 1 Foundational
     Reading only, Grade 2 adds Fluency, Grade 3 adds Comprehension; the server checks it too),
     a class sets the grade, then how many of each level.
     ===================================================== */
  var gen = $('#genDlg');
  if (gen) {
    var GD = readJson('genData') || {};
    var TIERS = ['Easy', 'Medium', 'Hard'];
    var n = {};
    TIERS.forEach(function (t) { var i = $('input[name="levels[' + t + ']"]', gen); n[t] = i ? parseInt(i.value || '0', 10) : 0; });

    var fGrade = $('#gGrade', gen), fComp = $('#genComp', gen), fType = $('#genType', gen), fClass = $('#gClass', gen);
    var gradeNum = function () { return parseInt(fGrade.value.replace('Grade ', ''), 10); };
    var fromGrade = function (k) { return (GD.competencies[k] && GD.competencies[k].from_grade) || 1; };
    var press = function (attr, val) { $$('[' + attr + ']', gen).forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute(attr) === val ? 'true' : 'false'); }); };

    var fillLevels = function () {
      var g = gradeNum(), type = fType.value, total = 0;
      var shapes = (GD.shapes && GD.shapes[g] && GD.shapes[g][type]) || null;
      TIERS.forEach(function (t, i) {
        var row = $('[data-level="' + t + '"]', gen), band = GD.bands[type] && GD.bands[type][g] && GD.bands[type][g][t.toLowerCase()];
        var have = (GD.have[g] && GD.have[g][type] && GD.have[g][type][t]) || [0, 0];
        $('[data-range]', row).textContent = band ? band[0] + ' to ' + band[1] + ' words' : '';
        $('[data-shape]', row).textContent = shapes ? shapes[i] : ((GD.levelInfo && GD.levelInfo[t] && GD.levelInfo[t].short) || '');
        var h = $('[data-have]', row);
        h.textContent = (have[0] || have[1]) ? 'You have ' + have[0] + ' approved' + (have[1] ? ', ' + have[1] + ' waiting' : '') : 'None yet';
        h.classList.toggle('none', have[0] === 0);
        $('output', row).textContent = n[t];
        $('input[type="hidden"]', row).value = n[t];
        $('[data-step="' + t + ':-1"]', row).disabled = n[t] <= 0;
        $('[data-step="' + t + ':1"]', row).disabled = n[t] >= GD.max;
        row.classList.toggle('on', n[t] > 0);
        total += n[t];
      });
      $('[data-gen-total]', gen).textContent = total;
      $('[data-gen-total-word]', gen).textContent = total === 1 ? 'activity' : 'activities';
      // The AI writes every level one after another and most of the wait is a fixed cost per
      // request, so it follows the largest number asked for in any one level, not the total.
      var most = Math.max(n.Easy, n.Medium, n.Hard), est = $('[data-gen-time]', gen);
      if (est) {
        var secs = (GD.baseSeconds || 90) + (GD.extraSeconds || 20) * Math.max(0, most - 1), mins = Math.max(1, Math.ceil(secs / 60));
        est.textContent = total ? 'About ' + mins + (mins === 1 ? ' minute' : ' minutes') : '';
      }
      var go = $('#genGo'); if (go && !go.hasAttribute('data-locked')) { go.disabled = total === 0; $('#genGoText').textContent = total ? 'Generate ' + total : 'Choose at least one'; }
    };

    // The kinds of reading of the chosen skill, as chips.
    var fillTypes = function () {
      var comp = GD.competencies[fComp.value], box = $('[data-g-types]', gen);
      if (comp.activity_types.indexOf(fType.value) < 0) { fType.value = comp.activity_types[0]; }
      box.innerHTML = comp.activity_types.map(function (k) { return '<button type="button" class="chip plain" data-g-type="' + k + '" aria-pressed="' + (k === fType.value) + '">' + esc(GD.typeLabels[k] || k) + '</button>'; }).join('');
      fillLevels();
    };

    // The skills this grade writes; a closed one stays in the list, off, with the grade it starts in.
    var fillSkills = function () {
      var g = gradeNum();
      if (g < fromGrade(fComp.value)) { fComp.value = Object.keys(GD.competencies).filter(function (k) { return g >= fromGrade(k); })[0]; }
      $$('[data-g-skill]', gen).forEach(function (b) {
        var k = b.getAttribute('data-g-skill'), open = g >= fromGrade(k), on = k === fComp.value;
        b.disabled = !open;
        b.classList.toggle('on', on);
        b.setAttribute('aria-checked', on ? 'true' : 'false');
        $('[data-lock]', b).hidden = open;
      });
      fillTypes();
    };

    /* "Write it for a class": picking a class sets the grade (a class holds one grade), and the
       class's readings are shown as short facts before Generate is pressed. */
    var basisBox = $('#genBasis', gen), basisList = $('#genBasisList', gen), basisNote = $('#genBasisNote', gen), basisSeq = 0;
    var syncClass = function () {
      var id = fClass.value;
      press('data-g-class', id);
      $$('[data-g-grade]', gen).forEach(function (b) { b.disabled = !!id; });
    };
    var loadBasis = function () {
      if (!basisBox) { return; }
      var id = fClass.value, mine = ++basisSeq;
      if (!id) { basisBox.hidden = true; return; }
      basisBox.hidden = false;
      var msg = function (t) { basisList.innerHTML = '<div class="bf-msg">' + esc(t) + '</div>'; };
      msg('Reading the class...'); basisNote.textContent = '';
      var qs = 'class_id=' + encodeURIComponent(id) + '&grade_level=' + encodeURIComponent(fGrade.value) + '&activity_type=' + encodeURIComponent(fType.value);
      fetch(fClass.getAttribute('data-basis-url') + '?' + qs, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (mine !== basisSeq) { return; }
          if (!d.ok) { msg(d.message || 'That class cannot be used for this request.'); return; }
          basisList.innerHTML = (d.facts || []).map(function (f) { return '<div><dt>' + esc(f.k) + '</dt><dd>' + esc(f.v) + '</dd></div>'; }).join('');
          basisNote.textContent = d.enough ? '' : 'Not enough readings yet, so it is a general activity.';
        })
        .catch(function () { if (mine === basisSeq) { msg('The class could not be read just now. Your request is still written for it.'); } });
    };

    gen.addEventListener('click', function (e) {
      var s = e.target.closest('[data-step]');
      if (s) { var p = s.getAttribute('data-step').split(':'); n[p[0]] = Math.max(0, Math.min(GD.max, n[p[0]] + parseInt(p[1], 10))); fillLevels(); return; }
      var b = e.target.closest('button');
      if (!b || b.disabled || !gen.contains(b)) { return; }
      if (b.hasAttribute('data-g-grade')) { fGrade.value = b.getAttribute('data-g-grade'); press('data-g-grade', fGrade.value); fillSkills(); return; }
      if (b.hasAttribute('data-g-class')) {
        var id = b.getAttribute('data-g-class');
        fClass.value = fClass.value === id ? '' : id;
        if (fClass.value) { fGrade.value = b.getAttribute('data-grade'); press('data-g-grade', fGrade.value); fillSkills(); }
        syncClass(); loadBasis(); return;
      }
      if (b.hasAttribute('data-g-skill')) { fComp.value = b.getAttribute('data-g-skill'); fillSkills(); loadBasis(); return; }
      if (b.hasAttribute('data-g-type')) { fType.value = b.getAttribute('data-g-type'); press('data-g-type', fType.value); fillLevels(); loadBasis(); return; }
      if (b.hasAttribute('data-g-more')) { b.hidden = true; var more = $('#genMore', gen); more.hidden = false; $('#gTopic', gen).focus(); }
    });
    var form = $('#genForm');
    form.addEventListener('submit', function () {
      $('#genBusy').hidden = false; $('#genGo').disabled = true; $('#genGoText').textContent = 'Sending';
      $$('[data-gen-cancel]', gen).forEach(function (b) { b.disabled = true; });
    });
    if (fClass.value) { var picked = $('[data-g-class="' + fClass.value + '"]', gen); if (picked) { fGrade.value = picked.getAttribute('data-grade'); press('data-g-grade', fGrade.value); } else { fClass.value = ''; } }
    fillSkills();
    syncClass();
    loadBasis();
  }

  /* =====================================================
     Classes: the class windows, the find box, assigning an activity
     ===================================================== */
  var CD = readJson('classData');
  if (CD) {
    TB.openClass = function (id, view) {
      var d = document.getElementById('class-' + id); if (!d) { return; }
      goto($('.win-in', d), view || 'learners'); openDlg(d);
    };

    // Grade chips filter the class cards.
    document.addEventListener('click', function (e) {
      var c = e.target.closest('[data-grade-filter]'); if (!c) { return; }
      var g = c.getAttribute('data-grade-filter');
      $$('[data-grade-filter]').forEach(function (x) { x.setAttribute('aria-pressed', x === c ? 'true' : 'false'); });
      $$('.ctile').forEach(function (t) { t.hidden = !(g === 'All' || t.getAttribute('data-grade') === g); });
    });

    // The Archived chip swaps the class cards for the list of archived classes; any grade chip swaps them back.
    document.addEventListener('click', function (e) {
      var a = e.target.closest('[data-archived-chip]'), g = e.target.closest('[data-grade-filter]');
      var list = $('#archivedList');
      if ((!a && !g) || !list) { return; }
      list.hidden = !a;
      $$('.ctiles, .empty-hero').forEach(function (x) { x.hidden = !!a; });
      var chip = $('[data-archived-chip]');
      if (chip) { chip.setAttribute('aria-pressed', a ? 'true' : 'false'); }
      if (a) { $$('[data-grade-filter]').forEach(function (x) { x.setAttribute('aria-pressed', 'false'); }); }
    });

    // The find box: any class or learner, by typing.
    var fb = $('#findBox'), fr = $('#findRes');
    if (fb && fr) {
      var render = function () {
        var q = fb.value.trim().toLowerCase();
        if (!q) { fr.hidden = true; return; }
        var cs = CD.classes.filter(function (c) { return (c.name + ' ' + c.section + ' ' + c.tag + ' ' + c.grade).toLowerCase().indexOf(q) > -1; }).slice(0, 4);
        var ls = CD.learners.filter(function (l) { return (l.name + ' ' + l.code).toLowerCase().indexOf(q) > -1; }).slice(0, 6);
        var h = '';
        if (cs.length) { h += '<div class="grp eyebrow">Classes</div>' + cs.map(function (c) { return '<button type="button" class="rowbtn" data-find-class="' + c.id + '"><span><b>' + esc(c.name) + '</b><small>' + esc(c.grade + ' · ' + c.section + ' · SY ' + c.sy) + '</small></span></button>'; }).join(''); }
        if (ls.length) { h += '<div class="grp eyebrow">Learners</div>' + ls.map(function (l) { return '<button type="button" class="rowbtn" data-find-class="' + l.classId + '" data-find-learner="' + l.id + '"><span><b>' + esc(l.name) + '</b><small>' + esc(l.code + ' · in ' + l.className + ' · SY ' + l.sy) + '</small></span></button>'; }).join(''); }
        fr.innerHTML = h || '<p class="note" style="margin:10px">Nothing matches "' + esc(fb.value) + '".</p>';
        fr.hidden = false;
      };
      fb.addEventListener('input', render);
      fb.addEventListener('focus', render);
      document.addEventListener('click', function (e) {
        var r = e.target.closest('[data-find-class]');
        if (r) { fr.hidden = true; TB.openClass(r.getAttribute('data-find-class'), r.getAttribute('data-find-learner') ? 'learner-' + r.getAttribute('data-find-learner') : 'learners'); return; }
        if (!e.target.closest('.find')) { fr.hidden = true; }
      });
    }

    // Assign an activity to a class: choose a level, then pick from a dropdown, then see it.
    var buildAssign = function (view) {
      var dlg = view.closest('dialog'), cid = dlg.getAttribute('data-class'), grade = dlg.getAttribute('data-grade');
      var level = view.getAttribute('data-level') || 'all', taken = (CD.taken[cid] || []).map(String);
      $$('[data-level-chip]', view).forEach(function (c) { c.setAttribute('aria-pressed', c.getAttribute('data-level-chip') === level ? 'true' : 'false'); });
      var pool = CD.approved.filter(function (a) { return taken.indexOf(String(a.id)) < 0 && (level === 'all' || a.tier === level); });
      // A class only gets activities of its own grade (a Grade 1 class is never offered a Grade 2 activity), so the others are not listed, and the hint says so.
      var same = pool.filter(function (a) { return a.grade === grade; }), other = pool.filter(function (a) { return a.grade !== grade; });
      var sel = $('select[name="activity_id"]', view), keep = sel.value;
      var fitOf = function (a) { return (a.fit && a.fit[cid]) || null; };
      var grp = function (label, list) { return list.length ? '<optgroup label="' + esc(label) + '">' + list.map(function (a) { var f = fitOf(a); return '<option value="' + a.id + '"' + (String(a.id) === keep ? ' selected' : '') + '>' + esc(a.title + ' (' + a.tier + ', ' + a.words + ' words)' + (f ? (f.v === 'blocked' ? ', too long for this class' : ', a stretch for some') : '')) + '</option>'; }).join('') + '</optgroup>' : ''; };
      sel.innerHTML = '<option value="">Choose an activity</option>' + grp(grade + ' activities', same);
      var hint = same.length ? same.length + ' approved ' + grade + ' ' + (same.length === 1 ? 'activity' : 'activities') + ' to choose from.' : 'No ' + grade + ' activity left to assign at this level. Approve more drafts on the Activities screen.';
      if (other.length) { hint += ' ' + other.length + ' of another grade ' + (other.length === 1 ? 'is' : 'are') + ' not listed: a ' + grade + ' class only gets ' + grade + ' activities, even if you handle more than one grade.'; }
      $('[data-assign-hint]', view).textContent = hint;
      showPreview(view);
    };
    TB.buildAssign = buildAssign;
    var showPreview = function (view) {
      var sel = $('select[name="activity_id"]', view), box = $('[data-preview]', view), go = $('[data-assign-go]', view);
      var a = CD.approved.filter(function (x) { return String(x.id) === sel.value; })[0];
      var cid = view.closest('dialog').getAttribute('data-class'), f = a && a.fit && a.fit[cid];
      // Whether the learners in this class can read it. An activity far too long cannot be assigned (the server
      // refuses it too); a stretch can, with a note.
      var fitBox = $('[data-assign-fit]', view);
      if (fitBox) { fitBox.innerHTML = f ? '<div class="fit ' + esc(f.v) + '" role="' + (f.v === 'blocked' ? 'alert' : 'status') + '"><b>' + (f.v === 'blocked' ? 'This activity cannot be assigned to this class' : 'This activity is a stretch for some learners') + '</b>' + esc(f.n) + '</div>' : ''; }
      go.disabled = !a || !!(f && f.v === 'blocked');
      box.innerHTML = a ? '<div class="card" style="box-shadow:none;padding:16px"><div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px"><span class="pill t-' + a.tier.toLowerCase() + '">' + esc(a.tier) + '</span><span class="pill">' + esc(a.type) + '</span><span class="pill">' + a.words + ' words</span></div><div class="block" style="margin-bottom:8px"><span class="eyebrow">Reading text</span><div class="passage" style="margin-top:6px;font-size:16px">' + esc(a.passage) + '</div></div><p class="note" style="margin:0"><b>' + esc(a.tier) + '</b>: ' + esc(a.long) + '</p></div>' : '';
    };
    document.addEventListener('click', function (e) {
      var opener = e.target.closest('[data-assign-open]');
      if (opener) { var view = opener.closest('.win-in').querySelector(':scope > .win-view[data-view="assign"]'); view.setAttribute('data-level', 'all'); buildAssign(view); }
      var chip = e.target.closest('[data-level-chip]');
      if (chip) { var v = chip.closest('.win-view'); v.setAttribute('data-level', chip.getAttribute('data-level-chip')); $('select[name="activity_id"]', v).value = ''; buildAssign(v); }
    });
    document.addEventListener('change', function (e) {
      var s = e.target;
      if (s.tagName === 'SELECT' && s.name === 'activity_id' && s.closest('.win-view[data-view="assign"]')) { showPreview(s.closest('.win-view')); }
    });
  }

  /* =====================================================
     School-year selector and roster sorting
     ===================================================== */
  // One dropdown for the school year; closes on an outside click or Escape.
  $$('[data-sy]').forEach(function (box) {
    var btn = $('[data-sy-btn]', box), menu = $('[data-sy-menu]', box);
    if (!btn || !menu) { return; }
    var setOpen = function (open) { menu.hidden = !open; btn.setAttribute('aria-expanded', open ? 'true' : 'false'); };
    btn.addEventListener('click', function (e) { e.stopPropagation(); setOpen(menu.hidden); });
    document.addEventListener('click', function (e) { if (!box.contains(e.target)) { setOpen(false); } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { setOpen(false); } });
  });

  // Sort a roster without a round trip: last name, first name, reading level, recently active.
  document.addEventListener('change', function (e) {
    var sel = e.target;
    var target = sel.getAttribute && sel.getAttribute('data-sort');
    if (!target) { return; }
    var list = $(target); if (!list) { return; }
    var key = sel.value;
    var rows = $$(':scope > [data-search]', list);
    rows.sort(function (a, b) {
      if (key === 'level') {
        var d = parseInt(b.getAttribute('data-level'), 10) - parseInt(a.getAttribute('data-level'), 10);
        return d !== 0 ? -d : a.getAttribute('data-last').localeCompare(b.getAttribute('data-last'));
      }
      if (key === 'active') {
        var t = parseInt(b.getAttribute('data-active'), 10) - parseInt(a.getAttribute('data-active'), 10);
        return t !== 0 ? t : a.getAttribute('data-last').localeCompare(b.getAttribute('data-last'));
      }
      var attr = key === 'first' ? 'data-first' : 'data-last';
      return a.getAttribute(attr).localeCompare(b.getAttribute(attr));
    });
    rows.forEach(function (r) { list.appendChild(r); });
  });

  // A roster row is a div (so a level check can hold its own buttons): Enter and Space open it too.
  document.addEventListener('keydown', function (e) {
    if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('lrow') && e.target.hasAttribute('data-goto')) {
      e.preventDefault(); e.target.click();
    }
  });

  /* =====================================================
     Analytics, Promotions: pickers that filter as you go
     ===================================================== */
  // A class chip picks which rows show (and a typed search looks across every class).
  $$('[data-class-picker]').forEach(function (box) {
    var list = $(box.getAttribute('data-class-picker'));
    var input = box.querySelector('input[type="search"]');
    var chips = $$('[data-class-chip]', box);
    var cls = box.getAttribute('data-default') || '';
    var apply = function () {
      var q = input ? input.value.trim().toLowerCase() : '', any = false;
      chips.forEach(function (c) { c.setAttribute('aria-pressed', (!q && c.getAttribute('data-class-chip') === String(cls)) ? 'true' : 'false'); });
      $$('[data-search]', list).forEach(function (r) {
        var ok = q ? r.getAttribute('data-search').indexOf(q) > -1 : r.getAttribute('data-class') === String(cls);
        r.hidden = !ok; if (ok) { any = true; }
      });
      var empty = $('[data-empty]', list.parentNode); if (empty) { empty.hidden = any; }
      var note = $('[data-searching]', box); if (note) { note.hidden = !q; }
    };
    box.addEventListener('click', function (e) { var c = e.target.closest('[data-class-chip]'); if (c) { cls = c.getAttribute('data-class-chip'); if (input) { input.value = ''; } apply(); } });
    if (input) { input.addEventListener('input', apply); }
    apply();
  });

  // Release: fill one confirmation window from the learner's row.
  TB.fill.release = function (dlg, btn) {
    $('[data-f-name]', dlg).textContent = btn.getAttribute('data-name');
    $('[data-f-from]', dlg).textContent = btn.getAttribute('data-class');
    $('[data-f-next]', dlg).textContent = btn.getAttribute('data-next');
    $('[data-f-go]', dlg).textContent = 'Release to ' + btn.getAttribute('data-next');
    $('form', dlg).setAttribute('action', btn.getAttribute('data-action'));
  };
  // Claim: fill the claim window with this learner and the classes that fit.
  TB.fill.claim = function (dlg, btn) {
    $('[data-f-name]', dlg).textContent = btn.getAttribute('data-name');
    $('[data-f-meta]', dlg).textContent = btn.getAttribute('data-meta');
    $('form', dlg).setAttribute('action', btn.getAttribute('data-action'));
    var classes = []; try { classes = JSON.parse(btn.getAttribute('data-classes') || '[]'); } catch (x) { /* fine */ }
    $('select', dlg).innerHTML = classes.map(function (c) { return '<option value="' + c.id + '">' + esc(c.label) + '</option>'; }).join('');
  };
})();

/* =====================================================
   The QR scanner in Add learner. The camera reads each learner's QR code (it holds the Learner Code and nothing
   else), checks the code's check digit on the device, and adds the learner to the class through the same server
   route the typed form uses, so every rule (a learner is in one class only, the parents are told, a wrong code is
   limited) is the server's. It keeps scanning so a whole class can be added one after another.
   jsQR (public/vendor, Apache 2.0) is loaded only when a teacher starts scanning.
   ===================================================== */
(function () {
  var roots = document.querySelectorAll('[data-scan]');
  if (!roots.length) { return; }

  // The same check digit the server makes (App\Support\LearnerCode::checkDigit): Luhn over the year and four digits.
  function checkDigit(digits) {
    var sum = 0, dbl = true;
    for (var i = digits.length - 1; i >= 0; i--) {
      var d = parseInt(digits.charAt(i), 10);
      if (dbl) { d *= 2; if (d > 9) { d -= 9; } }
      sum += d; dbl = !dbl;
    }
    return String((10 - (sum % 10)) % 10);
  }
  // text from a QR code -> {code} or {error}: only a real TaraBasa Learner Code passes.
  function parseCode(text) {
    var t = String(text || '').toUpperCase().replace(/\s+/g, '');
    var m = t.match(/TB(\d{2})-?(\d{4})(\d)(?!\d)/);
    if (m) {
      if (checkDigit(m[1] + m[2]) !== m[3]) { return { error: 'That code looks damaged or mistyped (its check digit does not match). Try again, or ask the parent for the card.' }; }
      return { code: 'TB' + m[1] + '-' + m[2] + m[3] };
    }
    var o = t.match(/TB-([0-9A-Z]{5})(?![0-9A-Z])/);
    if (o) { return { code: 'TB-' + o[1] }; }
    return { error: 'That is not a TaraBasa learner code.' };
  }
  function loadJsQR(url) {
    return new Promise(function (resolve, reject) {
      if (window.jsQR) { return resolve(window.jsQR); }
      var s = document.createElement('script');
      s.src = url; s.onload = function () { window.jsQR ? resolve(window.jsQR) : reject(new Error('no decoder')); };
      s.onerror = function () { reject(new Error('could not load the decoder')); };
      document.head.appendChild(s);
    });
  }

  roots.forEach(function (root) {
    var q = function (sel) { return root.querySelector(sel); };
    var startBtn = q('[data-scan-start]'), stopBtn = q('[data-scan-stop]'), doneBtn = q('[data-scan-done]'), photo = q('[data-scan-photo]');
    var stage = q('[data-scan-stage]'), video = q('[data-scan-video]'), statusEl = q('[data-scan-status]'), msg = q('[data-scan-msg]'), list = q('[data-scan-list]');
    var stream = null, timer = null, busy = false, added = 0, decode = null;
    var recent = {}; // code -> time, so one held-up card is not sent twice
    var canvas = document.createElement('canvas'), ctx = canvas.getContext('2d', { willReadFrequently: true });
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function setStatus(t) { statusEl.textContent = t; }
    // What happened, told where the teacher is looking: under the camera, or (a photo, no camera) under the buttons.
    function say(t, err) { setStatus(t); if (stage.hidden) { setMsg(t, err); } }
    function setMsg(t, err) { msg.textContent = t || ''; msg.classList.toggle('err', !!err); }
    function flash(kind) { stage.classList.remove('ok', 'bad'); stage.classList.add(kind); setTimeout(function () { stage.classList.remove(kind); }, 900); }
    function item(text, err) {
      var li = document.createElement('li'); if (err) { li.className = 'err'; }
      li.textContent = text; list.insertBefore(li, list.firstChild);
    }

    function stop() {
      if (timer) { clearInterval(timer); timer = null; }
      if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
      try { video.srcObject = null; } catch (e) { /* fine */ }
      stage.hidden = true; startBtn.hidden = false;
    }
    function finish() {
      stop();
      // The roster behind this window is out of date once someone was added: show the class again.
      if (added > 0) { window.location.href = root.getAttribute('data-done-url'); }
    }

    // One decoded text: check it, then add the learner through the server.
    function handle(text) {
      var parsed = parseCode(text), now = Date.now();
      var key = parsed.code || text;
      if (recent[key] && now - recent[key] < 4000) { return; }
      recent[key] = now;

      if (parsed.error) { flash('bad'); say(parsed.error, true); return; }

      busy = true; say('Adding ' + parsed.code + '...');
      var body = new FormData(); body.append('learner_code', parsed.code); body.append('_token', csrf);
      return fetch(root.getAttribute('data-scan-url'), { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json().catch(function () { return { ok: false, message: 'Something went wrong. Please try again.' }; }); })
        .then(function (j) {
          if (j && j.ok) {
            added++; doneBtn.hidden = false; flash('ok'); item(j.name + ' added to ' + root.getAttribute('data-class-name'), false);
            say(j.name + ' added. Scan the next learner.');
            try { if (navigator.vibrate) { navigator.vibrate(60); } } catch (e) { /* fine */ }
          } else {
            flash('bad'); var m = (j && j.message) || 'That learner could not be added.';
            item(parsed.code + ': ' + m, true); say(m, true);
          }
        })
        .catch(function () { flash('bad'); say('Could not reach the server. Check the internet and scan again.', true); delete recent[key]; })
        .then(function () { busy = false; });
    }

    function frame() {
      if (busy || !video.videoWidth) { return; }
      var scale = Math.min(1, 640 / video.videoWidth);
      canvas.width = Math.round(video.videoWidth * scale); canvas.height = Math.round(video.videoHeight * scale);
      ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
      var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
      var hit = decode(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
      if (hit && hit.data) { handle(hit.data); }
    }

    startBtn.addEventListener('click', function () {
      setMsg('');
      if (!window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        setMsg('This browser cannot use the camera here (it needs a secure https connection). Use a photo of the code, or type the code below.', true); return;
      }
      startBtn.hidden = true; stage.hidden = false; setStatus('Starting the camera...');
      loadJsQR(root.getAttribute('data-jsqr')).then(function (fn) {
        decode = fn;
        return navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 960 } }, audio: false });
      }).then(function (s) {
        stream = s; video.srcObject = s;
        return video.play();
      }).then(function () {
        setStatus('Point the camera at a learner\'s QR code.');
        timer = setInterval(frame, 120);
      }).catch(function (e) {
        stop();
        var name = e && e.name;
        setMsg(name === 'NotAllowedError' || name === 'SecurityError'
          ? 'The camera is blocked. Allow the camera for this site in your browser settings, then try again. You can also use a photo of the code, or type the code below.'
          : name === 'NotFoundError' || name === 'OverconstrainedError'
            ? 'No camera was found on this device. Use a photo of the code, or type the code below.'
            : 'The camera could not start. Use a photo of the code, or type the code below.', true);
      });
    });
    stopBtn.addEventListener('click', stop);
    doneBtn.addEventListener('click', finish);

    // A photo of the code (a computer without a camera, or a code that is hard to scan live).
    photo.addEventListener('change', function () {
      var file = photo.files && photo.files[0]; photo.value = '';
      if (!file) { return; }
      setMsg('Reading the photo...');
      loadJsQR(root.getAttribute('data-jsqr')).then(function (fn) {
        decode = fn;
        return new Promise(function (resolve, reject) {
          var url = URL.createObjectURL(file), img = new Image();
          img.onload = function () { URL.revokeObjectURL(url); resolve(img); };
          img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('image')); };
          img.src = url;
        });
      }).then(function (img) {
        var hit = null;
        [1200, 800, 500].some(function (max) {
          var s = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
          canvas.width = Math.round(img.naturalWidth * s); canvas.height = Math.round(img.naturalHeight * s);
          ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
          var d = ctx.getImageData(0, 0, canvas.width, canvas.height);
          hit = decode(d.data, d.width, d.height, { inversionAttempts: 'attemptBoth' });
          return !!(hit && hit.data);
        });
        if (!hit || !hit.data) { setMsg('No QR code was found in that photo. Hold the camera steady and fill the frame with the code, then try again.', true); return; }
        setMsg('');
        return handle(hit.data);
      }).catch(function () { setMsg('That photo could not be read. Try again, or type the code below.', true); });
    });

    // Leaving the screen switches the camera off: another view of the window, closing it, or the page going away.
    document.addEventListener('click', function (e) { if (stream && e.target.closest('[data-goto], [data-close]') && !root.contains(e.target)) { stop(); } });
    var dlg = root.closest('dialog');
    if (dlg) { dlg.addEventListener('close', function () { stop(); if (added > 0) { window.location.href = root.getAttribute('data-done-url'); } }); }
    document.addEventListener('visibilitychange', function () { if (document.hidden && stream) { stop(); setMsg('The camera was switched off because you left the page.'); } });
    window.addEventListener('pagehide', stop);
  });
})();

/* =====================================================
   Add learner, typed: the "Add to class" button stays off until the code can really be added to this class.
   As the last 5 characters are typed the page asks the server (the same rules the Add button would apply: one grade
   per class, the class's reading level, a learner is in one class only) and says the answer in words. Only Cancel
   works while the answer is no. The server asks again when Add is pressed, so this is a convenience, not the rule.
   It never learns the child's name when the answer is yes.
   ===================================================== */
(function () {
  var forms = document.querySelectorAll('form[data-check-url]');
  if (!forms.length) { return; }

  function tailOf(v) { return String(v || '').replace(/\s+/g, '').replace(/^TB[0-9]{0,2}-?/i, '').toUpperCase(); }

  forms.forEach(function (form) {
    var input = form.querySelector('input[name="learner_code"]');
    var note = form.querySelector('[data-check-note]');
    var noteText = note && note.querySelector('[data-check-text]');
    var again = form.querySelector('[data-check-again]');
    var btn = document.querySelector('button[data-add-btn][form="' + form.id + '"]');
    var serverError = form.querySelector('[data-server-error]');
    if (!input || !note || !noteText || !btn) { return; }

    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var timer = null, seq = 0, okFor = null;

    function show(kind, text, retry) {
      note.className = 'codecheck ' + kind;
      noteText.textContent = text;
      if (again) { again.hidden = !retry; }
      if (serverError) { serverError.hidden = true; }
    }
    function lock(on) {
      btn.disabled = on;
      if (on) { btn.setAttribute('title', 'Add turns on when the code can be added to this class'); } else { btn.removeAttribute('title'); }
    }

    function evaluate() {
      var tail = tailOf(input.value), mine = ++seq;
      clearTimeout(timer);
      okFor = null;
      lock(true);

      if (tail.length === 0) { show('', 'Type the last 5 characters.', false); return; }
      if (tail.length < 5) { show('', 'Keep typing: ' + (5 - tail.length) + ' more character' + (5 - tail.length === 1 ? '' : 's') + '.', false); return; }
      if (tail.length > 5 || !/^[A-Z0-9]{5}$/.test(tail)) { show('bad', 'Type only the last 5 characters of the code, like 48293.', false); return; }

      show('wait', 'Checking this code...', false);
      timer = setTimeout(function () {
        var body = new FormData();
        body.append('learner_code', input.value); body.append('_token', csrf);
        fetch(form.getAttribute('data-check-url'), { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
          .then(function (r) {
            if (r.status === 429) { return { ok: false, message: 'Too many checks in a short time. Wait a minute, then type the code again.' }; }
            return r.json().catch(function () { return { ok: false, message: 'Something went wrong while checking the code. Press Check again.', retry: true }; });
          })
          .then(function (j) {
            if (mine !== seq) { return; } // the code changed while the answer was on its way
            if (j && j.ok) { okFor = tail; lock(false); show('ok', j.message, false); } else { lock(true); show('bad', (j && j.message) || 'This code cannot be added to this class.', !!(j && j.retry)); }
          })
          .catch(function () {
            if (mine !== seq) { return; }
            lock(true); show('bad', 'Could not reach the server to check this code. Check your internet, then press Check again.', true);
          });
      }, 300);
    }

    input.addEventListener('input', evaluate);
    if (again) { again.addEventListener('click', evaluate); }

    // A form can still be sent by pressing Enter: only a code that was checked and accepted goes through.
    form.addEventListener('submit', function (e) {
      if (okFor === null || okFor !== tailOf(input.value)) {
        e.preventDefault(); e.stopPropagation();
        evaluate();
        input.focus();
      }
    });

    evaluate();
  });
})();

/* =====================================================
   School year dates: typed by the teacher (the New class window and the Edit dates window).
   As both dates are typed the page asks the server whether they would be kept (the same check the save makes) and says the
   answer: the school year they make, or what is wrong. A year that is a little short or long is only a warning. The server
   checks again on save, so this is a convenience, not the rule. In the New class window a teacher who already has school years
   picks one from the list; "New school year" shows the two date fields.
   ===================================================== */
(function () {
  var forms = document.querySelectorAll('form[data-year-check-url]');
  if (!forms.length) { return; }

  forms.forEach(function (form) {
    var start = form.querySelector('input[name="starts_on"]');
    var end = form.querySelector('input[name="ends_on"]');
    var note = form.querySelector('[data-year-note]');
    var text = note && note.querySelector('[data-year-text]');
    var wrap = form.querySelector('[data-year-new]');
    var pick = form.querySelector('[data-year-select]');
    var nameBox = form.querySelector('[data-year-name]');   // the School year box of a teacher with no year yet
    if (!start || !end || !note || !text) { return; }

    function showName(label) {
      if (nameBox) { nameBox.textContent = label ? 'SY ' + label : nameBox.getAttribute('data-year-name'); }
    }

    var timer = null, seq = 0;

    function say(kind, msg) {
      note.className = 'codecheck ' + kind;
      text.textContent = msg || '';
      note.hidden = !msg;
      [].slice.call(form.querySelectorAll('[data-year-server]')).forEach(function (s) { s.hidden = true; });
    }

    function evaluate() {
      var mine = ++seq;
      clearTimeout(timer);
      if (start.disabled || !start.value || !end.value) { say('', ''); showName(null); return; }

      say('wait', 'Checking the dates...');
      timer = setTimeout(function () {
        var q = '?starts_on=' + encodeURIComponent(start.value) + '&ends_on=' + encodeURIComponent(end.value);
        var keep = form.getAttribute('data-year-keep');
        if (keep) { q += '&school_year=' + encodeURIComponent(keep); }
        fetch(form.getAttribute('data-year-check-url') + q, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
          .then(function (r) { return r.status === 429 ? { ok: false, message: 'Too many checks. Wait a minute.' } : r.json(); })
          .then(function (j) {
            if (mine !== seq) { return; }
            if (!j || !j.ok) { say('bad', (j && j.message) || 'Check the dates.'); showName(null); return; }
            showName(j.label);
            say(j.warn ? 'warn' : 'ok', j.warn ? 'SY ' + j.label + '. ' + j.warn : 'SY ' + j.label);
          })
          .catch(function () { if (mine === seq) { say('', ''); } });
      }, 250);
    }

    function sync() {
      if (!pick || !wrap) { return; }
      var isNew = pick.value === '';
      wrap.hidden = !isNew;
      start.disabled = !isNew; end.disabled = !isNew;
      if (isNew) { say('', ''); evaluate(); }
    }

    start.addEventListener('input', evaluate);
    end.addEventListener('input', evaluate);
    if (pick) { pick.addEventListener('change', function () { sync(); if (pick.value === '') { start.focus(); } }); }
    sync();
    evaluate();
  });
})();
