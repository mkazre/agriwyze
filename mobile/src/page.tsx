import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, useSyncExternalStore, type ComponentRef, type ReactNode } from 'react';
import { router, useFocusEffect, useNavigation } from 'expo-router';
import * as Picker from 'expo-document-picker';
import { ActivityIndicator, Image, Linking, Modal, Pressable, RefreshControl, ScrollView, StyleSheet, Text, TextInput, useWindowDimensions, View, type StyleProp, type TextStyle, type ViewStyle } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { SvgXml } from 'react-native-svg';
import { Help } from './help';
import { API, api, ApiError, day, keys, today, useFarm, type Place } from './lib/farm';
import { RecordingPresets, requestRecordingPermissionsAsync, setAudioModeAsync, useAudioRecorder } from 'expo-audio';
import { download, filePart, fileUrl, print } from './lib/files';
import { collect, first, has, isBox, isPart, labels, month, pageLink, place, prepare, query, resolve, rows, walk, widths, words, type Node, type Page, type Part, type Picked, type Val } from './lib/pages';
import { pickPhotos } from './lib/pick';
import { read, write } from './lib/storage';
import { Button, C, F, Icon, Note, Ring, Row, T, Tag, type Tone } from './ui';

// Draws the website's own pages with the app's components. The names are those of backend/public/css/app.css.

type Look = { color: string; size: number; font: string; dark?: boolean };
const PLAIN: Look = { color: C.ink, size: 16, font: F.medium };
const VARS: Record<string, string> = { '--ink': C.ink, '--soft': C.soft, '--line': C.line, '--field': C.field, '--bg': C.bg, '--card': '#fff', '--leaf': C.leaf, '--leaf-l': C.leafL, '--lime': C.lime, '--good': C.good, '--warn': C.warn, '--crit': C.crit, '--good-b': C.goodB, '--warn-b': C.warnB, '--crit-b': C.critB, '--cost': '#e58a3c' };
const paint = (v?: string) => v?.startsWith('var(') ? VARS[v.slice(4, -1)] : v;
const text = (l: Look): TextStyle => ({ color: l.color, fontSize: l.size, lineHeight: Math.round(l.size * 1.48), fontFamily: l.font });
const toneOf = (p: Part): Tone => has(p, 'good') ? 'good' : has(p, 'warning') ? 'warning' : has(p, 'critical') ? 'critical' : 'plain';

/** Keeps what is typed, so one letter redraws one box and not the page. */
class Boxes {
  private all = new Map<number, Val>();
  private ears = new Set<() => void>();
  touched = false;
  get = (p: Part): Val => { let v = this.all.get(p.i!); if (!v) this.all.set(p.i!, v = first(p)); return v; };
  set = (p: Part, v: Partial<Val>) => { this.all.set(p.i!, { ...this.get(p), ...v }); this.touched = true; this.ears.forEach(e => e()); };
  hear = (e: () => void) => { this.ears.add(e); return () => { this.ears.delete(e); }; };
}
type Ctx = {
  boxes: Boxes; extra: Record<string, number>; busy: Part | null; wide: boolean; room: number; said: string;
  open: (url: string) => void; press: (b: Part, form: Part | null) => void; addLine: (id: string) => void; all: (ids: number[]) => void; change: (p: Part, form: Part | null) => void;
};
const PageContext = createContext<Ctx | null>(null);
const usePage = () => useContext(PageContext)!;
const FormContext = createContext<{ form: Part | null; names: Map<number, string> }>({ form: null, names: new Map() });
const useBox = (p: Part) => { const { boxes } = usePage(); return [useSyncExternalStore(boxes.hear, () => boxes.get(p), () => boxes.get(p)), (v: Partial<Val>) => boxes.set(p, v)] as const; };

// ---- Words ------------------------------------------------------------------
const BOXED = ['tag', 'ic', 'cell', 'btn', 'pic', 'meter', 'who', 'card', 'tile', 'product', 'pick', 'figure'];
const WORDS = ['b', 's', 'a', 'span'];
/** Only words, which can stand in one paragraph. */
const pure = (n: Node): boolean => !isPart(n) || (WORDS.includes(n.e) && !n.y?.background && !BOXED.some(k => has(n, k)) && (n.c ?? []).every(pure));
const inline = (n: Node): boolean => !isPart(n) || ['icon', 'help', 'btn'].includes(n.e) || has(n, 'tag') || has(n, 'ic') || (WORDS.includes(n.e) && !BOXED.some(k => has(n, k)) && (n.c ?? []).every(inline));
const lookOf = (p: Part, l: Look): Look => ({
  color: paint(p.y?.color) ?? (l.dark && has(p, 'small') ? C.lime : l.dark && p.e === 'p' ? '#c3d2ca' : has(p, 'muted') ? (l.dark ? '#c3d2ca' : C.soft) : has(p, 'critical') || has(p, 'red') ? C.crit : l.color),
  size: has(p, 'lead') ? 18 : has(p, 'small') ? 14 : l.size, font: p.e === 'b' ? F.bold : l.font, dark: l.dark,
});

function Words({ nodes, look, style, bold }: { nodes: Node[]; look: Look; style?: StyleProp<TextStyle>; bold?: boolean }) {
  const { open } = usePage();
  const draw = (n: Node, i: number, l: Look): ReactNode => {
    if (!isPart(n)) return n;
    const own = n.e === 'a' ? { ...lookOf(n, l), color: l.dark ? C.lime : C.leaf, font: F.bold } : lookOf(n, l);
    return <Text key={i} accessibilityRole={n.e === 'a' ? 'link' : undefined} onPress={n.e === 'a' && n.u ? () => open(n.u!) : undefined} style={[{ color: own.color, fontFamily: own.font, fontSize: own.size }, n.e === 'a' && { textDecorationLine: 'underline' }, n.e === 's' && { textDecorationLine: 'line-through' }]}>{n.c?.map((x, j) => draw(x, j, own))}</Text>;
  };
  // Spaces at the ends come from the page's own layout.
  const list = nodes.map((n, i) => isPart(n) ? n : (i === 0 ? n.replace(/^[ \n]+/, '') : n)).map((n, i, a) => isPart(n) || i < a.length - 1 ? n : n.replace(/[ \n]+$/, '')).filter(n => n !== '');
  if (!list.length) return null;
  return <Text style={[text(bold ? { ...look, font: F.bold } : look), { flexShrink: 1 }, style]}>{list.map((n, i) => draw(n, i, look))}</Text>;
}

