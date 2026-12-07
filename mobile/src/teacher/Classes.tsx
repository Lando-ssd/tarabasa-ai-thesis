import { useEffect, useState } from 'react';
import { KeyboardAvoidingView, Pressable, StyleSheet, Text, View } from 'react-native';
import * as api from '../api';
import { Chips, Field } from '../fields';
import { Btn, Busy, Icon, IconBtn, Notice, P, Screen, Small } from '../ui';
import { Banner, ListRow, Loading, TonePill, TopBar, useLoad, type Tone } from './kit';
import { colors, fonts, space } from '../theme';
import { s } from '../scale';

type ListProps = {
  /** The school year being shown (null is this year). Kept by the app, so coming back from a class keeps the same year. */
  year: string | null;
  onYear: (year: string | null) => void;
  /** Only an Active teacher may make a class or add learners. */
  active: boolean;
  onOpen: (id: number) => void;
  onNew: () => void;
  /** Bumped by the parent after a class is made or changed, so the list fetches again when it comes back into view. */
  refreshKey: number;
  /** Tells the parent what the server said about grades and the current school year, for the New class form. */
  onLoaded?: (list: api.ClassList) => void;
  /** What the last class action said, such as a class that was deleted (its learners released, not deleted). */
  flash?: string | null;
};

/** "2026-2027" as "2026 to 2027", with where the year stands today when the server says (Current, Move-up open, Ended, Read-only). */
const yearLabel = (year: string, current: string, info?: api.SchoolYearInfo) => `${year.replace('-', ' to ')}${info ? ` (${info.name})` : year === current ? ' (now)' : ''}`;

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/** "2026-06-08" as "Jun 8, 2026". */
const showDay = (ymd: string) => {
  const [y, m, d] = ymd.split('-').map(Number);
  return `${MONTHS[(m || 1) - 1]} ${d}, ${y}`;
};

const days = (n: number | null) => (n === null ? '' : `${n} ${n === 1 ? 'day' : 'days'}`);

/** The one short line under the dates: how long until the year changes. */
function yearNote(info: api.SchoolYearInfo): string {
  switch (info.state) {
    case 'upcoming':
      return `Opens in ${days(info.days_left)}`;
    case 'running':
      return `${days(info.days_left)} left`;
    case 'moveup':
      return `Move-up open, ${days(info.days_left)} left`;
    case 'ended':
      return `Read-only in ${days(info.days_left)}`;
    default:
      return '';
  }
}

const YEAR_TONE: Record<api.SchoolYearInfo['state'], Tone> = { upcoming: 'amber', running: 'green', moveup: 'blue', ended: 'amber', locked: 'grey' };

/** Types dates as digits and puts the dashes in: 20260608 becomes 2026-06-08. */
const maskDate = (text: string) => {
  const d = text.replace(/\D/g, '').slice(0, 8);
  return d.length > 6 ? `${d.slice(0, 4)}-${d.slice(4, 6)}-${d.slice(6)}` : d.length > 4 ? `${d.slice(0, 4)}-${d.slice(4)}` : d;
};

const isDay = (v: string) => /^\d{4}-\d{2}-\d{2}$/.test(v.trim());

/** Asks the server, a moment after the last key, whether two typed dates would be kept as a school year. Nothing is saved. */
function useYearCheck(start: string, end: string, keep?: string): api.YearCheck | null {
  const [res, setRes] = useState<api.YearCheck | null>(null);
  useEffect(() => {
    setRes(null);
    if (!isDay(start) || !isDay(end)) return;
    let live = true;
    const t = setTimeout(() => {
      api
        .checkSchoolYear(start.trim(), end.trim(), keep)
        .then((r) => live && setRes(r))
        .catch(() => undefined);
    }, 300);
    return () => {
      live = false;
      clearTimeout(t);
    };
  }, [start, end, keep]);
  return res;
}

