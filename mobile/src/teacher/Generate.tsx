import { useEffect, useState, type ReactNode } from 'react';
import { KeyboardAvoidingView, Pressable, StyleSheet, Text, View } from 'react-native';
import * as api from '../api';
import { Chips, Field, TextLink } from '../fields';
import { Btn, Icon, IconBtn, Notice, Panel, Screen, Small } from '../ui';
import { Banner, Loading, useLoad } from './kit';
import { colors, fonts, size, space } from '../theme';
import { s } from '../scale';

const LEVELS: api.Level[] = ['Easy', 'Medium', 'Hard'];

type Props = {
  onBack: () => void;
  /** The request was saved. The Activities list follows it from there. */
  onStarted: () => void;
};

/**
 * Write new activities (approved 2026-12-05, same as the website's Generate window). The grade decides the skills: Grade 1 writes
 * Foundational Reading only, Grade 2 adds Reading Fluency, Grade 3 adds Reading Comprehension (the server checks it too). A closed
 * skill stays in the list, off, with the grade it starts in. A teacher of one grade sees the grade as text; picking a class sets
 * the grade. Each level shows its word range and the kind of words. Few words on purpose (the owner's ask). A request is written
 * in the background, and a failed one is not counted.
 */
export function Generate({ onBack, onStarted }: Props) {
  const { data: o, error, reload } = useLoad(() => api.generateOptions());

  // The activity writer sleeps when it has not been used; opening this screen wakes it while you choose.
  useEffect(() => {
    api.warmGenerator();
  }, []);

  const [grade, setGrade] = useState<string | null>(null);
  const [competency, setCompetency] = useState<string | null>(null);
  const [type, setType] = useState<string | null>(null);
  const [counts, setCounts] = useState<Record<api.Level, number>>({ Easy: 0, Medium: 1, Hard: 0 });
  const [classId, setClassId] = useState<number | null>(null);
  const [topic, setTopic] = useState('');
  const [notes, setNotes] = useState('');
  const [more, setMore] = useState(false);
  const [basis, setBasis] = useState<BasisFacts | null>(null);
  const [basisError, setBasisError] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const g = grade ?? o?.grades[0] ?? null;
  const gradeNumber = g ? g.replace('Grade ', '') : '1';
  // The skills this grade writes. An older server sends no fromGrade, and then every skill is open (it still checks).
  const opens = (c: { fromGrade?: number }) => Number(gradeNumber) >= (c.fromGrade ?? 1);
  const wanted = o?.competencies.find((c) => c.key === competency);
  const comp = (wanted && opens(wanted) ? wanted : o?.competencies.find(opens)) ?? null;
  const kind = type && comp?.types.includes(type) ? type : (comp?.types[0] ?? null);
  const oneGrade = (o?.grades.length ?? 0) === 1;
  const classLabel = (c: { name: string; grade: string }) => (oneGrade ? c.name : `${c.name} · ${c.grade}`);

  // What the class's own readings say, asked as soon as a class is picked, so it can be read before anything is written.
  useEffect(() => {
    setBasis(null);
    setBasisError(null);
    if (classId === null || !g || !kind) return;
    let alive = true;
    api
      .generateBasis(classId, g, kind)
      .then((b) => alive && setBasis({ enough: b.enough, facts: b.facts ?? b.lines.map((v) => ({ k: '', v })) }))
      .catch((e) => alive && setBasisError(e instanceof Error ? e.message : 'Could not read the class just now.'));
    return () => {
      alive = false;
    };
  }, [classId, g, kind]);

  if (!o) {
    return (
      <Screen withTabBar header={<IconBtn icon="caret-left" label="Back" onPress={onBack} />}>
        <Loading error={error} onRetry={reload} text="Getting ready" />
      </Screen>
    );
  }

  const total = counts.Easy + counts.Medium + counts.Hard;
  const most = Math.max(counts.Easy, counts.Medium, counts.Hard);
  const seconds = o.baseSeconds + o.extraSeconds * Math.max(0, most - 1);
  const noCredits = o.credits <= 0;
  const running = !!o.generation?.active;

  async function write() {
    if (busy || !g || !comp || !kind) return;
    const found: Record<string, string> = {};
    if (total === 0) found.levels = 'Choose at least one level to write.';
    setErrors(found);
    if (Object.keys(found).length) return;

    setBusy(true);
    setProblem(null);
    try {
      await api.generateActivities({
        grade_level: g,
        competency: comp.key,
        activity_type: kind,
        levels: counts,
        ...(topic.trim() ? { topic: topic.trim() } : {}),
        ...(notes.trim() ? { teacher_notes: notes.trim() } : {}),
        ...(classId !== null ? { class_id: classId } : {}),
      });
      onStarted();
    } catch (e) {
      const fields = api.fieldErrors(e);
      setErrors(fields);
      const first = Object.values(fields)[0];
      setProblem(first ?? (e instanceof Error ? e.message : 'Something went wrong. Please try again.'));
    } finally {
      setBusy(false);
    }
  }

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior="padding">
      <Screen
        withTabBar
        header={<IconBtn icon="caret-left" label="Back" onPress={onBack} />}
        footer={<Btn label={total === 0 ? 'Choose how many' : `Write ${total} ${total === 1 ? 'activity' : 'activities'}`} icon="sparkle" onPress={write} disabled={noCredits || running || total === 0} loading={busy} />}
      >
        <View style={{ gap: space[14], paddingTop: space[8] }}>
          <View>
            <Text maxFontSizeMultiplier={1.2} style={st.title}>
              Write new activities
            </Text>
            <Small>
              {o.credits} {o.credits === 1 ? 'generation' : 'generations'} left this week.
            </Small>
          </View>

          {noCredits ? (
            <Banner tone="amber" icon="info" title={o.locked ? 'Writing activities is locked' : 'No generations left this week'} text={o.locked ? 'It opens once your license is verified and you have a plan.' : 'They refill every Monday. Sharing an activity does not add more.'} />
          ) : null}
          {running ? <Banner tone="blue" icon="sparkle" title="Your last request is still being written" text="Wait for it to finish, then ask for more." /> : null}

          <Section title="Grade">
            {oneGrade ? (
              <Text maxFontSizeMultiplier={1.25} style={st.fixed}>
                {g}
              </Text>
            ) : (
              <Chips label="Grade" options={o.grades} picked={g ? [g] : []} onToggle={(x) => (setGrade(x), setClassId(null))} />
            )}
          </Section>

          {o.classes.length > 0 ? (
            <Section title="For a class (optional)">
              <Chips
                label="For a class"
                options={o.classes.map(classLabel)}
                picked={classId !== null ? [classLabel(o.classes.find((c) => c.id === classId) ?? { name: '', grade: '' })] : []}
                onToggle={(label) => {
                  const picked = o.classes.find((c) => classLabel(c) === label) ?? null;
                  if (!picked || picked.id === classId) return setClassId(null);
                  setClassId(picked.id);
                  setGrade(picked.grade); // a class holds one grade
                }}
              />
              {classId !== null ? <Basis basis={basis} error={basisError} /> : null}
            </Section>
          ) : null}

          <Section title="Skill">
            <View accessibilityRole="radiogroup" style={{ gap: space[6] }}>
              {o.competencies.map((c) => (
                <SkillRow key={c.key} label={c.label} on={comp?.key === c.key} from={opens(c) ? null : (c.fromGrade ?? 1)} onPress={() => (setCompetency(c.key), setType(null))} />
              ))}
            </View>
          </Section>

          <Section title="Kind of reading">
            <Chips label="Kind of reading" options={(comp?.types ?? []).map((t) => o.typeLabels[t] ?? t)} picked={kind ? [o.typeLabels[kind] ?? kind] : []} onToggle={(label) => setType((comp?.types ?? []).find((t) => (o.typeLabels[t] ?? t) === label) ?? null)} />
          </Section>

          <Section title="How many of each level">
            {LEVELS.map((level) => {
              const band = kind ? o.bands[kind]?.[gradeNumber]?.[level.toLowerCase()] : undefined;
              const have = kind ? o.have[gradeNumber]?.[kind]?.[level] : undefined;
              const shape = kind ? o.shapes?.[gradeNumber]?.[kind]?.[LEVELS.indexOf(level)] : undefined;
              return (
                <Stepper
                  key={level}
                  label={level}
                  value={counts[level]}
                  max={o.maxPerLevel}
                  sub={[band ? `${band[0]} to ${band[1]} words` : null, shape ?? null].filter(Boolean).join(' · ')}
                  have={have ? `You have ${have[0]} approved${have[1] ? `, ${have[1]} waiting` : ''}` : 'None yet'}
                  onChange={(n) => (setErrors((e) => ({ ...e, levels: '' })), setCounts((c) => ({ ...c, [level]: n })))}
                />
              );
            })}
            {errors.levels ? <Small style={{ color: colors.bad }}>{errors.levels}</Small> : <Small>About {Math.max(1, Math.round(seconds / 60))} {Math.round(seconds / 60) <= 1 ? 'minute' : 'minutes'}.</Small>}
          </Section>

          {more || topic || notes || errors.topic || errors.teacher_notes ? (
            <>
              <Field label="Topic (optional)" value={topic} onChangeText={setTopic} placeholder="e.g. Animals" maxLength={200} error={errors.topic} />
              <Field label="Notes for the AI (optional)" value={notes} onChangeText={setNotes} lines={2} maxLength={1000} error={errors.teacher_notes} />
              <Small>Do not type a child's name. This text is sent to an AI service.</Small>
            </>
          ) : (
            <TextLink label="Add a topic or notes" onPress={() => setMore(true)} />
          )}

          {problem ? <Notice text={problem} /> : null}
        </View>
      </Screen>
    </KeyboardAvoidingView>
  );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <View style={{ gap: space[8] }}>
      <Text maxFontSizeMultiplier={1.25} style={st.label}>
        {title}
      </Text>
      {children}
    </View>
  );
}

