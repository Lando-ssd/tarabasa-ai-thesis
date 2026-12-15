const L2 = require('./layout2.cjs');

const CH = 6.6;          // width of one monospace character at 11px (safe for Consolas and DejaVu Sans Mono)
const ROW = 17;
const HEAD = 30;
const FOOT = 16;
const BADGE = 42;

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

function rowsFor(t, mode) {
  const keyRow = (c) => c.pk || c.fk || c.lk || c.uq;
  const shown = mode === 'overview' ? t.cols.filter(keyRow) : t.cols;
  const hidden = t.cols.length - shown.length;
  return { shown, hidden };
}

function sizeOf(t, mode) {
  const { shown, hidden } = rowsFor(t, mode);
  const nameW = Math.max(...shown.map((c) => c.name.length));
  const typeW = Math.max(...shown.map((c) => (c.type + (c.nullable ? '?' : '')).length));
  let w = 12 + BADGE + nameW * CH + 18 + typeW * CH + 12;
  w = Math.max(w, t.name.length * 8.4 + 56 + (t.isNew ? 40 : 0));
  const extra = (hidden ? 1 : 0) + (mode === 'full' && t.composite.length ? 1 : 0);
  const h = HEAD + shown.length * ROW + 8 + extra * FOOT;
  return { w: Math.ceil(w), h: Math.ceil(h), shown, hidden, nameW, typeW };
}

function pill(x, y, txt, cls) {
  return `<g class="pill ${cls}"><rect x="${x}" y="${y}" width="19" height="12" rx="3"/><text x="${x + 9.5}" y="${y + 9}" text-anchor="middle">${txt}</text></g>`;
}

function tableSvg(t, pos, size, groups, mode) {
  const g = groups[t.group];
  const { shown, hidden } = size;
  let s = `<g class="tbl" data-id="${t.name}" transform="translate(${pos.x},${pos.y})">`;
  s += `<title>${esc(t.name)}: ${esc(t.desc)}</title>`;
  s += `<rect class="body" width="${size.w}" height="${size.h}" rx="7"/>`;
  s += `<path class="head" d="M0 7a7 7 0 0 1 7-7h${size.w - 14}a7 7 0 0 1 7 7v${HEAD - 7}h-${size.w}z" fill="${g.color}"/>`;
  s += `<text class="tname" x="12" y="20">${esc(t.name)}</text>`;
  if (t.isNew) s += `<g class="newtag"><rect x="${size.w - 44}" y="8" width="34" height="14" rx="7"/><text x="${size.w - 27}" y="18.5" text-anchor="middle">NEW</text></g>`;
  shown.forEach((c, i) => {
    const y = HEAD + 4 + i * ROW;
    const cls = ['row', c.pk ? 'pk' : '', c.isNew && !t.isNew ? 'newrow' : '', c.nullable ? 'nul' : ''].join(' ').replace(/\s+/g, ' ').trim();
    s += `<g class="${cls}" transform="translate(0,${y})"><rect class="rowbg" x="1" y="0" width="${size.w - 2}" height="${ROW}"/>`;
    let bx = 8;
    if (c.pk) { s += pill(bx, 2.5, 'PK', 'pkp'); bx += 21; }
    if (c.fk) { s += pill(bx, 2.5, 'FK', 'fkp'); bx += 21; }
    else if (c.lk) { s += pill(bx, 2.5, 'LK', 'lkp'); bx += 21; }
    if (c.uq) { s += pill(bx, 2.5, 'UQ', 'uqp'); bx += 21; }
    s += `<text class="rname" x="${12 + BADGE}" y="12.2">${esc(c.name)}</text>`;
    s += `<text class="rtype" x="${size.w - 12}" y="12.2" text-anchor="end">${esc(c.type + (c.nullable ? '?' : ''))}</text></g>`;
  });
  let fy = HEAD + 4 + shown.length * ROW + 6;
  if (hidden) { s += `<text class="foot" x="12" y="${fy + 10}">+ ${hidden} other column${hidden > 1 ? 's' : ''}</text>`; fy += FOOT; }
  if (mode === 'full' && t.composite.length) {
    s += `<text class="foot" x="12" y="${fy + 10}">unique together: ${esc(t.composite.map((u) => u.join(' + ')).join('; '))}</text>`;
  }
  return s + '</g>';
}

