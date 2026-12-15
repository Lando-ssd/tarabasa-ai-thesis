import { Pressable, StyleSheet, Text, View } from 'react-native';
import { say as speak } from './speech';
import { Icon } from './ui';
import { colors, fonts, size, space } from './theme';
import { s } from './scale';

// A child cannot read a sentence of instructions. These show one short word and keep the whole sentence behind a speaker
// button, the same as the website's learner/_cue.

/** The round blue speaker that says a whole sentence aloud. */
export function Speak({ text }: { text: string }) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`Hear it. ${text}`}
      onPress={() => speak(text, 0.85)}
      hitSlop={6}
      style={({ pressed }) => [styles.speak, pressed && styles.pressed]}
    >
      <Icon name="speaker-high" size={s(24)} color={colors.white} />
    </Pressable>
  );
}

/** One highlighted word for what to do, with an optional picture of it and the speaker. */
export function Cue({ word, say, icon }: { word: string; say: string; icon?: string }) {
  return (
    <View style={styles.row}>
      {icon ? <Icon name={icon} size={s(32)} color={colors.blueDark} /> : null}
      <Mark word={word} />
      <Speak text={say} />
    </View>
  );
}

/** A word with the yellow marker stroke under it. */
export function Mark({ word, small }: { word: string; small?: boolean }) {
  return (
    <View style={styles.markBox}>
      <View style={styles.marker} />
      <Text maxFontSizeMultiplier={1.2} style={[styles.word, small && styles.wordSmall]}>
        {word}
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: space[12] },
  speak: {
    width: size.touch,
    height: size.touch,
    borderRadius: size.touch / 2,
    backgroundColor: colors.blue,
    borderBottomWidth: s(4),
    borderBottomColor: colors.blueDark,
    alignItems: 'center',
    justifyContent: 'center',
  },
  pressed: { transform: [{ translateY: 2 }], borderBottomWidth: s(2) },
  markBox: { flexShrink: 1, paddingHorizontal: space[6] },
  marker: { position: 'absolute', left: 0, right: 0, bottom: s(3), height: s(12), borderRadius: s(4), backgroundColor: '#ffe08a' },
  word: { fontFamily: fonts.display, fontSize: s(30), lineHeight: s(38), color: colors.ink, textAlign: 'center' },
  wordSmall: { fontSize: s(24), lineHeight: s(30) },
});
