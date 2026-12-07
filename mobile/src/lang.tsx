import { createContext, forwardRef, useContext, type ReactNode } from 'react';
import { StyleSheet, Text as NativeText, type TextProps } from 'react-native';
import { WORDS } from './words';

// A parent's own choice of language and text size, for the Parent screens only. The child's and the teacher's screens never
// change: their text uses the same component, with the size left at 1 and the language left at English.

export type Lang = 'en' | 'fil' | 'ceb';

let current: Lang = 'en';

export function setLanguage(language: string) {
  current = language === 'fil' || language === 'ceb' ? language : 'en';
}

/**
 * The words for what is written here in English, in the parent's language. Parts like :name are filled in afterwards. Anything
 * with no translation is shown as it was written, so a screen is never left with a gap.
 */
export function t(english: string, values?: Record<string, string | number>): string {
  let out = current === 'en' ? english : (WORDS[english]?.[current === 'fil' ? 0 : 1] ?? english);
  if (values) {
    // Longest first, so :names is filled before :name could take its beginning.
    for (const key of Object.keys(values).sort((a, b) => b.length - a.length)) {
      out = out.split(`:${key}`).join(String(values[key]));
    }
  }
  return out;
}

const Scale = createContext(1);

export function TextScale({ scale, children }: { scale: number; children: ReactNode }) {
  return <Scale.Provider value={scale}>{children}</Scale.Provider>;
}

export const useTextScale = () => useContext(Scale);

// The app's own sizes and the phone's "larger text" setting stack. Together they stop here, so a layout never breaks.
const TOGETHER = 1.4;

/** The text of every screen: React Native's Text, grown by the size a parent chose. */
export const Text = forwardRef<NativeText, TextProps>(function Text({ style, maxFontSizeMultiplier, ...rest }, ref) {
  const scale = useContext(Scale);
  if (scale === 1) return <NativeText ref={ref} style={style} maxFontSizeMultiplier={maxFontSizeMultiplier} {...rest} />;

  const flat = StyleSheet.flatten(style) ?? {};
  const bigger: { fontSize?: number; lineHeight?: number } = {};
  if (flat.fontSize) bigger.fontSize = flat.fontSize * scale;
  if (flat.lineHeight) bigger.lineHeight = flat.lineHeight * scale;
  const cap = Math.max(1, Math.min(maxFontSizeMultiplier || TOGETHER, TOGETHER / scale));

  return <NativeText ref={ref} style={[style, bigger]} maxFontSizeMultiplier={cap} {...rest} />;
});