/** What the server said about two typed dates: the school year they make, or what is wrong. A short or long year is only a caution. */
function YearCheckLine({ res }: { res: api.YearCheck | null }) {
  if (!res) return null;
  if (!res.ok) return <Notice text={res.message ?? 'Check the dates.'} />;
  return res.warn ? <Notice tone="info" text={res.warn} /> : <Small>{`SY ${res.label ?? ''}`}</Small>;
}


const GROUP_TONE: Record<string, Tone> = { support: 'red', instructional: 'blue', independent: 'green' };
const GROUP_SHORT: Record<string, string> = { support: 'Support', instructional: 'Instructional', independent: 'Independent' };

/** Classes: one card for each class of this school year. A class holds one grade, as on the website. */
export function Classes({ year, onYear, active, onOpen, onNew, refreshKey, onLoaded, flash }: ListProps) {
  const { data, error, reload } = useLoad(() => api.teacherClasses(year ?? undefined), [year, refreshKey]);
  useEffect(() => {
    if (data) onLoaded?.(data);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [data]);

  return (
    <Screen withTabBar>
      <TopBar title="Classes" sub={data ? `School year ${data.schoolYear.replace('-', ' to ')}` : undefined} />

      <View style={{ gap: space[12] }}>
        {!data ? (
          <Loading error={error} onRetry={reload} text="Getting your classes" />
        ) : (
          <>
            {flash ? <Notice tone="info" text={flash} /> : null}
            {(data.years ?? []).length > 1 ? (
              <Chips
                label="School year"
                options={(data.years ?? []).map((y) => yearLabel(y, data.currentSchoolYear, data.yearInfo?.[y]))}
                picked={[yearLabel(data.schoolYear, data.currentSchoolYear, data.yearInfo?.[data.schoolYear])]}
                onToggle={(label) => {
                  const picked = (data.years ?? []).find((y) => yearLabel(y, data.currentSchoolYear, data.yearInfo?.[y]) === label) ?? null;
                  onYear(picked === data.currentSchoolYear ? null : picked);
                }}
              />
            ) : null}
            {data.year ? (
              <YearStrip info={data.year} active={active} onChanged={reload} />
            ) : data.readOnly ? (
              <Notice tone="info" text="This is a past school year, so it can only be read." />
            ) : null}

            {data.classes.map((c) => (
              <ClassCardView key={c.id} card={c} onPress={() => onOpen(c.id)} />
            ))}

            {data.classes.length === 0 ? (
              <View style={{ gap: space[8], paddingVertical: space[16] }}>
                <P style={{ textAlign: 'center' }}>You have no class in this school year yet.</P>
              </View>
            ) : null}

            {(data.archived ?? []).length > 0 ? <ArchivedClasses rows={data.archived ?? []} active={active} onRestored={reload} /> : null}

            {/* A new class picks its own school year in the form, so it is offered whichever year is on screen (an older server keeps the old rule). */}
            {data.readOnly && !data.year ? null : active ? (
              <Btn label="New class" tone="ghost" icon="plus" onPress={onNew} />
            ) : (
              <Banner tone="amber" icon="info" title="New classes open once you are approved" text="Your school details are being checked." />
            )}
          </>
        )}
      </View>
    </Screen>
  );
}

/** Classes the teacher archived, folded away until asked for. Restoring one brings it back empty: learners are added again by code. */
function ArchivedClasses({ rows, active, onRestored }: { rows: api.ArchivedClass[]; active: boolean; onRestored: () => void }) {
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState<number | null>(null);
  const [said, setSaid] = useState<string | null>(null);

  async function restore(id: number) {
    if (busy !== null) return;
    setBusy(id);
    setSaid(null);
    try {
      setSaid((await api.restoreClass(id)).message);
      onRestored();
    } catch (e) {
      setSaid(e instanceof Error ? e.message : 'Something went wrong. Please try again.');
    } finally {
      setBusy(null);
    }
  }

  return (
    <View style={{ gap: space[8] }}>
      <Btn label={`Archived (${rows.length})`} tone="ghost" icon="archive" compact onPress={() => setOpen((v) => !v)} accessibilityHint={open ? 'Hides the archived classes' : 'Shows the archived classes'} />
      {said ? <Notice tone="info" text={said} /> : null}
      {open
        ? rows.map((c) => (
            <ListRow
              key={c.id}
              title={c.name}
              sub={`${c.grade} · SY ${c.schoolYear}`}
              chevron={false}
              right={active ? <Btn label="Restore" tone="ghost" compact onPress={() => restore(c.id)} loading={busy === c.id} accessibilityHint={`Brings ${c.name} back`} /> : undefined}
            />
          ))
        : null}
    </View>
  );
}

/** Where the school year on screen stands today: its state, its two dates, and (until it is read only) a way to change the dates. */
function YearStrip({ info, active, onChanged }: { info: api.SchoolYearInfo; active: boolean; onChanged: () => void }) {
  const [editing, setEditing] = useState(false);
  const note = yearNote(info);

  if (editing) {
    return (
      <YearDates
        info={info}
        onCancel={() => setEditing(false)}
        onSaved={() => {
          setEditing(false);
          onChanged();
        }}
      />
    );
  }

  return (
    <View style={st.strip}>
      <View style={st.stripRow}>
        <TonePill text={info.name} tone={YEAR_TONE[info.state]} />
        {info.estimated ? <TonePill text="Estimated" tone="amber" /> : null}
      </View>
      <Small>{`${showDay(info.starts_on)} to ${showDay(info.ends_on)}`}</Small>
      {note ? <Small>{note}</Small> : null}
      {active && info.can.edit_dates ? <Btn label="Edit dates" tone="ghost" onPress={() => setEditing(true)} /> : null}
    </View>
  );
}

/** The first and last day of a school year, typed. Every class of that year follows. */
function YearDates({ info, onSaved, onCancel }: { info: api.SchoolYearInfo; onSaved: () => void; onCancel: () => void }) {
  const [start, setStart] = useState(info.starts_on);
  const [end, setEnd] = useState(info.ends_on);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const res = useYearCheck(start, end, info.label);

  async function save() {
    if (busy) return;
    setBusy(true);
    setError(null);
    try {
      await api.changeSchoolYear(info.label, start.trim(), end.trim());
      onSaved();
    } catch (e) {
      const fields = api.fieldErrors(e);
      setError(fields.ends_on || fields.starts_on || (e instanceof Error ? e.message : 'Something went wrong. Please try again.'));
    } finally {
      setBusy(false);
    }
  }

  return (
    <View style={st.strip}>
      <Text maxFontSizeMultiplier={1.25} style={st.label}>{`School year dates, SY ${info.label.replace('-', ' to ')}`}</Text>
      <Field label="First day" value={start} onChangeText={(t) => setStart(maskDate(t))} placeholder="YYYY-MM-DD" keyboardType="number-pad" maxLength={10} />
      <Field label="Last day" value={end} onChangeText={(t) => setEnd(maskDate(t))} placeholder="YYYY-MM-DD" keyboardType="number-pad" maxLength={10} />
      <YearCheckLine res={res} />
      {error ? <Notice text={error} /> : null}
      <Btn label="Save dates" onPress={save} loading={busy} disabled={!isDay(start) || !isDay(end)} />
      <Btn label="Cancel" tone="ghost" onPress={onCancel} />
    </View>
  );
}

function ClassCardView({ card, onPress }: { card: api.ClassCard; onPress: () => void }) {
  const groups = card.groups.filter((g) => g.count > 0);
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`${card.name}, ${card.grade}, ${card.learnerCount} learners`}
      onPress={onPress}
      style={({ pressed }) => [st.card, pressed && { opacity: 0.75 }]}
    >
      <View style={st.cardHead}>
        <View style={{ flex: 1 }}>
          <Text maxFontSizeMultiplier={1.25} style={st.cardName}>
            {card.name}
          </Text>
          <Small>{card.grade}</Small>
        </View>
        <TonePill text={`${card.learnerCount} ${card.learnerCount === 1 ? 'learner' : 'learners'}`} tone="blue" />
      </View>
      <View style={st.meta}>
        <Icon name="note-pencil" size={s(18)} color={colors.slate} />
        <Small>
          {card.activityCount === 0 ? 'No activities assigned yet' : `${card.activityCount} ${card.activityCount === 1 ? 'activity' : 'activities'} assigned`}
        </Small>
        {card.groupTag ? <TonePill text={card.groupTag} tone="grey" /> : null}
      </View>
      {groups.length > 0 ? (
        <View style={st.groups}>
          {groups.map((g) => (
            <TonePill key={g.key} text={`${GROUP_SHORT[g.key]} ${g.count}`} tone={GROUP_TONE[g.key]} />
          ))}
        </View>
      ) : null}
      {card.readOnly ? <TonePill text="Read only" tone="amber" /> : null}
    </Pressable>
  );
}