/** Children one after another, as in a page: words that belong together stay in one paragraph. */
function Flow({ nodes = [], look, stretch }: { nodes?: Node[]; look: Look; stretch?: boolean }) {
  const groups: Node[][] = []; let line: Node[] | null = null;
  for (const n of nodes) {
    if (stretch && isPart(n) && n.e === 'btn' ? false : inline(n)) { if (!line) groups.push(line = []); line.push(n); } else { line = null; groups.push([n]); }
  }
  return <>{groups.map((g, i) => {
    if (g.every(n => !isPart(n) && !n.trim())) return null;
    if (g.every(pure)) return <Words key={i} nodes={g} look={look} />;
    if (g.length === 1 && !inline(g[0])) return <Block key={i} p={g[0] as Part} look={look} stretch={stretch} />;
    // Words beside icons, labels and buttons. A line break starts a new line.
    const lines: Node[][] = [[]];
    g.forEach(n => n === '\n' ? lines.push([]) : lines[lines.length - 1].push(n));
    return lines.filter(l => l.some(n => isPart(n) || n.trim())).map((l, j) => <View key={`${i}.${j}`} style={s.words}>{pieces(l).map((q, k) => q.every(pure) ? <Words key={k} nodes={q} look={look} /> : <Block key={k} p={q[0] as Part} look={look} />)}</View>);
  })}</>;
}
const pieces = (line: Node[]) => line.reduce<Node[][]>((a, n) => { const last = a[a.length - 1]; if (pure(n) && last?.every(pure)) last.push(n); else a.push([n]); return a; }, []).filter(q => q.some(n => isPart(n) || n.trim()));

/** Children that each stand on their own, in a row or a column. */
const Items = ({ nodes = [], look, stretch, each }: { nodes?: Node[]; look: Look; stretch?: boolean; each?: (n: Part) => ViewStyle | undefined }) => <>{nodes.map((n, i) => {
  if (!isPart(n)) return n.trim() ? <Words key={i} nodes={[n]} look={look} /> : null;
  if (n.t === 'hidden') return null;
  const box = each?.(n);
  const inside = pure(n) ? <Words nodes={[n]} look={look} /> : <Block p={n} look={look} stretch={stretch} />;
  return box ? <View key={i} style={box}>{inside}</View> : <View key={i} style={{ flexShrink: 1, maxWidth: '100%' }}>{inside}</View>;
})}</>;

// ---- Parts --------------------------------------------------------------------
const Heading = ({ p, look }: { p: Part; look: Look }) => <View accessibilityRole="header" style={{ flexShrink: 1 }}><Flow nodes={p.c} look={{ ...look, font: F.heavy, size: p.z === 1 ? 26 : p.z === 2 ? 18 : 16 }} /></View>;

function Block({ p, look: outer, stretch }: { p: Part; look: Look; stretch?: boolean }): ReactNode {
  const { open, wide, said } = usePage();
  const look = lookOf(p, outer);
  switch (p.e) {
    case 'h': return <Heading p={p} look={look} />;
    case 'icon': return <Icon name={String(p.n)} size={p.z} color={look.color} />;
    case 'help': return <Help text={p.x!} cycle={p.cycle} />;
    case 'btn': return <Press p={p} stretch={stretch} />;
    case 'hr': return <View style={{ height: 1, backgroundColor: C.line }} />;
    case 'input': case 'select': return <Box p={p} />;
    case 'label': return <Label p={p} look={look} />;
    case 'form': return <Form p={p} look={look} />;
    case 'fold': return <Fold p={p} look={look} />;
    case 'table': return <Table p={p} look={look} />;
    case 'list': return <List p={p} look={look} />;
    case 'img': return <Picture p={p} style={s.photo} />;
    case 'svg': return <Drawing p={p} />;
    case 'ring': return <Ring value={Math.round(Number(p.v))} size={92} word="" />;
  }
  if (p.d && 'rate-said' in p.d) return <Words nodes={said ? [said] : p.c ?? []} look={look} />;
  if (has(p, 'tag')) return <Tag tone={toneOf(p)}>{words(p.c).trim()}</Tag>;
  if (has(p, 'ring')) { const r = [...walk(p.c)].find(x => x.e === 'ring'); return r ? <Ring value={Math.round(Number(r.v))} size={92} word={words(p.c).replace(/^[\s\d.%]+/, '').trim()} /> : null; }
  if (has(p, 'ic')) return <View style={[s.badge, has(p, 'big') && s.badgeBig, outer.dark && { backgroundColor: C.lime }]}>{p.c?.filter(isPart).map((x, i) => <Icon key={i} name={String(x.n)} size={x.z} color={outer.dark ? C.ink : C.leaf} />)}</View>;
  if (has(p, 'meter')) return <View style={s.meter}>{p.c?.filter(isPart).map((x, i) => <View key={i} style={{ height: 8, borderRadius: 8, width: (x.y?.width ?? '0%') as `${number}%`, backgroundColor: has(p, 'full') ? C.crit : C.leaf }} />)}</View>;
  if (has(p, 'pic')) return <View style={s.pic}>{p.c?.filter(isPart).map((x, i) => x.e === 'img' ? <Picture key={i} p={x} style={{ width: '100%', height: '100%' }} /> : <Icon key={i} name={String(x.n)} size={x.z} color={C.leaf} />)}</View>;
  if (!p.c?.length) return p.y?.background ? <View style={{ width: 12, height: 12, borderRadius: 3, backgroundColor: paint(p.y.background) }} /> : null;

  const dark = has(p, 'nudge') || has(p, 'sky');
  const inner = dark ? { ...look, color: '#fff', dark: true } : look;
  const tap = p.e === 'a' && p.u ? (style: StyleProp<ViewStyle>, inside: ReactNode) => <Pressable accessibilityRole="link" accessibilityLabel={words(p.c).trim()} onPress={() => open(p.u!)} style={({ pressed }) => [style, pressed && { opacity: 0.65 }]}>{inside}</Pressable> : (style: StyleProp<ViewStyle>, inside: ReactNode) => <View style={style}>{inside}</View>;

  if (has(p, 'stat')) return tap([s.card, s.stat], <Items nodes={p.c.map(n => isPart(n) && n.e === 'b' ? { ...n, k: [...(n.k ?? []), 'figure'] } : n)} look={{ ...look, size: 14, color: C.soft, font: F.semi }} each={n => ({ alignSelf: 'stretch', ...(n.e === 'b' ? { marginVertical: 1 } : {}) })} />);
  if (has(p, 'figure')) return <Text style={[text(PLAIN), { fontFamily: F.heavy, fontSize: has(p, 'dose') || has(p, 'fact') ? 18 : 24, lineHeight: 30 }]}>{words(p.c).trim()}</Text>;
  if (has(p, 'price')) return <Words nodes={p.c.map(n => isPart(n) ? { ...n, k: ['small', 'muted'] } : n)} look={{ ...look, size: 30, font: F.heavy }} style={{ lineHeight: 38 }} />;
  if (has(p, 'note')) { const tone = has(p, 'bad') ? 'critical' : has(p, 'warn') ? 'warning' : 'good'; const [ink, back] = tone === 'critical' ? [C.crit, C.critB] : tone === 'warning' ? [C.warn, C.warnB] : [C.good, C.goodB]; return <View accessibilityLiveRegion="polite" style={[s.note, { backgroundColor: back }]}><Flow nodes={p.c} look={{ ...look, color: ink, font: F.semi }} /></View>; }
  if (has(p, 'product') || has(p, 'plan')) return tap([s.card, { flexGrow: 1 }, has(p, 'best') && { borderColor: C.leaf, borderWidth: 2 }], has(p, 'product') ? <Items nodes={p.c} look={look} /> : <Flow nodes={p.c} look={look} stretch />);
  if (has(p, 'bubble')) return <View style={[s.bubble, has(p, 'staff') && { backgroundColor: C.leafL, borderColor: '#cfe5d8', alignSelf: 'flex-end' }]}><Flow nodes={p.c} look={look} /></View>;
  if (has(p, 'empty')) return <View style={{ padding: 24, alignItems: 'center' }}><Words nodes={p.c} look={{ ...look, color: C.soft }} style={{ textAlign: 'center' }} /></View>;
  if (has(p, 'chips')) return <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>{p.c.filter(isPart).map((a, i) => <Pressable key={i} accessibilityRole="link" accessibilityState={{ selected: !!a.on }} onPress={() => a.u && open(a.u)} style={[s.chip, a.on && { backgroundColor: C.deep, borderColor: C.deep }]}><Text style={{ color: a.on ? '#fff' : C.ink, fontFamily: F.bold, fontSize: 15 }}>{words(a.c).trim()}</Text></Pressable>)}</ScrollView>;
  if (has(p, 'drawing')) { const d = [...walk(p.c)].find(x => x.e === 'svg'); return d ? <ScrollView horizontal><Drawing p={d} width={Math.max(560, wide ? 680 : 0)} /></ScrollView> : null; }
  if (has(p, 'grid') || has(p, 'cols')) {
    const least = has(p, 'products') ? 145 : has(p, 'g4') ? (p.c.some(n => isPart(n) && has(n, 'stat')) ? 140 : 170) : has(p, 'g3') ? 250 : wide ? 320 : 0;
    return <View style={s.grid}><Items nodes={p.c} look={look} each={n => least ? { flexGrow: 1, flexShrink: 1, flexBasis: n.y?.['grid-column'] ? '100%' : least, maxWidth: '100%' } : { width: '100%' }} /></View>;
  }
  const flat = has(p, 'row') || has(p, 'head') || has(p, 'verdict') || has(p, 'tile') || has(p, 'who') || has(p, 'nudge') || has(p, 'legend') || has(p, 'photos') || has(p, 'jobdo') || has(p, 'skynow') || has(p, 'skytemp') || has(p, 'skyfacts');
  const box: StyleProp<ViewStyle> = [has(p, 'card') && s.card, dark && { backgroundColor: C.deep, borderColor: C.deep }, has(p, 'treat') && s.treat, !!p.y?.background && { backgroundColor: paint(p.y.background) }];
  if (flat) {
    const keep = has(p, 'tile') || has(p, 'who') || has(p, 'head') || has(p, 'verdict');
    return tap([box, s.row, keep && { flexWrap: 'nowrap' }, has(p, 'between') && { justifyContent: 'space-between' }], <Items nodes={p.c} look={inner} each={n => has(n, 'grow') || (keep && ['div', 'span'].includes(n.e) && !has(n, 'ic') && !has(n, 'ring')) || (has(p, 'nudge') && n.e === 'div' && !has(n, 'ic') && !has(n, 'row')) ? { flexGrow: 1, flexShrink: 1, flexBasis: keep ? 0 : 220, gap: 4 } : undefined} />);
  }
  return tap([{ gap: p.e === 'p' ? 6 : has(p, 'stack') || has(p, 'card') ? 12 : 8, flexShrink: 1 }, has(p, 'num') && { alignItems: 'flex-end' }, box], <Flow nodes={p.c} look={inner} stretch={has(p, 'fields')} />);
}

