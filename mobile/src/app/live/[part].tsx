import * as Location from 'expo-location';
import { Stack, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Text, View } from 'react-native';
import { api, day, useFarm } from '@/lib/farm';
import * as storage from '@/lib/storage';
import { Button, C, Card, Choice, F, Field, go, Icon, Note, num, Row, Screen, T, Tag, type Tone } from '@/ui';
import { PinMap, type MapAt, type Pin } from '@/ui-map';

type Level = 'good' | 'warning' | 'critical' | null;
type Block =
  | { type: 'note'; level: Level; title: string; text: string }
  | { type: 'stats'; items: { label: string; value: string; hint: string; level: Level }[] }
  | { type: 'list'; title: string; icon: string; fold?: boolean; rows: { title: string; text: string; value: string; level: Level }[] }
  | { type: 'steps'; title: string; items: string[] }
  | { type: 'grid'; title: string; size: number; cells: (number | null)[]; weak: number[]; text: string; alt: string }
  | { type: 'bars'; title: string; max: number; base?: number; items: { label: string; value: number }[]; text: string }
  | { type: 'convert'; title: string; base: string; rates: Record<string, number> };
type PinForm = { fields: { id: number; name: string; hectares: number | null; latitude: number | null; longitude: number | null }[]; plot: number; start: Pin & { zoom: number }; map: boolean };
type Page = {
  title: string; intro: string; blocks: Block[]; waiting: boolean; settings: boolean; needs: 'pin' | 'field' | null; loose: boolean;
  spots: { id: number; name: string }[] | null; spot: { id: number } | null; pin?: PinForm | null;
  choice: { name: string; label: string; value: string; options: [string, string][] } | null;
};
type Saved = { at: string; page: Page };

const tone = (l: Level): Tone => l ?? 'plain';
// The same steps of green as on the website, from bare to thick.
const GREENS = ['#eadfc8', '#cfe3b4', '#93c47a', '#3f9a57', '#0b5a39'];
const WORDS = ['Bare or dry', 'Thin green', 'Half covered', 'Green', 'Thick and green'];
const shade = (v: number | null) => (v === null ? '#ffffff' : GREENS[v < 0.2 ? 0 : v < 0.35 ? 1 : v < 0.5 ? 2 : v < 0.65 ? 3 : 4]);

/** Soil, fields from above, fires, food prices and exchange rates. The server decides what is on the page. */
export default function Live() {
  const { part } = useLocalSearchParams<{ part: string }>();
  const { farm } = useFarm();
  const [page, setPage] = useState<Page | null>(null);
  const [old, setOld] = useState('');
  const [ask, setAsk] = useState('');
  const [error, setError] = useState('');
  const id = farm?.farm.id ?? 0;
  const [turn, setTurn] = useState(0);
  const load = () => setTurn(n => n + 1);
  useEffect(() => {
    let here = true; // an answer for another field or farm that comes late is dropped
    const key = `live.${id}.${part}`;
    api<Page>(`live/${part}${ask}`).then(async fresh => {
      if (!here) return;
      setPage(fresh); setOld(''); setError('');
      // The first view is kept for the field, where there is no signal. Each farm has its own.
      if (!ask && !fresh.waiting) await storage.write(key, { at: new Date().toISOString(), page: fresh } satisfies Saved);
    }).catch(async e => {
      const kept = await storage.read<Saved>(key);
      if (!here) return;
      setError((e as Error).message);
      if (kept) { setPage(p => p ?? kept.page); setOld(kept.at); }
    });
    return () => { here = false; };
  }, [ask, id, part, turn]);
  // The first look at a place takes a minute or two.
  const waiting = page?.waiting ?? false;
  useEffect(() => { if (!waiting) return; const t = setInterval(() => setTurn(n => n + 1), 20000); return () => clearInterval(t); }, [waiting]);

  if (!page) return <Screen>{error ? <Note tone="warning">{error}</Note> : <T soft>Loading.</T>}</Screen>;
  return (
    <Screen>
      <Stack.Screen options={{ title: page.title }} />
      <T soft>{page.intro}</T>
      {error !== '' && <Note tone="warning">{old ? `This is what we saved on ${day(old.slice(0, 10))}. ${error}` : error}</Note>}
      {(page.needs === 'pin' || page.loose) && <Card icon="flag" title={page.loose ? 'Is this your farm?' : 'Pin your farm first'}><T soft>{page.loose ? 'We measure from the middle of your district. Pin your farm to measure from your own land.' : 'Then we know where to look.'}</T>{page.settings && <Button title="Pin my farm" onPress={() => go('/place')} />}</Card>}
      {page.needs === 'field' && <Note tone="warning">{page.pin ? 'Pin a field below, and we start looking at it.' : 'No field is pinned yet. Ask the owner or manager to pin one.'}</Note>}
      {(page.spots?.length ?? 0) > 1 && <Choice label="Field" options={page.spots!.map(s => [s.id, s.name])} value={page.spot?.id ?? null} onChange={v => setAsk(`?plot=${v}`)} />}
      {page.choice && <Foods key={page.choice.value} choice={page.choice} onChange={v => setAsk(`?${page.choice!.name}=${encodeURIComponent(v)}`)} />}
      {page.waiting && <Card icon="clock" title="We are getting this for you"><T soft>The first time takes a minute or two. This page looks again by itself.</T></Card>}
      {page.blocks.map((b, i) => <Part key={`${b.type}${i}`} b={b} />)}
      {page.pin && <PinField key={page.spot?.id ?? 0} part={part} form={page.pin} open={!page.spots?.length} done={plot => { const to = plot ? `?plot=${plot}` : ''; if (to === ask) load(); else setAsk(to); }} />}
    </Screen>
  );
}

