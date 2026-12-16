// Builds the ERD model from the REAL schema (read from the migrated database) plus a few hand-written facts.
// Nothing here is guessed: tables, columns, keys come from schema.json; types from the migrations; "new" from the old schema.
const fs = require('fs');
const path = require('path');

const FW = new Set(['cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations', 'password_reset_tokens', 'personal_access_tokens', 'sessions']);

const GROUPS = {
  accounts: { label: 'Accounts and consent', color: '#3b6ea5' },
  school: { label: 'Teacher, classes and school year', color: '#1f8a70' },
  learner: { label: 'Learner', color: '#c46d1a' },
  reading: { label: 'Reading and words', color: '#7a5aa6' },
  activity: { label: 'Activities', color: '#2a7a99' },
  repo: { label: 'Shared activities and payments', color: '#b4466c' },
  system: { label: 'Admin and system', color: '#66727f' },
};

const GROUP_OF = {
  users: 'accounts', teachers: 'accounts', parents: 'accounts', user_photos: 'accounts', consent_records: 'accounts',
  classes: 'school', school_years: 'school', promotion_records: 'school', teacher_alert_actions: 'school', license_documents: 'school', plan_payments: 'school',
  learners: 'learner', learner_photos: 'learner', learner_pin_changes: 'learner', parent_learners: 'learner', learner_badges: 'learner', game_plays: 'learner', notifications: 'learner',
  reading_checks: 'reading', reading_sessions: 'reading', personal_word_bank: 'reading', scoring_jobs: 'reading',
  activities: 'activity', activity_photos: 'activity', activity_assignments: 'activity', activity_generations: 'activity',
  practice_topics: 'activity', practice_items: 'activity', practice_item_hides: 'activity',
  open_repository_listings: 'repo', repository_unlocks: 'repo', repository_ratings: 'repo', payments: 'repo',
  admin_actions: 'system', data_erasures: 'system', service_failures: 'system',
};

// Links the database does NOT enforce (no FOREIGN KEY), but the code treats as links. Each one was read in the models/migrations.
const LOGICAL = [
  { table: 'consent_records', col: 'user_id', to: 'users', note: 'Who ticked the box. Not enforced, so the record stays after an account is erased.' },
  { table: 'consent_records', col: 'learner_id', to: 'learners', note: 'The child the consent was about, when there is one. Not enforced.' },
  { table: 'activity_generations', col: 'class_id', to: 'classes', note: 'The class a "write it for a class" request was based on. Not enforced.' },
  { table: 'scoring_jobs', col: 'activity_id', to: 'activities', note: 'The activity being read. Not enforced.' },
  { table: 'practice_items', col: 'topic_key', to: 'practice_topics', note: 'The topic\'s key (a short word such as animals), not its number. Not enforced, so a topic can be renamed without touching the words.' },
];

