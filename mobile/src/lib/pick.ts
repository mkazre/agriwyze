import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';

/** Takes or chooses photos and shrinks them. Returns an empty list if cancelled. */
export async function pickPhotos(camera: boolean, limit: number): Promise<string[]> {
  const permission = camera ? await ImagePicker.requestCameraPermissionsAsync() : await ImagePicker.requestMediaLibraryPermissionsAsync();
  if (!permission.granted) throw new Error(`Allow ${camera ? 'the camera' : 'photos'} for this app in your phone settings.`);
  const r = camera
    ? await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 1 })
    : await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], allowsMultipleSelection: true, selectionLimit: limit, quality: 1 });
  if (r.canceled) return [];
  const small: string[] = [];
  for (const a of r.assets.slice(0, limit)) {
    // Large enough to show lesions and mites, small enough for a weak signal.
    const context = ImageManipulator.manipulate(a.uri);
    if (Math.max(a.width, a.height) > 1568) context.resize(a.width >= a.height ? { width: 1568 } : { height: 1568 });
    small.push((await (await context.renderAsync()).saveAsync({ format: SaveFormat.JPEG, compress: 0.8 })).uri);
  }
  return small;
}