// crow's foot and bar markers. P is on the table border, o is the next point on the line (outward direction).
function marker(P, o, kind) {
  let dx = o.x - P.x, dy = o.y - P.y;
  const len = Math.hypot(dx, dy) || 1;
  dx /= len; dy /= len;
  const nx = -dy, ny = dx;
  const at = (a, b) => ({ x: P.x + dx * a + nx * b, y: P.y + dy * a + ny * b });
  const line = (a1, b1, a2, b2) => { const p = at(a1, b1), q = at(a2, b2); return `M${p.x.toFixed(1)} ${p.y.toFixed(1)}L${q.x.toFixed(1)} ${q.y.toFixed(1)}`; };
  const circle = (a) => { const c = at(a, 0); return `<circle class="ring" cx="${c.x.toFixed(1)}" cy="${c.y.toFixed(1)}" r="3.8"/>`; };
  if (kind === 'many0') return `<path d="${line(12, 0, 0, 6.5)}${line(12, 0, 0, 0)}${line(12, 0, 0, -6.5)}"/>` + circle(17);
  if (kind === 'one') return `<path d="${line(6, -6, 6, 6)}${line(11, -6, 11, 6)}"/>`;
  if (kind === 'zeroOne') return `<path d="${line(6, -6, 6, 6)}"/>` + circle(12.5);
  return '';
}

async function layout(model, mode) {
  const sizes = {};
  for (const n of model.names) sizes[n] = sizeOf(model.tables[n], mode);
  const col = {}; const order = new Map();
  L2.COLUMNS.forEach((c, i) => c.filter((t) => !t.startsWith('gap:')).forEach((t, j) => { col[t] = i; order.set(t, j); }));
  const info = L2.sidesFor(model, col, order);
  const cnt = L2.portCount(model, info);
  for (const t of model.names) {
    const c = cnt[t] || { L: 0, R: 0, T: 0, B: 0 };
    sizes[t].h = Math.max(sizes[t].h, 30 + 6 + 16 * Math.max(c.L, c.R) + 14);
    sizes[t].w = Math.max(sizes[t].w, 16 * Math.max(c.T, c.B) + 28);
    sizes[t].h = Math.ceil(sizes[t].h / 8) * 8; sizes[t].w = Math.ceil(sizes[t].w / 8) * 8;
  }
  const gapX = mode === 'full' ? 176 : 144, gapY = mode === 'full' ? 48 : 40;
  const { pos, W, H } = L2.place(model, sizes, gapX, gapY);
  const ports = L2.assignPorts(model, pos, sizes, info);
  const routes = L2.routeAll(model, pos, sizes, ports, W, H);
  return { pos, sizes, routes, W, H };
}

