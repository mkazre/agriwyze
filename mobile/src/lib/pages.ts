// The website's own pages, as parts the phone draws. Made by backend/app/Support/Native.php.
export type Part = {
  e: string; k?: string[]; c?: (Part | string)[]; h?: (Part | string)[]; y?: Record<string, string>; id?: string; d?: Record<string, string>;
  u?: string; a?: string; m?: 'get' | 'post'; ask?: string; act?: 'send' | 'print'; to?: string;
  i?: number; n?: string; v?: string | number | null; t?: string; o?: [string, string][] | true; on?: boolean; rq?: boolean; off?: boolean; many?: boolean;
  min?: string; max?: string; step?: string; len?: string; ph?: string; say?: string; tips?: string[];
  x?: string; alt?: string; z?: number; src?: string; cycle?: number; open?: boolean; lines?: string; th?: boolean; span?: number; lb?: string;
  /** Added on the phone: the boxes an "All on or off" button switches. */
  boxes?: number[];
};
export type Node = Part | string;
export type Page = { url: string; status: number; title: string; actions: Node[]; body: Node[]; again?: number };
export type Val = { v: string; on: boolean; files: Picked[] };
export type Picked = { uri: string; name: string; type: string; photo: boolean };

export const has = (p: Part, k: string) => !!p.k?.includes(k);
export const isPart = (n: Node | undefined): n is Part => typeof n === 'object';
export const isBox = (p: Part) => p.e === 'input' || p.e === 'select';

/** Every part inside, in the order of the page. Extra lines a person added count too. */
export function* walk(nodes: Node[] | undefined, extra: Record<string, number> = {}): Generator<Part> {
  for (const n of nodes ?? []) {
    if (!isPart(n)) continue;
    yield n;
    yield* walk(n.h, extra);
    yield* walk(n.e === 'table' ? rows(n, extra) : n.c, extra);
  }
}

/** The rows of a table, with the lines a person added: a copy of the last one with empty boxes. */
export function rows(table: Part, extra: Record<string, number>): Part[] {
  const own = (table.c ?? []) as Part[];
  const add = table.lines ? extra[table.lines] ?? 0 : 0;
  if (!add || !own.length) return own;
  const last = own[own.length - 1];
  const count = own.filter(r => ![...walk(r.c)].every(p => !isBox(p))).length;
  const copy = (n: Node, line: number): Node => !isPart(n) ? n : {
    ...n, c: n.c?.map(x => copy(x, line)),
    ...(isBox(n) ? { i: n.i! * 1000 + line, n: n.n?.replace(/\[\d+\]/, `[${count + line}]`), v: n.e === 'select' ? (n.o as [string, string][])[0]?.[0] ?? '' : n.d?.default ?? '', on: false } : {}),
  };
  return [...own, ...Array.from({ length: add }, (_, line) => ({ ...last, c: last.c?.map(x => copy(x, line)) }))];
}

/** Ties "All on or off" buttons to the boxes that follow them. */
export function prepare(page: Page): Page {
  const look = (nodes: Node[]) => nodes.forEach((n, at) => {
    if (!isPart(n)) return;
    look(n.c ?? []); // the nearest boxes win
    for (const b of walk(n.c)) if (b.d && 'all' in b.d && !b.boxes) {
      const next = nodes.slice(at + 1).find(isPart);
      b.boxes = [...walk(next?.c)].filter(p => p.t === 'checkbox').map(p => p.i!);
    }
  });
  look(page.body);
  return page;
}

export const first = (p: Part): Val => ({ v: String(p.v ?? ''), on: !!p.on, files: [] });

/** What a browser would send for this form, in the same order. "press" is the button that was used. */
export function collect(form: Part, value: (p: Part) => Val, extra: Record<string, number>, press?: Part): { fields: [string, string][]; files: [string, Picked][]; missing: string | null } {
  const fields: [string, string][] = []; const files: [string, Picked][] = [];
  let missing: string | null = null;
  const names = labels(form, extra);
  for (const p of walk(form.c, extra)) {
    if (!isBox(p) || !p.n || p.off) continue;
    const at = value(p);
    if (p.t === 'file') { at.files.forEach(f => files.push([p.n!, f])); if (p.rq && !at.files.length) missing ??= names.get(p.i!) ?? 'the file'; continue; }
    if (p.t === 'checkbox' || p.t === 'radio') { if (at.on) fields.push([p.n, at.v]); continue; }
    if (p.rq && !at.v.trim()) missing ??= names.get(p.i!) ?? 'every box';
    // A box of numbers takes a comma or a dot.
    fields.push([p.n, p.t === 'number' ? at.v.trim().replace(',', '.') : at.v]);
  }
  if (press?.n) fields.push([press.n, String(press.v ?? '')]);
  return { fields, files, missing };
}

/** The words beside each box, for messages and for people who listen to the screen. */
export function labels(form: Part, extra: Record<string, number>): Map<number, string> {
  const out = new Map<number, string>();
  for (const l of walk(form.c, extra)) if (l.e === 'label') for (const p of walk(l.c)) if (isBox(p) && !out.has(p.i!)) out.set(p.i!, words(l.c).trim());
  return out;
}

