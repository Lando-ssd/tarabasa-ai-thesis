import { useEffect, useRef, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import type * as api from './api';
import { playLine, prepareVoice, stopAll } from './speech';
import { Btn, H1, Screen, Small } from './ui';
import { colors, fonts, space } from './theme';
import { s } from './scale';

/**
 * One story of "Books for you", as on the website: the child reads it for fun and may have the phone read it aloud, one line at a
 * time with that line picked out. Nothing is recorded or saved.
 */
export function LibraryBook({ book, onExit }: { book: api.LibraryBook; onExit: () => void }) {
  const [line, setLine] = useState(-1);
  const run = useRef(0);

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
          <Btn label="Back to my shelf" tone="ghost" compact onPress={onExit} />
        </View>
      }
    >
      <H1>{book.title}</H1>
      <Small>{`${book.grade}. Read it for fun. Nothing is saved.`}</Small>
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
  page: { marginTop: space[12], backgroundColor: colors.white, borderWidth: 2, borderColor: colors.line, borderRadius: s(18), padding: space[12], gap: space[4] },
  line: { fontFamily: fonts.ui, fontSize: s(20), lineHeight: s(32), color: colors.ink, borderRadius: s(8), paddingHorizontal: space[6] },
  on: { backgroundColor: colors.orangeSoft },
});