function svgFrom(model, lay, mode, opts) {
  const { pos, sizes, routes } = lay;
  const W = Math.ceil(lay.W) + 20, H = Math.ceil(lay.H) + 20 + (opts.legend ? 100 : 0);
  const eById = new Map(model.edges.map((e) => [e.id, e]));
  let edges = '';
  for (const e of model.edges) {
    const pts = routes[e.id];
    const d = pts.map((p, i) => `${i ? 'L' : 'M'}${p.x.toFixed(1)} ${p.y.toFixed(1)}`).join('');
    const parentKind = e.nullable ? 'zeroOne' : 'one';
    const childKind = e.unique ? 'zeroOne' : 'many0';
    const first = pts[0], second = pts[1], last = pts[pts.length - 1], prev = pts[pts.length - 2];
    edges += `<g class="edge ${e.logical ? 'link' : ''}" data-from="${e.parent}" data-to="${e.child}"><title>${esc(e.child)}.${esc(e.col)} to ${esc(e.parent)}.id${e.logical ? ' (not enforced by the database)' : ''}</title>` +
      `<path class="line" d="${d}"/>${marker(first, second, parentKind)}${marker(last, prev, childKind)}</g>`;
  }
  let tbls = '';
  for (const n of model.names) tbls += tableSvg(model.tables[n], pos[n], sizes[n], model.groups, mode);
  let legend = '';
  if (opts.legend) {
    const y = H - 84;
    const items = [
      ['PK', 'pkp', 'primary key'], ['FK', 'fkp', 'foreign key, enforced by the database'], ['LK', 'lkp', 'link by number, not enforced'], ['UQ', 'uqp', 'unique'],
    ];
    let x = 24;
    legend += `<g class="legend" transform="translate(0,${y})">`;
    for (const [t, c, label] of items) { legend += pill(x, 0, t, c) + `<text class="lt" x="${x + 25}" y="9.5">${esc(label)}</text>`; x += 25 + label.length * 6.3 + 24; }
    x = 24;
    for (const k of Object.keys(model.groups)) { const g = model.groups[k]; legend += `<rect x="${x}" y="24" width="13" height="13" rx="3" fill="${g.color}"/><text class="lt" x="${x + 19}" y="34.5">${esc(g.label)}</text>`; x += 19 + g.label.length * 6.3 + 26; }
    legend += `<text class="lt" x="24" y="58">A ? after a type means the value may be empty.  Line ends: two bars = exactly one, bar and circle = zero or one, crow's foot = many.  Dashed orange line = a link the database does not enforce.</text>`;
    legend += '</g>';
  }
  const style = `
.erd{font-family:'Segoe UI',system-ui,-apple-system,sans-serif}
.erd .bg{fill:var(--erd-bg,#ffffff)}
.erd .body{fill:var(--erd-card,#ffffff);stroke:var(--erd-line,#a9bccf);stroke-width:1.2}
.erd .tname{font:700 13.5px 'Segoe UI',system-ui,sans-serif;fill:#fff}
.erd .rname{font:11px ui-monospace,Consolas,'Cascadia Mono','DejaVu Sans Mono',monospace;fill:var(--erd-ink,#17324d)}
.erd .rtype{font:11px ui-monospace,Consolas,'Cascadia Mono','DejaVu Sans Mono',monospace;fill:var(--erd-soft,#5b6f84)}
.erd .row.pk .rname{font-weight:700}
.erd .row.nul .rname{fill:var(--erd-soft,#5b6f84)}
.erd .rowbg{fill:transparent}
.erd .row:nth-of-type(even) .rowbg{fill:var(--erd-stripe,rgba(60,100,150,.05))}
.erd .foot{font:italic 10.5px 'Segoe UI',system-ui,sans-serif;fill:var(--erd-soft,#5b6f84)}
.erd .pill rect{stroke:none}
.erd .pill text{font:700 7.8px 'Segoe UI',system-ui,sans-serif;letter-spacing:.2px}
.erd .pkp rect{fill:#e8b923}.erd .pkp text{fill:#33260a}
.erd .fkp rect{fill:#3b6ea5}.erd .fkp text{fill:#fff}
.erd .lkp rect{fill:#c8761f}.erd .lkp text{fill:#fff}
.erd .uqp rect{fill:#7b8794}.erd .uqp text{fill:#fff}
.erd .edge path{fill:none;stroke:var(--erd-edge,#4f6f8f);stroke-width:1.3;stroke-linejoin:round}
.erd .edge .ring{fill:var(--erd-card,#ffffff);stroke:var(--erd-edge,#4f6f8f);stroke-width:1.3}
.erd .edge.link path{stroke:#c8761f}.erd .edge.link .ring{stroke:#c8761f}
.erd .edge.link .line{stroke-dasharray:6 4}
.erd .newtag{display:none}.erd .newtag rect{fill:#1f9e5a}.erd .newtag text{font:700 8.5px 'Segoe UI',sans-serif;fill:#fff}
.erd.hl .newtag{display:block}
.erd.hl .row.newrow .rowbg{fill:var(--erd-new,#cdeed6)}
.erd.hl .row.newrow .rname{font-weight:700}
.erd .lt{font:11.5px 'Segoe UI',system-ui,sans-serif;fill:var(--erd-soft,#5b6f84)}
.erd .dim{opacity:.13}
.erd .tbl{cursor:default}
`;
  return `<svg xmlns="http://www.w3.org/2000/svg" class="erd${opts.highlight ? ' hl' : ''}" viewBox="0 0 ${W} ${H}" width="${W}" height="${H}" role="img" aria-label="TaraBasa AI entity relationship diagram">` +
    `<style>${style}</style><rect class="bg" width="${W}" height="${H}"/><g transform="translate(10,10)">${edges}${tbls}</g>${opts.legend ? `<g transform="translate(0,0)">${legend}</g>` : ''}</svg>`;
}

module.exports = { layout, svgFrom, sizeOf, rowsFor };
