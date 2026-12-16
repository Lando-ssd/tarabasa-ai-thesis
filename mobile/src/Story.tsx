import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import * as api from './api';
import { Speak } from './Cue';
import { Feedback } from './Feedback';
import { MicButton } from './MicButton';
import { ReadingScene } from './ReadingScene';
import { Animation, Btn, Busy, H2, IconBtn, Notice, Panel, Screen, Small } from './ui';
import { SendFailed, Waiting } from './Waiting';
import { WordReview } from './WordReview';
import { colors, fonts, size, space } from './theme';
import { COMPACT_HEIGHT, s } from './scale';

type Scored = Extract<api.ReadingOutcome, { status: 'scored' }>;
type PracticeScored = Extract<api.PracticeOutcome, { status: 'scored' }>;

type Phase =
  | { name: 'loading' }
  | { name: 'error'; message: string }
  | { name: 'read' }
  | { name: 'quiz'; uri: string }
  | { name: 'sending'; kind: 'practice' | 'real'; uri: string; answers?: string[] }
  | { name: 'failed'; kind: 'practice' | 'real'; uri: string; answers?: string[]; message: string }
  | { name: 'unclear'; kind: 'practice' | 'real'; final: boolean };

const STAGES = ['Listen', 'Try', 'Read'];

/**
 * One story, in the same three stages as the website: Tara reads it first, two free practice tries (scored for feedback
 * only, nothing is saved), then the real reading, which counts. A comprehension story asks its questions after the
 * reading, and the answers are checked on the server, never on the phone.
 */