/** The plain words of some parts, without what is inside boxes and buttons. */
export function words(nodes: Node[] | undefined): string {
  return (nodes ?? []).map(n => !isPart(n) ? n : ['select', 'input', 'btn', 'help', 'svg'].includes(n.e) ? '' : words(n.h) + words(n.c)).join('').replace(/\s+/g, ' ');
}

export const query = (url: string, fields: [string, string][]) => {
  const q = fields.filter(([, v]) => v !== '').map(([k, v]) => `${encodeURIComponent(k)}=${encodeURIComponent(v)}`).join('&');
  return url.split(/[?#]/)[0] + (q ? `?${q}` : '');
};

/** A form's address, which may be empty or start at "?". */
export const resolve = (action: string, page: string) => (!action ? page : action.startsWith('?') ? page.split('?')[0] + action : action);

/** Column widths from the longest words in each. Fills the screen when there is room. */
export function widths(list: Part[], room: number): number[] {
  const w: number[] = [];
  for (const r of list) {
    let at = 0;
    for (const c of (r.c ?? []) as Part[]) {
      const inside = [...walk(c.c)];
      const text = words(c.c).trim();
      const longest = Math.max(0, ...text.split(' ').map(x => x.length));
      const boxes = inside.some(isBox) ? 130 : 0; const buttons = inside.filter(p => p.e === 'btn').length * 96;
      const want = Math.max(boxes, buttons, Math.min(210, text.length * 8.2), longest * 8.6) + 20;
      if (!c.span || c.span < 2) w[at] = Math.max(w[at] ?? 52, want);
      at += c.span ?? 1;
    }
    while (w.length < at) w.push(52);
  }
  for (let i = 0; i < w.length; i++) w[i] ??= 52;
  const total = w.reduce((a, b) => a + b, 0);
  return total < room && total ? w.map(x => x * room / total) : w;
}

// Pages the phone has a screen of its own for: those work without signal, or use the camera, GPS or Bluetooth.
const OWN: [RegExp, string][] = [
  [/^\/admin$/, '/'], [/^\/admin\/doctor$/, '/doctor'], [/^\/admin\/doctor\/(\d+)$/, '/scan/$1'], [/^\/admin\/weather$/, '/weather'], [/^\/admin\/health$/, '/health'],
  [/^\/admin\/(soil|satellite|fires|prices|rates)$/, '/live/$1'], [/^\/admin\/feeding$/, '/feeding'], [/^\/(?:admin\/)?feeding\/([a-z_-]+)$/, '/feeding/$1'],
  [/^\/admin\/community$/, '/community'], [/^\/admin\/community\/c\/([^/]+)$/, '/community/$1'], [/^\/admin\/community\/post\/(\d+)$/, '/post/$1'],
  [/^\/(?:admin\/)?tools$/, '/tools'], [/^\/(?:admin\/)?tools\/([a-z_-]+)$/, '/tools/$1'], [/^\/admin\/support$/, '/support'], [/^\/admin\/support\/(\d+)$/, '/support/$1'],
  [/^\/(?:admin\/)?information$/, '/information'], [/^\/admin\/farms$/, '/farms'], [/^\/admin\/start$/, '/setup'], [/^\/admin\/welcome$/, '/welcome'], [/^\/admin\/place$/, '/place'],
  [/^\/(?:admin\/)?builder$/, '/builder'], [/^\/admin\/builder\/([a-z_-]+)$/, '/builder/$1'], [/^\/admin\/devices$/, '/devices'], [/^\/platform$/, '/hq'],
];
/** Where a link of the website goes on the phone. */
export function place(url: string): { to: string } | { page: string } | { file: string } | { away: string } {
  if (/^(tel|mailto|https?):/i.test(url)) return { away: url };
  const [path, rest] = [url.split(/[?#]/)[0].replace(/(.)\/$/, '$1'), url.split('#')[0].split('?')[1]];
  if (/\/(export|prescription)$|\/photo(\/|$)/.test(path)) return { file: url };
  for (const [is, to] of OWN) if (is.test(path)) return { to: path.replace(is, to) + (rest ? `?${rest}` : '') };
  return { page: url.split('#')[0] };
}
export const pageLink = (url: string) => `/page?url=${encodeURIComponent(url)}`;
/** Any link of the website, as an address in the app. Files and other sites are not addresses. */
export const route = (url: string) => { const p = place(url); return 'to' in p ? p.to : 'page' in p ? pageLink(p.page) : null; };

/** The days of a month in weeks that start on Monday; 0 is an empty place. */
export function month(year: number, m: number): number[] {
  const lead = (new Date(year, m, 1).getDay() + 6) % 7;
  const days = new Date(year, m + 1, 0).getDate();
  return [...Array<number>(lead).fill(0), ...Array.from({ length: days }, (_, i) => i + 1)];
}
