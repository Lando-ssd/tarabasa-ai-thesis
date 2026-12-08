import { useEffect, useRef, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { CheckAnswers, CheckQuestion } from './api';
import { useSession } from './session';
import { say as speak, stopSaying } from './speech';
import { Btn, Icon, IconBtn, Panel, Screen } from './ui';
import { colors, fonts, readingSteps, size, space } from './theme';
import { s } from './scale';

/** What Tara says: the question, then its choices, as a teacher would read them out. */
export function spokenQuestion(q: CheckQuestion, number: number) {
  const choices = q.choices.map((c) => c.replace(/[.?!]+$/, ''));
  const list = choices.length > 1 ? `${choices.slice(0, -1).join('? ')}? Or ${choices[choices.length - 1]}?` : `${choices[0] ?? ''}?`;
  return `Question ${number}. ${q.question} ${list}`;
}

/**
 * A story's questions in the first reading check, one at a time, right after the child reads the story aloud (the same as
 * the website, learner/_check-questions). Tara reads each question and its choices; the child may look at the story
 * again, which is noted for the teacher and never lowers the score. Nothing is shown as right or wrong.
 */
export function CheckQuestions({ questions, storyText, onDone }: { questions: CheckQuestion[]; storyText: string; onDone: (quiz: CheckAnswers) => void }) {
  const { fontStep } = useSession();
  const [index, setIndex] = useState(0);
  const [picked, setPicked] = useState<string[]>([]);
  const [looked, setLooked] = useState<boolean[]>([]);
  const [open, setOpen] = useState(false);
  const scroller = useRef<ScrollView>(null);
  const panelTop = useRef(0);

  const total = questions.length;
  const q = questions[index];
  const last = index === total - 1;
  const chosen = picked[index];

  useEffect(() => {
    speak(spokenQuestion(questions[index], index + 1), 0.85);
  }, [index, questions]);
  useEffect(() => () => stopSaying(), []);

  function toggleStory() {
    if (!open) setLooked((l) => questions.map((_, i) => (i === index ? true : !!l[i])));
    setOpen(!open);
  }

  function next() {
    stopSaying();
    if (last) {
      onDone({ answers: questions.map((_, i) => picked[i]), lookedBack: questions.map((_, i) => !!looked[i]) });
      return;
    }
    setOpen(false);
    setIndex(index + 1);
    scroller.current?.scrollTo({ y: 0, animated: false });
  }

  const step = readingSteps[Math.min(Math.max(fontStep, 1), 5) - 1];
  // A little smaller than the reading screen (as on the website), still in the child's own chosen text size.
  const storySize = Math.round(s(19) * step.scale);

  return (
    <Screen
      scrollRef={scroller}
      footer={<Btn label={last ? "I'm done!" : 'Next'} onPress={next} disabled={!chosen} accessibilityHint={chosen ? undefined : 'Pick an answer first'} />}
    >
      <View style={styles.top}>
        <View style={{ width: size.touch }} />
        <View style={{ flex: 1, alignItems: 'center', gap: space[4] }} accessible accessibilityLabel={`Question ${index + 1} of ${total}`}>
          <Text maxFontSizeMultiplier={1.2} style={styles.count}>
            Question {index + 1} of {total}
          </Text>
          <View style={styles.dots}>
            {questions.map((_, i) => (
              <View key={i} style={[styles.dot, i < index && styles.dotDone, i === index && styles.dotNow]} />
            ))}
          </View>
        </View>
        <IconBtn icon="speaker-high" label="Hear the question again" onPress={() => speak(spokenQuestion(q, index + 1), 0.85)} />
      </View>

      <View
        style={{ marginTop: space[12] }}
        onLayout={(e) => {
          panelTop.current = e.nativeEvent.layout.y;
        }}
      >
        <Panel style={{ gap: space[10] }}>
          <Text maxFontSizeMultiplier={1.2} style={styles.question}>
            {q.question}
          </Text>
          {q.choices.map((choice) => {
            const on = chosen === choice;
            return (
              <Pressable
                key={`${index}-${choice}`}
                accessibilityRole="radio"
                accessibilityState={{ selected: on }}
                onPress={() => setPicked((p) => questions.map((_, i) => (i === index ? choice : p[i])))}
                style={[styles.choice, on && styles.choiceOn]}
              >
                <View style={[styles.radio, on && styles.radioOn]} />
                <Text maxFontSizeMultiplier={1.2} style={styles.choiceText}>
                  {choice}
                </Text>
              </Pressable>
            );
          })}

          <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={toggleStory} style={styles.look}>
            <Icon name="book-open" size={s(22)} color={colors.blueDark} />
            <Text maxFontSizeMultiplier={1.2} style={styles.lookText}>
              {open ? 'Hide the story' : 'Look at the story again'}
            </Text>
          </Pressable>

          {open ? (
            <View
              style={styles.story}
              onLayout={(e) => {
                // Bring the story into view: it opens under the choices, often below the edge of a phone.
                const y = e.nativeEvent.layout.y;
                scroller.current?.scrollTo({ y: panelTop.current + y - space[8], animated: true });
              }}
            >
              <Text maxFontSizeMultiplier={1.1} style={[styles.storyText, { fontSize: storySize, lineHeight: Math.round(storySize * 1.7) }]}>
                {storyText}
              </Text>
            </View>
          ) : null}
        </Panel>
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  top: { flexDirection: 'row', alignItems: 'center', gap: space[10] },
  count: { textAlign: 'center', fontFamily: fonts.displayMedium, fontSize: s(20), lineHeight: s(27), color: colors.ink },
  dots: { flexDirection: 'row', gap: space[8] },
  dot: { width: s(12), height: s(12), borderRadius: s(6), backgroundColor: colors.sky2 },
  dotDone: { backgroundColor: colors.ok },
  dotNow: { backgroundColor: colors.orange },
  question: { fontFamily: fonts.read, fontSize: s(20), lineHeight: s(29), color: colors.ink },
  choice: { minHeight: s(56), flexDirection: 'row', alignItems: 'center', gap: space[12], backgroundColor: colors.white, borderWidth: 2, borderColor: colors.line, borderRadius: s(16), paddingHorizontal: space[14], paddingVertical: space[10] },
  choiceOn: { borderColor: colors.orange, backgroundColor: colors.orangeSoft },
  choiceText: { flex: 1, fontFamily: fonts.read, fontSize: s(18), lineHeight: s(26), color: colors.ink },
  radio: { width: s(24), height: s(24), borderRadius: s(12), borderWidth: 2, borderColor: colors.line, backgroundColor: colors.white },
  radioOn: { borderColor: colors.orange, backgroundColor: colors.orange },
  look: { minHeight: size.touch, alignSelf: 'center', flexDirection: 'row', alignItems: 'center', gap: space[8], paddingHorizontal: space[16], borderRadius: s(24), borderWidth: 2, borderColor: colors.line, backgroundColor: colors.white },
  lookText: { fontFamily: fonts.uiBold, fontSize: s(17), color: colors.blueDark },
  story: { backgroundColor: colors.white, borderRadius: s(16), padding: space[14] },
  storyText: { fontFamily: fonts.read, color: colors.ink },
});
