#!/usr/bin/env node
// Rebuilds the TaraBasa AI ERD from the migrations, so the picture cannot drift from the database.
//
//   node tools/erd/build.cjs --since 5593673:"21 Nov 2026 (defense deck)" --since a5010e2:"20 Oct 2026 (manuscript ERD v2)" --png
//
// It never touches your real database: the migrations run on a throw-away SQLite file in the temp folder.
// Needs: node, php (set PHP=path if "php" is not on the PATH), git, and for --png the Microsoft Edge browser.
const fs = require('fs');
const os = require('os');
const path = require('path');
const cp = require('child_process');
const { build } = require('./model.cjs');
const { layout, svgFrom } = require('./render.cjs');
const { page } = require('./page.cjs');

const root = path.resolve(__dirname, '..', '..');
const args = process.argv.slice(2);
const opt = { since: [], out: path.join(root, 'docs', 'database-reference', 'erd'), png: false, php: process.env.PHP || 'php' };
for (let i = 0; i < args.length; i++) {
  if (args[i] === '--since') { const v = args[++i]; const k = v.indexOf(':'); opt.since.push({ ref: v.slice(0, k), label: v.slice(k + 1) }); }
  else if (args[i] === '--out') opt.out = path.resolve(args[++i]);
  else if (args[i] === '--png') opt.png = true;
  else if (args[i] === '--php') opt.php = args[++i];
  else if (args[i] === '--fragment') opt.keepFragment = path.resolve(args[++i]);
  else throw new Error('Unknown option ' + args[i]);
}

function run(cmd, a, o = {}) {
  const r = cp.spawnSync(cmd, a, { cwd: root, encoding: 'utf8', ...o });
  if (r.error) throw new Error(`Could not run "${cmd}": ${r.error.message}`);
  if (r.status !== 0) throw new Error(`${cmd} ${a.join(' ')} failed:\n${r.stdout}\n${r.stderr}`);
  return r.stdout;
}

const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'tarabasa-erd-'));
const realDb = path.join(root, 'database', 'database.sqlite');
const realBefore = fs.existsSync(realDb) ? fs.statSync(realDb).mtimeMs : null;

function schemaFrom(migrationsDir, name) {
  const db = path.join(tmp, name + '.sqlite');
  fs.writeFileSync(db, '');
  const env = { ...process.env, DB_CONNECTION: 'sqlite', DB_DATABASE: db };
  const mp = migrationsDir ? [`--path=${migrationsDir}`, '--realpath'] : [];
  run(opt.php, ['artisan', 'migrate', '--force', ...mp], { env });
  const json = path.join(tmp, name + '.json');
  run(opt.php, [path.join(__dirname, 'dump_schema.php'), db, json]);
  return JSON.parse(fs.readFileSync(json, 'utf8'));
}

