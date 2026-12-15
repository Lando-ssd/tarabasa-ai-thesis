// The one-page, shareable view of the ERD: diagram (two zoom levels), what changed, and a data dictionary.
const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

const DELETE_WORDS = { CASCADE: 'deleted with its parent', 'SET NULL': 'kept, link emptied', RESTRICT: 'blocks deleting the parent', 'NO ACTION': 'no action' };

let PENDING = [];
const pendingChip = (info) => (info && PENDING.includes(info.key) ? ' <span class="newchip pend">not live yet</span>' : '');

function colRow(t, c) {
  const keys = [c.pk ? '<span class="k pk">PK</span>' : '', c.fk ? '<span class="k fk">FK</span>' : '', c.lk ? '<span class="k lk">LK</span>' : '', c.uq ? '<span class="k uq">UQ</span>' : ''].join('');
  const notes = [];
  if (c.fk) notes.push(`links to <b>${esc(c.fk.ref)}.${esc(c.fk.refcol)}</b>, ${esc(DELETE_WORDS[c.fk.onDelete] || c.fk.onDelete)}`);
  if (c.lk) notes.push(`${esc(c.lk.note)} Points at <b>${esc(c.lk.ref)}.id</b>.`);
  if (c.enumValues) notes.push('one of: ' + c.enumValues.map(esc).join(', '));
  if (c.note) notes.push(esc(c.note));
  const newTag = c.isNew && !t.isNew ? ` <span class="newchip">new</span>${pendingChip(c.addedIn)}` : '';
  return `<tr class="${c.isNew && !t.isNew ? 'isnew' : ''}"><td class="cn"><code>${esc(c.name)}</code>${newTag}</td><td class="ct">${esc(c.type)}${c.nullable ? '<span class="opt">, may be empty</span>' : ''}</td><td class="ck">${keys}</td><td class="cx">${notes.join('. ')}</td></tr>`;
}

function dictionary(model) {
  let html = '';
  for (const gk of Object.keys(model.groups)) {
    const g = model.groups[gk];
    const members = model.names.filter((n) => model.tables[n].group === gk);
    html += `<details class="grp" open><summary><span class="dot" style="background:${g.color}"></span>${esc(g.label)} <small>${members.length} table${members.length > 1 ? 's' : ''}</small></summary>`;
    for (const n of members) {
      const t = model.tables[n];
      html += `<article class="tb" id="t-${n}"><h3><code>${esc(n)}</code>${t.isNew ? ' <span class="newchip">new table</span>' : ''}</h3><p>${esc(t.desc)}</p>`;
      html += `<div class="scroll"><table><thead><tr><th>Column</th><th>Type</th><th>Key</th><th>What it is</th></tr></thead><tbody>${t.cols.map((c) => colRow(t, c)).join('')}</tbody></table></div>`;
      if (t.composite.length) html += `<p class="uniq">Unique together: ${t.composite.map((u) => '<code>' + esc(u.join(' + ')) + '</code>').join(', ')}. The same combination cannot be stored twice.</p>`;
      html += '</article>';
    }
    html += '</details>';
  }
  return html;
}

