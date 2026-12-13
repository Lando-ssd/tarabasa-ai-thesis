import { useCallback, useEffect, useRef, useState } from 'react';
import { Animated, Easing, Pressable, StyleSheet, Text, View, useWindowDimensions } from 'react-native';
import { SvgUri } from 'react-native-svg';
import * as api from './api';
import { playSfx, prepareSounds } from './gameKit';
import { MicButton } from './MicButton';
import { WordDots, wordSize } from './MyWords';
import { prepareVoice, say, stopSaying } from './speech';
import { Animation, Btn, Busy, H1, Icon, IconBtn, Notice, P, Screen } from './ui';
import { colors, fonts, size, space } from './theme';
import { s } from './scale';

/** Where the child is with the word on the screen. */
type State =
  | { at: 'ready'; quiet?: boolean } // quiet: a recording in which nothing could be made out
  | { at: 'checking' }
  | { at: 'heard'; line: string; picture: string | null }
  | { at: 'again'; heard: string | null; picture: string | null }
  | { at: 'off' }; // the listening service cannot be reached

/**
 * "My words", one word at a time: Tara, the word, hear it, say it. The picture (when there is one) takes Tara's place only
 * after the child has tried. A right answer earns the day's dot; the server decides that, never this screen.
 */
export function MyWordsPractise({ startId, onExit }: { startId?: number; onExit: () => void }) {
  const [words, setWords] = useState<api.MyWord[] | null>(null);
  const [total, setTotal] = useState(3);
  const [index, setIndex] = useState(0);
  const [state, setState] = useState<State>({ at: 'ready' });
  const [done, setDone] = useState(false);
  const [earned, setEarned] = useState(0);
  const [error, setError] = useState<string | null>(null);
  // Which word is on screen. An answer that arrives after the child moved on is ignored.
  const turn = useRef(0);
  const { height } = useWindowDimensions();

  const load = useCallback(async () => {
    setError(null);
    try {
      const list = await api.myWords();
      if (list.toPractise.length === 0) {
        onExit();
        return;
      }
      // The same order as the website: from the word the child tapped, round to where it started, and not too many in one go.
      const start = Math.max(0, list.toPractise.findIndex((w) => w.id === startId));
      setTotal(list.dotsToLearn);
      setWords([...list.toPractise.slice(start), ...list.toPractise.slice(0, start)].slice(0, list.perSitting));
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Something went wrong. Please try again.');
    }
  }, [startId, onExit]);

  useEffect(() => {
    void load();
    void prepareVoice();
    void prepareSounds();
    return stopSaying;
    // Once: a new list in the middle of a sitting would move the child to another word.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const word = words?.[index];

  async function send(uri: string) {
    if (!word) return;
    const at = turn.current;
    setState({ at: 'checking' });
    let result: api.WordTry;
    try {
      result = await api.tryMyWord(word.id, uri);
    } catch {
      result = { status: 'unavailable', matched: false, judged: false, heard: null, dots: word.dots, learned: false, picture: null };
    }
    // The phone was recording a moment ago: put it back to playing before any sound.
    await prepareSounds();
    if (at !== turn.current) return;

    if (result.status === 'heard') {
      const gained = result.dots > word.dots;
      if (gained) setEarned((n) => n + 1);
      setWords((all) => all && all.map((w) => (w.id === word.id ? { ...w, dots: result.dots } : w)));
      setState({ at: 'heard', picture: result.picture, line: result.learned ? 'You learned this word!' : gained ? 'You got a dot!' : 'More dots tomorrow.' });
      playSfx('correct', 0.55);
    } else if (result.status === 'again') {
      setState(result.judged ? { at: 'again', heard: result.heard, picture: result.picture } : { at: 'ready', quiet: true });
    } else {
      setState({ at: 'off' });
    }
  }

  function next() {
    if (!words) return;
    stopSaying();
    turn.current += 1;
    if (index + 1 < words.length) {
      setIndex(index + 1);
      setState({ at: 'ready' });
      return;
    }
    setDone(true);
    playSfx('level', 0.6);
  }

  const back = <IconBtn icon="caret-left" label="Back to My words" onPress={onExit} />;

  if (!words || !word) {
    return (
      <Screen header={back}>
        {error ? (
          <View style={{ gap: space[12] }}>
            <Notice text={error} />
            <Btn label="Try Again" onPress={load} />
          </View>
        ) : (
          <Busy text="Getting your words" />
        )}
      </Screen>
    );
  }

  if (done) {
    return (
      <Screen anchor="content" footer={<Btn label="Back to My words" onPress={onExit} />}>
        <View style={{ alignItems: 'center', gap: space[10], marginBottom: space[20] }}>
          <Animation name="happy" px={s(170)} />
          <H1>All done!</H1>
          <P>{earned > 0 ? `You got ${earned} ${earned === 1 ? 'dot' : 'dots'}!` : 'Nice practice!'}</P>
        </View>
      </Screen>
    );
  }

  // Tara and the picture share one box, so nothing jumps when the picture arrives. On a short phone everything is a step
  // smaller (and the line about the picture is left out), so the whole word and its buttons stay on one screen.
  const short = height < 720;
  const stage = Math.min(s(190), height * (short ? 0.17 : 0.23));
  const picture = state.at === 'heard' || state.at === 'again' ? state.picture : null;
  const finished = state.at === 'heard' || state.at === 'off';

  return (
    <Screen
      header={
        <View style={st.top}>
          {back}
          <View style={st.badge}>
            <Text maxFontSizeMultiplier={1.15} numberOfLines={1} style={st.badgeText}>
              My words
            </Text>
          </View>
          <Text maxFontSizeMultiplier={1.15} numberOfLines={1} style={st.count}>
            {index + 1} of {words.length}
          </Text>
        </View>
      }
      footer={
        <View style={{ gap: space[8], alignItems: 'stretch' }}>
          {finished ? (
            <Btn label={index + 1 < words.length ? 'Next word' : 'Finish'} icon="arrow-right" onPress={next} />
          ) : state.at === 'checking' ? (
            <Busy text="Tara is checking" />
          ) : (
            <MicButton
              key={word.id}
              idleLabel={state.at === 'again' || state.quiet ? 'Tap to try again' : 'Tap and say it'}
              maxSeconds={3}
              silentHint="Tara did not hear you."
              onRecorded={(uri) => void send(uri)}
            />
          )}
          {finished ? null : (
            <>
              {word.hasPicture && !picture && !short ? (
                <Text maxFontSizeMultiplier={1.1} numberOfLines={1} adjustsFontSizeToFit style={st.hint}>
                  A picture shows after you try.
                </Text>
              ) : null}
              <Pressable accessibilityRole="button" onPress={next} style={({ pressed }) => [st.skip, pressed && { opacity: 0.6 }]}>
                <Text maxFontSizeMultiplier={1.15} numberOfLines={1} style={st.skipText}>
                  Skip for now
                </Text>
              </Pressable>
            </>
          )}
        </View>
      }
    >
      <View style={[st.body, short && { gap: space[4] }]}>
        <View style={{ height: stage, alignItems: 'center', justifyContent: 'center' }}>
          {picture ? <Picture key={picture} uri={picture} word={word.word} box={stage} /> : <Animation name={state.at === 'heard' ? 'happy' : 'head'} px={stage} />}
        </View>
        <Text
          maxFontSizeMultiplier={1.15}
          numberOfLines={1}
          adjustsFontSizeToFit
          accessibilityLiveRegion="polite"
          style={[st.lead, state.at === 'heard' && st.leadGood, state.at === 'again' && st.leadTry]}
        >
          {state.at === 'heard' ? 'You read it!' : state.at === 'again' ? 'Good try!' : 'Read this word'}
        </Text>
        <Text maxFontSizeMultiplier={1.1} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.5} style={[st.big, wordSize(word.word, short ? 46 : 56, short ? 38 : 42, short ? 28 : 30)]}>
          {word.word}
        </Text>
        <WordDots dots={word.dots} total={total} px={s(18)} />
        <Text maxFontSizeMultiplier={1.15} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.75} style={st.sub} accessibilityLiveRegion="polite">
          {state.at === 'heard'
            ? state.line
            : state.at === 'again'
              ? state.heard
                ? `Tara heard “${state.heard}”.`
                : 'Listen, then try again.'
              : state.at === 'off'
                ? 'Tara can’t listen now.'
                : state.at === 'ready' && state.quiet
                  ? 'Tara did not hear you.'
                  : ' '}
        </Text>
        <Pressable accessibilityRole="button" accessibilityLabel={`Hear ${word.word}`} onPress={() => say(word.word, 0.7)} style={({ pressed }) => [st.hear, pressed && { opacity: 0.6 }]}>
          <Icon name="speaker-high" size={s(22)} color={colors.blueDark} />
          <Text maxFontSizeMultiplier={1.15} numberOfLines={1} style={st.hearText}>
            Hear it
          </Text>
        </Pressable>
      </View>
    </Screen>
  );
}

