import { StyleSheet, Text, View } from 'react-native';
import { Pic } from './Pic';
import type { WordPictureList, WordResult } from './api';
import { colors, fonts, space } from './theme';
import { Small } from './ui';
import { s } from './scale';

// How each word of the passage went. Never a grade and never a sad colour: a word that went wrong is shown in a
// calm way with a short note, so a child sees what to practise. Colour is never the only signal: every word that
// needs practice also carries a written note.

const LOOK: Record<WordResult['status'], { bg: string; fg: string; strike?: boolean }> = {
  correct: { bg: 'transparent', fg: colors.ok },
  repeated: { bg: colors.sky, fg: colors.blueDark },
  skip: { bg: colors.gold, fg: colors.warn, strike: true },
  sub: { bg: colors.purpleSoft, fg: colors.purple },
  mispronounced: { bg: colors.purpleSoft, fg: colors.purple },
  unsure: { bg: colors.unsureSoft, fg: colors.unsure },
};

function note(word: WordResult): string | null {
  switch (word.status) {
    case 'skip':
      return 'skipped';
    case 'sub':
    case 'mispronounced':
      return word.heard ? `heard "${word.heard}"` : 'said differently';
    case 'repeated':
      return 'twice';
    case 'unsure':
      return 'not sure';
    default:
      return null;
  }
}

export function WordReview({ words, extra, pictures }: { words: WordResult[]; extra?: string[]; pictures?: WordPictureList }) {
  // An activity of single words shows each word as a tile, so the pictures line up.
  const tiles = !!pictures && Object.keys(pictures).length > 0;
  return (
    <View>
      <View style={styles.flow}>
        {words.map((word, i) => {
          const look = LOOK[word.status] ?? LOOK.correct;
          const n = note(word);
          return (
            <View key={`${word.text}-${i}`} style={[styles.chip, tiles && styles.tile, { backgroundColor: look.bg }]}>
              {pictures?.[i] ? <Pic uri={pictures[i]} width={s(52)} height={s(52)} label={`Picture of a ${word.text}`} /> : null}
              <Text
                maxFontSizeMultiplier={1.15}
                style={[styles.word, { color: look.fg }, look.strike && { textDecorationLine: 'line-through' }]}
              >
                {word.text}
              </Text>
              {n ? (
                <Text maxFontSizeMultiplier={1.15} style={[styles.note, { color: look.fg }]}>
                  {n}
                </Text>
              ) : null}
            </View>
          );
        })}
      </View>
      {tiles ? <Small style={styles.credit}>Pictures: Mulberry Symbols (CC BY-SA 4.0)</Small> : null}
      {extra && extra.length > 0 ? <Small style={{ marginTop: space[10] }}>You also said: {extra.join(', ')}</Small> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  flow: { flexDirection: 'row', flexWrap: 'wrap', gap: space[6] },
  chip: { borderRadius: s(10), paddingHorizontal: space[8], paddingVertical: space[4], alignItems: 'center' },
  tile: { minWidth: s(92), borderWidth: 2, borderColor: colors.line, justifyContent: 'center', paddingVertical: space[8] },
  credit: { marginTop: space[8], textAlign: 'right', fontSize: s(12), lineHeight: s(16) },
  word: { fontFamily: fonts.read, fontSize: s(19), lineHeight: s(26) },
  note: { fontFamily: fonts.ui, fontSize: s(12.5), lineHeight: s(15) },
});