function Picture({ p, style }: { p: Part; style: object }) {
  // Private photos need the sign-in; the others are open.
  const own = /^\/(admin|platform)\//.test(p.src ?? '');
  return <Image accessibilityLabel={p.alt} source={own ? { uri: fileUrl(p.src!), headers: keys() } : { uri: p.src?.startsWith('/') ? API + p.src : p.src }} style={style as never} resizeMode="cover" />;
}

function Drawing({ p, width }: { p: Part; width?: number }) {
  const [room, setRoom] = useState(width ?? 0);
  const [, , w, h] = (/viewBox="([^"]+)"/.exec(p.x ?? '')?.[1] ?? '0 0 640 178').split(/[ ,]+/).map(Number);
  const at = width ?? room;
  // The letters of a chart grow on a small screen, as on the website.
  const xml = useMemo(() => (p.x ?? '').replace(/var\((--[a-z-]+)\)/g, (_, v: string) => VARS[v] ?? C.ink).replace(/font-size="11"/g, at < 560 ? 'font-size="17"' : 'font-size="12"').replace('<svg', `<svg font-family="${F.semi}"`), [p.x, at]);
  return <View accessible accessibilityRole="image" accessibilityLabel={p.alt} onLayout={width ? undefined : e => setRoom(Math.round(e.nativeEvent.layout.width))} style={{ width: width ?? '100%' }}>{at > 0 && <SvgXml xml={xml} width={at} height={at * h / w} />}</View>;
}

function Fold({ p, look }: { p: Part; look: Look }) {
  const [open, setOpen] = useState(!!p.open);
  return (
    <View style={[{ gap: 10 }, has(p, 'card') && s.card]}>
      <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={() => setOpen(!open)} style={{ flexDirection: 'row', gap: 6, alignItems: 'center', minHeight: 40 }}><Icon name={open ? 'up' : 'down'} size={16} color={C.leaf} /><View style={{ flexShrink: 1 }}><Flow nodes={p.h} look={{ ...look, color: C.leaf, font: F.bold, size: 15 }} /></View></Pressable>
      {open && <Flow nodes={p.c} look={look} />}
    </View>
  );
}

function List({ p, look }: { p: Part; look: Look }) {
  const items = (p.c ?? []).filter(isPart);
  const lines = has(p, 'list');
  return <View style={{ gap: lines ? 0 : 6 }}>{items.map((li, i) => {
    const own = lookOf(li, look); const kids = (li.c ?? []).filter(n => isPart(n) || n.trim());
    if (!lines) { const drawn = isPart(kids[0]) && kids[0].e === 'icon'; return <View key={i} style={{ flexDirection: 'row', gap: 9, alignItems: 'flex-start' }}>{drawn ? <View style={{ marginTop: 3 }}><Icon name={String((kids[0] as Part).n)} size={18} color={C.leaf} /></View> : <Text style={text(own)}>{p.o ? `${i + 1}.` : '•'}</Text>}<View style={{ flex: 1, gap: 6 }}><Flow nodes={drawn ? kids.slice(1) : li.c} look={own} /></View></View>; }
    // Buttons and forms go under the words on a phone; a figure stays beside them.
    const tall = [...walk(kids)].some(x => isBox(x) && x.t !== 'hidden') || kids.length > 2 || has(li, 'job') || [...walk(kids.slice(1))].filter(x => x.e === 'btn').length > 1;
    return <View key={i} style={[s.li, i === items.length - 1 && { borderBottomWidth: 0 }, tall && { flexDirection: 'column', alignItems: 'stretch' }]}>{kids.every(pure) && kids.length > 1 && kids.some(n => !isPart(n)) ? <Words nodes={kids} look={own} /> : <Items nodes={kids} look={own} each={n => n === kids[0] ? { flexShrink: 1, flexGrow: 1, flexBasis: tall ? 'auto' : 0, gap: 4 } : { flexShrink: 1, maxWidth: tall ? '100%' : '55%', alignItems: tall ? 'stretch' : 'flex-end', gap: 4 }} />}</View>;
  })}</View>;
}

