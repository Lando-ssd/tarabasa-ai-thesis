import { useEffect, useState } from 'react';
import { Image, View, type StyleProp, type ViewStyle } from 'react-native';
import { fetchStoryPhoto } from './api';
import { rememberStoryPhoto, storyPhotoCache } from './photoCache';
import { s } from './scale';

/**
 * A teacher's own photo or drawing on a story. It is private, so it is fetched with the sign in token and drawn from the bytes.
 * The square is fixed and the whole picture shows, never cropped. While it loads the soft tile holds its place; if it cannot be
 * had, the `fallback` takes its place, or nothing at all.
 */
export function OwnPhoto({ path, size, label, style, fallback = null }: { path: string; size: number; label?: string; style?: StyleProp<ViewStyle>; fallback?: React.ReactNode }) {
  const [got, setGot] = useState<{ path: string; uri: string | null } | null>(null);
  const uri = storyPhotoCache.get(path) ?? (got?.path === path ? got.uri : undefined);

  useEffect(() => {
    if (storyPhotoCache.has(path)) return;
    let wanted = true;
    fetchStoryPhoto(path).then((data) => {
      if (data) rememberStoryPhoto(path, data);
      if (wanted) setGot({ path, uri: data });
    });
    return () => {
      wanted = false;
    };
  }, [path]);

  if (uri === null) return <>{fallback}</>;
  return (
    <View style={[{ alignItems: 'center' }, style]} accessible={!!label} accessibilityLabel={label}>
      <View style={{ width: size, height: size, borderRadius: s(14), backgroundColor: '#e9f2fb', overflow: 'hidden' }}>
        {uri ? <Image source={{ uri }} resizeMode="contain" style={{ width: size, height: size }} onError={() => setGot({ path, uri: null })} /> : null}
      </View>
    </View>
  );
}