/** The word's picture, popping in where Tara was. If it cannot be drawn, Tara simply stays. */
function Picture({ uri, word, box }: { uri: string; word: string; box: number }) {
  const [broken, setBroken] = useState(false);
  const pop = useRef(new Animated.Value(0.6)).current;

  useEffect(() => {
    Animated.timing(pop, { toValue: 1, duration: 450, easing: Easing.out(Easing.back(1.6)), useNativeDriver: true }).start();
  }, [pop]);

  if (broken) return <Animation name="head" px={box} />;

  return (
    <Animated.View style={[st.pic, { width: box, height: box, transform: [{ scale: pop }] }]} accessible accessibilityLabel={`Picture of ${word}`}>
      <SvgUri uri={uri} width={box - s(28)} height={box - s(28)} onError={() => setBroken(true)} />
    </Animated.View>
  );
}

const st = StyleSheet.create({
  top: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: space[10] },
  badge: { backgroundColor: colors.orangeSoft, borderRadius: s(99), paddingHorizontal: space[14], minHeight: s(32), justifyContent: 'center' },
  badgeText: { fontFamily: fonts.uiBold, fontSize: s(15), color: colors.orangeDark },
  count: { flex: 1, textAlign: 'right', fontFamily: fonts.uiBold, fontSize: s(15), color: colors.slate },
  body: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: space[8] },
  pic: { backgroundColor: colors.white, borderRadius: s(28), borderWidth: 2, borderColor: colors.line, alignItems: 'center', justifyContent: 'center' },
  lead: { fontFamily: fonts.uiBold, fontSize: s(20), lineHeight: s(26), color: colors.slate },
  leadGood: { fontSize: s(30), lineHeight: s(36), color: colors.ok },
  leadTry: { fontSize: s(30), lineHeight: s(36), color: colors.ink },
  big: { alignSelf: 'stretch', textAlign: 'center', fontFamily: fonts.read, color: colors.ink },
  sub: { alignSelf: 'stretch', textAlign: 'center', fontFamily: fonts.uiRegular, fontSize: s(18), lineHeight: s(24), color: colors.slate },
  hear: { flexDirection: 'row', alignItems: 'center', gap: space[8], minHeight: size.touch, paddingHorizontal: space[20], borderRadius: s(99), borderWidth: 2, borderColor: colors.sky2, backgroundColor: colors.white },
  hearText: { fontFamily: fonts.uiBold, fontSize: s(18), color: colors.blueDark },
  hint: { textAlign: 'center', fontFamily: fonts.uiRegular, fontSize: s(14), color: colors.slate },
  skip: { alignSelf: 'center', minHeight: size.touch, paddingHorizontal: space[20], alignItems: 'center', justifyContent: 'center' },
  skipText: { fontFamily: fonts.uiBold, fontSize: s(16), color: colors.blueDark },
});
