import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import type * as api from '../api';
import { Field } from '../fields';
import { Btn, H2, IconBtn, Notice, P, Panel, Screen, Small } from '../ui';
import { Pic } from '../Pic';
import { TopBar } from './kit';
import { colors, fonts, space } from '../theme';
import { s } from '../scale';

/**
 * The picture part of one activity, as in the website's activity window: a story or sentences have one picture the teacher can
 * change or remove, and single words show theirs after the reading (on or off). The server decides what may be changed.
 */
export function PictureBlock({ picture, busy, onChoose, onSet }: { picture: api.ActivityPicture; busy: boolean; onChoose: () => void; onSet: (body: { picture?: string; word_pictures?: boolean }) => void }) {
  if (picture.kind === 'words') {
    return (
      <Panel style={{ gap: space[8] }}>
        <Small>Pictures after reading</Small>
        {picture.on && picture.hasPictures ? (
          <View style={st.strip}>
            {picture.strip.map((uri) => (
              <Pic key={uri} uri={uri} width={s(40)} height={s(40)} />
            ))}
          </View>
        ) : (
          <P>{picture.hasPictures ? 'Off' : 'No word here has a picture'}</P>
        )}
        {picture.canChange && picture.hasPictures ? <Btn label={picture.on ? 'Turn off' : 'Turn on'} tone="ghost" compact loading={busy} onPress={() => onSet({ word_pictures: !picture.on })} /> : null}
      </Panel>
    );
  }

  return (
    <Panel style={{ gap: space[10] }}>
      <Small>Picture for the child</Small>
      <View style={st.row}>
        <View style={st.box}>{picture.url ? <Pic uri={picture.url} width={s(64)} height={s(64)} label={`Picture of a ${picture.word}`} fallback={<Small>None</Small>} /> : <Small>None</Small>}</View>
        <View style={{ flex: 1, gap: space[2] }}>
          <H2>{picture.word ?? 'No picture'}</H2>
          {picture.note ? <Small>{picture.note}</Small> : null}
        </View>
      </View>
      {picture.canChange ? (
        <View style={{ gap: space[8] }}>
          <Btn label={picture.url ? 'Change picture' : 'Add picture'} tone="blue" compact onPress={onChoose} />
          {picture.url ? <Btn label="No picture" tone="ghost" compact loading={busy} onPress={() => onSet({ picture: '' })} /> : null}
        </View>
      ) : null}
    </Panel>
  );
}

const FIRST_TILES = 24;
const MORE_TILES = 60;

/** Every picture the story may use, the words of the text first. Tap one, then "Use this picture". */
export function PictureChooser({ picture, busy, problem, onBack, onUse }: { picture: Extract<api.ActivityPicture, { kind: 'story' }>; busy: boolean; problem: string | null; onBack: () => void; onUse: (word: string) => void }) {
  const [typed, setTyped] = useState('');
  const [picked, setPicked] = useState<string | null>(picture.word);
  const wanted = typed.trim().toLowerCase();
  // About 500 pictures: only the first few show until the teacher types a word, so the phone is not asked for all of them at once.
  const matches = picture.options.filter((o) => o.word.includes(wanted));
  const shown = matches.slice(0, wanted ? MORE_TILES : FIRST_TILES);
  const hidden = matches.length - shown.length;

  return (
    <Screen withTabBar header={<IconBtn icon="caret-left" label="Back" onPress={onBack} />} footer={<Btn label="Use this picture" disabled={!picked} loading={busy} onPress={() => picked && onUse(picked)} />}>
      <View style={{ gap: space[12], paddingTop: space[8] }}>
        <TopBar title="Choose a picture" />
        <Field label="Search" value={typed} onChangeText={setTyped} placeholder="Type a word" autoCapitalize="none" />
        {problem ? <Notice text={problem} /> : null}
        {shown.length === 0 ? <P style={{ textAlign: 'center' }}>No picture has that word.</P> : null}
        <View style={st.grid}>
          {shown.map((o) => {
            const on = o.word === picked;
            return (
              <Pressable key={o.word} accessibilityRole="radio" accessibilityState={{ selected: on }} accessibilityLabel={o.word} onPress={() => setPicked(o.word)} style={[st.tile, on && st.tileOn]}>
                <Pic uri={o.url} width={s(56)} height={s(56)} />
                <Text maxFontSizeMultiplier={1.2} numberOfLines={1} style={st.word}>
                  {o.word}
                </Text>
              </Pressable>
            );
          })}
        </View>
        {hidden > 0 ? <Small style={{ textAlign: 'center' }}>{wanted ? 'Type more of the word to see fewer pictures.' : `${hidden} more pictures. Type a word to find one.`}</Small> : null}
        <Small style={{ textAlign: 'center' }}>Pictures: Mulberry Symbols (CC BY-SA 4.0)</Small>
      </View>
    </Screen>
  );
}

const st = StyleSheet.create({
  strip: { flexDirection: 'row', flexWrap: 'wrap', gap: space[8], backgroundColor: colors.white, borderRadius: s(12), padding: space[8] },
  row: { flexDirection: 'row', alignItems: 'center', gap: space[12] },
  box: { width: s(80), height: s(80), borderRadius: s(14), backgroundColor: colors.white, borderWidth: 2, borderColor: colors.line, alignItems: 'center', justifyContent: 'center' },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: space[8] },
  tile: { width: '31%', flexGrow: 1, maxWidth: '32%', alignItems: 'center', paddingVertical: space[8], borderRadius: s(14), backgroundColor: colors.white, borderWidth: 2, borderColor: colors.line },
  tileOn: { borderColor: colors.orange, backgroundColor: colors.orangeSoft },
  word: { fontFamily: fonts.uiBold, fontSize: s(14), color: colors.ink },
});
