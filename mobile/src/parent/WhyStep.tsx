import { useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import * as api from '../api';
import { H2, P, Screen, Small } from '../ui';
import { Loading, TopBar, useLoad } from '../teacher/kit';
import { colors, fonts, size, space } from '../theme';
import { s } from '../scale';
import { t, Text } from '../lang';

/**
 * "Why this step": the child's first reading check explained to a parent, the phone's copy of the website's window. Every word
 * and number comes from the server (App\Support\CheckExplanation), already in the parent's language.
 */
export function WhyStep({ child, onBack }: { child: api.ParentChild; onBack: () => void }) {
  const { data, error, reload } = useLoad(() => api.childCheck(child.id), [child.id]);
  const why = data?.check;

  return (
    <Screen withTabBar>
      <TopBar title={why ? why.title : t('Why this step')} sub={why?.eyebrow} onBack={onBack} />
      {!data ? (
        <Loading error={error} onRetry={reload} text="Getting the reading check" />
      ) : !why ? (
        <P>{t(':name has not done the first reading check yet. :name does it the first time they sign in, and you will see the result here.', { name: child.firstName })}</P>
      ) : (
        <Explanation why={why} />
      )}
    </Screen>
  );
}

const BAND = {
  easy: { bg: colors.mint, fg: '#126b56' },
  just: { bg: colors.sky, fg: colors.blueDark },
  hard: { bg: colors.gold, fg: '#8a4b06' },
};

function Chip({ band, label }: { band: api.CheckBand; label: string }) {
  return (
    <View style={[st.chip, { backgroundColor: BAND[band].bg }]}>
      <Text maxFontSizeMultiplier={1.2} style={[st.chipText, { color: BAND[band].fg }]}>
        {label}
      </Text>
    </View>
  );
}

function Tile({ text, note, missed }: { text: string; note?: string | null; missed?: boolean }) {
  return (
    <View style={[st.tile, missed && st.tileMissed]}>
      <Text maxFontSizeMultiplier={1.2} style={st.tileText}>
        {text}
      </Text>
      {note ? <Small style={st.tileNote}>{note}</Small> : null}
    </View>
  );
}

function Sum({ score, math }: { score: string; math: string }) {
  return (
    <View style={st.sum}>
      <Text maxFontSizeMultiplier={1.2} style={st.score}>
        {score}
      </Text>
      <Small style={{ flexShrink: 1 }}>{math}</Small>
    </View>
  );
}

function Measure({ title, measure }: { title: string; measure: api.CheckMeasure }) {
  return (
    <View style={{ gap: space[6] }}>
      <Small style={st.label}>{title}</Small>
      <Sum score={measure.score} math={measure.math} />
      <View style={st.scale}>
        {measure.scale.map((r) => (
          <View key={r.band} accessibilityState={{ selected: r.here }} style={[st.range, r.here && { backgroundColor: BAND[r.band].bg, borderColor: colors.ink }]}>
            <Small style={[st.rangeText, r.here && { color: colors.ink, fontFamily: fonts.uiBold }]}>{r.label}</Small>
            <Small style={st.rangeText}>{r.range}</Small>
          </View>
        ))}
      </View>
    </View>
  );
}

function Story({ story, headings }: { story: api.CheckStory; headings: api.CheckWhy['headings'] }) {
  const [open, setOpen] = useState(false);

  return (
    <View style={[st.card, story.stopped && st.cardStop]}>
      <Text maxFontSizeMultiplier={1.25} style={st.cardTitle}>
        {story.title}
      </Text>
      <Small>{story.sub}</Small>
      <Chip band={story.band} label={story.bandLabel} />
      <Measure title={headings.wordsRight} measure={story.words} />
      {story.questions ? <Measure title={headings.questionsRight} measure={story.questions} /> : null}
      {story.questions ? (
        <View style={st.lower}>
          <Small>{headings.lower}</Small>
          <Chip band={story.band} label={story.bandLabel} />
        </View>
      ) : null}
      {story.missed.length > 0 ? (
        <View style={{ gap: space[6] }}>
          <Small style={st.label}>{story.missedTitle}</Small>
          <View style={st.tiles}>
            {story.missed.map((m, i) => (
              <Tile key={i} text={m.word} note={m.note} missed />
            ))}
          </View>
        </View>
      ) : null}
      {story.questions ? (
        <>
          <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={() => setOpen((v) => !v)} style={st.toggle}>
            <Text maxFontSizeMultiplier={1.25} style={st.toggleText}>
              {headings.seeQuestions}
            </Text>
          </Pressable>
          {open
            ? story.questions.items.map((q, i) => (
                <View key={i} style={st.question}>
                  <Small style={st.label}>{q.kind}</Small>
                  <P>{q.question}</P>
                  <Small>{q.chose}</Small>
                  <Small style={{ color: q.correct ? colors.ok : colors.bad, fontFamily: fonts.uiBold }}>{q.verdict}</Small>
                  {q.lookedBack ? <Small>{q.lookedBack}</Small> : null}
                </View>
              ))
            : null}
        </>
      ) : null}
    </View>
  );
}

function Explanation({ why }: { why: api.CheckWhy }) {
  const h = why.headings;

  return (
    <View style={{ gap: space[14] }}>
      <View style={st.result}>
        <View style={st.ladder} importantForAccessibility="no-hide-descendants">
          {[1, 2, 3, 4].map((n) => (
            <View key={n} style={[st.rung, n < why.stepNo && st.rungDone, n === why.stepNo && st.rungNow]} />
          ))}
        </View>
        <Small>{why.stepOf}</Small>
        <Text maxFontSizeMultiplier={1.2} style={st.step}>
          {why.step}
        </Text>
        <P>{`${why.line} ${why.starts}`}</P>
        <View style={st.compare}>
          <P>{why.compare}</P>
        </View>
      </View>

      <H2>{h.steps}</H2>
      <View style={st.rubric}>
        {why.rubric.map((r) => (
          <View key={r.no} accessibilityState={{ selected: r.here }} style={[st.row, r.here && st.rowHere, r.no === 4 && { borderBottomWidth: 0 }]}>
            <Text maxFontSizeMultiplier={1.25} style={st.rowName}>
              {`${r.no}. ${r.name}`}
            </Text>
            <Small style={{ color: colors.ink }}>{`${h.can}: ${r.can}`}</Small>
            <Small>{`${h.saw}: ${r.saw}`}</Small>
          </View>
        ))}
      </View>

      <H2>{h.how}</H2>
      {why.parts.map((p) => (
        <View key={p.title} style={[st.card, !p.passed && st.cardStop]}>
          <Text maxFontSizeMultiplier={1.25} style={st.cardTitle}>
            {p.title}
          </Text>
          <Small>{p.sub}</Small>
          <Chip band={p.passed ? 'easy' : 'hard'} label={p.status} />
          {p.items.length > 0 ? (
            <View style={st.tiles}>
              {p.items.map((it, i) => (
                <Tile key={i} text={it.text} note={it.note} missed={it.missed} />
              ))}
            </View>
          ) : null}
          <Sum score={p.score} math={p.math} />
          <Small>{p.leftOut ? `${p.need} ${p.leftOut}.` : p.need}</Small>
        </View>
      ))}

      {why.stories.length > 0 ? (
        <View style={st.lower}>
          <Small>{h.legend}</Small>
          {(['easy', 'just', 'hard'] as const).map((b) => (
            <Chip key={b} band={b} label={why.bands[b]} />
          ))}
        </View>
      ) : null}
      {why.stories.map((story) => (
        <Story key={story.grade} story={story} headings={h} />
      ))}

      {why.notReached ? (
        <View style={[st.card, st.cardSkip]}>
          <Small>{why.notReached}</Small>
        </View>
      ) : null}

      <H2>{h.next}</H2>
      <View style={st.card}>
        {why.next.map((line, i) => (
          <P key={i}>{line}</P>
        ))}
      </View>

      {why.home.length > 0 ? (
        <>
          <H2>{h.home}</H2>
          <View style={st.result}>
            <Small>{h.homeNote}</Small>
            <View style={st.tiles}>
              {why.home.map((word) => (
                <Tile key={word} text={word} />
              ))}
            </View>
          </View>
        </>
      ) : null}

      <Small>{why.basis}</Small>
    </View>
  );
}

const st = StyleSheet.create({
  result: { backgroundColor: colors.sky, borderRadius: s(18), borderWidth: 2, borderColor: colors.sky2, padding: space[14], gap: space[6] },
  ladder: { flexDirection: 'row', gap: space[6] },
  rung: { flex: 1, height: s(8), borderRadius: s(8), backgroundColor: '#cfdbe8' },
  rungDone: { backgroundColor: '#9ccbf5' },
  rungNow: { backgroundColor: colors.blue },
  step: { fontFamily: fonts.display, fontSize: s(26), lineHeight: s(32), color: colors.ink },
  compare: { backgroundColor: colors.white, borderRadius: s(12), padding: space[10] },
  rubric: { borderRadius: s(16), borderWidth: 2, borderColor: colors.line, overflow: 'hidden' },
  row: { padding: space[12], gap: space[2], borderBottomWidth: 1, borderBottomColor: colors.line },
  rowHere: { backgroundColor: colors.orangeSoft, borderLeftWidth: s(4), borderLeftColor: colors.orange },
  rowName: { fontFamily: fonts.uiBold, fontSize: s(17), lineHeight: s(22), color: colors.ink },
  card: { backgroundColor: colors.white, borderRadius: s(16), borderWidth: 2, borderColor: colors.line, padding: space[12], gap: space[8] },
  cardStop: { borderColor: '#f2c48a' },
  cardSkip: { borderStyle: 'dashed' },
  cardTitle: { fontFamily: fonts.uiBold, fontSize: s(18), lineHeight: s(23), color: colors.ink },
  chip: { alignSelf: 'flex-start', borderRadius: s(20), paddingHorizontal: space[10], paddingVertical: space[2] },
  chipText: { fontFamily: fonts.uiBold, fontSize: s(14), lineHeight: s(19) },
  tiles: { flexDirection: 'row', flexWrap: 'wrap', gap: space[6] },
  tile: { minWidth: s(38), alignItems: 'center', backgroundColor: colors.white, borderRadius: s(10), borderWidth: 1.5, borderColor: colors.line, paddingHorizontal: space[8], paddingVertical: space[4] },
  tileMissed: { backgroundColor: colors.orangeSoft, borderColor: '#e9a24a' },
  tileText: { fontFamily: fonts.uiBold, fontSize: s(17), lineHeight: s(22), color: colors.ink },
  tileNote: { fontSize: s(13), lineHeight: s(17) },
  sum: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'baseline', columnGap: space[10] },
  score: { fontFamily: fonts.display, fontSize: s(22), lineHeight: s(28), color: colors.ink },
  label: { fontFamily: fonts.uiBold, textTransform: 'uppercase', letterSpacing: s(0.6), fontSize: s(13) },
  scale: { flexDirection: 'row', gap: space[4] },
  range: { flex: 1, alignItems: 'center', borderRadius: s(10), borderWidth: 1.5, borderColor: colors.line, paddingVertical: space[4], paddingHorizontal: space[2] },
  rangeText: { fontSize: s(13), lineHeight: s(17), textAlign: 'center' },
  lower: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: space[6] },
  toggle: { minHeight: size.touch, justifyContent: 'center' },
  toggleText: { fontFamily: fonts.uiBold, fontSize: s(16), lineHeight: s(21), color: colors.blueDark },
  question: { backgroundColor: colors.unsureSoft, borderRadius: s(12), padding: space[10], gap: space[2] },
});