type BasisFacts = { enough: boolean; facts: { k: string; v: string }[] };

/** What the class's readings show, as the same short facts the website shows. An older server sends only lines (no label). */
function Basis({ basis, error }: { basis: BasisFacts | null; error: string | null }) {
  if (error) return <Notice text={error} />;
  if (!basis) return <Small>Reading the class</Small>;
  return (
    <Panel style={{ gap: space[4] }}>
      <Text maxFontSizeMultiplier={1.25} style={st.panelTitle}>
        {basis.enough ? 'From this class' : 'Not enough readings yet'}
      </Text>
      {basis.facts.map((f, i) => (
        <Text key={i} maxFontSizeMultiplier={1.25} style={st.fact}>
          {f.k ? <Text style={st.factKey}>{f.k}  </Text> : null}
          {f.v}
        </Text>
      ))}
    </Panel>
  );
}

/** One skill to pick. A skill the grade does not write is off, with the grade it starts in. */
function SkillRow({ label, on, from, onPress }: { label: string; on: boolean; from: number | null; onPress: () => void }) {
  const off = from !== null;
  return (
    <Pressable
      accessibilityRole="radio"
      accessibilityState={{ checked: on, disabled: off }}
      accessibilityLabel={off ? `${label}, from Grade ${from}` : label}
      disabled={off}
      onPress={onPress}
      style={({ pressed }) => [st.skill, on && st.skillOn, off && st.skillOff, pressed && { opacity: 0.8 }]}
    >
      <View style={[st.dot, on && st.dotOn, off && st.dotOff]}>{on ? <View style={st.dotIn} /> : null}</View>
      <Text maxFontSizeMultiplier={1.25} style={[st.skillText, off && { color: colors.unsure }]} numberOfLines={2}>
        {label}
      </Text>
      {off ? (
        <View style={st.lock}>
          <Icon name="lock-simple" size={s(14)} color={colors.slate} />
          <Text maxFontSizeMultiplier={1.2} style={st.lockText}>
            From Grade {from}
          </Text>
        </View>
      ) : null}
    </Pressable>
  );
}