function changes(model) {
  let html = '';
  model.sinceDiffs.forEach((d, i) => {
    const groups = new Map();
    for (const id of d.newCols) {
      const [tb, col] = id.split('.');
      const c = model.tables[tb].cols.find((x) => x.name === col);
      const k = tb + '|' + (c.addedIn ? c.addedIn.key : '');
      if (!groups.has(k)) groups.set(k, { tb, info: c.addedIn, cols: [] });
      groups.get(k).cols.push(col);
    }
    const body = `
      <p class="sum">${d.oldTables} tables to <b>${model.counts.app}</b>, enforced keys ${d.oldFk} to <b>${model.counts.enforced}</b>.
      ${d.removedTables.length || d.removedCols.length ? `Removed: ${[...d.removedTables, ...d.removedCols].map((x) => '<code>' + esc(x) + '</code>').join(', ')}.` : 'No table or column was removed.'}</p>
      <h4>New tables (${d.newTables.length})</h4>
      <ul>${d.newTables.map((n) => `<li><code>${esc(n)}</code>, ${esc(model.tables[n].createdIn ? model.tables[n].createdIn.date : '')}. ${esc(model.tables[n].desc)}</li>`).join('') || '<li>None.</li>'}</ul>
      <h4>New columns in tables that already existed (${d.newCols.length})</h4>
      <ul>${[...groups.values()].map((g) => `<li><code>${esc(g.tb)}</code>: ${g.cols.map((c) => '<code>' + esc(c) + '</code>').join(', ')} <span class="why">${g.info ? esc(g.info.date) + ', ' + esc(g.info.label) : ''}</span>${pendingChip(g.info)}</li>`).join('') || '<li>None.</li>'}</ul>
      <h4>Changed</h4>
      <ul>${d.changed.map((c) => `<li><code>${esc(c.id)}</code> went from ${c.from} to ${c.to}.</li>`).join('') || '<li>Nothing.</li>'}</ul>`;
    html += i === 0
      ? `<div class="chg"><h3>Since ${esc(d.label)}</h3>${body}</div>`
      : `<details class="chg"><summary>Since ${esc(d.label)}</summary>${body}</details>`;
  });
  return html;
}

