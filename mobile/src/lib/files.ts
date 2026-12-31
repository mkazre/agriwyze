import { Directory, File, Paths } from 'expo-file-system';
import * as Print from 'expo-print';
import * as Sharing from 'expo-sharing';
import { API, api, keys } from './farm';
import { photoPart } from './photo';
import type { Picked } from './pages';

export const fileUrl = (url: string) => `${API}/api/v1/page/file?url=${encodeURIComponent(url)}`;

/** Fetches a file that belongs to a page, then lets the person open, keep or send it. */
export async function download(url: string) {
  const folder = new Directory(Paths.cache, 'files');
  folder.create({ intermediates: true, idempotent: true });
  const file = await File.downloadFileAsync(fileUrl(url), folder, { headers: keys(), idempotent: true });
  await Sharing.shareAsync(file.uri);
}
/** Prints a page, or keeps it as a PDF: both are in the phone's own print window. */
export async function print(url: string) {
  const { html } = await api<{ html: string }>(`page/paper?url=${encodeURIComponent(url)}`);
  await Print.printAsync({ html });
}
export const filePart = (f: Picked) => photoPart(f.uri);