/** A number with a minus and a plus, both easy to tap. */
function Stepper({ label, value, max, sub, have, onChange }: { label: string; value: number; max: number; sub: string; have: string; onChange: (n: number) => void }) {
  return (
    <View style={st.stepper}>
      <View style={{ flex: 1, gap: space[2] }}>
        <Text maxFontSizeMultiplier={1.25} style={st.stepLabel}>
          {label}
        </Text>
        {sub ? <Small style={{ color: colors.ink }}>{sub}</Small> : null}
        <Small>{have}</Small>
      </View>
      <Round icon="minus" label={`Fewer ${label}`} disabled={value <= 0} onPress={() => onChange(value - 1)} />
      <Text maxFontSizeMultiplier={1.2} style={st.stepValue} accessibilityLabel={`${value} ${label}`}>
        {value}
      </Text>
      <Round icon="plus" label={`More ${label}`} disabled={value >= max} onPress={() => onChange(value + 1)} />
    </View>
  );
}

function Round({ icon, label, disabled, onPress }: { icon: string; label: string; disabled: boolean; onPress: () => void }) {
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={label} accessibilityState={{ disabled }} disabled={disabled} onPress={onPress} hitSlop={4} style={({ pressed }) => [st.round, pressed && { opacity: 0.7 }, disabled && { opacity: 0.35 }]}>
      <Icon name={icon} size={s(24)} color={colors.blueDark} />
    </Pressable>
  );
}