function Table({ p, look }: { p: Part; look: Look }) {
  const { extra, room } = usePage();
  const [at, setAt] = useState(room);
  const list = rows(p, extra); const cells = (r: Part) => (r.c ?? []) as Part[];
  const head = list[0] && cells(list[0]).every(c => c.th) ? cells(list[0]) : null;
  const body = head ? list.slice(1) : list;
  // Boxes to fill in, and wide rows, stand under each other with their heading beside them.
  if (has(p, 'stacks') || body.some(r => [...walk(r.c)].some(x => isBox(x) && x.t !== 'hidden'))) return <View>{body.map((r, i) => <View key={i} style={[s.stacked, i === body.length - 1 && { borderBottomWidth: 0 }]}>{cells(r).map((c, j) => {
    const name = c.lb ?? (head ? words(head[j]?.c).trim() : '');
    if (!c.c?.some(n => isPart(n) || n.trim())) return null;
    return <View key={j} style={name ? s.pair : undefined}>{name !== '' && <Text style={s.pairName}>{name}</Text>}<View style={{ flex: name ? 1 : undefined, gap: 6 }}><Flow nodes={c.c} look={lookOf(c, look)} /></View></View>;
  })}</View>)}</View>;
  const w = widths(list, at); const total = w.reduce((a, b) => a + b, 0);
  return (<View style={{ gap: 8 }}>
    <ScrollView horizontal onLayout={e => setAt(Math.floor(e.nativeEvent.layout.width))} scrollEnabled={total > at + 1} contentContainerStyle={{ flexDirection: 'column' }}>{list.map((r, i) => { let col = 0; return (
      <View key={i} style={[s.tr, has(r, 'sum') && { borderTopWidth: 2, borderTopColor: C.ink }]}>{cells(r).map((c, j) => {
        const span = c.span ?? 1; const width = w.slice(col, col + span).reduce((a, b) => a + b, 0); col += span;
        const own = { ...lookOf(c, look), ...(c.th ? { size: 14, color: C.soft, font: F.bold } : { size: 15 }), ...(has(r, 'sum') ? { font: F.heavy } : {}) };
        return <View key={j} style={{ width, paddingVertical: 10, paddingRight: 12, gap: 4, alignItems: has(c, 'num') ? 'flex-end' : 'flex-start' }}><Flow nodes={c.c} look={own} /></View>;
      })}</View>); })}</ScrollView>
    {total > at + 1 && <Text style={text({ ...look, size: 14, color: C.soft })}>Slide the table to the left to see more.</Text>}
  </View>);
}

// ---- Forms ----------------------------------------------------------------------
function Form({ p, look }: { p: Part; look: Look }) {
  const { extra, wide } = usePage();
  const value = useMemo(() => ({ form: p, names: labels(p, extra) }), [p, extra]);
  const kids = (p.c ?? []).filter(n => !isPart(n) || n.t !== 'hidden');
  return <FormContext.Provider value={value}>
    {has(p, 'fields') ? <Fields nodes={kids} look={look} wide={wide} card={has(p, 'card')} />
      : <View style={[has(p, 'card') && s.card, has(p, 'row') ? s.row : { gap: 12 }]}>{has(p, 'row') ? <Items nodes={kids} look={look} each={n => isBox(n) || n.e === 'label' ? { flexGrow: 1, flexShrink: 1, flexBasis: 170 } : undefined} /> : <Flow nodes={kids} look={look} />}</View>}
  </FormContext.Provider>;
}
const Fields = ({ nodes, look, wide, card }: { nodes: Node[]; look: Look; wide: boolean; card?: boolean }) => <View style={[card && s.card, wide ? { flexDirection: 'row', flexWrap: 'wrap', gap: 12, alignItems: 'flex-end' } : { gap: 12 }]}><Items nodes={nodes} look={look} stretch each={n => wide && n.e === 'label' && !has(n, 'wide') ? { flexGrow: 1, flexBasis: 200 } : { width: '100%' }} /></View>;

function Label({ p, look }: { p: Part; look: Look }) {
  const { boxes, change } = usePage(); const { form } = useContext(FormContext);
  const all = [...walk(p.c)].filter(isBox);
  const tick = all.find(b => b.t === 'checkbox' || b.t === 'radio');
  const on = useSyncExternalStore(boxes.hear, () => !!tick && boxes.get(tick).on, () => false);
  if (!all.length) return <View style={{ gap: 4 }}><Flow nodes={p.c} look={look} /></View>;
  if (tick) {
    const flip = () => {
      if (tick.t === 'radio') { for (const b of walk(form?.c)) if (b.t === 'radio' && b.n === tick.n && b.i !== tick.i) boxes.set(b, { on: false }); boxes.set(tick, { on: true }); } else boxes.set(tick, { on: !on });
      change(tick, form);
    };
    const mark = <View key="tick" style={[s.tick, tick.t === 'radio' && { borderRadius: 12 }, on && { backgroundColor: C.leaf, borderColor: C.leaf }]}>{on && <Icon name="check" size={16} color="#fff" />}</View>;
    const rest = (p.c ?? []).filter(n => n !== tick && !(isPart(n) && isBox(n) && !on)); // a number that belongs to a tick shows once it is on
    const last = isPart(p.c?.at(-1)) && p.c?.at(-1) === tick;
    return <Pressable accessibilityRole={tick.t === 'radio' ? 'radio' : 'checkbox'} accessibilityState={{ checked: on }} accessibilityLabel={words(p.c).trim()} onPress={flip} style={[{ flexDirection: 'row', gap: 10, alignItems: has(p, 'pick') ? 'flex-start' : 'center', minHeight: 44 }, has(p, 'pick') && s.pick, has(p, 'pick') && on && { borderColor: C.leaf, backgroundColor: C.leafL }]}>
      {!last && mark}<View style={{ flex: 1, gap: 4 }}>{has(p, 'pick') ? <Items nodes={rest} look={{ ...look, font: F.semi }} /> : <Flow nodes={rest} look={{ ...look, font: F.semi, size: 15 }} />}</View>{last && mark}
    </Pressable>;
  }
  const boxy = (n: Node) => isPart(n) && (isBox(n) || n.e === 'btn' || [...walk(n.c)].some(isBox));
  return <View style={{ gap: 5 }}><Flow nodes={(p.c ?? []).filter(n => !boxy(n))} look={{ ...look, font: F.bold, size: 14 }} />{(p.c ?? []).filter(boxy).map((n, i) => <Block key={i} p={n as Part} look={look} />)}</View>;
}