export function Story({ id, onExit, onScored }: { id: number; onExit: () => void; onScored: (title: string, outcome: Scored) => void }) {
  const [detail, setDetail] = useState<api.ActivityDetail | null>(null);
  const [phase, setPhase] = useState<Phase>({ name: 'loading' });
  const [stage, setStage] = useState<0 | 1 | 2>(0);
  const [triesLeft, setTriesLeft] = useState(2);
  const [feedback, setFeedback] = useState<PracticeScored | null>(null);

  useEffect(() => {
    api.warm().catch(() => {});
    (async () => {
      try {
        const d = await api.activityDetail(id);
        setDetail(d);
        setTriesLeft(d.practice.triesLeft);
        setStage(d.practice.startAt === 'listen' ? 0 : d.practice.startAt === 'try' ? 1 : 2);
        setPhase({ name: 'read' });
      } catch (e) {
        setPhase({ name: 'error', message: e instanceof Error ? e.message : 'Something went wrong.' });
      }
    })();
  }, [id]);

  async function send(kind: 'practice' | 'real', uri: string, answers?: string[]) {
    if (!detail) return;
    setPhase({ name: 'sending', kind, uri, answers });
    try {
      if (kind === 'practice') {
        const r = await api.practiceTry(detail.id, uri);
        if (r.status === 'no_tries_left') {
          setTriesLeft(0);
          setStage(2);
          setPhase({ name: 'read' });
        } else if (r.status === 'unclear') {
          setTriesLeft(r.triesLeft);
          setPhase({ name: 'unclear', kind, final: false });
        } else {
          setFeedback(r);
          setTriesLeft(r.triesLeft);
          setPhase({ name: 'read' });
        }
      } else {
        const r = await api.realReading(detail.id, uri, answers);
        if (r.status === 'unclear') setPhase({ name: 'unclear', kind, final: r.final });
        else onScored(detail.title, r);
      }
    } catch (e) {
      setPhase({ name: 'failed', kind, uri, answers, message: e instanceof Error ? e.message : 'Something went wrong.' });
    }
  }

  if (phase.name === 'loading') {
    return (
      <Screen scroll={false}>
        <View style={styles.center}>
          <Animation name="head" px={s(130)} />
          <Busy text="Opening your story" />
        </View>
      </Screen>
    );
  }

  if (phase.name === 'error' || !detail) {
    return (
      <Screen footer={<Btn label="Back" tone="ghost" onPress={onExit} />}>
        <View style={styles.center}>
          <Notice text={phase.name === 'error' ? phase.message : 'Cannot open it.'} />
        </View>
      </Screen>
    );
  }

  if (phase.name === 'sending') return <Waiting title={phase.kind === 'practice' ? 'Checking your practice' : 'Checking your reading'} />;

  if (phase.name === 'failed') {
    return (
      <SendFailed
        message={phase.message}
        onRetry={() => send(phase.kind, phase.uri, phase.answers)}
        onReread={() => setPhase({ name: 'read' })}
      />
    );
  }

  if (phase.name === 'unclear') {
    return (
      <Feedback
        mood="sad"
        heading={phase.final ? 'Ask a grown up' : 'Try again'}
        say={phase.final ? 'Please ask a grown up to sit with you, then try again.' : 'Find a quiet spot, hold the phone a little closer, and read it again.'}
        buttonLabel="Try Again"
        onButton={() => setPhase({ name: 'read' })}
      />
    );
  }

  if (phase.name === 'quiz') {
    return (
      <Quiz
        questions={detail.quizQuestions}
        onBack={() => setPhase({ name: 'read' })}
        onSubmit={(answers) => send('real', phase.uri, answers)}
      />
    );
  }

  // The reading screen itself.
  const passage = { kind: 'text' as const, text: detail.passageText };
  const finishReal = (uri: string) => (detail.quizQuestions.length > 0 ? setPhase({ name: 'quiz', uri }) : send('real', uri));

  const goReal = () => {
    setStage(2);
  };

  let cue: { word: string; say: string; icon?: string };
  let footer: React.ReactNode;
  let below: React.ReactNode = null;

  if (stage === 0) {
    cue = { word: 'Listen', say: 'Listen to Tara read it first. Tap the speaker and she reads the story to you.' };
    footer = <Btn label="My Turn" onPress={() => setStage(triesLeft > 0 ? 1 : 2)} />;
  } else if (stage === 1) {
    cue = {
      word: 'Read',
      icon: 'book-open',
      say: triesLeft > 0 ? `Read it out loud. This try is free and not saved. ${triesLeft} ${triesLeft === 1 ? 'try' : 'tries'} left.` : 'You used both free tries. Now read it for real.',
    };
    below = feedback ? <PracticeFeedback result={feedback} /> : null;
    footer = (
      <View style={{ gap: space[10] }}>
        {triesLeft > 0 ? <Small style={styles.tries}>{`${triesLeft} ${triesLeft === 1 ? 'try' : 'tries'}`}</Small> : null}
        {triesLeft > 0 ? <MicButton idleLabel="Tap" onRecorded={(uri) => send('practice', uri)} /> : null}
        <Btn label={feedback || triesLeft === 0 ? 'Read' : 'Skip'} tone={feedback || triesLeft === 0 ? 'orange' : 'ghost'} compact={triesLeft > 0 && !feedback} onPress={goReal} />
      </View>
    );
  } else {
    cue = { word: 'Read', icon: 'book-open', say: 'Now read it for real. This one counts, and you can do it.' };
    footer = <MicButton idleLabel="Tap" onRecorded={finishReal} />;
  }

  return (
    <ReadingScene
      eyebrow={detail.title}
      steps={{ labels: STAGES, active: stage }}
      pill={stage === 1 && !COMPACT_HEIGHT ? 'Practice' : undefined}
      cue={cue}
      passage={passage}
      // The picture helps while listening and practising; the counted reading is words only.
      picture={stage === 2 ? null : detail.picture}
      photo={stage === 2 ? null : detail.photo}
      pictureBeside={stage === 1}
      speakText={detail.passageText}
      below={below}
      footer={footer}
      onBack={onExit}
    />
  );
}

export function PracticeFeedback({ result }: { result: PracticeScored }) {
  const counts = result.wordCounts;
  return (
    <Panel style={{ gap: space[10] }}>
      <View style={styles.practiceTop}>
        <H2>{counts ? `${counts.right} of ${counts.total}` : 'Practice'}</H2>
        <Speak text={`${counts ? `${counts.right} of ${counts.total} words read right. ` : ''}This one is not saved. Look at the words, then try again or read for real.`} />
      </View>
      <WordReview words={result.wordBreakdown} extra={result.extraWordsSaid} />
    </Panel>
  );
}