/** A long list stays short until it is asked for. */
function Foods({ choice, onChange }: { choice: NonNullable<Page['choice']>; onChange: (v: string) => void }) {
  const [all, setAll] = useState(false);
  const some = choice.options.filter((o, i) => all || i < 5 || o[0] === choice.value);
  return <View style={{ gap: 8 }}><Choice label={choice.label} options={some} value={choice.value} onChange={onChange} />{!all && choice.options.length > some.length && <Button kind="alt" title={`Show all ${choice.options.length}`} onPress={() => setAll(true)} />}</View>;
}

function Part({ b }: { b: Block }) {
  const [open, setOpen] = useState(false);
  if (b.type === 'note') return b.level ? <Note tone={b.level}>{`${b.title}\n${b.text}`}</Note> : <Card title={b.title}><T soft>{b.text}</T></Card>;
  if (b.type === 'stats') return <Card>{b.items.map(x => <View key={x.label} style={{ gap: 2 }}><T soft>{x.label}</T><Row><View style={{ flex: 1 }}><T big>{x.value}</T></View></Row>{x.level ? <Tag tone={x.level}>{x.hint}</Tag> : <T soft>{x.hint}</T>}</View>)}</Card>;
  if (b.type === 'steps') return <Card title={b.title} icon="check">{b.items.map((s, i) => <View key={s} style={{ flexDirection: 'row', gap: 10 }}><T bold>{i + 1}</T><View style={{ flex: 1 }}><T>{s}</T></View></View>)}</Card>;
  if (b.type === 'list') return <Card title={b.title} icon={b.icon}>{b.fold && !open ? <Button kind="alt" title={`Show ${b.rows.length} more`} onPress={() => setOpen(true)} /> : b.rows.map(r => <View key={r.title} style={{ gap: 4 }}><Row><View style={{ flex: 1, minWidth: 120 }}><T bold>{r.title}</T></View><Tag tone={tone(r.level)}>{r.value}</Tag></Row><T soft>{r.text}</T></View>)}</Card>;
  if (b.type === 'convert') return <Convert b={b} />;
  if (b.type === 'bars') return <Card title={b.title} icon="chart"><View accessible accessibilityLabel={b.items.map(x => `${x.label} ${x.value || 'unknown'}`).join(', ')} style={{ flexDirection: 'row', gap: 4, alignItems: 'flex-end' }}>{b.items.map(x => <View key={x.label} style={{ flex: 1, alignItems: 'center', gap: 2 }}><Text maxFontSizeMultiplier={1.1} style={{ fontFamily: F.bold, fontSize: 11, color: C.ink }}>{x.value || ''}</Text><View style={{ width: '80%', maxWidth: 40, height: Math.max(1, (x.value / Math.max(1, b.max)) * 120), borderTopLeftRadius: 4, borderTopRightRadius: 4, backgroundColor: !b.base || x.value > b.base ? C.leaf : C.field }} /><Text maxFontSizeMultiplier={1.1} numberOfLines={1} style={{ fontFamily: F.semi, fontSize: 10, color: C.soft }}>{x.label}</Text></View>)}</View><T soft>{b.text}</T></Card>;
  const rows = Array.from({ length: b.size }, (_, r) => b.cells.slice(r * b.size, (r + 1) * b.size));
  return (
    <Card title={b.title} icon="search">
      <View accessible accessibilityRole="image" accessibilityLabel={b.alt} style={{ gap: 2, aspectRatio: 1, width: '100%', maxWidth: 380 }}>
        {rows.map((row, r) => <View key={r} style={{ flex: 1, flexDirection: 'row', gap: 2 }}>{row.map((v, c) => <View key={c} style={{ flex: 1, borderRadius: 3, backgroundColor: shade(v), borderWidth: b.weak.includes(r * b.size + c) ? 3 : v === null ? 1 : 0, borderColor: v === null ? C.field : C.crit }} />)}</View>)}
      </View>
      <Row>{WORDS.map((w, i) => <Key key={w} color={GREENS[i]} text={w} />)}{b.weak.length > 0 && <Key color={GREENS[2]} edge={C.crit} text="Weaker than the rest" />}{b.cells.includes(null) && <Key color="#ffffff" edge={C.field} text="Hidden by cloud" />}</Row>
      <T soft>{b.text}</T>
    </Card>
  );
}
const Key = ({ color, edge, text }: { color: string; edge?: string; text: string }) => <View style={{ flexDirection: 'row', gap: 6, alignItems: 'center' }}><View style={{ width: 18, height: 18, borderRadius: 4, backgroundColor: color, borderWidth: edge ? 2 : 0, borderColor: edge }} /><T soft>{text}</T></View>;

