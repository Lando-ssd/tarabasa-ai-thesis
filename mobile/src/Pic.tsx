import { useState } from 'react';
import { View, type StyleProp, type ViewStyle } from 'react-native';
import { SvgUri } from 'react-native-svg';

/**
 * A picture the server sends as an address (Mulberry pictures and the story covers, all SVG). If it cannot be fetched, the
 * `fallback` takes its place, or nothing at all: never an empty box.
 */
export function Pic({ uri, width, height, label, style, fallback = null }: { uri: string; width: number | '100%'; height: number | '100%'; label?: string; style?: StyleProp<ViewStyle>; fallback?: React.ReactNode }) {
  const [broken, setBroken] = useState<string | null>(null);
  if (broken === uri) return <>{fallback}</>;
  return (
    <View style={style} accessible={!!label} accessibilityLabel={label}>
      <SvgUri uri={uri} width={width} height={height} onError={() => setBroken(uri)} />
    </View>
  );
}