const DESC = {
  users: 'One sign-in account for a Teacher, a Parent or the Admin. A learner is never a user: learners have their own table and sign in with a Learner Code and PIN.',
  teachers: 'Teacher profile, one per Teacher account: school, approval status, grades handled, PRC licence check and plan.',
  parents: 'Parent profile, one per Parent account: screen language and text size.',
  user_photos: 'A Teacher or Parent\'s own photo, kept in the database and shown only to that person.',
  consent_records: 'One row per consent box ticked or withdrawn: who, for which child, which version of the legal pages, and when.',
  classes: 'A teacher\'s class. One grade only. The section is the class name. An archived class keeps its history and returns empty.',
  practice_topics: 'The topic list for practice words (animals, food, and so on). Each topic is the team\'s draft until the Admin records the expert it was chosen with: name, role and date.',
  practice_items: 'A practice word or sentence the games use. No teacher means the starter set the Admin keeps; a teacher means that teacher\'s own, for their class only.',
  practice_item_hides: 'A starter word or sentence a teacher hid for their own class. Bringing it back removes the row.',
  school_years: 'The first and last day of a teacher\'s school year, typed by the teacher. Drives what a class may do and when children can move up.',
  promotion_records: 'A child released to the next grade by one teacher and claimed by the next.',
  teacher_alert_actions: 'Which alert a teacher has handled for which learner, so it stays hidden until there is new evidence.',
  license_documents: 'The photos a teacher sends for the PRC licence check. Only the Admin can open them. Deleted 30 days after the decision.',
  plan_payments: 'One payment for a teacher\'s plan. Only the demo checkout exists (pretend money).',
  learners: 'The child. Signs in with a Learner Code and a 4 digit PIN (stored hashed). Holds grade, class, reading level and rung, points and streak.',
  learner_photos: 'A child\'s photo, kept in the database and never public.',
  activity_photos: 'A teacher\'s own photo or drawing on one story. Shown only to that teacher, the children it reaches and their parents.',
  learner_pin_changes: 'One time a guardian set a new PIN for a child. Never holds the PIN.',
  parent_learners: 'Links a parent to a child. Many parents can have the same child and a parent can have many children.',
  learner_badges: 'A badge a child has earned. One row per child per badge.',
  game_plays: 'A finished Practice Games round. Only read for the Games badges.',
  notifications: 'A message for a user (alerts, class notices, shared activity news), optionally about one learner.',
  reading_checks: 'The record of a child\'s first reading check: letters, words, stories and the level found.',
  reading_sessions: 'One scored reading by a child of one activity: accuracy, speed, mistakes and the level before and after.',
  personal_word_bank: 'The words a child missed ("My words"). A right try earns one dot a day; three dots learns the word.',
  scoring_jobs: 'One recording waiting to be scored in the background. Moves forward: queued, running, done or failed.',
  activities: 'A reading activity: the passage, grade, type, difficulty and status, who wrote it, whether it is shared, and its picture settings.',
  activity_assignments: 'Gives an activity to one learner, to a class, or to a group or reading level inside a class.',
  activity_generations: 'One request to the activity writing service from a teacher, with its status and result.',
  open_repository_listings: 'An activity a teacher has shared to the repository, free or paid.',
  repository_unlocks: 'A parent unlocking a shared activity for one child.',
  repository_ratings: 'A parent\'s star rating and comment on a shared activity.',
  payments: 'A parent\'s payment attempt for a paid shared activity (demo checkout or PayMongo test mode).',
  admin_actions: 'The Admin\'s activity log: what was done to which account, and why.',
  data_erasures: 'A note that an erasure was done on request. Holds no personal details.',
  service_failures: 'One failed call to a teammate service, kept for the Admin\'s System health screen.',
};

// Column notes. Only facts that were read in the code or migrations.
const NOTE = {
  'users.user_type': 'A learner is never a user.',
  'learners.pin': 'Stored hashed.',
  'learners.class_id': 'Empty when the child is in no class.',
  'learners.reading_rung': '0 to 6. Moves only after three strong readings.',
  'learners.learner_code': 'Looks like TB26-48293.',
  'learners.home_language': 'Kept for history. The app no longer asks this question.',
  'classes.name': 'The section.',
  'classes.former_name': 'What the class was called before the section became its name. Written once by a migration.',
  'classes.archived_at': 'Set when the class is archived. The class comes back empty.',
  'teachers.employee_id': 'No longer asked at sign up.',
  'teachers.license_status': 'Where the PRC licence check is.',
  'activities.picture': 'The picture word for a story or sentences (Mulberry symbol). Empty means no picture.',
  'activities.word_pictures': 'On means single words show their pictures after reading.',
  'activities.generation_id': 'A batch id shared by the activities written together. It is not a link to another table.',
  'activities.status': 'Draft, Approved or Rejected.',
  'practice_topics.status': 'draft (the team\'s draft), waiting or confirmed. Confirmed means an expert is recorded.',
  'practice_topics.chosen_by': 'The expert the topic was chosen with. Typed by the Admin.',
  'practice_items.kind': 'word or sentence.',
  'practice_items.level': 'Worked out from the length: a word by its letters, a sentence by its words.',
  'practice_items.teacher_id': 'Empty for the starter set. A teacher\'s own item reaches only that teacher\'s class.',
  'personal_word_bank.times_drilled': 'The dots. Three dots learns the word.',
  'personal_word_bank.practised_on': 'The day of the last dot. One dot a day.',
  'personal_word_bank.removed_at': 'A teacher or parent removed the word. It stays removed.',
  'payments.amount_centavos': 'Whole centavos, not pesos.',
  'payments.provider': 'demo or paymongo.',
  'activity_assignments.reading_band': 'Set when an activity goes to one reading level inside a class.',
  'scoring_jobs.id': 'A random id (uuid), not a counter.',
};

