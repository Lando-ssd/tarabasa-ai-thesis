import { useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import type * as api from '../api';
import { Segmented } from '../fields';
import { t, Text } from '../lang';
import { s } from '../scale';
import { Sheet } from '../teacher/ClassDanger';
import { colors, fonts, size, space } from '../theme';
import { Btn, Notice, Small } from '../ui';

// The parent's language and text size: a small button ("EN · Aa", as on the website) that opens a sheet with the two choices.
// A choice is saved to the account at once, so the website shows the same.

export function ScreenButton({ language, onPress }: { language: string; onPress: () => void }) {
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={t('Language and text size')} onPress={onPress} style={({ pressed }) => [st.button, pressed && { opacity: 0.65 }]}>
      <Text maxFontSizeMultiplier={1.1} style={st.buttonText}>{`${language.toUpperCase()} · Aa`}</Text>
    </Pressable>
  );
}

type Props = {
  visible: boolean;
  prefs: api.ParentPreferences;
  onClose: () => void;
  /** Saves one choice and updates the screens. Throws if the server could not be reached. */
  onSave: (change: { language?: string; text_size?: string }) => Promise<void>;
};

export function ScreenSettingsSheet({ visible, prefs, onClose, onSave }: Props) {
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  async function pick(change: { language?: string; text_size?: string }) {
    if (busy) return;
    setBusy(true);
    setProblem(null);
    try {
      await onSave(change);
    } catch (e) {
      setProblem(e instanceof Error ? e.message : t('Something went wrong. Please try again.'));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Sheet visible={visible} title={t('Language and text size')} sub={t('Only your own screens change.')} onClose={onClose} footer={<Btn label={t('Done')} loading={busy} onPress={onClose} />}>
      <View style={{ gap: space[8] }}>
        <Small style={st.label}>{t('Language')}</Small>
        <Segmented options={prefs.languages} value={prefs.language} onChange={(language) => pick({ language })} />
      </View>
      <View style={{ gap: space[8] }}>
        <Small style={st.label}>{t('Text size')}</Small>
        <Segmented options={prefs.textSizes.map((x) => ({ key: x.key, label: t(x.label) }))} value={prefs.textSize} onChange={(text_size) => pick({ text_size })} />
      </View>
      {problem ? <Notice text={problem} /> : null}
    </Sheet>
  );
}

const st = StyleSheet.create({
  button: { minWidth: size.touch, minHeight: size.touch, paddingHorizontal: space[10], borderRadius: s(26), borderWidth: 2, borderColor: colors.line, backgroundColor: colors.white, alignItems: 'center', justifyContent: 'center' },
  buttonText: { fontFamily: fonts.uiBold, fontSize: s(13), color: colors.ink },
  label: { fontFamily: fonts.uiBold, color: colors.ink },
});
