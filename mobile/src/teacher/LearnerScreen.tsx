import { useState, type ReactNode } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import * as api from '../api';
import { Chips } from '../fields';
import { Btn, Notice, H2, P, Panel, Screen, Small } from '../ui';
import { CheckRecordSheet } from './CheckRecordSheet';
import { RemoveLearnerSheet } from './ClassDanger';
import { WordDots } from '../MyWords';
import { Initial, Loading, TonePill, TopBar, useLoad } from './kit';
import { colors, fonts, space } from '../theme';
import { s } from '../scale';

type Props = {
  classId: number;
  id: number;
  onBack: () => void;
  /** The child was moved to another class: the app goes back to this class's page, which no longer lists them, and says what happened. */
  onMoved: (message: string) => void;
  /** The child was taken out of this class (not deleted): the same, the app goes back to the class and says what happened. */
  onRemoved: (message: string) => void;
};

/**
 * One learner, for the teacher: where the child reads now, what the parent shared, what suits them and how to teach it. The
 * website's learner window, in one column. Every line is worked out on the server, the same way the website works it out.
 */
export function LearnerScreen({ classId, id, onBack, onMoved, onRemoved }: Props) {
  const { data, error, reload } = useLoad(() => api.teacherLearner(classId, id), [classId, id]);

  if (!data) {
    return (
      <Screen withTabBar>
        <TopBar title="Learner" onBack={onBack} />
        <Loading error={error} onRetry={reload} text="Getting the learner" />
      </Screen>
    );
  }

  const { learner: l, profile: p } = data;
  const first = l.firstName;

  return (
    <Screen withTabBar>
      <TopBar title={l.name} sub={[l.grade, l.code].filter(Boolean).join(' · ')} onBack={onBack} right={<Initial name={first} px={s(52)} />} />

      <View style={{ gap: space[14] }}>
        <View style={{ flexDirection: 'row', gap: space[8], flexWrap: 'wrap' }}>
          <TonePill text={l.level} tone={l.level === 'Non-reader' || l.level === 'Frustration' ? 'amber' : l.level === 'Independent' ? 'green' : 'blue'} />
          {l.step ? <TonePill text={l.step} tone="grey" /> : null}
          {l.tag ? <TonePill text={l.tag.label} tone={l.tag.tone} /> : null}
        </View>

        {l.levelCheck ? <Notice tone="info" text={l.levelCheck.text} /> : null}

        <Section title={`Where ${first} reads now`}>
          {p.check.done ? (
            <>
              <Line label="Reading check" value={`Done. ${first} is a ${p.check.step}.`} />
              {p.check.band ? <Line label="Phil-IRI level" value={p.check.band} /> : null}
              {data.record ? <Record name={l.name} record={data.record} /> : null}
              {p.progress ? (
                <Line
                  label="Toward the next step"
                  value={p.progress.atTop ? 'At the top step.' : `${p.progress.have} of ${p.progress.need} great readings counted toward ${p.progress.nextRungLabel ?? 'the next step'}.`}
                />
              ) : null}
            </>
          ) : (
            <P>{first} has not done the first reading check yet.{p.startsAt ? ` It will start at ${p.startsAt}, from what the parent shared.` : ''}</P>
          )}
          {p.mismatch ? <Notice tone="info" text={p.mismatch} /> : null}
        </Section>

        <Section title="What the parent shared">
          {p.stage || p.supports.length || p.interests.length || p.answers.length ? (
            <>
              {p.stage ? <Line label="Reading, in the parent's words" value={p.stage} /> : null}
              {p.supports.length ? <Line label="What helps" value={p.supports.join(', ')} /> : null}
              {p.interests.length ? <Line label="Likes" value={p.interests.join(', ')} /> : null}
              {p.answers.map((a) => (
                <Line key={a.question} label={a.question} value={a.answer} />
              ))}
            </>
          ) : (
            <P>The parent did not share more yet.</P>
          )}
        </Section>

        <Section title={`What suits ${first} now`}>
          <Line label="Step" value={`${p.bestFit.step}: ${p.bestFit.skill}`} />
          <Line label="Activity level" value={p.bestFit.level} />
          <Line label="Length" value={p.bestFit.words} />
          <P>{p.bestFit.advice}</P>
          <Small>{p.bestFit.code}</Small>
        </Section>

        <Section title="How to teach it">
          <P>{p.teach.focus}</P>
          {p.teach.moves.map((m) => (
            <View key={m} style={st.bullet}>
              <View style={st.dot} />
              <P style={{ flex: 1 }}>{m}</P>
            </View>
          ))}
          <Line label="Ready for the next step when" value={p.teach.ready} />
          <Line label="Watch for" value={p.teach.watch} />
          <Small>{p.teach.basis}</Small>
        </Section>

        {p.pattern ? (
          <Section title="What the readings show">
            <P>
              {first} {p.pattern.says}.{p.pattern.early ? ' This is early: it rests on only a few readings.' : ''}
            </P>
            {p.pattern.examples.length ? <Line label="For example" value={p.pattern.examples.join(', ')} /> : null}
            <Line label="One thing to try" value={p.pattern.tip} />
            <Small>
              {p.pattern.code}: {p.pattern.codeText}
            </Small>
          </Section>
        ) : null}

        {p.syllables ? (
          <Section title={p.syllables.suggested ? `Syllable routine (suggested for ${first})` : 'Syllable routine for longer words'}>
            <P>
              {p.syllables.name} ({p.syllables.pattern}). {p.syllables.note}
            </P>
            {p.syllables.routine.map((step) => (
              <View key={step.step} style={st.bullet}>
                <View style={st.dot} />
                <P style={{ flex: 1 }}>
                  {step.name}. {step.text}
                  {step.scored ? ' This is the only step the app scores.' : ''}
                </P>
              </View>
            ))}
            <Line label="Words for this level" value={p.syllables.words.join(', ')} />
            <Small>
              {p.syllables.codes.segment.code}: {p.syllables.codes.segment.text} {p.syllables.codes.blend.code}: {p.syllables.codes.blend.text}
            </Small>
          </Section>
        ) : null}

        {data.words ? <WordsSection key={l.id} classId={classId} learnerId={l.id} first={first} initial={data.words} /> : null}

        {data.canMove && (data.moveTargets ?? []).length > 0 ? <Move classId={classId} learner={l} targets={data.moveTargets ?? []} onMoved={onMoved} /> : null}
        {data.canRemove ? <Remove classId={classId} className={data.class?.name ?? 'this class'} learner={l} onRemoved={onRemoved} /> : null}
      </View>
    </Screen>
  );
}

