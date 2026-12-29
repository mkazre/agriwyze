import { useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { View } from 'react-native';
import { SvgXml } from 'react-native-svg';
import { api, money, useFarm } from '@/lib/farm';
import { Button, C, Card, Choice, Field, Note, Screen, T } from '@/ui';

type Question = [string, string, 'number' | 'choice', string | number | null, string | Record<string, string>];
type Plan = {
  name: string; input: Record<string, string | number>; questions: Question[]; facts: { label: string; value: string; why: string | null }[]; checks: [string, string][]; drawings: { title: string; svg: string }[];
  bom: { group: string; item: string; qty: number; unit: string; cost: number }[]; spare: number; grand: number; needs: { label: string; value: string }[]; steps: string[];
};
const shape = (svg: string) => { const m = /viewBox="[\d.-]+ [\d.-]+ ([\d.]+) ([\d.]+)"/.exec(svg); return m ? Number(m[1]) / Number(m[2]) : 1.5; };

export default function Build() {
  const { type } = useLocalSearchParams<{ type: string }>();
  const { farm, has } = useFarm();
  const [plan, setPlan] = useState<Plan | null>(null);
  const [v, setV] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const [all, setAll] = useState(false);
  const [asking, setAsking] = useState(false);
  const [contact, setContact] = useState({ phone: '', place: farm?.farm.region ?? '', message: '' });
  const [said, setSaid] = useState<['good' | 'critical', string] | null>(null);
  const filled = (x: Record<string, string>) => Object.fromEntries(Object.entries(x).filter(([, y]) => y.trim() !== '').map(([k, y]) => [k, y.replace(',', '.')]));
  const load = useCallback((input: Record<string, string>) => api<Plan>(`builder/${type}?${Object.entries(input).map(([k, y]) => `${k}=${encodeURIComponent(y)}`).join('&')}`)
    .then(p => { setPlan(p); setSaid(null); setV(Object.fromEntries(Object.entries(p.input).filter(([, y]) => typeof y !== 'object').map(([k, y]) => [k, String(y)]))); })
    .catch(e => setSaid(['critical', (e as Error).message])).finally(() => setBusy(false)), [type]);
  useEffect(() => { void load({}); }, [load]);
  if (!plan) return <Screen>{said ? <Note tone={said[0]}>{said[1]}</Note> : <T soft>Drawing your plan.</T>}</Screen>;
  const send = async (what: 'save' | 'request') => {
    if (what === 'request' && (!contact.phone.trim() || !contact.place.trim())) return setSaid(['critical', 'Fill in your phone number and where it will stand.']);
    setBusy(true);
    try { const r = await api<{ message: string }>(`builder/${type}`, { json: { ...plan.input, do: what, ...(what === 'request' ? contact : {}) } }); setSaid(['good', r.message]); setAsking(false); } catch (e) { setSaid(['critical', (e as Error).message]); }
    setBusy(false);
  };
  return (
    <Screen>
      <T big>{plan.name}</T>
      <Card title="Your design" icon="sliders">
        {plan.questions.map(([k, label, kind, , o]) => kind === 'choice' ? <Choice key={k} label={label} options={Object.entries(o as Record<string, string>)} value={v[k] ?? null} onChange={y => setV(x => ({ ...x, [k]: y }))} /> : <Field key={k} label={`${label} (${o as string})`} keyboardType="decimal-pad" value={v[k] ?? ''} onChangeText={y => setV(x => ({ ...x, [k]: y }))} />)}
        <Field label="Your budget ($), if you have one" keyboardType="decimal-pad" value={v.budget ?? ''} onChangeText={y => setV(x => ({ ...x, budget: y }))} />
        <Button title="Draw it again" busy={busy} onPress={() => { setBusy(true); void load(filled(v)); }} />
      </Card>
      {plan.checks.map(([tone, text]) => <Note key={text} tone={tone === 'good' ? 'good' : 'warning'}>{text}</Note>)}
      <Card title={`About ${money(plan.grand)}`} icon="wallet">{plan.facts.map(f => <View key={f.label}><T bold>{f.label}: {f.value}</T>{!!f.why && <T soft>{f.why}</T>}</View>)}</Card>
      {plan.drawings.map(d => <Card key={d.title}><View accessible accessibilityRole="image" accessibilityLabel={d.title} style={{ width: '100%', aspectRatio: shape(d.svg) }}><SvgXml xml={d.svg} width="100%" height="100%" /></View></Card>)}
      <Card title="Bill of materials" icon="cart">{(all ? plan.bom : plan.bom.slice(0, 6)).map((b, i) => <View key={i} style={{ flexDirection: 'row', gap: 12, borderTopWidth: 1, borderColor: C.line, paddingTop: 8 }}><View style={{ flex: 1 }}><T bold>{b.item}</T><T soft>{b.qty.toLocaleString('en-US')} {b.unit}</T></View><T>{money(b.cost)}</T></View>)}{!all && plan.bom.length > 6 && <Button kind="alt" title={`Show all ${plan.bom.length}`} onPress={() => setAll(true)} />}<T>Spare for surprises: {money(plan.spare)}</T><T bold>Total: {money(plan.grand)}</T></Card>
      <Card title="How to build it" icon="check">{plan.steps.map((x, i) => <T key={x}>{i + 1}. {x}</T>)}</Card>
      <Card title="What it needs to run">{plan.needs.map(n => <View key={n.label}><T bold>{n.label}</T><T soft>{n.value}</T></View>)}</Card>
      {said && <Note tone={said[0]}>{said[1]}</Note>}
      {has('builder.request') && <Card title="Let us build it for you" icon="home"><T soft>Send us this plan. We check it, may visit, and send you a price. Sending costs nothing.</T>{asking ? <><Field label="Your phone number" keyboardType="phone-pad" value={contact.phone} onChangeText={phone => setContact(c => ({ ...c, phone }))} /><Field label="Where will it stand?" value={contact.place} onChangeText={place => setContact(c => ({ ...c, place }))} /><Field label="Anything we should know?" multiline value={contact.message} onChangeText={message => setContact(c => ({ ...c, message }))} /><Button title="Send" busy={busy} onPress={() => void send('request')} /></> : <Button title="Ask for a price" onPress={() => setAsking(true)} />}</Card>}
      <Button kind="alt" title="Save this plan" busy={busy} onPress={() => void send('save')} />
    </Screen>
  );
}