const TYPE_MAP = {
  string: 'varchar', char: 'char', text: 'text', mediumText: 'mediumtext', longText: 'longtext', json: 'json', jsonb: 'json',
  integer: 'int', unsignedInteger: 'int', tinyInteger: 'tinyint', unsignedTinyInteger: 'tinyint', smallInteger: 'smallint',
  unsignedSmallInteger: 'smallint', bigInteger: 'bigint', unsignedBigInteger: 'bigint', foreignId: 'bigint',
  boolean: 'boolean', date: 'date', dateTime: 'datetime', timestamp: 'timestamp', decimal: 'decimal', float: 'float', double: 'double',
  unsignedDecimal: 'decimal', binary: 'blob', longBlob: 'longblob', uuid: 'char', ulid: 'char', ipAddress: 'varchar', foreignUuid: 'char',
};

// Reads the migration files in order: column types (as MySQL/TiDB stores them), enum values, and the file that first made each table or column.
function scanMigrations(migDir) {
  const types = {}, enums = {}, tableFile = {}, colFile = {};
  for (const f of fs.readdirSync(migDir).sort()) {
    if (!f.endsWith('.php')) continue;
    const src = fs.readFileSync(path.join(migDir, f), 'utf8').split('public function down')[0];
    let cur = null;
    for (const line of src.split(/\r?\n/)) {
      let m = line.match(/Schema::(create|table)\(\s*'(\w+)'/);
      if (m) { cur = m[2]; types[cur] = types[cur] || {}; if (m[1] === 'create' && !tableFile[cur]) tableFile[cur] = f; continue; }
      if (!cur) continue;
      const note = (name, type) => { types[cur][name] = type; if (!colFile[cur + '.' + name]) colFile[cur + '.' + name] = f; };
      m = line.match(/\$table->enum\(\s*'(\w+)',\s*\[([^\]]*)\]/);
      if (m) { (enums[cur] = enums[cur] || {})[m[1]] = [...m[2].matchAll(/'([^']*)'/g)].map((x) => x[1]); note(m[1], 'enum'); continue; }
      m = line.match(/\$table->(\w+)\(\s*'(\w+)'/);
      if (m && TYPE_MAP[m[1]]) { note(m[2], TYPE_MAP[m[1]]); continue; }
      if (/\$table->id\(\s*\)/.test(line)) note('id', 'bigint');
      if (/\$table->timestamps\(\s*\)/.test(line)) { note('created_at', 'timestamp'); note('updated_at', 'timestamp'); }
      if (/\$table->rememberToken\(\s*\)/.test(line)) note('remember_token', 'varchar');
      m = line.match(/\$table->morphs\(\s*'(\w+)'/);
      if (m) { note(m[1] + '_type', 'varchar'); note(m[1] + '_id', 'bigint'); }
    }
  }
  return { types, enums, tableFile, colFile };
}

const MIGRATION_LABEL = {
  '2026_11_29_000100': 'the class name follows the section',
  '2026_12_03_000100': 'teacher licence and plans',
  '2026_12_03_000200': 'first reading check records',
  '2026_12_07_000100': 'school year dates',
  '2026_12_07_000200': 'archive instead of delete',
  '2026_12_07_000300': 'parent language and text size',
  '2026_12_13_000100': 'My words',
  '2026_12_14_000100': 'pictures on reading screens',
  '2026_11_20_000100': 'payments',
};
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
function fileInfo(f) {
  const m = f.match(/^(\d{4})_(\d{2})_(\d{2})_(\d{6})/);
  if (!m) return { key: f, date: '', label: f };
  const key = `${m[1]}_${m[2]}_${m[3]}_${m[4]}`;
  const humanized = f.replace(/^\d{4}_\d{2}_\d{2}_\d{6}_/, '').replace(/\.php$/, '').replace(/_/g, ' ');
  return { key, date: `${+m[3]} ${MONTHS[+m[2] - 1]}`, label: MIGRATION_LABEL[key] || humanized };
}

function diff(schemaNew, schemaOld) {
  const names = (s) => Object.keys(s).filter((t) => !FW.has(t));
  const o = new Set(names(schemaOld)), n = names(schemaNew);
  const newTables = n.filter((t) => !o.has(t));
  const newCols = [], changed = [];
  for (const t of n) {
    if (!o.has(t)) continue;
    const oc = new Map(schemaOld[t].columns.map((c) => [c.name, c]));
    for (const c of schemaNew[t].columns) {
      const x = oc.get(c.name);
      if (!x) newCols.push(`${t}.${c.name}`);
      else if (x.notnull !== c.notnull && !c.pk) changed.push({ id: `${t}.${c.name}`, from: x.notnull ? 'required' : 'optional', to: c.notnull ? 'required' : 'optional' });
    }
  }
  const removedTables = [...o].filter((t) => !schemaNew[t]);
  const removedCols = [];
  for (const t of n) {
    if (!o.has(t)) continue;
    const nc = new Set(schemaNew[t].columns.map((c) => c.name));
    for (const c of schemaOld[t].columns) if (!nc.has(c.name)) removedCols.push(`${t}.${c.name}`);
  }
  const fk = (s) => Object.values(s).reduce((a, v) => a + v.fks.length, 0);
  return { newTables, newCols, changed, removedTables, removedCols, oldTables: o.size, oldFk: fk(schemaOld) };
}

function build({ schema, since, migDir }) {
  const mig = scanMigrations(migDir);
  const { types, enums } = mig;
  const old = since && since.length ? since[0].schema : null;

  const names = Object.keys(schema).filter((t) => !FW.has(t));
  const missingGroup = names.filter((t) => !GROUP_OF[t]);
  if (missingGroup.length) throw new Error('A table has no area yet (add it to GROUP_OF and DESC in model.cjs): ' + missingGroup.join(', '));
  const extraGroup = Object.keys(GROUP_OF).filter((t) => !schema[t]);
  if (extraGroup.length) throw new Error('model.cjs lists a table that no longer exists: ' + extraGroup.join(', '));

  const edges = [];
  const tables = {};
  for (const t of names) {
    const s = schema[t];
    const fkCols = new Map(s.fks.map((f) => [f.col, f]));
    const singleUnique = new Set(s.unique.filter((u) => u.length === 1).map((u) => u[0]));
    const oldCols = old && old[t] ? new Set(old[t].columns.map((c) => c.name)) : null;
    const logical = LOGICAL.filter((l) => l.table === t);
    const lkCols = new Map(logical.map((l) => [l.col, l]));
    const cols = s.columns.map((c) => {
      const ty = (types[t] && types[t][c.name]) || (enums[t] && enums[t][c.name] ? 'enum' : c.type);
      const fk = fkCols.get(c.name), lk = lkCols.get(c.name);
      return {
        name: c.name, type: ty, nullable: !c.notnull && !c.pk, pk: !!c.pk,
        fk: fk ? { ref: fk.ref, refcol: fk.refcol, onDelete: fk.delete } : null,
        lk: lk ? { ref: lk.to, note: lk.note } : null,
        uq: singleUnique.has(c.name) && !c.pk,
        isNew: !!old && (oldCols ? !oldCols.has(c.name) : true),
        addedIn: mig.colFile[t + '.' + c.name] ? fileInfo(mig.colFile[t + '.' + c.name]) : null,
        enumValues: enums[t] && enums[t][c.name] ? enums[t][c.name] : null,
        note: NOTE[t + '.' + c.name] || null,
      };
    });
    tables[t] = { name: t, group: GROUP_OF[t], cols, composite: s.unique.filter((u) => u.length > 1), isNew: !!old && !old[t], desc: DESC[t] || '', createdIn: mig.tableFile[t] ? fileInfo(mig.tableFile[t]) : null };
    for (const f of s.fks) {
      const col = cols.find((c) => c.name === f.col);
      edges.push({ id: `${t}.${f.col}`, parent: f.ref, child: t, col: f.col, nullable: col.nullable, unique: col.uq, logical: false, onDelete: f.delete });
    }
    for (const l of logical) {
      const col = cols.find((c) => c.name === l.col);
      edges.push({ id: `${t}.${l.col}`, parent: l.to, child: t, col: l.col, nullable: col.nullable, unique: col.uq, logical: true, onDelete: null, note: l.note });
    }
  }
  for (const e of edges) if (!tables[e.parent]) throw new Error(`Link ${e.id} points at a table that is not drawn: ${e.parent}`);
  return {
    tables, names, edges, groups: GROUPS,
    sinceDiffs: (since || []).map((x) => ({ label: x.label, ...diff(schema, x.schema) })),
    counts: {
      app: names.length, framework: Object.keys(schema).filter((t) => FW.has(t)).length, frameworkNames: Object.keys(schema).filter((t) => FW.has(t)).sort(),
      enforced: edges.filter((e) => !e.logical).length, logical: edges.filter((e) => e.logical).length,
      columns: names.reduce((a, t) => a + tables[t].cols.length, 0), migrations: fs.readdirSync(migDir).filter((f) => f.endsWith('.php')).length,
    },
  };
}

module.exports = { build, GROUPS, FW };