/** The words this child missed, as on the website's learner window: the teacher can take one off and put it back. */
function WordsSection({ classId, learnerId, first, initial }: { classId: number; learnerId: number; first: string; initial: api.TeacherWords }) {
  const [words, setWords] = useState(initial);
  const [busy, setBusy] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function change(wordId: number, what: 'remove' | 'restore') {
    if (busy !== null) return;
    setBusy(wordId);
    setError(null);
    try {
      setWords((await api.changeLearnerWord(classId, learnerId, wordId, what)).words);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Something went wrong. Please try again.');
    } finally {
      setBusy(null);
    }
  }

  const how = (w: api.AdultWord) => (w.kind === 'heard' ? `Heard “${w.heard}”` : w.kind === 'skipped' ? 'Skipped' : w.kind === 'pieces' ? 'In two parts' : 'Missed');

  return (
    <View style={st.card}>
      <H2>Words to practise</H2>
      {words.items.length === 0 && words.removed.length === 0 ? <Small>None now. Missed words show here.</Small> : null}
      {words.items.map((w) => (
        <View key={w.id} style={st.wordRow}>
          <View style={{ flex: 1 }}>
            {/* The dots as the child sees them, beside the word, so the line under it stays short enough for a small phone. */}
            <View style={st.wordLine}>
              <Text maxFontSizeMultiplier={1.25} numberOfLines={1} adjustsFontSizeToFit style={[st.word, { flexShrink: 1 }]}>
                {w.word}
              </Text>
              <WordDots dots={w.dots} total={words.dotsToLearn} px={s(10)} />
            </View>
            <Small numberOfLines={1}>{how(w)}</Small>
          </View>
          {words.canChange ? <Btn label="Remove" tone="ghost" compact loading={busy === w.id} onPress={() => change(w.id, 'remove')} accessibilityHint={`Takes ${w.word} off ${first}'s words`} /> : null}
        </View>
      ))}
      {words.removed.map((w) => (
        <View key={w.id} style={st.wordRow}>
          <View style={{ flex: 1 }}>
            <Text maxFontSizeMultiplier={1.25} numberOfLines={1} adjustsFontSizeToFit style={[st.word, st.gone]}>
              {w.word}
            </Text>
            <Small numberOfLines={1}>Removed</Small>
          </View>
          {words.canChange ? <Btn label="Undo" tone="ghost" compact loading={busy === w.id} onPress={() => change(w.id, 'restore')} accessibilityHint={`Puts ${w.word} back`} /> : null}
        </View>
      ))}
      {words.canChange && words.items.length > 0 ? <Small>Scores stay the same.</Small> : null}
      {error ? <Notice text={error} /> : null}
    </View>
  );
}

/**
 * Move to another class of the same grade. The app only suggests this (the level check above); the teacher decides. The child's own
 * grade does not change: this is a teaching decision, not a promotion. The server checks the grade and reading level again.
 */
