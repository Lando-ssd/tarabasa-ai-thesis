// Hand-planned columns + automatic vertical alignment + a grid router for orthogonal lines that goes around boxes.
const G = 8;                 // router grid, px
const STUB = 16;             // straight bit every line has when it leaves a box

// Columns left to right, tables top to bottom. 'gap:n' adds extra vertical space before the next table.
const COLUMNS = [
  ['users', 'user_photos', 'consent_records'],
  ['teachers', 'gap:80', 'admin_actions', 'gap:40', 'data_erasures', 'service_failures', 'gap:40', 'practice_topics', 'practice_items', 'practice_item_hides'],
  ['license_documents', 'plan_payments', 'school_years', 'teacher_alert_actions', 'promotion_records', 'classes', 'notifications', 'learner_pin_changes'],
  ['activity_generations', 'activities', 'activity_photos', 'activity_assignments', 'learners', 'parent_learners', 'parents'],
  ['open_repository_listings', 'reading_sessions', 'scoring_jobs', 'reading_checks', 'game_plays', 'learner_badges', 'learner_photos', 'payments'],
  ['repository_unlocks', 'repository_ratings', 'personal_word_bank'],
];

function colOf() {
  const m = {};
  COLUMNS.forEach((c, i) => c.forEach((t) => { if (!t.startsWith('gap:')) m[t] = i; }));
  return m;
}

function place(model, sizes, gapX, gapY) {
  const col = colOf();
  for (const n of model.names) if (col[n] === undefined) throw new Error('Table not placed in a column: ' + n);
  const cw = COLUMNS.map((c) => Math.max(...c.filter((t) => !t.startsWith('gap:')).map((t) => sizes[t].w)));
  const xs = []; let x = 24;
  cw.forEach((w, i) => { xs.push(x); x += w + gapX; });
  const pos = {}; const order = COLUMNS.map((c) => c.filter((t) => !t.startsWith('gap:')));
  const extra = {};
  COLUMNS.forEach((c) => { let pend = 0; c.forEach((t) => { if (t.startsWith('gap:')) pend += +t.slice(4); else { extra[t] = pend; pend = 0; } }); });
  // start stacked
  order.forEach((c, i) => { let y = 24; c.forEach((t) => { y += extra[t]; pos[t] = { x: xs[i], y }; y += sizes[t].h + gapY; }); });
  const nb = {}; for (const n of model.names) nb[n] = [];
  for (const e of model.edges) { nb[e.parent].push(e.child); nb[e.child].push(e.parent); }
  const center = (t) => pos[t].y + sizes[t].h / 2;
  const settle = (c, dir) => {
    const want = {};
    c.forEach((t) => {
      const others = nb[t].filter((o) => col[o] !== col[t]);
      const pool = others.length ? others : nb[t];
      want[t] = pool.length ? pool.reduce((a, o) => a + center(o), 0) / pool.length - sizes[t].h / 2 : pos[t].y;
    });
    if (dir > 0) { let floor = 24; c.forEach((t) => { pos[t].y = Math.max(want[t], floor + extra[t]); floor = pos[t].y + sizes[t].h + gapY; }); }
    else { let ceil = Infinity; for (let i = c.length - 1; i >= 0; i--) { const t = c[i]; pos[t].y = Math.min(want[t], ceil - sizes[t].h); ceil = pos[t].y - gapY - (i > 0 ? extra[t] : 0); } }
  };
  for (let it = 0; it < 24; it++) order.forEach((c) => { settle(c, 1); settle(c, -1); });
  // final top-down pass so nothing overlaps and nothing is above the top margin
  order.forEach((c) => { let floor = 24; c.forEach((t) => { pos[t].y = Math.max(pos[t].y, floor + extra[t]); floor = pos[t].y + sizes[t].h + gapY; }); });
  for (const t of model.names) { pos[t].x = Math.round(pos[t].x / G) * G; pos[t].y = Math.round(pos[t].y / G) * G; }
  const W = Math.max(...model.names.map((t) => pos[t].x + sizes[t].w)) + 40;
  const H = Math.max(...model.names.map((t) => pos[t].y + sizes[t].h)) + 40;
  return { pos, W, H, col };
}