function Convert({ b }: { b: Extract<Block, { type: 'convert' }> }) {
  const codes = Object.keys(b.rates);
  const [amount, setAmount] = useState('100');
  const [from, setFrom] = useState(b.base);
  const [to, setTo] = useState(codes.find(c => c !== b.base && (c === 'ZWG' || c === 'USD')) ?? codes[1] ?? b.base);
  const [all, setAll] = useState(false);
  const v = num(amount);
  const list = (on: string) => codes.filter((c, i) => all || i < 5 || c === on || c === 'ZWG' || c === 'ZAR').map((c): [string, string] => [c, c]);
  const out = v === null ? null : (v * b.rates[from]) / b.rates[to];
  return (
    <Card title={b.title} icon="calc">
      <Field label="Amount" keyboardType="decimal-pad" value={amount} onChangeText={setAmount} />
      <Choice label="From" options={list(from)} value={from} onChange={setFrom} />
      <Choice label="To" options={list(to)} value={to} onChange={setTo} />
      {!all && <Button kind="alt" title="More currencies" onPress={() => setAll(true)} />}
      {out !== null && <T big>{`= ${out.toLocaleString('en-US', { maximumFractionDigits: out < 1 ? 5 : 2 })} ${to}`}</T>}
    </Card>
  );
}

function PinField({ part, form, open, done }: { part: string; form: PinForm; open: boolean; done: (plot: number | null) => void }) {
  const place = (id: number) => { const f = form.fields.find(x => x.id === id); return f?.latitude != null && f.longitude != null ? { lat: f.latitude, lon: f.longitude } : null; };
  const [show, setShow] = useState(open);
  const [plot, setPlot] = useState(form.plot);
  const [name, setName] = useState('');
  const [ha, setHa] = useState(String(form.fields.find(f => f.id === form.plot)?.hectares ?? ''));
  const [pin, setPin] = useState<Pin | null>(place(form.plot));
  const first = place(form.plot);
  const [at, setAt] = useState<MapAt>(first ? { ...first, zoom: 15, pinned: true } : { ...form.start, pinned: false });
  const [say, setSay] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState('');
  const run = async (what: string, job: () => Promise<void>) => { setBusy(what); setError(''); try { await job(); } catch (e) { setError((e as Error).message); } setBusy(''); };
  const choose = (id: number) => { const p = place(id); setPlot(id); setHa(String(form.fields.find(f => f.id === id)?.hectares ?? '')); setPin(p); setAt(p ? { ...p, zoom: 15, pinned: true } : { ...form.start, pinned: false }); setSay(''); };
  const here = () => run('here', async () => {
    if (!(await Location.requestForegroundPermissionsAsync()).granted) throw new Error('We may not see where you are. Tap the map instead.');
    const p = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.High });
    const spot = { lat: +p.coords.latitude.toFixed(6), lon: +p.coords.longitude.toFixed(6) };
    setPin(spot); setAt({ ...spot, zoom: 16, pinned: true });
    setSay((p.coords.accuracy ?? 0) > 50 ? 'This is only a rough position. Move the pin to the middle of the field, then save.' : 'Found. Save to keep it.');
  });
  const send = (where: Pin | null) => run('save', async () => {
    const r = await api<{ plot: number | null }>('land/pin', { json: { part, plot: plot || null, name: name.trim() || null, hectares: num(ha), latitude: where?.lat ?? null, longitude: where?.lon ?? null } });
    done(r.plot);
  });
  if (!show) return <Button kind="alt" icon="flag" title="Pin a field, or move a pin" onPress={() => setShow(true)} />;
  return (
    <Card title="Pin a field" icon="flag">
      {form.fields.length > 0 && <Choice label="Field" options={[...form.fields.map((f): [number, string] => [f.id, f.name]), [0, 'A new field']]} value={plot} onChange={choose} />}
      {plot === 0 && <Field label="Name of the new field" placeholder="River field" value={name} onChangeText={setName} maxLength={255} />}
      <Field label="Size in hectares" placeholder="1.5" keyboardType="decimal-pad" value={ha} onChangeText={setHa} />
      <Button kind="alt" icon="flag" title="I am standing in the field" busy={busy === 'here'} onPress={() => void here()} />
      {form.map && <><PinMap at={at} onPin={p => { setPin(p); setSay('The pin is set. Save to keep it.'); }} /><T soft>Put the pin in the middle of the field, not at the gate.</T></>}
      {pin && <Row><Icon name="flag" size={18} color={C.leaf} /><T soft>{`GPS: ${pin.lat}, ${pin.lon}`}</T></Row>}
      {say !== '' && <T>{say}</T>}
      {error !== '' && <Note tone="critical">{error}</Note>}
      <Button title="Save the place" busy={busy === 'save'} disabled={!pin || (plot === 0 && !name.trim())} onPress={() => void send(pin)} />
      {plot !== 0 && place(plot) && <Button kind="alt" icon="x" title="Remove the pin" onPress={() => void send(null)} />}
    </Card>
  );
}
