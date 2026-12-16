import { Platform } from 'react-native';
import * as ImagePicker from 'expo-image-picker';
import * as ImageManipulator from 'expo-image-manipulator';
import { File } from 'expo-file-system';

// A teacher's own photo or drawing for a story. It is chosen from the phone's photos (never the camera, so the privacy page
// stays true), cut by the phone's own cropper in any shape, shrunk and saved as a JPEG before it is sent. The numbers match the
// website and config/activity_photos.php; the server checks everything again.

/** The biggest file that may be chosen. */
const MAX_CHOOSE_BYTES = 12 * 1024 * 1024;
/** The biggest file the server accepts as it is sent. */
const MAX_SEND_BYTES = 3 * 1024 * 1024;
const MIN_SIDE = 300;
const SAVE_SIDE = 640;
const PREPARE_LIMIT_MS = 30_000;

export type StoryPhotoChoice =
  | { kind: 'cancelled' }
  | { kind: 'error'; message: string }
  | { kind: 'ready'; bytes: Uint8Array; preview: string };

async function readBytes(uri: string): Promise<Uint8Array> {
  if (Platform.OS === 'web') return new Uint8Array(await (await fetch(uri)).arrayBuffer());
  return new File(uri).bytes();
}

function discard(uri: string) {
  if (Platform.OS === 'web') return;
  try {
    const f = new File(uri);
    if (f.exists) f.delete();
  } catch {
    // the phone clears its own cache later
  }
}

export async function chooseStoryPhoto(): Promise<StoryPhotoChoice> {
  let picked: ImagePicker.ImagePickerResult;
  try {
    picked = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], allowsEditing: true, quality: 1 });
  } catch {
    return { kind: 'error', message: 'We could not open your photos. Check that TaraBasa AI may use them, then try again.' };
  }
  if (picked.canceled || !picked.assets?.length) return { kind: 'cancelled' };

  const asset = picked.assets[0];
  if (asset.fileSize && asset.fileSize > MAX_CHOOSE_BYTES) {
    return { kind: 'error', message: `That file is ${Math.round(asset.fileSize / 1048576)} MB. Choose a picture under 12 MB.` };
  }
  const w = asset.width;
  const h = asset.height;
  if (w && h && Math.min(w, h) < MIN_SIDE) {
    return { kind: 'error', message: `That picture is only ${w} by ${h} pixels. Choose one at least ${MIN_SIDE} pixels on its short side.` };
  }

  let timer: ReturnType<typeof setTimeout> | undefined;
  let madeUri: string | null = null;
  try {
    const work = (async () => {
      const context = ImageManipulator.ImageManipulator.manipulate(asset.uri);
      // The long side comes down to 640, but the short side never goes under 300, or the server would refuse it.
      let scale = w && h ? Math.min(1, SAVE_SIDE / Math.max(w, h)) : 0;
      if (scale > 0 && Math.min(w, h) * scale < MIN_SIDE) scale = MIN_SIDE / Math.min(w, h);
      if (scale === 0) context.resize({ width: SAVE_SIDE });
      else if (scale < 1) context.resize({ width: Math.ceil(w * scale) });
      const rendered = await context.renderAsync();
      const saved = await rendered.saveAsync({ format: ImageManipulator.SaveFormat.JPEG, compress: 0.85 });
      madeUri = saved.uri;
      return { bytes: await readBytes(saved.uri), uri: saved.uri };
    })();
    const done = await Promise.race([
      work,
      new Promise<never>((_, reject) => {
        timer = setTimeout(() => reject(new Error('slow')), PREPARE_LIMIT_MS);
      }),
    ]);
    if (done.bytes.length === 0) return { kind: 'error', message: 'We could not read that picture. Please choose a different one.' };
    if (done.bytes.length > MAX_SEND_BYTES) return { kind: 'error', message: 'That picture is too large even after shrinking it. Please choose a different one.' };
    // The small copy stays until the screen is left, so it can be shown before it is sent.
    madeUri = null;
    return { kind: 'ready', bytes: done.bytes, preview: done.uri };
  } catch {
    return { kind: 'error', message: 'We could not prepare that picture. Please choose a different one.' };
  } finally {
    if (timer) clearTimeout(timer);
    if (madeUri) discard(madeUri);
  }
}

/** Removes the small copy once the screen showing it is done with it. */
export const forgetStoryPhoto = discard;
