import { API, api, keys } from './farm';
import { photoPart } from './photo';
import type { Picked } from './pages';

export const fileUrl = (url: string) => `${API}/api/v1/page/file?url=${encodeURIComponent(url)}`;

export async function download(url: string) {
  const r = await fetch(fileUrl(url), { headers: keys() });
  if (!r.ok) throw new Error('The file did not open. Please try again.');
  const name = /filename="?([^";]+)/.exec(r.headers.get('Content-Disposition') ?? '')?.[1] ?? 'file';
  const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(await r.blob()), download: name });
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 60000);
}
export async function print(url: string) {
  const { html } = await api<{ html: string }>(`page/paper?url=${encodeURIComponent(url)}`);
  const w = window.open('', '_blank');
  if (!w) throw new Error('Allow this page to open a window, then try again.');
  w.document.write(html); w.document.close(); w.print();
}
export const filePart = (f: Picked) => photoPart(f.uri);