const KEYS = { number: 'numbers-and-punctuation', email: 'email-address', tel: 'phone-pad' } as const;
function Box({ p }: { p: Part }) {
  const { change } = usePage(); const { form, names } = useContext(FormContext);
  const [at, set] = useBox(p);
  const [open, setOpen] = useState(false);
  const say = names.get(p.i!) || p.say || p.ph || p.n;
  if (p.t === 'hidden') return null;
  if (p.t === 'file' && p.n === 'voice') return <Voice at={at} set={set} />;
  if (p.t === 'file') return <Files p={p} at={at} set={set} />;
  if (p.t === 'checkbox' || p.t === 'radio') return <Pressable accessibilityRole="checkbox" accessibilityLabel={say} accessibilityState={{ checked: at.on }} hitSlop={10} onPress={() => { set({ on: !at.on }); change(p, form); }} style={[s.tick, at.on && { backgroundColor: C.leaf, borderColor: C.leaf }]}>{at.on && <Icon name="check" size={16} color="#fff" />}</Pressable>;
  if (p.e === 'select') {
    const options = p.o as [string, string][]; const now = options.find(([v]) => v === at.v);
    return <><Pressable accessibilityRole="button" accessibilityLabel={`${say}: ${now?.[1] || 'nothing chosen'}`} accessibilityHint="Opens the choices" onPress={() => setOpen(true)} style={[s.input, { flexDirection: 'row', alignItems: 'center', gap: 8 }]}><Text numberOfLines={2} style={[text({ ...PLAIN, font: F.semi }), { flex: 1 }, !at.v && { color: C.soft }]}>{now?.[1] || 'Choose'}</Text><Icon name="down" size={18} color={C.soft} /></Pressable>
      {open && <Choose title={say ?? 'Choose'} options={options} value={at.v} close={() => setOpen(false)} pick={v => { setOpen(false); set({ v }); change({ ...p, v }, form); }} />}</>;
  }
  if (p.t === 'date') return <><Pressable accessibilityRole="button" accessibilityLabel={`${say}: ${at.v ? day(at.v) : 'no date'}`} accessibilityHint="Opens the calendar" onPress={() => setOpen(true)} style={[s.input, { flexDirection: 'row', alignItems: 'center', gap: 8 }]}><Icon name="calendar" size={18} color={C.leaf} /><Text style={[text({ ...PLAIN, font: F.semi }), { flex: 1 }, !at.v && { color: C.soft }]}>{at.v ? day(at.v) : 'Choose a date'}</Text></Pressable>{open && <Calendar title={say ?? 'Date'} value={at.v} min={p.min} max={p.max} empty={!p.rq} close={() => setOpen(false)} pick={v => { setOpen(false); set({ v }); change(p, form); }} />}</>;
  const tips = p.tips?.length && at.v !== '' ? p.tips.filter(t => t !== at.v && t.toLowerCase().startsWith(at.v.toLowerCase())).slice(0, 5) : [];
  return <View style={{ gap: 6 }}>
    <TextInput accessibilityLabel={say} value={at.v} onChangeText={v => { set({ v }); change({ ...p, v }, form); }} placeholder={p.t === 'time' ? '06:30' : p.ph} placeholderTextColor="#66756c" editable={!p.off} multiline={p.t === 'textarea'} maxLength={p.len ? Number(p.len) : undefined} secureTextEntry={p.t === 'password'} keyboardType={p.t === 'number' ? (Number(p.min) >= 0 ? 'decimal-pad' : KEYS.number) : p.t === 'email' ? KEYS.email : p.t === 'tel' ? KEYS.tel : 'default'} autoCapitalize={p.t === 'email' || p.t === 'password' ? 'none' : undefined} style={[s.input, p.t === 'textarea' && { minHeight: 96, textAlignVertical: 'top' }]} />
    {tips.length > 0 && <Row>{tips.map(t => <Pressable key={t} accessibilityRole="button" onPress={() => { set({ v: t }); change({ ...p, v: t }, form); }} style={s.chip}><Text style={{ fontFamily: F.semi, color: C.ink }}>{t}</Text></Pressable>)}</Row>}
  </View>;
}

// Speech needs one channel and few bytes.
const SOUND = { ...RecordingPresets.HIGH_QUALITY, numberOfChannels: 1, sampleRate: 22050, bitRate: 48000 };
function Voice({ at, set }: { at: Val; set: (v: Partial<Val>) => void }) {
  const mic = useAudioRecorder(SOUND);
  const [on, setOn] = useState(false); const [error, setError] = useState('');
  const stop = useCallback(async () => {
    setOn(false);
    try {
      await mic.stop(); await setAudioModeAsync({ allowsRecording: false });
      if (mic.uri) set({ files: [{ uri: mic.uri, name: 'voice.m4a', type: 'audio/mp4', photo: false }] });
    } catch { setError('The voice note was lost. Please speak again.'); }
  }, [mic, set]);
  const last = useRef(stop); useEffect(() => { last.current = stop; });
  useEffect(() => { if (!on) return; const t = setTimeout(() => void last.current(), 120000); return () => clearTimeout(t); }, [on]);
  const start = async () => {
    setError('');
    try {
      if (!(await requestRecordingPermissionsAsync()).granted) return setError('Allow the microphone for this app in your phone settings, or type it.');
      await setAudioModeAsync({ allowsRecording: true, playsInSilentMode: true });
      await mic.prepareToRecordAsync(); mic.record(); set({ files: [] }); setOn(true);
    } catch { setError('The microphone did not start. You can type it.'); }
  };
  return <View style={{ gap: 8 }}>
    <Button kind={on ? 'main' : 'alt'} icon={on ? 'x' : 'chat'} title={on ? 'Stop' : at.files.length ? 'Speak again' : 'Start speaking'} onPress={() => void (on ? stop() : start())} />
    <T soft>{on ? 'We are listening. Two minutes at most.' : at.files.length ? 'Recorded. Now choose Write it down.' : 'Press, speak, and press again.'}</T>
    {error !== '' && <Note tone="critical">{error}</Note>}
  </View>;
}