// which side of each box every line uses, so box heights can make room for the lines
function sidesFor(model, col, order) {
  const info = {};
  for (const e of model.edges) {
    let ps, cs;
    if (col[e.parent] < col[e.child]) { ps = 'R'; cs = 'L'; }
    else if (col[e.parent] > col[e.child]) { ps = 'L'; cs = 'R'; }
    else { const pi = order.get(e.parent), ci = order.get(e.child); if (pi < ci) { ps = 'B'; cs = 'T'; } else { ps = 'T'; cs = 'B'; } }
    info[e.id] = { ps, cs };
  }
  return info;
}

function portCount(model, info) {
  const cnt = {};
  for (const e of model.edges) {
    for (const [t, s] of [[e.parent, info[e.id].ps], [e.child, info[e.id].cs]]) { cnt[t] = cnt[t] || { L: 0, R: 0, T: 0, B: 0 }; cnt[t][s]++; }
  }
  return cnt;
}

function assignPorts(model, pos, sizes, info) {
  const sideEdges = {};
  const add = (t, s, e, other, end) => { const k = t + '|' + s; (sideEdges[k] = sideEdges[k] || []).push({ e, other, end }); };
  for (const e of model.edges) { add(e.parent, info[e.id].ps, e, e.child, 'p'); add(e.child, info[e.id].cs, e, e.parent, 'c'); }
  const ports = {};
  for (const k of Object.keys(sideEdges)) {
    const [t, s] = k.split('|');
    const list = sideEdges[k];
    const horiz = s === 'L' || s === 'R';
    list.sort((a, b) => (horiz ? (pos[a.other].y + sizes[a.other].h / 2) - (pos[b.other].y + sizes[b.other].h / 2) : (pos[a.other].x + sizes[a.other].w / 2) - (pos[b.other].x + sizes[b.other].w / 2)) || a.e.id.localeCompare(b.e.id));
    const len = horiz ? sizes[t].h : sizes[t].w;
    const n = list.length;
    list.forEach((it, i) => {
      let off = horiz ? 30 + 6 + ((len - 30 - 14) * (i + 0.5)) / n : (len * (i + 0.5)) / n;
      if (!horiz) off = Math.max(14, Math.min(len - 14, off));
      off = Math.round(off / G) * G;
      let p;
      if (s === 'L') p = { x: pos[t].x, y: pos[t].y + off, dx: -1, dy: 0 };
      else if (s === 'R') p = { x: pos[t].x + sizes[t].w, y: pos[t].y + off, dx: 1, dy: 0 };
      else if (s === 'T') p = { x: pos[t].x + off, y: pos[t].y, dx: 0, dy: -1 };
      else p = { x: pos[t].x + off, y: pos[t].y + sizes[t].h, dx: 0, dy: 1 };
      p.x = Math.round(p.x / G) * G; p.y = Math.round(p.y / G) * G;
      ports[it.e.id + '|' + it.end] = p;
    });
  }
  return ports;
}

class Heap {
  constructor() { this.a = []; }
  push(k, v) { const a = this.a; a.push([k, v]); let i = a.length - 1; while (i > 0) { const p = (i - 1) >> 1; if (a[p][0] <= a[i][0]) break; [a[p], a[i]] = [a[i], a[p]]; i = p; } }
  pop() { const a = this.a; const top = a[0]; const last = a.pop(); if (a.length) { a[0] = last; let i = 0; for (;;) { let l = 2 * i + 1, r = l + 1, m = i; if (l < a.length && a[l][0] < a[m][0]) m = l; if (r < a.length && a[r][0] < a[m][0]) m = r; if (m === i) break; [a[m], a[i]] = [a[i], a[m]]; i = m; } } return top; }
  get size() { return this.a.length; }
}