function Move({ classId, learner, targets, onMoved }: { classId: number; learner: api.RosterLearner; targets: api.MoveTarget[]; onMoved: (message: string) => void }) {
  const [picked, setPicked] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const chosen = targets.find((t) => t.id === picked) ?? null;
  // A class is known by its section. If two share one, a number keeps the choices apart.
  const label = (t: api.MoveTarget) => (targets.filter((o) => o.name === t.name).length > 1 ? `${t.name} (${targets.indexOf(t) + 1})` : t.name);

  async function move() {
    if (busy || !chosen) return;
    setBusy(true);
    setError(null);
    try {
      const done = await api.moveLearner(classId, learner.id, chosen.id);
      onMoved(done.message);
    } catch (e) {
      // The refusal for a class the child does not fit comes back under to_class_id, in the website's words.
      setError(api.fieldErrors(e).to_class_id ?? (e instanceof Error ? e.message : 'Something went wrong. Please try again.'));
    } finally {
      setBusy(false);
    }
  }

  return (
    // A white card, not the blue panel the other sections use: the class chips are light blue and would vanish into a blue panel.
    <View style={st.card}>
      <H2>{`Move to another ${learner.grade ?? ''} class`.replace('  ', ' ')}</H2>
      <Small>You decide. {learner.firstName} keeps their own grade and their readings. Only your other classes of the same grade are listed.</Small>
      <Chips label="Class to move to" options={targets.map(label)} picked={chosen ? [label(chosen)] : []} onToggle={(name) => setPicked(targets.find((t) => label(t) === name)?.id ?? null)} />
      {error ? <Notice text={error} /> : null}
      <Btn label={chosen ? `Move ${learner.firstName} to ${chosen.name}` : 'Pick a class'} tone="ghost" compact disabled={!chosen} loading={busy} onPress={move} />
    </View>
  );
}

/**
 * Take the child out of this class. The child is NOT deleted: the account and readings stay with the family, and the parents are told. The
 * button only opens a sheet that says so in words; nothing happens until the red button on the sheet is pressed.
 */
function Remove({ classId, className, learner, onRemoved }: { classId: number; className: string; learner: api.RosterLearner; onRemoved: (message: string) => void }) {
  const [open, setOpen] = useState(false);

  return (
    <View style={st.card}>
      <H2>{`Take ${learner.firstName} out of this class`}</H2>
      <Small>{`${learner.firstName} is not deleted. Only the link to ${className} ends, and ${learner.firstName}'s readings stay.`}</Small>
      <Btn label="Remove from class" tone="ghost" icon="user-minus" compact onPress={() => setOpen(true)} accessibilityHint="Opens a sheet that explains what changes. Nothing happens until you confirm." />
      <RemoveLearnerSheet
        visible={open}
        classId={classId}
        className={className}
        learner={learner}
        onClose={() => setOpen(false)}
        onRemoved={(message) => {
          setOpen(false);
          onRemoved(message);
        }}
      />
    </View>
  );
}

/** The first reading check's record opens in its own sheet, as it does in its own window on the website. */
function Record({ name, record }: { name: string; record: api.CheckRecord }) {
  const [open, setOpen] = useState(false);

  return (
    <>
      <Btn label="How it was worked out" tone="ghost" icon="list-checks" compact onPress={() => setOpen(true)} />
      <CheckRecordSheet visible={open} name={name} record={record} onClose={() => setOpen(false)} />
    </>
  );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <Panel style={{ gap: space[8] }}>
      <H2>{title}</H2>
      {children}
    </Panel>
  );
}

function Line({ label, value }: { label: string; value: string }) {
  return (
    <View style={{ gap: space[2] }}>
      <Small>{label}</Small>
      <Text maxFontSizeMultiplier={1.25} style={st.value}>
        {value}
      </Text>
    </View>
  );
}

const st = StyleSheet.create({
  card: { backgroundColor: colors.white, borderRadius: s(18), borderWidth: 2, borderColor: colors.line, borderBottomWidth: s(5), padding: space[14], gap: space[8] },
  value: { fontFamily: fonts.ui, fontSize: s(17), lineHeight: s(23), color: colors.ink },
  wordRow: { flexDirection: 'row', alignItems: 'center', gap: space[10], borderTopWidth: 1, borderTopColor: colors.line, paddingTop: space[8] },
  wordLine: { flexDirection: 'row', alignItems: 'center', gap: space[8] },
  word: { fontFamily: fonts.uiBold, fontSize: s(19), lineHeight: s(24), color: colors.ink },
  gone: { textDecorationLine: 'line-through', color: colors.slate },
  bullet: { flexDirection: 'row', gap: space[8], alignItems: 'flex-start' },
  dot: { width: s(8), height: s(8), borderRadius: s(4), backgroundColor: colors.orange, marginTop: s(8) },
});
