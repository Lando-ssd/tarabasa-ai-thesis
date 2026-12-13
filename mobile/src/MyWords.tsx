import { useCallback, useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { SvgUri } from 'react-native-svg';
import * as api from './api';
import { prepareVoice, say, stopSaying } from './speech';
import { Animation, Btn, Busy, H1, H2, Icon, IconBtn, Notice, P, Screen, Small } from './ui';
import { colors, fonts, size, space } from './theme';
import { s } from './scale';

type Tab = 'practise' | 'learned';

/**
 * "My words": the words the child missed in their readings, the same page as the website's. No picture on a word still to be
 * practised (it shows only after a try); a learned word has its picture, or a gold star when the app has no right one.
 */
export function MyWords({ onBack, onPractise, onRead }: { onBack: () => void; onPractise: (wordId?: number) => void; onRead: () => void }) {
  const [list, setList] = useState<api.MyWordsList | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [tab, setTab] = useState<Tab>('practise');

  const load = useCallback(async () => {
    setError(null);
    try {
      setList(await api.myWords());
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Something went wrong. Please try again.');
    }
  }, []);

  useEffect(() => {
    void load();
    void prepareVoice();
    return stopSaying;
  }, [load]);

  const learned = list ? [...list.learned].sort((a, b) => Number(b.picture !== null) - Number(a.picture !== null)) : [];

  return (
    <Screen withTabBar>
      <View style={st.head}>
        <IconBtn icon="caret-left" label="Back to Games" onPress={onBack} />
        <Animation name="head" px={s(70)} />
        <H1 numberOfLines={1} style={{ flexShrink: 1 }}>
          My words
        </H1>
      </View>

      {!list ? (
        error ? (
          <View style={{ gap: space[12], marginTop: space[14] }}>
            <Notice text={error} />
            <Btn label="Try Again" onPress={load} />
          </View>
        ) : (
          <Busy text="Getting your words" style={{ marginTop: space[24] }} />
        )
      ) : (
        <>
          <View style={st.tabs} accessibilityRole="tablist">
            <TabPill label="To practise" count={list.toPractise.length} on={tab === 'practise'} onPress={() => setTab('practise')} />
            <TabPill label="Learned" count={list.learned.length} on={tab === 'learned'} onPress={() => setTab('learned')} />
          </View>

          {tab === 'practise' ? (
            list.toPractise.length === 0 ? (
              <View style={st.empty}>
                <H2 style={st.center}>No words to practise yet</H2>
                <P style={st.center}>Read a story to find new words.</P>
                <Btn label="Go to Reading" icon="book-open" onPress={onRead} />
              </View>
            ) : (
              <View style={{ gap: space[12] }}>
                <Btn label="Practise my words" icon="microphone" onPress={() => onPractise()} />
                {list.toPractise.map((w) => (
                  <WordCard key={w.id} word={w} dotsToLearn={list.dotsToLearn} onSay={() => onPractise(w.id)} />
                ))}
                <Small style={st.center}>Get {list.dotsToLearn} dots to learn a word.</Small>
              </View>
            )
          ) : learned.length === 0 ? (
            <View style={st.empty}>
              <H2 style={st.center}>No learned words yet</H2>
              <P style={st.center}>Practise a word to earn dots.</P>
            </View>
          ) : (
            <View style={{ gap: space[12] }}>
              <View style={st.grid}>
                {learned.map((w) => (
                  <LearnedTile key={w.word} word={w} />
                ))}
              </View>
              {learned.some((w) => w.picture) ? <Small style={st.center}>Pictures: Mulberry Symbols (CC BY-SA 4.0)</Small> : null}
            </View>
          )}
        </>
      )}
    </Screen>
  );
}

function TabPill({ label, count, on, onPress }: { label: string; count: number; on: boolean; onPress: () => void }) {
  return (
    <Pressable accessibilityRole="tab" accessibilityState={{ selected: on }} accessibilityLabel={`${label}, ${count}`} onPress={onPress} style={[st.tab, on && st.tabOn]}>
      <Text maxFontSizeMultiplier={1.15} numberOfLines={1} style={[st.tabText, on && { color: colors.ink }]}>
        {label}
      </Text>
      <View style={st.count}>
        <Text maxFontSizeMultiplier={1.15} style={st.countText}>
          {count}
        </Text>
      </View>
    </Pressable>
  );
}

/**
 * The size for a word, by how long it is (the same steps as the website), so a long word is never cut off or broken onto a
 * second line. Shrinking to fit is left on as well, but it does not work everywhere.
 */
export function wordSize(word: string, normal: number, long: number, veryLong: number) {
  const px = word.length >= 13 ? veryLong : word.length >= 9 ? long : normal;
  return { fontSize: s(px), lineHeight: s(Math.round(px * 1.3)) };
}

/** The day's dots: filled for the ones earned. */
export function WordDots({ dots, total, px = s(13) }: { dots: number; total: number; px?: number }) {
  return (
    <View style={{ flexDirection: 'row', gap: space[6] }} accessible accessibilityLabel={`${dots} of ${total} dots`}>
      {Array.from({ length: total }, (_, i) => (
        <View key={i} style={{ width: px, height: px, borderRadius: px / 2, borderWidth: 2, borderColor: colors.ok, backgroundColor: i < dots ? colors.ok : colors.white }} />
      ))}
    </View>
  );
}

function WordCard({ word, dotsToLearn, onSay }: { word: api.MyWord; dotsToLearn: number; onSay: () => void }) {
  return (
    <View style={st.card}>
      <View style={st.cardText}>
        <Text maxFontSizeMultiplier={1.15} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.6} style={[st.word, wordSize(word.word, 28, 22, 18)]}>
          {word.word}
        </Text>
        <Text maxFontSizeMultiplier={1.15} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.75} style={st.note}>
          {word.note}
        </Text>
        <WordDots dots={word.dots} total={dotsToLearn} />
      </View>
      <Pressable accessibilityRole="button" accessibilityLabel={`Hear ${word.word}`} onPress={() => say(word.word, 0.7)} style={({ pressed }) => [st.speak, pressed && { opacity: 0.6 }]}>
        <Icon name="speaker-high" size={s(24)} color={colors.blueDark} />
      </Pressable>
      <Pressable accessibilityRole="button" accessibilityLabel={`Say ${word.word}`} onPress={onSay} style={({ pressed }) => [st.sayIt, pressed && { opacity: 0.8 }]}>
        <Text maxFontSizeMultiplier={1.1} numberOfLines={1} style={st.sayItText}>
          Say it
        </Text>
      </Pressable>
    </View>
  );
}