/**
 * The comprehension questions, one question on the screen at a time with one big tile per choice. Three questions of four
 * choices never fit a small phone at a thumb-sized tap, and one thing at a time is kinder to a young reader. The right
 * answer is never on the phone.
 */
export function Quiz({ questions, onBack, onSubmit }: { questions: api.ActivityDetail['quizQuestions']; onBack: () => void; onSubmit: (answers: string[]) => void }) {
  const [picked, setPicked] = useState<Record<number, string>>({});
  const [index, setIndex] = useState(0);
  const total = questions.length;
  const q = questions[Math.min(index, total - 1)];
  const last = index >= total - 1;
  const answered = picked[index] !== undefined;
  const done = questions.every((_, i) => picked[i] !== undefined);
  const next = () => (last ? onSubmit(questions.map((_, i) => picked[i])) : setIndex(index + 1));
  return (
    <Screen
      footer={
        <Btn
          label={last ? 'Send' : 'Next'}
          onPress={next}
          disabled={last ? !done : !answered}
          accessibilityHint={(last ? done : answered) ? undefined : 'Pick an answer first'}
        />
      }
    >
      <View style={styles.quizTop}>
        <IconBtn icon="caret-left" label={index === 0 ? 'Go back to the story' : 'Previous question'} onPress={() => (index === 0 ? onBack() : setIndex(index - 1))} />
        <View style={{ flex: 1, alignItems: 'center', gap: space[4] }} accessible accessibilityLabel={`Question ${index + 1} of ${total}`}>
          <Text maxFontSizeMultiplier={1.2} style={styles.quizTitle}>
            {index + 1} of {total}
          </Text>
          <View style={styles.quizDots}>
            {questions.map((_, i) => (
              <View key={i} style={[styles.quizDot, picked[i] !== undefined && styles.quizDotDone, i === index && styles.quizDotNow]} />
            ))}
          </View>
        </View>
        <View style={{ width: size.touch }} />
      </View>
      {q ? (
        <View style={{ gap: space[8], marginTop: space[12] }}>
          <Text maxFontSizeMultiplier={1.2} style={styles.question}>
            {q.question}
          </Text>
          {q.choices.map((choice) => {
            const on = picked[index] === choice;
            return (
              <Pressable
                key={choice}
                accessibilityRole="radio"
                accessibilityState={{ selected: on }}
                onPress={() => setPicked({ ...picked, [index]: choice })}
                style={[styles.choice, on && styles.choiceOn]}
              >
                <View style={[styles.radio, on && styles.radioOn]} />
                <Text maxFontSizeMultiplier={1.2} style={styles.choiceText}>
                  {choice}
                </Text>
              </Pressable>
            );
          })}
        </View>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: space[14] },
  tries: { textAlign: 'center' },
  practiceTop: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space[10] },
  quizTop: { flexDirection: 'row', alignItems: 'center', gap: space[10] },
  quizTitle: { textAlign: 'center', fontFamily: fonts.displayMedium, fontSize: s(22), lineHeight: s(30), color: colors.ink },
  quizDots: { flexDirection: 'row', gap: space[8] },
  quizDot: { width: s(12), height: s(12), borderRadius: s(6), backgroundColor: colors.sky2 },
  quizDotDone: { backgroundColor: colors.ok },
  quizDotNow: { backgroundColor: colors.orange },
  question: { fontFamily: fonts.read, fontSize: s(19), lineHeight: s(28), color: colors.ink },
  choice: { minHeight: s(56), flexDirection: 'row', alignItems: 'center', gap: space[12], backgroundColor: colors.white, borderWidth: 2, borderColor: colors.line, borderRadius: s(16), paddingHorizontal: space[14], paddingVertical: space[10] },
  choiceOn: { borderColor: colors.orange, backgroundColor: colors.orangeSoft },
  choiceText: { flex: 1, fontFamily: fonts.read, fontSize: s(18), lineHeight: s(26), color: colors.ink },
  radio: { width: s(24), height: s(24), borderRadius: s(12), borderWidth: 2, borderColor: colors.line, backgroundColor: colors.white },
  radioOn: { borderColor: colors.orange, backgroundColor: colors.orange },
});
