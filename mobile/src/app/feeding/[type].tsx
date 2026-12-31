import { useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Text, View } from 'react-native';
import { Help, Told } from '@/help';
import { api, money, useFarm } from '@/lib/farm';
import { pageLink } from '@/lib/pages';
import { Button, C, Card, Field, F, go, Icon, Note, num, Screen, T } from '@/ui';

type Feed = { feed: string; name: string; each: number; daily: number; unit: string; grazed: boolean };
type Plan = {
  animal: string; season: 'green' | 'dry'; heads: number; milk: number; fish_g: number; ask: 'milk' | 'fish' | null; phases: boolean; cost: number; days: number;
  groups: Record<string, { name: string; count: number; why: string; feeds: Feed[]; water_daily: number }>;
  times: [string, string][]; buy: Record<string, { name: string; kg: number; unit: string; bags: number | null; cost: number; grazed: boolean }>;
  never: string[]; save: string; mixes: { name: string; protein: number; parts: Record<string, number> }[]; mix_steps: string[];
};
const amount = (v: number, unit: string) => (unit === 'kg' && v < 1 ? `${Math.round(v * 1000)} g` : `${v.toLocaleString('en-US', { maximumFractionDigits: v < 10 ? 2 : 1 })} ${unit}`);

export default function Feeding() {
  const { type, cycle } = useLocalSearchParams<{ type: string; cycle?: string }>();
  const { refresh, can, has } = useFarm();
  const [plan, setPlan] = useState<Plan | null>(null);
  const [heads, setHeads] = useState('');
  const [extra, setExtra] = useState('');
  const [message, setMessage] = useState<['good' | 'critical', string] | null>(null);
  const [busy, setBusy] = useState(false);
  // Until the numbers are changed, the server uses the animals alive and their age.
  const [own, setOwn] = useState<Record<string, number> | null>(null);

  const load = useCallback((input: Record<string, number> | null) => {
    const q = Object.entries({ ...input, ...(cycle ? { cycle } : {}) }).map(([k, v]) => `${k}=${encodeURIComponent(v)}`).join('&');
    return api<Plan>(`feeding/${type}?${q}`)
      .then(p => { setPlan(p); setHeads(String(p.heads)); setExtra(String(p.ask === 'fish' ? p.fish_g : p.milk)); setMessage(null); })
      .catch(e => setMessage(['critical', (e as Error).message]))
      .finally(() => setBusy(false));
  }, [type, cycle]);
  useEffect(() => { void load(null); }, [load]);

  const work = () => {
    const n = num(heads); const x = num(extra);
    if (!n || n < 1 || !Number.isInteger(n)) return setMessage(['critical', 'Enter how many animals you have.']);
    if (plan?.ask && x === null) return setMessage(['critical', 'Fill in both boxes.']);
    const input: Record<string, number> = { heads: n, ...(plan?.ask === 'milk' ? { milk: x! } : plan?.ask === 'fish' ? { fish_g: x! } : {}) };
    setOwn(input); setBusy(true); void load(input);
  };
  const follow = async () => {
    setBusy(true);
    try { await api(`feeding/${type}`, { json: { cycle: Number(cycle), ...own } }); await refresh(); setMessage(['good', 'Saved. Feeding times are now in your reminders.']); } catch (e) { setMessage(['critical', (e as Error).message]); }
    setBusy(false);
  };

  if (!plan) return <Screen>{message ? <Note tone={message[0]}>{message[1]} The feeding guide needs a connection.</Note> : <T soft>Working out the plan.</T>}</Screen>;
  return (
    <Screen>
      <T big>Feeding {plan.animal.toLowerCase()}</T>
      {message && <Note tone={message[0]}>{message[1]}</Note>}
      <Card>
        <Field label="How many?" keyboardType="number-pad" value={heads} onChangeText={setHeads} />
        {plan.ask && <Field label={plan.ask === 'milk' ? 'Milk from each cow a day (litres)' : 'Average weight of one fish (g)'} keyboardType="decimal-pad" value={extra} onChangeText={setExtra} />}
        <Button kind="alt" title="Work it out" busy={busy} onPress={work} />
      </Card>
      {cycle && can('production') && has('feeding.plan') && <Button title="Follow this plan and remind me" busy={busy} onPress={() => void follow()} />}
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}><View style={{ flex: 1 }}><T big>Every day, {plan.season === 'dry' ? 'dry season' : 'green season'}</T></View><Help text="Feeding plan: what and how much every day" cycle={cycle ? Number(cycle) : undefined} /></View>
      {Object.entries(plan.groups).filter(([, g]) => g.count > 0).map(([k, g]) => <Card key={k} title={`${g.count.toLocaleString('en-US')} ${g.name}`}>
        {g.feeds.map(f => <View key={f.feed} style={{ flexDirection: 'row', gap: 12, alignItems: 'center', borderTopWidth: 1, borderColor: C.line, paddingTop: 10 }}><View style={{ flex: 1 }}><T bold>{f.name}</T><T soft>{f.grazed ? 'As much as they graze' : `${amount(f.each, f.unit)} each`}</T></View>{!f.grazed && <View style={{ alignItems: 'flex-end' }}><Text style={{ fontFamily: F.heavy, fontSize: 22, color: C.leaf }}>{amount(f.daily, f.unit).replace(' ', '\u00a0')}</Text><T soft>for all</T></View>}</View>)}
        {g.water_daily > 0 && <View style={{ flexDirection: 'row', gap: 10, alignItems: 'center', borderTopWidth: 1, borderColor: C.line, paddingTop: 10 }}><Icon name="drop" color={C.leaf} /><View style={{ flex: 1 }}><T bold>Water</T></View><T bold>{g.water_daily.toLocaleString('en-US')} L</T></View>}
        <T soft>{g.why}</T>
      </Card>)}
      <Card title="When" icon="clock">{plan.times.map(([t, w]) => <View key={t} style={{ flexDirection: 'row', gap: 12, alignItems: 'flex-start' }}><Text style={{ fontFamily: F.heavy, fontSize: 16, lineHeight: 24, width: 52, color: C.leaf, fontVariant: ['tabular-nums'] }}>{t}</Text><View style={{ flex: 1 }}><Told cycle={cycle ? Number(cycle) : undefined}>{w}</Told></View></View>)}</Card>
      <Card title={plan.phases ? 'Feed for the whole batch' : 'Feed for 30 days'}>{Object.entries(plan.buy).filter(([, b]) => !b.grazed && b.kg > 0).map(([k, b]) => <T key={k}>{b.name}: {amount(b.kg, b.unit)}{b.bags ? `, ${b.bags} ${b.bags === 1 ? 'bag' : 'bags'} of 50 kg` : ''}, {money(b.cost)}</T>)}<T bold>About {money(plan.cost)} in all</T><Button kind="alt" title="Use my own prices" onPress={() => go(pageLink(`/admin/feeding/${type}`))} /></Card>
      <Card title="Safety rules" icon="alert">{plan.never.map(n => <Told key={n}>{n}</Told>)}</Card>
      {plan.mixes.map(m => <Card key={m.name} title={`Mix your own: ${m.name.toLowerCase()}`}><T soft>For 100 kg, about {m.protein}% protein</T>{Object.entries(m.parts).map(([n, kg]) => <T key={n}>{n}: {kg} kg</T>)}{plan.mix_steps.map((s, i) => <Told key={s} about={s}>{`${i + 1}. ${s}`}</Told>)}</Card>)}
      <Card title="Spend less"><T>{plan.save}</T><T soft>Change feed slowly, over a week, and watch how the animals look.</T></Card>
    </Screen>
  );
}