function LearnedTile({ word }: { word: api.LearnedWord }) {
  const [broken, setBroken] = useState(false);

  return (
    <View style={st.tile}>
      {/* The same space on every tile, so the words line up: the picture, or a gold star for a word without one. */}
      <View style={st.tilePic}>
        {word.picture && !broken ? (
          <SvgUri uri={word.picture} width={s(88)} height={s(88)} onError={() => setBroken(true)} />
        ) : (
          <View style={st.star}>
            <Icon name="star" size={s(38)} color={colors.goldDeep} />
          </View>
        )}
      </View>
      <Text maxFontSizeMultiplier={1.15} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.6} style={[st.tileWord, wordSize(word.word, 22, 18, 15)]}>
        {word.word}
      </Text>
    </View>
  );
}

const st = StyleSheet.create({
  head: { flexDirection: 'row', alignItems: 'center', gap: space[10] },
  center: { textAlign: 'center' },
  tabs: { flexDirection: 'row', gap: space[4], padding: space[4], borderRadius: s(16), backgroundColor: colors.sky, marginTop: space[12], marginBottom: space[14] },
  tab: { flex: 1, minHeight: size.touch, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: space[6], borderRadius: s(12), paddingHorizontal: space[6] },
  tabOn: { backgroundColor: colors.white, borderBottomWidth: s(2), borderBottomColor: colors.line },
  tabText: { flexShrink: 1, fontFamily: fonts.uiBold, fontSize: s(16), color: colors.slate },
  count: { minWidth: s(26), paddingHorizontal: space[6], borderRadius: s(99), backgroundColor: colors.sky2, alignItems: 'center' },
  countText: { fontFamily: fonts.uiBold, fontSize: s(14), lineHeight: s(22), color: colors.blueDark },
  empty: { gap: space[12], backgroundColor: colors.white, borderRadius: s(22), borderWidth: 2, borderColor: colors.line, borderBottomWidth: s(5), padding: space[20] },
  card: { flexDirection: 'row', alignItems: 'center', gap: space[10], backgroundColor: colors.white, borderRadius: s(20), borderWidth: 2, borderColor: colors.line, borderBottomWidth: s(5), paddingVertical: space[12], paddingLeft: space[14], paddingRight: space[12] },
  cardText: { flex: 1, gap: space[4] },
  word: { fontFamily: fonts.read, color: colors.ink },
  note: { fontFamily: fonts.uiRegular, fontSize: s(14), lineHeight: s(19), color: colors.slate },
  speak: { width: size.touch, height: size.touch, borderRadius: size.touch / 2, backgroundColor: colors.sky, borderWidth: 2, borderColor: colors.sky2, alignItems: 'center', justifyContent: 'center' },
  sayIt: { minHeight: size.touch, paddingHorizontal: space[14], borderRadius: s(14), backgroundColor: colors.orange, borderBottomWidth: s(4), borderBottomColor: colors.orangeDark, alignItems: 'center', justifyContent: 'center' },
  sayItText: { fontFamily: fonts.uiBold, fontSize: s(16), color: colors.white },
  grid: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', rowGap: space[12] },
  tile: { width: '48%', alignItems: 'center', gap: space[8], backgroundColor: colors.white, borderRadius: s(20), borderWidth: 2, borderColor: colors.line, borderBottomWidth: s(5), paddingVertical: space[12], paddingHorizontal: space[8] },
  tilePic: { width: s(88), height: s(88), alignItems: 'center', justifyContent: 'center' },
  star: { width: s(72), height: s(72), borderRadius: s(36), backgroundColor: colors.gold, alignItems: 'center', justifyContent: 'center' },
  tileWord: { fontFamily: fonts.read, color: colors.ink, alignSelf: 'stretch', textAlign: 'center' },
});
