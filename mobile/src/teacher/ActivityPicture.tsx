import { useEffect, useState } from 'react';
import { Image, Pressable, StyleSheet, Text, View } from 'react-native';
import type * as api from '../api';
import { Field, Segmented } from '../fields';
import { Btn, H2, Icon, IconBtn, Notice, P, Panel, Screen, Small } from '../ui';
import { Pic } from '../Pic';
import { OwnPhoto } from '../OwnPhoto';
import { chooseStoryPhoto, forgetStoryPhoto } from '../storyPhoto';
import { TopBar } from './kit';
import { colors, fonts, size, space } from '../theme';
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

  // The teacher's own picture takes the built-in one's place.
  const own = picture.own?.photo ?? null;
  const has = !!(own || picture.url);
  return (
    <Panel style={{ gap: space[10] }}>
      <Small>Picture for the child</Small>
      <View style={st.row}>
        <View style={st.box}>
          {own ? (
            <OwnPhoto path={own} size={s(72)} label="Your picture" fallback={<Small>None</Small>} />
          ) : picture.url ? (
            <Pic uri={picture.url} width={s(64)} height={s(64)} label={`Picture of a ${picture.word}`} fallback={<Small>None</Small>} />
          ) : (
            <Small>None</Small>
          )}
        </View>
        <View style={{ flex: 1, gap: space[2] }}>
          <H2>{own ? 'My own picture' : (picture.word ?? 'No picture')}</H2>
          {own ? <Small>Only your class sees it.</Small> : picture.note ? <Small>{picture.note}</Small> : null}
        </View>
      </View>
      {picture.canChange ? (
        <View style={{ gap: space[8] }}>
          <Btn label={has ? 'Change picture' : 'Add picture'} tone="blue" compact onPress={onChoose} />
          {has ? <Btn label="No picture" tone="ghost" compact loading={busy} onPress={() => onSet({ picture: '' })} /> : null}
        </View>
      ) : null}
    </Panel>
  );
}

const FIRST_TILES = 24;
const MORE_TILES = 60;

type ChooserProps = {
  picture: Extract<api.ActivityPicture, { kind: 'story' }>;
  /** Open on the built-in pictures even when the activity has the teacher's own (coming from Share). */
  symbolsFirst: boolean;
  busy: boolean;
  problem: string | null;
  onBack: () => void;
  onUse: (word: string) => void;
  onUsePhoto: (bytes: Uint8Array) => void;
};

/**
 * Every picture the story may use, the words of the text first: tap one, then "Use this picture". A server that knows the
 * teacher's own pictures adds a second side, "My own picture".
 */
