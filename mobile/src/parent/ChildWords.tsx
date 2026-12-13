import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import * as api from '../api';
import { Btn, Notice, P, Screen, Small } from '../ui';
import { Loading, TopBar, useLoad } from '../teacher/kit';
import { colors, fonts, space } from '../theme';
import { s } from '../scale';
import { t, Text } from '../lang';

/**
 * The words a child missed, for a guardian: the same list as the website's "Words to practise" window. A guardian may remove
 * one only while the child has no teacher; the server holds that rule.
 */
export function ChildWords({ child, onBack }: { child: api.ParentChild; onBack: () => void }) {
  const { data, error, reload } = useLoad(() => api.childWords(child.id), [child.id]);
  // What the last Remove or Undo answered, in place of the list first loaded.
  const [changed, setChanged] = useState<api.ChildWords | null>(null);
  const [busy, setBusy] = useState<number | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const list = changed ?? data;

  async function change(wordId: number, what: 'remove' | 'restore') {
    if (busy !== null) return;
    setBusy(wordId);
    setProblem(null);
    try {
      setChanged(await api.changeChildWord(child.id, wordId, what));
    } catch (e) {
      setProblem(e instanceof Error ? e.message : t('Something went wrong. Please try again.'));
    } finally {
      setBusy(null);
    }
  }

  const how = (w: api.AdultWord) =>
    w.kind === 'heard' ? t('Heard “:word”', { word: w.heard ?? '' }) : w.kind === 'skipped' ? t('Skipped') : w.kind === 'pieces' ? t('Read in two parts') : t('Missed');

  return (
    <Screen withTabBar>
      <TopBar title={t(":name's words", { name: child.firstName })} onBack={onBack} />
      {!list ? (
        <Loading error={error} onRetry={reload} text="Getting the words" />
      ) : (
        <View style={{ gap: space[10] }}>
          <P>{list.canRemove ? t('Remove a word that was heard wrong.') : t('Only the teacher can remove a word.')}</P>
          {list.items.length === 0 && list.removed.length === 0 ? <P>{t('None now. Missed words show here.')}</P> : null}
          {list.items.map((w) => (
            <View key={w.id} style={st.row}>
              <View style={{ flex: 1 }}>
                <Text maxFontSizeMultiplier={1.25} numberOfLines={1} adjustsFontSizeToFit style={st.word}>
                  {w.word}
                </Text>
                <Small numberOfLines={1}>{how(w)}</Small>
              </View>
              {list.canRemove ? <Btn label={t('Remove')} tone="ghost" compact loading={busy === w.id} onPress={() => change(w.id, 'remove')} accessibilityHint={t('Remove :word', { word: w.word })} /> : null}
            </View>
          ))}
          {list.removed.map((w) => (
            <View key={w.id} style={st.row}>
              <View style={{ flex: 1 }}>
                <Text maxFontSizeMultiplier={1.25} numberOfLines={1} adjustsFontSizeToFit style={[st.word, st.gone]}>
                  {w.word}
                </Text>
                <Small numberOfLines={1}>{t('Removed')}</Small>
              </View>
              <Btn label={t('Undo')} tone="ghost" compact loading={busy === w.id} onPress={() => change(w.id, 'restore')} accessibilityHint={t('Undo removing :word', { word: w.word })} />
            </View>
          ))}
          {list.canRemove ? <Small>{t('Scores stay the same.')}</Small> : null}
          {problem ? <Notice text={problem} /> : null}
        </View>
      )}
    </Screen>
  );
}

const st = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: space[10], minHeight: s(72), backgroundColor: colors.white, borderRadius: s(16), borderWidth: 2, borderColor: colors.line, borderBottomWidth: s(4), paddingHorizontal: space[14], paddingVertical: space[8] },
  word: { fontFamily: fonts.uiBold, fontSize: s(20), lineHeight: s(26), color: colors.ink },
  gone: { textDecorationLine: 'line-through', color: colors.slate },
});