// ------------------------------------------------------------------ new class and edit class

type FormProps = {
  mode: 'new' | 'edit';
  /** The class being changed (edit), or null (new). */
  card: api.ClassCard | null;
  /** The grades this teacher handles. */
  grades: string[];
  /** The school year of the class (edit), or the one a new class starts in. */
  schoolYear: string;
  /** The school years that take a new class, with where each stands. Empty from an older server, which then only takes `schoolYear`. */
  years?: { label: string; name: string }[];
  /** True when the server takes typed dates, so a teacher can open a new school year here. */
  canTypeDates?: boolean;
  onBack: () => void;
  onSaved: (card: api.ClassCard) => void;
};

/**
 * Make a class or change one. A class holds one grade only, so the grade is one of the grades the teacher handles, and it
 * cannot be changed under learners it would no longer fit (the server says who is in the way). The school year is not
 * editable: a class is never edited into next year's class.
 */
export function ClassForm({ mode, card, grades, schoolYear, years = [], canTypeDates = false, onBack, onSaved }: FormProps) {
  const [section, setSection] = useState(card?.section ?? '');
  const [grade, setGrade] = useState<string>(card?.grade ?? (grades.length === 1 ? grades[0] : ''));
  const [tag, setTag] = useState(card?.groupTag ?? '');
  // A new class goes into a school year the teacher has, or into a new one made by typing its two dates (the first one is always typed).
  const [yearPick, setYearPick] = useState<string>(years.some((y) => y.label === schoolYear) ? schoolYear : years[0]?.label ?? (canTypeDates ? 'new' : schoolYear));
  const [start, setStart] = useState('');
  const [end, setEnd] = useState('');
  const typing = mode === 'new' && canTypeDates && yearPick === 'new';
  const check = useYearCheck(typing ? start : '', typing ? end : '');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const clear = (key: string) => setErrors((e) => ({ ...e, [key]: '' }));

  async function save() {
    if (busy) return;
    const found: Record<string, string> = {};
    if (!section.trim()) found.section = 'Please type the section.';
    if (!grade) found.grade_level = 'Pick the grade of this class.';
    if (typing && (!isDay(start) || !isDay(end))) found.ends_on = 'Type both dates.';
    if (Object.keys(found).length) {
      setErrors(found);
      return;
    }
    setBusy(true);
    setError(null);
    // A class is known by its section. `name` is sent too, so this build also works with a server that still asks for it.
    const body: api.ClassBody = { name: section.trim(), section: section.trim(), grade_level: grade, group_tag: tag.trim() };
    try {
      const saved =
        mode === 'new'
          ? await api.createClass(typing ? { ...body, starts_on: start.trim(), ends_on: end.trim() } : { ...body, school_year: yearPick === 'new' ? schoolYear : yearPick })
          : await api.updateClass(card!.id, body);
      onSaved(saved.class);
    } catch (e) {
      const fields = api.fieldErrors(e);
      setErrors(fields);
      if (!Object.keys(fields).length) setError(e instanceof Error ? e.message : 'Something went wrong. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior="padding">
      <Screen
        withTabBar
        anchor="content"
        header={<IconBtn icon="caret-left" label="Back" onPress={onBack} />}
        footer={<Btn label={mode === 'new' ? 'Make the class' : 'Save changes'} onPress={save} loading={busy} />}
      >
        <View style={{ gap: space[10], paddingVertical: space[8] }}>
          <TopBar title={mode === 'new' ? 'New class' : 'Edit class'} sub={mode === 'new' && (years.length > 0 || canTypeDates) ? undefined : `School year ${schoolYear.replace('-', ' to ')}`} />
          <Field label="Section" value={section} onChangeText={(t) => (clear('section'), setSection(t))} error={errors.section} placeholder="e.g. Sampaguita" />
          <View style={{ gap: space[6] }}>
            <Text maxFontSizeMultiplier={1.25} style={st.label}>
              Grade
            </Text>
            <Chips label="Grade" options={grades} picked={grade ? [grade] : []} onToggle={(g) => (clear('grade_level'), setGrade(g))} />
            {errors.grade_level ? <Small style={{ color: colors.bad }}>{errors.grade_level}</Small> : <Small>One grade per class.</Small>}
          </View>
          {mode === 'new' && (years.length > 0 || canTypeDates) ? (
            <View style={{ gap: space[6] }}>
              <Text maxFontSizeMultiplier={1.25} style={st.label}>
                School year
              </Text>
              {years.length > 0 ? (
                <Chips
                  label="School year"
                  options={[...years.map((y) => `${y.label.replace('-', ' to ')} (${y.name})`), ...(canTypeDates ? ['New school year'] : [])]}
                  picked={[yearPick === 'new' ? 'New school year' : (() => { const y = years.find((v) => v.label === yearPick); return y ? `${y.label.replace('-', ' to ')} (${y.name})` : ''; })()]}
                  onToggle={(text) => {
                    clear('ends_on');
                    setYearPick(text === 'New school year' ? 'new' : years.find((y) => `${y.label.replace('-', ' to ')} (${y.name})` === text)?.label ?? yearPick);
                  }}
                />
              ) : (
                <Small>Type the first and last day.</Small>
              )}
            </View>
          ) : null}
          {typing ? (
            <View style={{ gap: space[10] }}>
              <Field label="First day" value={start} onChangeText={(t) => (clear('ends_on'), setStart(maskDate(t)))} placeholder="YYYY-MM-DD" keyboardType="number-pad" maxLength={10} />
              <Field label="Last day" value={end} onChangeText={(t) => (clear('ends_on'), setEnd(maskDate(t)))} placeholder="YYYY-MM-DD" keyboardType="number-pad" maxLength={10} error={errors.ends_on || errors.starts_on} />
              <YearCheckLine res={check} />
            </View>
          ) : null}
          <Field
            label="Focus group (optional)"
            value={tag}
            onChangeText={setTag}
            placeholder="e.g. Basic Phonics"
            hint="Give two classes the same focus to assign one activity to both."
          />
          {error ? <Notice text={error} /> : null}
          {busy ? <Busy text="Saving" /> : null}
        </View>
      </Screen>
    </KeyboardAvoidingView>
  );
}

const st = StyleSheet.create({
  card: {
    backgroundColor: colors.white,
    borderRadius: s(18),
    borderWidth: 2,
    borderColor: colors.line,
    borderBottomWidth: s(5),
    padding: space[14],
    gap: space[8],
  },
  cardHead: { flexDirection: 'row', alignItems: 'center', gap: space[10] },
  cardName: { fontFamily: fonts.display, fontSize: s(22), lineHeight: s(28), color: colors.ink },
  meta: { flexDirection: 'row', alignItems: 'center', gap: space[6], flexWrap: 'wrap' },
  groups: { flexDirection: 'row', gap: space[6], flexWrap: 'wrap' },
  label: { fontFamily: fonts.uiBold, fontSize: s(13), letterSpacing: s(0.8), textTransform: 'uppercase', color: colors.slate },
  strip: {
    backgroundColor: colors.white,
    borderRadius: s(18),
    borderWidth: 2,
    borderColor: colors.line,
    padding: space[14],
    gap: space[8],
  },
  stripRow: { flexDirection: 'row', alignItems: 'center', gap: space[6], flexWrap: 'wrap' },
});