function page(model, svgs, meta) {
  PENDING = meta.pendingKeys || [];
  const c = model.counts;
  const first = model.sinceDiffs[0];
  return `<title>TaraBasa AI Database ERD</title>
<meta name="claude:search" content="Entity relationship diagram of the TaraBasa AI database: 32 tables, every column, foreign keys, what changed since 21 November and since the October manuscript ERD, and a data dictionary.">
<style>
:root{--bg:#f4f7fb;--card:#ffffff;--fg:#14304a;--soft:#52687e;--line:#d3dfec;--accent:#1c6fb8;--accent-bg:#e4f0fb;--new:#1c8a4f;--new-bg:#dcf3e5;--warn-bg:#fff3e0;--warn:#a85d00;
--erd-bg:#ffffff;--erd-card:#ffffff;--erd-line:#a9bccf;--erd-ink:#17324d;--erd-soft:#5b6f84;--erd-edge:#4f6f8f;--erd-stripe:rgba(60,100,150,.06);--erd-new:#cdeed6}
@media (prefers-color-scheme:dark){:root:not([data-theme="light"]){--bg:#0f1822;--card:#17232f;--fg:#e6eef6;--soft:#a2b4c6;--line:#2a3b4c;--accent:#6cb3f0;--accent-bg:#1b3248;--new:#58d68d;--new-bg:#17402b;--warn-bg:#3a2a12;--warn:#f0b35e;
--erd-bg:#111d29;--erd-card:#17232f;--erd-line:#3b5063;--erd-ink:#e6eef6;--erd-soft:#9fb2c4;--erd-edge:#7fa3c4;--erd-stripe:rgba(255,255,255,.045);--erd-new:#17503a;color-scheme:dark}}
:root[data-theme="dark"]{--bg:#0f1822;--card:#17232f;--fg:#e6eef6;--soft:#a2b4c6;--line:#2a3b4c;--accent:#6cb3f0;--accent-bg:#1b3248;--new:#58d68d;--new-bg:#17402b;--warn-bg:#3a2a12;--warn:#f0b35e;
--erd-bg:#111d29;--erd-card:#17232f;--erd-line:#3b5063;--erd-ink:#e6eef6;--erd-soft:#9fb2c4;--erd-edge:#7fa3c4;--erd-stripe:rgba(255,255,255,.045);--erd-new:#17503a;color-scheme:dark}
body{background:var(--bg);color:var(--fg);font:15px/1.55 'Segoe UI',system-ui,-apple-system,sans-serif;padding-inline:max(16px,env(safe-area-inset-left,0px))}
main{max-width:1240px;margin:0 auto;padding-block:26px 56px}
h1{font-size:30px;line-height:1.15;margin:4px 0 10px;text-wrap:balance}
h2{font-size:21px;margin:0 0 10px;text-wrap:balance}
h3{font-size:17px;margin:0 0 6px}
h4{font-size:14px;margin:14px 0 4px;color:var(--soft);text-transform:uppercase;letter-spacing:.06em}
p{margin:0 0 10px}
code{font:13px ui-monospace,Consolas,'Cascadia Mono',monospace;background:var(--accent-bg);padding:1px 5px;border-radius:4px}
.eyebrow{font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:var(--accent);font-weight:700;margin:0}
.lead{color:var(--soft);max-width:72ch}
.facts{display:flex;flex-wrap:wrap;gap:8px 22px;list-style:none;padding:0;margin:14px 0 0}
.facts li{font-size:14px;color:var(--soft)}
.facts b{font-size:22px;color:var(--fg);font-variant-numeric:tabular-nums;margin-right:4px}
section{margin-top:36px}
.callouts{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;margin-top:18px}
.callout{background:var(--card);border:1px solid var(--line);border-left:4px solid var(--accent);border-radius:10px;padding:12px 14px}
.callout h3{font-size:15px}
.callout p{margin:0;color:var(--soft);font-size:14px}
.callout.warn{border-left-color:var(--warn)}
.bar{display:flex;flex-wrap:wrap;gap:10px 18px;align-items:center;margin:10px 0}
.seg{display:inline-flex;border:1px solid var(--line);border-radius:9px;overflow:hidden;background:var(--card)}
.seg button,.zoom button{font:inherit;font-size:14px;color:var(--fg);background:transparent;border:0;padding:8px 14px;cursor:pointer}
.seg button[aria-pressed="true"]{background:var(--accent);color:#fff;font-weight:600}
.zoom{display:inline-flex;border:1px solid var(--line);border-radius:9px;overflow:hidden;background:var(--card)}
.zoom button{border-left:1px solid var(--line);min-width:42px}
.zoom button:first-child{border-left:0}
.seg button:focus-visible,.zoom button:focus-visible,.tgl input:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.tgl{display:inline-flex;align-items:center;gap:8px;font-size:14px;cursor:pointer}
.tgl input{width:18px;height:18px;accent-color:var(--new)}
#vp{border:1px solid var(--line);border-radius:12px;background:var(--erd-bg);overflow:auto;height:min(78vh,900px);overscroll-behavior:contain}
#vp svg{display:block}
#vp svg .tbl{cursor:pointer}
.hint{font-size:13px;color:var(--soft);margin-top:8px}
.chg{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:14px 18px;margin-bottom:12px}
.chg summary{cursor:pointer;font-weight:700;font-size:16px}
.chg ul{margin:0;padding-left:20px}
.chg li{margin:3px 0}
.why{color:var(--soft);font-size:13px}
.sum{color:var(--soft)}
.grp{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:6px 16px 8px;margin-bottom:12px}
.grp>summary{cursor:pointer;font-weight:700;font-size:17px;padding:8px 0;display:flex;align-items:center;gap:10px}
.grp>summary small{color:var(--soft);font-weight:400;font-size:13px}
.dot{width:14px;height:14px;border-radius:4px;display:inline-block;flex:none}
.tb{border-top:1px solid var(--line);padding:14px 0 6px}
.tb h3 code{font-size:16px;background:none;padding:0}
.scroll{overflow-x:auto}
table{border-collapse:collapse;width:100%;min-width:560px;font-size:14px}
th{text-align:left;font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:var(--soft);border-bottom:1px solid var(--line);padding:6px 8px}
td{padding:6px 8px;border-bottom:1px solid var(--line);vertical-align:top}
td.cn{white-space:nowrap}
td.cn code{background:none;padding:0;font-size:13px}
td.ct{white-space:nowrap;color:var(--soft);font-size:13px}
td.cx{color:var(--soft);font-size:13.5px;min-width:200px}
td.cx b{color:var(--fg);font-weight:600}
.opt{font-size:12px}
tr.isnew td{background:var(--new-bg)}
.k{display:inline-block;font-size:10px;font-weight:700;padding:1px 5px;border-radius:4px;margin-right:3px;color:#fff;letter-spacing:.03em}
.k.pk{background:#e8b923;color:#33260a}.k.fk{background:#3b6ea5}.k.lk{background:#c8761f}.k.uq{background:#7b8794}
.newchip.pend{background:var(--warn);}
.newchip{font-size:11px;font-weight:700;background:var(--new);color:#fff;padding:1px 7px;border-radius:999px;margin-left:6px;font-family:'Segoe UI',system-ui,sans-serif}
@media (prefers-color-scheme:dark){.newchip{color:#08240f}}
.uniq{font-size:13.5px;color:var(--soft);margin:8px 0 6px}
.notes li{margin:6px 0}
.notes{padding-left:20px;max-width:90ch}
.meta{font-size:13px;color:var(--soft)}
@media (max-width:560px){h1{font-size:25px}}
</style>
<main>
<header>
  <p class="eyebrow">Database design</p>
  <h1>TaraBasa AI database ERD</h1>
  <p class="lead">Drawn from the real migrations, not from memory. Every table, column and key below was read back from a database built by running all ${c.migrations} migrations. ${esc(meta.state)}</p>
  <ul class="facts">
    <li><b>${c.app}</b>tables</li><li><b>${c.columns}</b>columns</li><li><b>${c.enforced}</b>foreign keys enforced</li><li><b>${c.logical}</b>links by number only</li><li><b>${c.framework}</b>Laravel tables not drawn</li>
  </ul>
  <div class="callouts">
    <div class="callout"><h3>A learner is not a user</h3><p>Teachers, Parents and the Admin sign in through <code>users</code>. A child has their own table, <code>learners</code>, and signs in with a Learner Code and PIN. That is why <code>users.user_type</code> only has Teacher, Parent and Admin.</p></div>
    <div class="callout"><h3>Parents and children are many to many</h3><p>One child can have more than one guardian and a parent can have more than one child, so <code>parent_learners</code> sits between <code>parents</code> and <code>learners</code>.</p></div>
    <div class="callout warn"><h3>Four links have no database key</h3><p>The dashed orange lines: <code>consent_records</code> to <code>users</code> and <code>learners</code>, <code>activity_generations</code> to <code>classes</code>, <code>scoring_jobs</code> to <code>activities</code>. The database does not check them.</p></div>
  </div>
</header>

<section id="diagram">
  <h2>The diagram</h2>
  <div class="bar">
    <div class="seg" role="group" aria-label="How much to show"><button type="button" id="m-over" aria-pressed="true">Keys only</button><button type="button" id="m-full" aria-pressed="false">All columns</button></div>
    <div class="zoom" role="group" aria-label="Zoom"><button type="button" id="z-out" aria-label="Zoom out">&minus;</button><button type="button" id="z-fit">Fit</button><button type="button" id="z-100">100%</button><button type="button" id="z-in" aria-label="Zoom in">+</button></div>
    <label class="tgl"><input type="checkbox" id="hl"> Show what changed since ${esc(first ? first.label : '')}</label>
  </div>
  <div id="vp" tabindex="0" aria-label="Entity relationship diagram, scrollable">
    <div id="v-over">${svgs.overview}</div>
    <div id="v-full" hidden>${svgs.full}</div>
  </div>
  <p class="hint">Point at a table to light up its links. Click a table to jump to its columns below. Scroll to move around.</p>
</section>

<section id="changes">
  <h2>What changed</h2>
  ${changes(model)}
</section>

<section id="dictionary">
  <h2>Every table and column</h2>
  <p class="lead">The same facts as the diagram, in words. Green rows are new since ${esc(first ? first.label : '')}.</p>
  ${dictionary(model)}
</section>

<section id="notes">
  <h2>How this was checked, and what it cannot show</h2>
  <ul class="notes">
    <li>The tables, columns, primary keys, foreign keys and unique keys were read back from a blank database built by the ${c.migrations} migrations. Nothing was typed in by hand except the one line descriptions.</li>
    <li>Column types come from the migration files, because the blank test database cannot say JSON or enum. The live site uses TiDB, built by the same migrations. This was not checked against the live database itself.</li>
    <li>The four links by number were found by listing every column that ends in <code>_id</code> and has no foreign key, then reading how the code uses it. Plain values such as <code>activities.generation_id</code> (a batch id shared by activities written together) and <code>learners.avatar_id</code> are not links, so they are not drawn.</li>
    <li>Not drawn: the ${c.framework} Laravel tables (${c.frameworkNames.map((n) => '<code>' + esc(n) + '</code>').join(', ')}). Two of them point at the app by number: <code>sessions.user_id</code> and <code>personal_access_tokens</code> (a token belongs to a user or to a learner).</li>
    <li>An ERD shows storage, not rules. Rules kept in code, such as one grade per class, non readers and readers never sharing a class, and the school year states, do not appear here.</li>
    <li>${esc(meta.pending)}</li>
  </ul>
  <p class="meta">${esc(meta.footer)}</p>
</section>
</main>
<script>
(function(){
  var vp=document.getElementById('vp'),views={over:document.getElementById('v-over'),full:document.getElementById('v-full')};
  var mode='over',zoom={over:null,full:null};
  function svg(){return views[mode].querySelector('svg');}
  function size(s){return {w:+s.getAttribute('width'),h:+s.getAttribute('height')};}
  function apply(){var s=svg(),d=size(s),z=zoom[mode];s.style.width=(d.w*z)+'px';s.style.height=(d.h*z)+'px';vp.style.height=Math.round(Math.min(window.innerHeight*0.78,900,d.h*z+6))+'px';}
  function fit(){var d=size(svg());zoom[mode]=Math.max(0.12,Math.min(1,(vp.clientWidth-4)/d.w));apply();vp.scrollTo(0,0);}
  function start(){var d=size(svg()),f=Math.max(0.12,Math.min(1,(vp.clientWidth-4)/d.w));zoom[mode]=vp.clientWidth<600?Math.max(f,0.5):f;apply();vp.scrollTo(0,0);}
  function setMode(m){mode=m;views.over.hidden=m!=='over';views.full.hidden=m!=='full';
    document.getElementById('m-over').setAttribute('aria-pressed',m==='over');document.getElementById('m-full').setAttribute('aria-pressed',m==='full');
    if(zoom[m]===null)start();else apply();vp.scrollTo(0,0);syncHl();}
  function bump(f){var z=zoom[mode]*f;zoom[mode]=Math.max(0.12,Math.min(2.5,z));apply();}
  document.getElementById('m-over').onclick=function(){setMode('over');};
  document.getElementById('m-full').onclick=function(){setMode('full');};
  document.getElementById('z-fit').onclick=fit;
  document.getElementById('z-100').onclick=function(){zoom[mode]=1;apply();};
  document.getElementById('z-in').onclick=function(){bump(1.25);};
  document.getElementById('z-out').onclick=function(){bump(0.8);};
  function syncHl(){var on=document.getElementById('hl').checked;['over','full'].forEach(function(k){var s=views[k].querySelector('svg');if(s)s.classList.toggle('hl',on);});}
  document.getElementById('hl').onchange=syncHl;
  function clear(s){s.querySelectorAll('.dim').forEach(function(e){e.classList.remove('dim');});}
  function focusOn(s,id){clear(s);if(!id)return;var rel={};rel[id]=1;
    s.querySelectorAll('.edge').forEach(function(e){var on=e.dataset.from===id||e.dataset.to===id;if(on){rel[e.dataset.from]=1;rel[e.dataset.to]=1;}else e.classList.add('dim');});
    s.querySelectorAll('.tbl').forEach(function(t){if(!rel[t.dataset.id])t.classList.add('dim');});}
  vp.addEventListener('mouseover',function(ev){var t=ev.target.closest&&ev.target.closest('.tbl');focusOn(svg(),t?t.dataset.id:null);});
  vp.addEventListener('mouseleave',function(){clear(svg());});
  vp.addEventListener('click',function(ev){var t=ev.target.closest&&ev.target.closest('.tbl');if(!t)return;
    var el=document.getElementById('t-'+t.dataset.id);if(!el)return;var d=el.closest('details');if(d)d.open=true;el.scrollIntoView({behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'});});
  var rt;window.addEventListener('resize',function(){clearTimeout(rt);rt=setTimeout(function(){if(zoom[mode]!==null&&zoom[mode]<=1.001&&Math.abs(zoom[mode]-(vp.clientWidth-4)/size(svg()).w)<0.02)fit();},150);});
  start();
})();
</script>
`;
}

module.exports = { page };