function Files({ p, at, set }: { p: Part; at: Val; set: (v: Partial<Val>) => void }) {
  const [error, setError] = useState('');
  const photo = p.n !== 'file'; const most = p.many ? 4 : 1;
  const add = (more: Picked[]) => more.length && set({ files: (p.many ? [...at.files, ...more] : more).slice(-most) });
  const run = (job: () => Promise<Picked[]>) => { setError(''); job().then(add).catch(e => setError((e as Error).message)); };
  const shots = (camera: boolean) => run(async () => (await pickPhotos(camera, most)).map((uri, i) => ({ uri, name: `photo-${i + 1}.jpg`, type: 'image/jpeg', photo: true })));
  const file = () => run(async () => { const r = await Picker.getDocumentAsync({ copyToCacheDirectory: true }); return r.canceled ? [] : r.assets.map(a => ({ uri: a.uri, name: a.name, type: a.mimeType ?? 'application/octet-stream', photo: false })); });
  return <View style={{ gap: 8 }}>
    <Row>{photo && <><Button kind="alt" icon="camera" title="Camera" onPress={() => shots(true)} /><Button kind="alt" icon="image" title="Photos" onPress={() => shots(false)} /></>}{(!photo || p.n === 'prescription' || p.n === 'papers[]') && <Button kind="alt" icon="box" title="Choose a file" onPress={file} />}</Row>
    {at.files.length > 0 && <Row>{at.files.map((f, i) => <Pressable key={f.uri} accessibilityRole="button" accessibilityLabel={`Remove ${f.name}`} onPress={() => set({ files: at.files.filter((_, j) => j !== i) })}>{f.photo ? <Image source={{ uri: f.uri }} style={{ width: 84, height: 84, borderRadius: 12 }} /> : <Tag tone="good">{f.name}</Tag>}</Pressable>)}</Row>}
    {at.files.length > 0 && <T soft>Tap to take it away.</T>}
    {error !== '' && <Note tone="critical">{error}</Note>}
  </View>;
}

