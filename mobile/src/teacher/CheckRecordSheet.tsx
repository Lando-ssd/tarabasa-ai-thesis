import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import type { CheckRecord } from '../api';
import { Btn, H2, P, Small } from '../ui';
import { colors, fonts, space } from '../theme';
import { s } from '../scale';
import { Sheet } from './ClassDanger';

/** The colour of the level word. */
const TONE = { independent: colors.ok, instructional: colors.blueDark, frustration: colors.warn } as const;

/**
 * How the first reading check worked out the level: every number with its formula, like Phil-IRI's rating sheet. The same
 * record as the website's "How the level was worked out" window (the phone button's words are shorter to fit one line) (App\Support\CheckRecord writes the words for both); the
 * website's wide table of stories is one card per story here.
 */
export function CheckRecordSheet({ visible, name, record, onClose }: { visible: boolean; name: string; record: CheckRecord; onClose: () => void }) {
  const { summary, practice } = record;

  return (
    <Sheet
      visible={visible}
      title="First reading check"
      sub={[name, record.grade, record.date].filter(Boolean).join(' · ')}
      onClose={onClose}
      footer={<Btn label="Close" tone="ghost" onPress={onClose} />}
    >
      <View style={[st.card, { gap: space[8] }]}>
        {/* The level and the words after it read as one sentence, as on the website. */}
        <Text maxFontSizeMultiplier={1.25} style={st.strong}>
          {summary.badge ? <Text style={{ color: TONE[summary.badgeBand as keyof typeof TONE] ?? colors.ink }}>{summary.badge} </Text> : null}
          {summary.title}
        </Text>
        <P>{summary.text}</P>
        <P>
          {practice.before}
          <Text style={st.bold}>{practice.step}</Text>
          {practice.after}
        </P>
      </View>

      <H2>{record.partsTitle}</H2>
      <View style={st.pair}>
        {record.parts.map((part) => (
          <View key={part.title} style={[st.card, { flex: 1 }]}>
            <Small>{part.title}</Small>
            <Text maxFontSizeMultiplier={1.2} style={st.big}>
              {part.score}
            </Text>
            {part.detail ? <Small>{part.detail}</Small> : null}
          </View>
        ))}
      </View>

      {record.stories.length ? <H2>{record.storiesTitle}</H2> : null}
      {record.stories.map((story) => (
        <Story key={story.grade} story={story} />
      ))}

      <Small>{record.note}</Small>
    </Sheet>
  );
}

function Story({ story }: { story: CheckRecord['stories'][number] }) {
  const [open, setOpen] = useState(false);

  return (
    <View style={[st.card, story.own && st.own]}>
      <Text maxFontSizeMultiplier={1.25} style={st.strong}>
        {story.title}
      </Text>
      <Small>{story.words}</Small>

      <Row label="Level" value={story.level} detail="the lower of the two" />
      <Row label="Word reading" value={story.wordReading} detail={story.wordFormula} />
      <Row label="Miscues" value={story.miscues} detail={story.miscuesDetail} />
      {story.questions ? (
        <>
          <Row label="Questions" value={story.questions} detail={story.kinds} />
          <Row label="Comprehension" value={story.comprehension ?? ''} detail={story.comprehensionFormula} />
        </>
      ) : (
        <Row label="Questions" value="Not asked" detail={story.notAsked} />
      )}
      <Row label="Speed" value={story.speed} detail={story.speedFormula} />

      {story.answers.length ? (
        <>
          <Btn label={open ? 'Hide the questions' : 'See each question'} tone="ghost" compact onPress={() => setOpen(!open)} />
          {open
            ? story.answers.map((a) => (
                <View key={a.question} style={st.answer}>
                  <Small>{a.kind}</Small>
                  <P style={{ color: colors.ink }}>{a.question}</P>
                  <P>
                    {a.answered} <Text style={[st.bold, { color: a.correct ? colors.ok : colors.bad }]}>{a.verdict}</Text>
                    {a.lookedBack}
                  </P>
                </View>
              ))
            : null}
        </>
      ) : null}
    </View>
  );
}

function Row({ label, value, detail }: { label: string; value: string; detail?: string | null }) {
  return (
    <View style={st.row}>
      <View style={st.line}>
        <Small style={{ flex: 1 }}>{label}</Small>
        <Text maxFontSizeMultiplier={1.25} style={st.value}>
          {value}
        </Text>
      </View>
      {detail ? <Small style={{ textAlign: 'right' }}>{detail}</Small> : null}
    </View>
  );
}

const st = StyleSheet.create({
  strong: { fontFamily: fonts.uiBold, fontSize: s(18), lineHeight: s(24), color: colors.ink },
  bold: { fontFamily: fonts.uiBold, color: colors.ink },
  big: { fontFamily: fonts.displayMedium, fontSize: s(22), lineHeight: s(29), color: colors.ink },
  pair: { flexDirection: 'row', gap: space[10] },
  card: { backgroundColor: colors.white, borderRadius: s(16), borderWidth: 2, borderColor: colors.line, padding: space[12], gap: space[4] },
  own: { borderColor: colors.blue },
  row: { borderTopWidth: 1, borderTopColor: colors.line, paddingTop: space[6], gap: space[2] },
  line: { flexDirection: 'row', alignItems: 'center', gap: space[8] },
  value: { fontFamily: fonts.uiBold, fontSize: s(16), lineHeight: s(22), color: colors.ink, flexShrink: 1, textAlign: 'right' },
  answer: { backgroundColor: colors.sky, borderRadius: s(12), padding: space[10], gap: space[2] },
});
