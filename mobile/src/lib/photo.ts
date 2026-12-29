import { File } from 'expo-file-system';

/** Turns a photo uri into something fetch can upload. */
export async function photoPart(uri: string): Promise<Blob> {
  return new File(uri) as unknown as Blob;
}