function Sheet({ title, close, children }: { title: string; close: () => void; children: ReactNode }) {
  const edge = useSafeAreaInsets();
  return <Modal visible transparent animationType="fade" onRequestClose={close}><View style={{ flex: 1, justifyContent: 'flex-end' }}>
    <Pressable accessibilityLabel="Close" onPress={close} style={[StyleSheet.absoluteFill, { backgroundColor: '#0e1a1488' }]} />
    <View accessibilityViewIsModal style={{ backgroundColor: '#fff', borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 18, paddingBottom: edge.bottom + 18, gap: 12, maxHeight: '82%', width: '100%', maxWidth: 640, alignSelf: 'center' }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}><Text accessibilityRole="header" style={{ flex: 1, fontFamily: F.heavy, fontSize: 18, color: C.ink }}>{title}</Text><Pressable accessibilityRole="button" accessibilityLabel="Close" hitSlop={10} onPress={close} style={{ width: 40, height: 40, alignItems: 'center', justifyContent: 'center' }}><Icon name="x" size={22} /></Pressable></View>
      {children}
    </View></View></Modal>;
}
function Choose({ title, options, value, pick, close }: { title: string; options: [string, string][]; value: string; pick: (v: string) => void; close: () => void }) {
  const [q, setQ] = useState('');
  const list = options.filter(([, t]) => t.toLowerCase().includes(q.trim().toLowerCase()));
  return <Sheet title={title} close={close}>
    {options.length > 10 && <TextInput accessibilityLabel="Search the choices" value={q} onChangeText={setQ} placeholder="Search" placeholderTextColor="#66756c" style={s.input} />}
    <ScrollView keyboardShouldPersistTaps="handled">{list.map(([v, t]) => <Pressable key={v} accessibilityRole="radio" accessibilityState={{ checked: v === value }} onPress={() => pick(v)} style={{ flexDirection: 'row', gap: 10, alignItems: 'center', minHeight: 48, paddingHorizontal: 10, borderRadius: 12, backgroundColor: v === value ? C.leafL : '#fff' }}><Text style={[text({ ...PLAIN, font: v === value ? F.bold : F.medium }), { flex: 1 }]}>{t || 'None'}</Text>{v === value && <Icon name="check" size={18} color={C.leaf} />}</Pressable>)}{!list.length && <T soft>No match.</T>}</ScrollView>
  </Sheet>;
}
const NAMES = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
function Calendar({ title, value, min, max, empty, pick, close }: { title: string; value: string; min?: string; max?: string; empty: boolean; pick: (v: string) => void; close: () => void }) {
  const [at, setAt] = useState(() => { const [y, m] = (value || today()).split('-').map(Number); return { y, m: m - 1 }; });
  const move = (n: number) => setAt(({ y, m }) => { const d = new Date(y, m + n, 1); return { y: d.getFullYear(), m: d.getMonth() }; });
  const iso = (d: number) => `${at.y}-${String(at.m + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
  const step = (n: number, name: string) => <Pressable accessibilityRole="button" accessibilityLabel={name} onPress={() => move(n)} style={[s.chip, { paddingHorizontal: 12 }]}><Text style={{ fontFamily: F.bold, color: C.ink, fontSize: 16 }}>{{ [-12]: '«', [-1]: '‹', 1: '›', 12: '»' }[n]}</Text></Pressable>;
  return <Sheet title={title} close={close}>
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>{step(-12, 'A year back')}{step(-1, 'A month back')}<Text accessibilityLiveRegion="polite" style={{ flex: 1, textAlign: 'center', fontFamily: F.bold, fontSize: 16, color: C.ink }}>{NAMES[at.m]} {at.y}</Text>{step(1, 'A month on')}{step(12, 'A year on')}</View>
    <View style={{ flexDirection: 'row', flexWrap: 'wrap' }}>
      {['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'].map(d => <Text key={d} style={{ width: `${100 / 7}%`, textAlign: 'center', color: C.soft, fontFamily: F.bold, fontSize: 13, paddingBottom: 4 }}>{d}</Text>)}
      {month(at.y, at.m).map((d, i) => { if (!d) return <View key={i} style={{ width: `${100 / 7}%` }} />; const v = iso(d); const off = (!!min && v < min) || (!!max && v > max); return <Pressable key={i} disabled={off} accessibilityRole="button" accessibilityLabel={day(v)} accessibilityState={{ selected: v === value, disabled: off }} onPress={() => pick(v)} style={{ width: `${100 / 7}%`, height: 44, alignItems: 'center', justifyContent: 'center', borderRadius: 14, backgroundColor: v === value ? C.leaf : v === today() ? C.leafL : 'transparent', opacity: off ? 0.3 : 1 }}><Text style={{ fontFamily: F.semi, fontSize: 16, color: v === value ? '#fff' : C.ink }}>{d}</Text></Pressable>; })}
    </View>
    <Row><Button kind="alt" title="Today" disabled={(!!min && today() < min) || (!!max && today() > max)} onPress={() => pick(today())} />{empty && <Button kind="alt" title="No date" onPress={() => pick('')} />}</Row>
  </Sheet>;
}

function Press({ p, stretch }: { p: Part; stretch?: boolean }) {
  const { busy, press, open, addLine, all, boxes } = usePage(); const { form } = useContext(FormContext);
  const mine = busy === p; const off = !!busy || p.off;
  const tap = () => {
    if (p.u) return open(p.u);
    if (p.d?.['add-line']) return addLine(p.d['add-line'].slice(1));
    if (p.boxes) return all(p.boxes);
    if (p.d?.fill) { const b = [...walk(form?.c)].find(x => isBox(x) && x.n === p.d!.fill); if (b) boxes.set(b, { v: p.d.value ?? '' }); return; }
    press(p, form);
  };
  const label = words(p.c).trim();
  if (has(p, 'link')) return <Pressable accessibilityRole="button" disabled={off} hitSlop={8} onPress={tap} style={{ paddingVertical: 6, opacity: off ? 0.5 : 1 }}><Text style={{ color: C.leaf, fontFamily: F.bold, fontSize: has(p, 'small') ? 14 : 16, textDecorationLine: 'underline' }}>{label}</Text></Pressable>;
  const color = has(p, 'red') ? C.crit : has(p, 'dark') ? '#fff' : has(p, 'alt') || has(p, 'gold') ? C.ink : '#fff';
  const small = has(p, 'sm');
  return <Pressable accessibilityRole={p.u ? 'link' : 'button'} accessibilityLabel={label} accessibilityState={{ disabled: !!off, busy: mine }} disabled={off} onPress={tap}
    style={({ pressed }) => [s.btn, small && { minHeight: 44, paddingHorizontal: 14 }, has(p, 'alt') && { backgroundColor: '#fff', borderColor: '#cfd9d3' }, has(p, 'red') && { backgroundColor: '#fff', borderColor: C.crit }, has(p, 'gold') && { backgroundColor: C.lime, borderColor: C.lime }, has(p, 'dark') && { backgroundColor: '#ffffff14', borderColor: '#ffffff3d' }, stretch && !small && { alignSelf: 'stretch' }, { opacity: off && !mine ? 0.55 : 1, transform: [{ scale: pressed ? 0.97 : 1 }] }]}>
    {mine ? <ActivityIndicator color={color} /> : p.c?.filter(isPart).filter(x => x.e === 'icon').map((x, i) => <Icon key={i} name={String(x.n)} size={small ? 16 : 18} color={color} />)}
    <Text style={{ color, fontFamily: F.bold, fontSize: small ? 14.5 : 16, flexShrink: 1, textAlign: 'center' }}>{label}</Text>
  </Pressable>;
}

// ---- The page ------------------------------------------------------------------------
/** A page just received, for the screen we go back to. */
let fresh: { path: string; page: Page } | null = null;
const pathOf = (u: string) => u.split(/[?#]/)[0];

export function PageView({ start, children }: { start: string; children?: ReactNode }) {
  const { farm, refresh, choose, setFarms } = useFarm();
  const nav = useNavigation();
  const { width } = useWindowDimensions();
  const [url, setUrl] = useState(start);
  const [page, setPage] = useState<Page | null>(null);
  const [error, setError] = useState('');
  const [old, setOld] = useState(false);
  const [busy, setBusy] = useState<Part | null>(null);
  const [ask, setAsk] = useState<{ b: Part; form: Part } | null>(null);
  const [extra, setExtra] = useState<Record<string, number>>({});
  const [boxes, setBoxes] = useState(() => new Boxes());
  const [said, setSaid] = useState('');
  const [turning, setTurning] = useState(false);
  const scroll = useRef<ComponentRef<typeof ScrollView>>(null);
  const turn = useRef(0);
  // Our own team's pages are about customers, so they are never kept on the phone.
  const key = start.startsWith('/admin') && farm?.farm ? `page.${farm.farm.id}.` : null;
  // The farm's data is refreshed every minute. That must not load the page again, so loading reads the latest from here.
  const app = useRef({ key, choose, setFarms, refresh });
  useEffect(() => { app.current = { key, choose, setFarms, refresh }; });

  const show = useCallback((p: Page, top: boolean) => {
    setPage(prepare(p)); setUrl(p.url); setBoxes(new Boxes()); setExtra({}); setSaid(''); setError(''); setOld(false);
    if (top) scroll.current?.scrollTo({ y: 0, animated: false });
  }, []);
  const load = useCallback((u: string, top = false) => {
    const mine = ++turn.current;
    return api<Page | { go: string } | { farm: number; farms: Place[] }>(`page?url=${encodeURIComponent(u)}`).then(async r => {
      if (mine !== turn.current) return;
      if ('farm' in r) { await app.current.setFarms(r.farms); return void app.current.choose(r.farm); }
      if ('go' in r) return void Linking.openURL(r.go);
      show(r, top);
      if (app.current.key && r.status === 200) void write(app.current.key + u, r);
    }).catch(async e => {
      if (mine !== turn.current) return;
      const { key } = app.current; const saved = key && e instanceof ApiError && e.status === 0 ? await read<Page>(key + u) : null;
      if (mine !== turn.current) return;
      if (saved) { show(saved, top); setOld(true); } else setError((e as Error).message);
    });
  }, [show]);

  // Opened, or come back to: show the latest, but never throw away what someone is typing.
  const now = useRef({ url, boxes });
  useEffect(() => { now.current = { url, boxes }; });
  useFocusEffect(useCallback(() => {
    if (fresh && fresh.path === pathOf(now.current.url)) { const f = fresh; fresh = null; show(f.page, true); return; }
    fresh = null;
    if (!now.current.boxes.touched) void load(now.current.url);
  }, [load, show]));
  useEffect(() => { if (page?.title) nav.setOptions({ title: page.title }); }, [nav, page?.title]);
  // The first look at a place takes a minute, so look again by itself.
  const waits = useMemo(() => page?.again ?? (page && [...walk(page.body)].some(p => p.d && 'wait-for' in p.d) ? 20 : 0), [page]);
  useEffect(() => { if (!waits) return; const t = setInterval(() => { if (!now.current.boxes.touched) void load(now.current.url); }, waits * 1000); return () => clearInterval(t); }, [waits, load]);

  const send = useCallback(async (b: Part | null, form: Part) => {
    const { fields, files, missing } = collect(form, boxes.get, extra, b ?? undefined);
    if (missing) { setError(`Please fill in: ${missing}.`); scroll.current?.scrollTo({ y: 0, animated: true }); return; }
    const to = resolve(form.a ?? '', url);
    if (form.m === 'get') { setBusy(b); await load(query(to, fields), true); setBusy(null); return; }
    // Changing farm is the app's own work: every screen starts again with that farm.
    const farmId = /^\/admin\/farms\/(\d+)\/open$/.exec(to)?.[1];
    if (farmId) return void app.current.choose(Number(farmId)).catch(e => setError((e as Error).message));
    setBusy(b); setError('');
    try {
      const data = new FormData();
      data.append('url', to); data.append('from', url); data.append('fields', JSON.stringify(fields));
      for (const [n, f] of files) data.append(n, await filePart(f), f.name);
      turn.current++;
      const r = await api<Page | { go: string }>('page', { form: data, timeout: 300000 });
      if (to.startsWith('/admin')) void app.current.refresh();
      if ('go' in r) { await Linking.openURL(r.go); void load(url); }
      else {
        // After adding or changing something, go back to the list it came from instead of stacking a second one.
        const all = nav.getState(); const before = all?.routes[all.index - 1] as { name: string; params?: { url?: string } } | undefined;
        if (pathOf(r.url) !== pathOf(url) && before?.name === 'page' && pathOf(before.params?.url ?? '') === pathOf(r.url)) { fresh = { path: pathOf(r.url), page: r }; router.back(); }
        else show(r, true);
      }
    } catch (e) { setError(e instanceof ApiError && e.status === 0 ? 'No connection. Nothing was sent. What you typed is still here: try again when you have signal.' : (e as Error).message); scroll.current?.scrollTo({ y: 0, animated: true }); }
    setBusy(null);
  }, [boxes, extra, url, load, nav, show]);

  const open = useCallback((to: string) => {
    const p = place(to.startsWith('?') ? pathOf(url) + to : to.startsWith('#') ? url : to);
    const fail = (e: unknown) => setError((e as Error).message);
    if ('away' in p) void Linking.openURL(p.away).catch(fail);
    else if ('file' in p) void download(p.file).catch(fail);
    else if ('to' in p) router.push(p.to as never);
    else if (pathOf(p.page) === pathOf(url)) void load(p.page, true); // another month, tab or page of the same list
    else router.push(pageLink(p.page) as never);
  }, [url, load]);

  const value = useMemo<Ctx>(() => ({
    boxes, extra, busy, said, open, wide: width >= 700, room: Math.min(width, 900) - 66,
    press: (b, form) => {
      if (b.act === 'print') return void print(url).catch(e => setError((e as Error).message));
      const target = b.to ? [...walk(page?.body)].find(p => p.e === 'form' && p.id === b.to) ?? form : form;
      if (!target) return;
      if (target.ask) setAsk({ b, form: target }); else void send(b, target);
    },
    addLine: id => setExtra(x => ({ ...x, [id]: (x[id] ?? 0) + 1 })),
    all: ids => { const list = [...walk(page?.body, extra)].filter(p => ids.includes(p.i!)); const on = list.some(b => !boxes.get(b).on); list.forEach(b => boxes.set(b, { on })); },
    change: (p, form) => {
      if (p.d && 'go' in p.d && form) return void send(null, form);
      if (!p.d?.rates || !form) return;
      // A currency fills in today's rate, as on the website.
      const code = String(p.v ?? '').trim().toUpperCase(); if (code.length !== 3) return;
      const rate = code === p.d.base ? 1 : (JSON.parse(p.d.rates) as Record<string, number>)[code];
      const box = [...walk(form.c)].find(b => b.n === 'exchange_rate');
      if (rate && box) boxes.set(box, { v: String(rate) });
      setSaid(rate ? `1 ${code} is ${rate} ${p.d.base} today. Change it if you agreed another rate.` : `We have no rate for ${code}. Type the one you agreed.`);
    },
  }), [boxes, extra, busy, said, open, width, page, send, url]);

  return (
    <PageContext.Provider value={value}>
      <ScrollView ref={scroll} style={{ backgroundColor: C.bg }} automaticallyAdjustKeyboardInsets keyboardShouldPersistTaps="handled" contentContainerStyle={s.screen} refreshControl={<RefreshControl refreshing={turning} onRefresh={() => { setTurning(true); void load(url).finally(() => setTurning(false)); }} />}>
        {old && <Note tone="warning" icon="wifioff">No connection. This is how the page was the last time you opened it.</Note>}
        {error !== '' && <View style={{ gap: 10 }}><Note tone="critical">{error}</Note>{!page && <Button kind="alt" title="Try again" onPress={() => void load(url)} />}</View>}
        {children}
        {!page && error === '' && <ActivityIndicator accessibilityLabel="Opening the page" style={{ padding: 40 }} color={C.leaf} />}
        {page && <>
          {page.actions.length > 0 && <View style={s.row}><Items nodes={page.actions} look={PLAIN} /></View>}
          <Flow nodes={page.body} look={PLAIN} />
        </>}
      </ScrollView>
      {ask && <Sheet title="Are you sure?" close={() => setAsk(null)}><T>{ask.form.ask}</T><Button title={words(ask.b.c).trim() || 'Yes'} onPress={() => { const a = ask; setAsk(null); void send(a.b, a.form); }} /><Button kind="alt" title="No, go back" onPress={() => setAsk(null)} /></Sheet>}
    </PageContext.Provider>
  );
}

const s = StyleSheet.create({
  screen: { padding: 16, gap: 14, paddingBottom: 56, width: '100%', maxWidth: 900, alignSelf: 'center' },
  card: { backgroundColor: '#fff', borderRadius: 18, borderWidth: 1, borderColor: C.line, padding: 16, gap: 12 },
  stat: { padding: 14, gap: 3, flexGrow: 1 }, treat: { borderWidth: 1, borderColor: C.line, borderRadius: 18, padding: 14, gap: 8 },
  words: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, alignItems: 'center', flexShrink: 1 }, row: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, alignItems: 'center' }, grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 12, alignItems: 'stretch' },
  note: { borderRadius: 16, padding: 14, gap: 8 }, meter: { height: 8, borderRadius: 8, backgroundColor: '#e4ebe6', overflow: 'hidden' },
  badge: { width: 44, height: 44, borderRadius: 14, backgroundColor: C.leafL, alignItems: 'center', justifyContent: 'center' }, badgeBig: { width: 56, height: 56, borderRadius: 18 },
  pic: { height: 104, borderRadius: 14, backgroundColor: C.leafL, alignItems: 'center', justifyContent: 'center', overflow: 'hidden' }, photo: { width: 160, height: 124, borderRadius: 12, borderWidth: 1, borderColor: C.line },
  bubble: { borderWidth: 1, borderColor: C.line, borderRadius: 18, padding: 14, gap: 8, backgroundColor: '#fff', maxWidth: '92%' },
  chip: { borderWidth: 1, borderColor: C.line, borderRadius: 24, paddingHorizontal: 16, minHeight: 44, alignItems: 'center', justifyContent: 'center', backgroundColor: '#fff' },
  li: { flexDirection: 'row', gap: 10, justifyContent: 'space-between', alignItems: 'flex-start', paddingVertical: 11, borderBottomWidth: 1, borderColor: C.line },
  tr: { flexDirection: 'row', borderBottomWidth: 1, borderColor: C.line }, stacked: { paddingVertical: 12, gap: 8, borderBottomWidth: 1, borderColor: C.line }, pair: { flexDirection: 'row', gap: 12, alignItems: 'center' }, pairName: { width: 92, color: C.soft, fontFamily: F.bold, fontSize: 14 },
  btn: { minHeight: 50, borderRadius: 13, borderWidth: 1, borderColor: C.leaf, backgroundColor: C.leaf, paddingHorizontal: 18, paddingVertical: 8, flexDirection: 'row', gap: 8, alignItems: 'center', justifyContent: 'center' },
  input: { borderWidth: 1, borderColor: C.field, borderRadius: 12, minHeight: 50, paddingHorizontal: 12, paddingVertical: 10, fontSize: 16, color: C.ink, backgroundColor: '#fff', fontFamily: F.semi },
  tick: { width: 26, height: 26, borderRadius: 8, borderWidth: 1.5, borderColor: C.field, backgroundColor: '#fff', alignItems: 'center', justifyContent: 'center' }, pick: { borderWidth: 1.5, borderColor: C.line, borderRadius: 18, padding: 16, backgroundColor: '#fff' },
});