(async () => {
  console.log('Building the current schema from the migrations...');
  const schema = schemaFrom(null, 'now');
  const since = [];
  for (const [i, s] of opt.since.entries()) {
    console.log(`Building the schema as of ${s.ref}...`);
    const tar = path.join(tmp, `old${i}.tar`);
    const dir = path.join(tmp, `old${i}`);
    fs.mkdirSync(dir);
    run('git', ['archive', '--format=tar', '-o', tar, s.ref, 'database/migrations']);
    run('tar', ['-xf', path.relative(dir, tar).split(path.sep).join('/')], { cwd: dir });
    since.push({ label: s.label, schema: schemaFrom(path.join(dir, 'database', 'migrations'), 'old' + i) });
  }
  if (realBefore !== null && fs.statSync(realDb).mtimeMs !== realBefore) throw new Error('The real database file changed. Stop and check it.');

  const migDir = path.join(root, 'database', 'migrations');
  const model = build({ schema, since, migDir });

  fs.mkdirSync(opt.out, { recursive: true });
  const written = [];
  const put = (name, content) => { fs.writeFileSync(path.join(opt.out, name), content); written.push(name); };
  const lays = { overview: await layout(model, 'overview'), full: await layout(model, 'full') };
  const plain = { overview: svgFrom(model, lays.overview, 'overview', { legend: true, highlight: false }), full: svgFrom(model, lays.full, 'full', { legend: true, highlight: false }) };
  put('TaraBasa-ERD-keys-only.svg', plain.overview);
  put('TaraBasa-ERD-all-columns.svg', plain.full);
  if (since.length) put('TaraBasa-ERD-all-columns-changes.svg', svgFrom(model, lays.full, 'full', { legend: true, highlight: true }));

  // what is in this working copy but not committed yet
  const status = run('git', ['status', '--porcelain', '--', 'database/migrations']).split(/\r?\n/).filter(Boolean);
  const pendingFiles = status.map((l) => path.basename(l.slice(3).trim()));
  const head = run('git', ['rev-parse', '--short', 'HEAD']).trim();
  let pending = 'Every migration is committed.';
  if (pendingFiles.length) {
    const bits = pendingFiles.map((f) => {
      const key = (f.match(/^\d{4}_\d{2}_\d{2}_\d{6}/) || [''])[0];
      const cols = Object.values(model.tables).flatMap((t) => t.cols.filter((c) => c.addedIn && c.addedIn.key === key).map((c) => `${t.name}.${c.name}`));
      return `${f}${cols.length ? ' (' + cols.join(', ') + ')' : ''}`;
    });
    pending = `Not live yet: ${bits.join('; ')} ${bits.length > 1 ? 'are' : 'is'} in this working copy but not committed, so ${bits.length > 1 ? 'they do' : 'it does'} not exist on the live site until it is committed and deployed.`;
  }
  const date = new Date().toISOString().slice(0, 10);
  const meta = {
    state: `Read on ${date} from the working copy at commit ${head}.`,
    pending,
    pendingKeys: pendingFiles.map((f) => (f.match(/^\d{4}_\d{2}_\d{2}_\d{6}/) || [''])[0]).filter(Boolean),
    footer: `Built by tools/erd/build.cjs on ${date}. Run it again after any new migration so this page never goes stale.`,
  };
  const fragment = page(model, { overview: plain.overview, full: plain.full }, meta);
  // a complete page you can open by double clicking (and publish): title and description go in the head
  const titleTag = fragment.match(/<title>[\s\S]*?<\/title>/)[0];
  const searchTag = fragment.match(/<meta name="claude:search"[^>]*>/)[0];
  const bodyPart = fragment.replace(titleTag, '').replace(searchTag, '');
  put('TaraBasa-ERD-page.html', `<!DOCTYPE html>\n<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">\n${titleTag}\n${searchTag}\n</head><body style="margin:0">${bodyPart}\n</body></html>\n`);
  fs.writeFileSync(path.join(tmp, 'publish.html'), fragment);

  if (opt.png) {
    const edge = process.env.EDGE || ['C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', 'C:/Program Files/Microsoft/Edge/Application/msedge.exe'].find((p) => fs.existsSync(p));
    if (!edge) console.log('PNG skipped: Microsoft Edge was not found. Set EDGE=path to msedge.exe.');
    else {
      for (const name of written.filter((n) => n.endsWith('.svg'))) {
        const svgPath = path.join(opt.out, name);
        const m = fs.readFileSync(svgPath, 'utf8').match(/viewBox="0 0 (\d+) (\d+)"/);
        const png = svgPath.replace(/\.svg$/, '.png');
        const prof = path.join(tmp, 'edge-' + name);
        cp.spawnSync(edge, ['--headless=new', '--disable-gpu', `--user-data-dir=${prof}`, '--hide-scrollbars', '--force-device-scale-factor=2', `--window-size=${m[1]},${m[2]}`, `--screenshot=${png}`, 'file:///' + svgPath.replace(/\\/g, '/')], { timeout: 120000 });
        if (fs.existsSync(png)) written.push(path.basename(png)); else console.log('PNG failed for ' + name);
      }
    }
  }
  console.log(`\n${model.counts.app} tables, ${model.counts.columns} columns, ${model.counts.enforced} foreign keys, ${model.counts.logical} links by number.`);
  for (const d of model.sinceDiffs) console.log(`Since ${d.label}: ${d.oldTables} tables to ${model.counts.app}; +${d.newTables.length} tables, +${d.newCols.length} columns; removed: ${d.removedTables.length + d.removedCols.length}`);
  console.log('Written to ' + opt.out + ':\n  ' + written.join('\n  '));
  if (opt.keepFragment) fs.copyFileSync(path.join(tmp, 'publish.html'), opt.keepFragment);
  fs.rmSync(tmp, { recursive: true, force: true });
})().catch((e) => { console.error('\nFAILED: ' + e.message); console.error('(temp files left in ' + tmp + ')'); process.exit(1); });
