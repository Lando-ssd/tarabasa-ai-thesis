import { useCallback, useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import * as api from './api';
import { Animation, Btn, Busy, H1, Icon, Notice, Screen, Small } from './ui';
import { colors, fonts, space } from './theme';
import { s } from './scale';

export type GameKey = api.GameName;

type Card = { key: GameKey; title: string; text: string; chips: string[]; icon: string; bg: string; fg: string; isNew?: boolean };

// The same five games and the same words as the website's Games page. Four games end with the child reading out loud; Sound Hunt has no microphone.
const CARDS: Card[] = [
  {
    key: 'sound-hunt',
    title: 'Sound Hunt',
    text: 'Listen to the sounds in words. Tap the word that matches!',
    chips: ['Listen', 'Tap', '3 levels'],
    icon: 'magnifying-glass',
    bg: colors.mint,
    fg: colors.ok,
    isNew: true,
  },
  {
    key: 'balloon-pop',
    title: 'Balloon Pop',
    text: 'A balloon shows a word. Say the word out loud to pop it!',
    chips: ['Listen', 'Read aloud', '3 levels'],
    icon: 'balloon',
    bg: colors.gold,
    fg: colors.orangeDark,
  },
  {
    key: 'word-train',
    title: 'Word Train',
    text: 'Read the words on the train cars out loud to make the train roll. Letter Explorers read letters.',
    chips: ['Listen', 'Read aloud', '3 levels'],
    icon: 'train',
    bg: colors.sky,
    fg: colors.blue,
    isNew: true,
  },
  {
    key: 'sentence-stars',
    title: 'Sentence Stars',
    text: 'Read a sentence out loud to catch a star. Catch three!',
    chips: ['Listen', 'Read aloud', '3 levels'],
    icon: 'star',
    bg: colors.mint,
    fg: colors.ok,
    isNew: true,
  },
  {
    key: 'syllable-steps',
    title: 'Syllable Steps',
    text: 'Clap the parts of a longer word, tap them together, then read it in a sentence.',
    chips: ['Listen', 'Clap and read aloud', '3 levels'],
    icon: 'stairs',
    bg: colors.purpleSoft,
    fg: colors.purple,
    isNew: true,
  },
];

const TIPS: Record<string, string> = {
  letters: 'Your reading path starts with letters. Word Train has letters on its cars, just for you!',
  sounds: 'Your reading path starts with sounds and letters. Sound Hunt helps you hear the sounds in words. No microphone, just listen and tap!',
  'own-words': 'You have some words that are still tricky. Balloon Pop uses your own tricky words!',
  'first-words': 'You are reading your first words. Word Train is a great place to practise them!',
  sentences: 'You are reading sentences. Try Sentence Stars!',
  'long-words': 'Longer words are easier in parts. Syllable Steps cuts them up, then puts them back together!',
};

/**
 * Practice Games: free play, no points, no streak, no level. A game the child's own reading says would help right now gets a
 * "Recommended" ribbon, but it is never a gate: every game is always playable.
 */
export function Games({ onPlay, onMyWords }: { onPlay: (game: GameKey) => void; onMyWords: () => void }) {
  const [info, setInfo] = useState<api.GamesInfo | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setError(null);
    try {
      setInfo(await api.games());
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Something went wrong. Please try again.');
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const pick = info?.recommended ?? null;
  const tip = info?.reason ? TIPS[info.reason] ?? null : null;
  const words = info?.myWords;

  return (
    <Screen withTabBar>
      <H1>Practice Games</H1>
      <Small>Free play. No points, just for fun!</Small>

      {error ? (
        <View style={{ gap: space[12], marginTop: space[14] }}>
          <Notice text={error} />
          <Btn label="Try Again" onPress={load} />
        </View>
      ) : null}

      {tip ? (
        <View style={styles.tip} accessibilityLiveRegion="polite">
          <Icon name="lightbulb" size={s(22)} color={colors.orangeDark} />
          <Text maxFontSizeMultiplier={1.2} style={styles.tipText}>
            {tip}
          </Text>
        </View>
      ) : !info && !error ? (
        <Busy style={{ marginTop: space[10] }} />
      ) : null}

      <View style={{ gap: space[14], marginTop: space[14] }}>
        {/* The child's own missed words. Missing on an older server, and then the card is not shown. */}
        {words ? (
          <View style={[styles.card, styles.words]}>
            <View style={styles.wordsHead}>
              <Animation name="head" px={s(72)} />
              <View style={{ flex: 1 }}>
                <Text maxFontSizeMultiplier={1.2} numberOfLines={1} style={styles.title}>
                  My words
                </Text>
                <Text maxFontSizeMultiplier={1.2} numberOfLines={1} adjustsFontSizeToFit style={styles.text}>
                  {words.toPractise > 0
                    ? `${words.toPractise} ${words.toPractise === 1 ? 'word' : 'words'} to practise`
                    : words.learned > 0
                      ? `${words.learned} ${words.learned === 1 ? 'word' : 'words'} learned`
                      : 'No words yet'}
                </Text>
              </View>
            </View>
            <Btn label={words.toPractise > 0 ? 'Practise my words' : 'Open My words'} icon="book-open" onPress={onMyWords} />
          </View>
        ) : null}
        {/* Syllable Steps has no word level for a child still on the Letters step, so its card is not shown to them (or on an older server). */}
        {CARDS.filter((card) => card.key !== 'syllable-steps' || info?.syllableSteps === true).map((card) => (
          <View key={card.key} style={[styles.card, { backgroundColor: card.bg }]}>
            <View style={styles.head}>
              <View style={styles.iconTile}>
                <Icon name={card.icon} size={s(30)} color={card.fg} />
              </View>
              {pick === card.key ? (
                <View style={styles.ribbon}>
                  <Icon name="star" size={s(16)} color={colors.white} />
                  <Text style={styles.ribbonText}>Recommended</Text>
                </View>
              ) : card.key === 'sound-hunt' && info?.goodForYou ? (
                <View style={[styles.ribbon, { backgroundColor: colors.ok }]}>
                  <Text style={styles.ribbonText}>Good for you</Text>
                </View>
              ) : card.isNew ? (
                <View style={[styles.ribbon, { backgroundColor: colors.ok }]}>
                  <Text style={styles.ribbonText}>New</Text>
                </View>
              ) : null}
            </View>
            <Text maxFontSizeMultiplier={1.2} style={styles.title}>
              {card.title}
            </Text>
            <Text maxFontSizeMultiplier={1.2} style={styles.text}>
              {card.text}
            </Text>
            <View style={styles.chips}>
              {card.chips.map((chip) => (
                <View key={chip} style={styles.chip}>
                  <Text maxFontSizeMultiplier={1.15} style={styles.chipText}>
                    {chip}
                  </Text>
                </View>
              ))}
            </View>
            <Btn label="Play" tone={card.key === 'word-train' ? 'blue' : 'orange'} icon="game-controller" onPress={() => onPlay(card.key)} />
          </View>
        ))}
      </View>

      <Small style={{ marginTop: space[14] }}>Most games end with you reading out loud. Sound Hunt is for listening and tapping. What you read comes first from the words you missed in your readings, then from the list for your reading step.</Small>
      <Small style={{ marginTop: space[6] }}>Games are practice. They never change your points, your streak or your level, and what you read or tap in a game is not graded.</Small>
    </Screen>
  );
}

const styles = StyleSheet.create({
  tip: { flexDirection: 'row', alignItems: 'center', gap: space[10], backgroundColor: colors.orangeSoft, borderRadius: s(14), padding: space[12], marginTop: space[12], borderWidth: 1, borderColor: '#f3d6bb' },
  tipText: { flex: 1, fontFamily: fonts.ui, fontSize: s(16), lineHeight: s(22), color: colors.ink },
  card: { borderRadius: s(22), padding: space[16], gap: space[8], borderBottomWidth: s(5), borderBottomColor: 'rgba(23,50,77,0.08)' },
  head: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  words: { backgroundColor: colors.sky, borderBottomColor: colors.sky2 },
  wordsHead: { flexDirection: 'row', alignItems: 'center', gap: space[12] },
  iconTile: { width: s(52), height: s(52), borderRadius: s(16), backgroundColor: colors.white, alignItems: 'center', justifyContent: 'center' },
  ribbon: { flexDirection: 'row', alignItems: 'center', gap: space[4], backgroundColor: colors.orange, borderRadius: s(99), paddingHorizontal: space[10], minHeight: s(28) },
  ribbonText: { fontFamily: fonts.uiBold, fontSize: s(13), color: colors.white },
  title: { fontFamily: fonts.displayMedium, fontSize: s(24), lineHeight: s(30), color: colors.ink },
  text: { fontFamily: fonts.uiRegular, fontSize: s(17), lineHeight: s(23), color: colors.ink },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: space[6], marginBottom: space[4] },
  chip: { backgroundColor: 'rgba(255,255,255,0.8)', borderRadius: s(99), paddingHorizontal: space[10], minHeight: s(26), justifyContent: 'center' },
  chipText: { fontFamily: fonts.uiBold, fontSize: s(13), color: colors.slate },
});