export function PictureChooser({ picture, symbolsFirst, busy, problem, onBack, onUse, onUsePhoto }: ChooserProps) {
  const [side, setSide] = useState<'symbols' | 'own'>(picture.own?.photo && !symbolsFirst ? 'own' : 'symbols');
  const [typed, setTyped] = useState('');
  const [picked, setPicked] = useState<string | null>(picture.word);
  const [chosen, setChosen] = useState<{ bytes: Uint8Array; preview: string } | null>(null);
  const [agreed, setAgreed] = useState(false);
  const [opening, setOpening] = useState(false);
  const [refused, setRefused] = useState<string | null>(null);
  const wanted = typed.trim().toLowerCase();
  // About 500 pictures: only the first few show until the teacher types a word, so the phone is not asked for all of them at once.
  const matches = picture.options.filter((o) => o.word.includes(wanted));
  const shown = matches.slice(0, wanted ? MORE_TILES : FIRST_TILES);
  const hidden = matches.length - shown.length;
  const own = picture.own;

  // The small copy made for the preview is removed when it is replaced or the screen is left.
  useEffect(() => () => {
    if (chosen) forgetStoryPhoto(chosen.preview);
  }, [chosen]);

  async function choose() {
    if (opening) return;
    setOpening(true);
    setRefused(null);
    const got = await chooseStoryPhoto();
    setOpening(false);
    if (got.kind === 'error') setRefused(got.message);
    if (got.kind === 'ready') {
      setAgreed(false);
      setChosen({ bytes: got.bytes, preview: got.preview });
    }
  }

  const footer =
    side === 'symbols' ? (
      <Btn label="Use this picture" disabled={!picked} loading={busy} onPress={() => picked && onUse(picked)} />
    ) : (
      <Btn label="Use this picture" disabled={!chosen || !agreed} loading={busy} onPress={() => chosen && agreed && onUsePhoto(chosen.bytes)} />
    );

  return (
    <Screen withTabBar header={<IconBtn icon="caret-left" label="Back" onPress={onBack} />} footer={footer}>
      <View style={{ gap: space[12], paddingTop: space[8] }}>
        <TopBar title="Choose a picture" />
        {own ? (
          <Segmented
            options={[
              { key: 'symbols', label: 'Symbols' },
              { key: 'own', label: 'My own picture' },
            ]}
            value={side}
            onChange={(k) => setSide(k as 'symbols' | 'own')}
          />
        ) : null}
        {problem ? <Notice text={problem} /> : null}

        {side === 'symbols' ? (
          <>
            {own?.photo ? <Small>Choosing a picture here removes your own picture from this activity.</Small> : null}
            <Field label="Search" value={typed} onChangeText={setTyped} placeholder="Type a word" autoCapitalize="none" />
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
          </>
        ) : !own?.allowed ? (
          <Notice tone="info" text={own?.note ?? 'A picture of your own cannot be added to this activity.'} />
        ) : (
          <>
            {refused ? <Notice text={refused} /> : null}
            {chosen ? (
              <Panel style={{ gap: space[10] }}>
                <Small>The child sees</Small>
                <View style={st.previews}>
                  {[s(132), s(96), s(64)].map((side_) => (
                    <View key={side_} style={[st.previewTile, { width: side_, height: side_ }]}>
                      <Image source={{ uri: chosen.preview }} resizeMode="contain" style={{ width: '100%', height: '100%' }} />
                    </View>
                  ))}
                </View>
                <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: agreed }} onPress={() => setAgreed(!agreed)} style={st.agree}>
                  <View style={[st.tick, agreed && st.tickOn]}>{agreed ? <Icon name="check" size={s(18)} color={colors.white} /> : null}</View>
                  <Text maxFontSizeMultiplier={1.25} style={st.agreeText}>
                    This picture is mine, or I may use it in class. It shows no child's face and no name.
                  </Text>
                </Pressable>
                <Btn label="Choose another" tone="ghost" compact loading={opening} onPress={choose} />
              </Panel>
            ) : (
              <Panel style={{ gap: space[10], alignItems: 'stretch' }}>
                <H2>{own.photo ? 'Change your picture' : 'Use a photo or drawing of your own'}</H2>
                <Small>JPG, PNG or WebP. At least 300 pixels on the short side.</Small>
                <Btn label="Choose from my photos" tone="blue" loading={opening} onPress={choose} />
                <Small>
                  {own.used} of {own.max} pictures of your own in use.
                </Small>
              </Panel>
            )}
          </>
        )}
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
  previews: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'flex-end', gap: space[10] },
  previewTile: { borderRadius: s(14), backgroundColor: '#e9f2fb', overflow: 'hidden' },
  agree: { flexDirection: 'row', alignItems: 'center', gap: space[10], minHeight: size.touch },
  tick: { width: s(28), height: s(28), borderRadius: s(8), borderWidth: 2, borderColor: colors.line, backgroundColor: colors.white, alignItems: 'center', justifyContent: 'center' },
  tickOn: { backgroundColor: colors.blue, borderColor: colors.blue },
  agreeText: { flex: 1, fontFamily: fonts.ui, fontSize: s(16), lineHeight: s(21), color: colors.ink },
});
