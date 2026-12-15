import { useEffect, useRef, useState } from 'react';
import { Dimensions, StyleSheet, Text, View } from 'react-native';
import type * as api from './api';
import { playLine, prepareVoice, stopAll } from './speech';
import { Btn, H1, Screen, Small } from './ui';
import { Speak } from './Cue';
import { Pic } from './Pic';
import { colors, fonts, space } from './theme';
import { K, s, SHORT_HEIGHT } from './scale';

/**
 * How tall the big cover may be (in design units) with the whole story and both buttons still on one screen. About 25 letters fit
 * on a row of the story, and everything that is not story takes about 300 units.
 */
function coverRoom(lines: string[]): number {
  const rows = lines.reduce((sum, text) => sum + Math.ceil(text.length / 25), 0);
  const left = Dimensions.get('window').height / K - (300 + rows * 32 + lines.length * 4);
  return Math.min(120, Math.floor(left) - 8);
}

/**
 * One story of "Books for you", as on the website: the child reads it for fun and may have the phone read it aloud, one line at a
 * time with that line picked out. Nothing is recorded or saved.
 */
export function LibraryBook({ book, onExit }: { book: api.LibraryBook; onExit: () => void }) {
  const [line, setLine] = useState(-1);
  const run = useRef(0);
  // A short story gets its cover on top; a long one gets a small cover beside the grade, so it is never pushed off the screen.
  const room = SHORT_HEIGHT ? 0 : coverRoom(book.lines);
  const big = room >= 64;

  useEffect(() => {
    void prepareVoice();
    return () => {
      run.current += 1;
      stopAll();
    };
  }, []);

  function stop() {
    run.current += 1;
    stopAll();
    setLine(-1);
  }

  function readToMe() {
    stop();
    const mine = run.current;
    const next = (i: number) => {
      if (mine !== run.current) return;
      if (i >= book.lines.length) {
        setLine(-1);
        return;
      }
      setLine(i);
      playLine({ parts: [], text: book.lines[i] }, {}, 0.8, () => next(i + 1));
    };
    next(0);
  }

  return (
    <Screen
      footer={
        <View style={{ gap: space[8] }}>
          <Btn label={line < 0 ? 'Read to me' : 'Stop'} icon="speaker-high" onPress={line < 0 ? readToMe : stop} />
          <Btn label="Back" tone="ghost" compact onPress={onExit} />
        </View>
      }
    >
      {book.cover && big ? <Pic uri={book.cover} width={s(room * 1.5)} height={s(room)} style={styles.art} /> : null}
      <H1>{book.title}</H1>
      <View style={styles.head}>
        <Small>{book.grade}</Small>
        <Speak text="Read it for fun. Nothing is saved." />
        {book.cover && !big ? <Pic uri={book.cover} width={s(66)} height={s(44)} style={styles.thumb} /> : null}
      </View>
      <View style={styles.page}>
        {book.lines.map((text, i) => (
          <Text key={text} maxFontSizeMultiplier={1.2} style={[styles.line, i === line && styles.on]}>
            {text}
          </Text>
        ))}
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  art: { alignSelf: 'center', borderRadius: s(16), overflow: 'hidden', marginBottom: space[8] },
  thumb: { marginLeft: 'auto', borderRadius: s(8), overflow: 'hidden' },
  head: { flexDirection: 'row', alignItems: 'center', gap: space[10] },
  page: { marginTop: space[12], backgroundColor: colors.white, borderWidth: 2, borderColor: colors.line, borderRadius: s(18), padding: space[12], gap: space[4] },
  line: { fontFamily: fonts.ui, fontSize: s(20), lineHeight: s(32), color: colors.ink, borderRadius: s(8), paddingHorizontal: space[6] },
  on: { backgroundColor: colors.orangeSoft },
});