const st = StyleSheet.create({
  title: { fontFamily: fonts.display, fontSize: s(26), lineHeight: s(31), color: colors.orange },
  label: { fontFamily: fonts.uiBold, fontSize: s(13), letterSpacing: s(0.8), textTransform: 'uppercase', color: colors.slate },
  panelTitle: { fontFamily: fonts.displayMedium, fontSize: s(18), lineHeight: s(23), color: colors.ink },
  stepper: { flexDirection: 'row', alignItems: 'center', gap: space[8], minHeight: s(64), backgroundColor: colors.white, borderRadius: s(16), borderWidth: 2, borderColor: colors.line, paddingHorizontal: space[12], paddingVertical: space[8] },
  stepLabel: { fontFamily: fonts.uiBold, fontSize: s(18), color: colors.ink },
  stepValue: { fontFamily: fonts.display, fontSize: s(26), minWidth: s(30), textAlign: 'center', color: colors.ink },
  round: { width: size.touch, height: size.touch, borderRadius: size.touch / 2, backgroundColor: colors.sky, alignItems: 'center', justifyContent: 'center' },
  fixed: { alignSelf: 'flex-start', fontFamily: fonts.uiBold, fontSize: s(18), color: colors.blueDark, backgroundColor: colors.sky, borderRadius: s(12), paddingHorizontal: space[12], paddingVertical: space[8], overflow: 'hidden' },
  skill: { flexDirection: 'row', alignItems: 'center', gap: space[10], minHeight: size.touch, paddingHorizontal: space[12], paddingVertical: space[8], borderRadius: s(14), borderWidth: 2, borderColor: colors.line, backgroundColor: colors.white },
  skillOn: { borderColor: colors.blue, backgroundColor: '#f5faff' },
  skillOff: { borderStyle: 'dashed', backgroundColor: '#f7f9fc' },
  skillText: { flex: 1, fontFamily: fonts.uiBold, fontSize: s(17), color: colors.ink },
  dot: { width: s(22), height: s(22), borderRadius: s(11), borderWidth: 2, borderColor: '#b8c9da', alignItems: 'center', justifyContent: 'center' },
  dotOn: { borderColor: colors.blue, backgroundColor: colors.blue },
  dotOff: { borderColor: '#d3dee9', backgroundColor: colors.unsureSoft },
  dotIn: { width: s(8), height: s(8), borderRadius: s(4), backgroundColor: colors.white },
  lock: { flexDirection: 'row', alignItems: 'center', gap: space[4], paddingHorizontal: space[8], paddingVertical: space[4], borderRadius: s(999), backgroundColor: colors.unsureSoft },
  lockText: { fontFamily: fonts.ui, fontSize: s(13), color: colors.slate },
  fact: { fontFamily: fonts.ui, fontSize: s(15), lineHeight: s(21), color: colors.ink },
  factKey: { fontFamily: fonts.uiBold, color: colors.slate },
});