function routeAll(model, pos, sizes, ports, W, H) {
  const nx = Math.ceil(W / G) + 4, ny = Math.ceil(H / G) + 4;
  const blocked = new Uint8Array(nx * ny);
  const hUsed = new Uint8Array(nx * ny), vUsed = new Uint8Array(nx * ny);
  for (const t of model.names) {
    const x0 = Math.floor(pos[t].x / G) - 1, x1 = Math.ceil((pos[t].x + sizes[t].w) / G) + 1;
    const y0 = Math.floor(pos[t].y / G) - 1, y1 = Math.ceil((pos[t].y + sizes[t].h) / G) + 1;
    for (let y = y0; y <= y1; y++) for (let x = x0; x <= x1; x++) blocked[y * nx + x] = 1;
  }
  const routes = {};
  const items = model.edges.map((e) => {
    const a = ports[e.id + '|p'], b = ports[e.id + '|c'];
    return { e, a, b, len: Math.abs(a.x - b.x) + Math.abs(a.y - b.y) };
  }).sort((p, q) => p.len - q.len);
  for (const it of items) {
    const { e, a, b } = it;
    const sa = { x: (a.x + a.dx * STUB) / G, y: (a.y + a.dy * STUB) / G };
    const sb = { x: (b.x + b.dx * STUB) / G, y: (b.y + b.dy * STUB) / G };
    // the cells on the stubs themselves must be free even if the inflated box touches them
    const tmp = [];
    for (const s of [sa, sb]) { for (let dy = -1; dy <= 1; dy++) for (let dx = -1; dx <= 1; dx++) { const i = (s.y + dy) * nx + (s.x + dx); if (blocked[i]) { blocked[i] = 0; tmp.push(i); } } }
    const startAxis = a.dx !== 0 ? 0 : 1;
    const S = (x, y, ax) => (y * nx + x) * 2 + ax;
    const dist = new Map(); const prev = new Map();
    const heap = new Heap();
    const h = (x, y) => Math.abs(x - sb.x) + Math.abs(y - sb.y);
    const s0 = S(sa.x, sa.y, startAxis);
    dist.set(s0, 0); heap.push(h(sa.x, sa.y), s0);
    let goal = -1;
    while (heap.size) {
      const [, st] = heap.pop();
      const ax = st & 1, cell = st >> 1, cx = cell % nx, cy = (cell / nx) | 0;
      const d0 = dist.get(st);
      if (cx === sb.x && cy === sb.y) { goal = st; break; }
      for (const [mx, my] of [[1, 0], [-1, 0], [0, 1], [0, -1]]) {
        const nax = my !== 0 ? 1 : 0;
        const x2 = cx + mx, y2 = cy + my;
        if (x2 < 0 || y2 < 0 || x2 >= nx || y2 >= ny) continue;
        const c2 = y2 * nx + x2;
        if (blocked[c2]) continue;
        let cost = 1 + (nax !== ax ? 7 : 0);
        if (nax === 0) cost += hUsed[c2] * 14 + vUsed[c2] * 3; else cost += vUsed[c2] * 14 + hUsed[c2] * 3;
        const ns = c2 * 2 + nax;
        const nd = d0 + cost;
        if (nd < (dist.get(ns) ?? Infinity)) { dist.set(ns, nd); prev.set(ns, st); heap.push(nd + h(x2, y2), ns); }
      }
    }
    for (const i of tmp) blocked[i] = 1;
    if (goal < 0) throw new Error('No route for ' + e.id);
    const cells = [];
    for (let st = goal; st !== undefined; st = prev.get(st)) cells.push(st >> 1);
    cells.reverse();
    // mark usage
    for (let i = 1; i < cells.length; i++) {
      const horizontal = ((cells[i] / nx) | 0) === ((cells[i - 1] / nx) | 0);
      (horizontal ? hUsed : vUsed)[cells[i]]++; (horizontal ? hUsed : vUsed)[cells[i - 1]]++;
    }
    let pts = [{ x: a.x, y: a.y }, ...cells.map((c) => ({ x: (c % nx) * G, y: ((c / nx) | 0) * G })), { x: b.x, y: b.y }];
    // drop points that sit in the middle of a straight run
    const out = [pts[0]];
    for (let i = 1; i < pts.length - 1; i++) {
      const p = out[out.length - 1], q = pts[i], r = pts[i + 1];
      if ((p.x === q.x && q.x === r.x) || (p.y === q.y && q.y === r.y)) continue;
      out.push(q);
    }
    out.push(pts[pts.length - 1]);
    routes[e.id] = out;
  }
  return routes;
}

module.exports = { place, sidesFor, portCount, assignPorts, routeAll, COLUMNS, G };
