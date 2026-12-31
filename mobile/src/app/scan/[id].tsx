import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { ActivityIndicator, View } from 'react-native';
import { pageLink } from '@/lib/pages';
import { AskAi, Help, Told } from '@/help';
import { api, useFarm } from '@/lib/farm';
import type { Scan } from '@/lib/scan';
import { Button, C, Card, Field, go, Note, num, Ring, Row, Screen, T, Tag } from '@/ui';

const List = ({ title, items, explain }: { title: string; items: string[]; explain?: boolean }) => items.length ? <View style={{ gap: explain ? 8 : 4 }}><T bold>{title}</T>{items.map((x, i) => explain ? <Told key={i} about={x}>{`${i + 1}. ${x}`}</Told> : <T key={i}>{i + 1}. {x}</T>)}</View> : null;

type Treatment = NonNullable<Scan['result']>['treatments'][number];
function Treat({ t, first, scan }: { t: Treatment; first: boolean; scan: Scan }) {
  const { refresh } = useFarm();
  const [open, setOpen] = useState(false);
  const [heads, setHeads] = useState(String(scan.treat?.heads ?? ''));
  const [kg, setKg] = useState(String(scan.treat?.kg ?? ''));
  const [said, setSaid] = useState<['good' | 'critical', string] | null>(null);
  const [busy, setBusy] = useState(false);
  const start = async () => {
    const n = num(heads); const w = num(kg);
    if (!scan.treat!.crop && (!n || n < 1)) return setSaid(['critical', 'Enter how many animals you treat.']);
    setBusy(true);
    try { const r = await api<{ message: string }>(`scans/${scan.id}/treat`, { json: { medicine: t.medicine, ...(scan.treat!.crop ? {} : { heads: Math.round(n!), kg: w }) } }); setSaid(['good', r.message]); setOpen(false); void refresh(); } catch (e) { setSaid(['critical', (e as Error).message]); }
    setBusy(false);
  };
  return (
    <View style={{ gap: 8, borderTopWidth: 1, borderColor: C.line, paddingTop: 12 }}>
      <T bold>{t.name}</T><Row>{first && <Tag tone="good">Try this first</Tag>}{t.needs_vet && <Tag tone="warning">Get it from a vet</Tag>}</Row>
      <T soft>Contains: {t.active_ingredient}</T><T>{t.how}</T>
      {!!t.dose && <><T bold>Dose</T><Told about={`Dose: ${t.dose}`}>{`${t.dose}. ${(t.days ?? 1) > 1 ? `${t.days} days in a row.` : 'One time.'}`}</Told>{t.table?.map(([a, b]) => <T key={a} soft>{a}: {b}</T>)}{!!t.give && <T>{t.give}</T>}{!!t.note && <T>{t.note[0].toUpperCase() + t.note.slice(1)}.</T>}{!!t.care && <T>Take care: {t.care}</T>}</>}
      {!!t.withdrawal && <Told about={`Waiting time before you sell: ${t.withdrawal}`}>{t.withdrawal}</Told>}
      {said && <Note tone={said[0]}>{said[1]}</Note>}
      {!!scan.treat && !!t.dose && !!t.medicine && said?.[0] !== 'good' && (open ? <>{!scan.treat.crop && <><Field label="How many animals?" keyboardType="number-pad" value={heads} onChangeText={setHeads} /><Field label="Weight of one (kg)" keyboardType="decimal-pad" value={kg} onChangeText={setKg} /></>}<Button title="Start this treatment" busy={busy} onPress={() => void start()} /></> : <Button kind="alt" title="I am giving this. Remind me" onPress={() => setOpen(true)} />)}
    </View>
  );
}

export default function ScanScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const [scan, setScan] = useState<Scan | null>(null);
  const [error, setError] = useState('');
  const { has } = useFarm();
  useEffect(() => {
    let live = true;
    let timer: ReturnType<typeof setTimeout> | undefined;
    const load = async () => {
      let again = true;
      try {
        const s = await api<Scan>(`scans/${id}`);
        if (!live) return;
        setScan(s); setError('');
        again = s.status === 'queued' || s.status === 'running';
      } catch (e) { if (live) setError((e as Error).message); }
      if (live && again) timer = setTimeout(() => void load(), 4000);
    };
    void load();
    return () => { live = false; clearTimeout(timer); };
  }, [id]);

  const r = scan?.result;
  if (scan?.status === 'failed') return <Screen><Note tone="critical">{scan.error}</Note><Button title="Scan again" onPress={() => router.back()} /></Screen>;
  if (!r) return <Screen>{error !== '' && <Note tone="warning">{error} Still trying.</Note>}<Card title="Examining your photos"><ActivityIndicator color={C.leaf} /><T soft>This usually takes under two minutes. You can leave this screen; the result will be in your scans.</T></Card></Screen>;
  return (
    <Screen>
      {r.notifiable && <Note tone="critical">This may be a disease you must report by law. Do not move, sell or slaughter. Isolate, and call the state veterinary or plant health office now.</Note>}
      {r.image_quality === 'retake' && <Note tone="warning">Better photos needed. {r.retake_advice}</Note>}
      <Card>
        <View style={{ flexDirection: 'row', gap: 16, alignItems: 'center' }}><Ring value={r.confidence} /><View style={{ flex: 1, gap: 4 }}><T soft>Most likely</T><T big>{r.diagnosis}</T></View></View>
        <View style={{ flexDirection: 'row', gap: 10, alignItems: 'flex-start' }}><View style={{ flex: 1 }}><T>{r.confidence >= 75 ? 'The photos and your records fit this well.' : r.confidence >= 50 ? 'This fits, but check “It could also be” before you spend money.' : 'The Doctor is not sure. Take new photos, or ask someone to look.'}</T></View><Help text={`Confidence: how sure the Doctor is. ${r.confidence}% sure it is ${r.diagnosis}.`} /></View>
        <Row><Tag tone={r.urgency === 'emergency' || r.urgency === 'today' ? 'critical' : r.urgency === 'this_week' ? 'warning' : 'good'}>{{ emergency: 'Emergency, act now', today: 'Act today', this_week: 'Act this week', monitor: 'Watch it' }[r.urgency]}</Tag><Tag>Severity: {r.severity}</Tag>{r.contagious && <Tag tone="warning">Spreads to others</Tag>}{scan.review_status !== 'unreviewed' && <Tag tone="good">Checked: {scan.confirmed_diagnosis ?? 'confirmed'}</Tag>}</Row>
      </Card>
      {r.call_professional && <Note tone="warning">Call a vet or agronomist about this one.</Note>}
      <Card title="What to do"><List title="In the next hour" items={r.actions_now} explain /><List title="Today" items={r.actions_today} explain /><List title="This week" items={r.actions_week} explain /></Card>
      <Card title="Why"><T>{r.explanation}</T><List title="Seen in the photos" items={r.observed} />{r.progress !== '' && <T>Since last scan: {r.progress}</T>}<T>To be sure: {r.confirm_with}</T></Card>
      {r.treatments.length > 0 && <Card title="Treatment, with the dose" icon="drop">{r.treatments.map((t, i) => <Treat key={t.name} t={t} first={i === 0 && r.treatments.length > 1} scan={scan} />)}<Note tone="plain">The label on the bottle always wins. If it says something else, follow the label.</Note></Card>}
      {r.alternatives.length > 0 && <Card title="It could also be">{r.alternatives.map(a => <View key={a.name}><T bold>{a.name}</T><T soft>{a.how_to_tell}</T></View>)}</Card>}
      <Card title="Money, people and prevention">{r.money_impact !== '' && <T>{r.money_impact}</T>}{r.human_risk !== '' && <Note tone="warning">Risk to people: {r.human_risk}</Note>}<List title="Prevention" items={r.prevention} /><List title="Answer these next time" items={r.questions} /></Card>
      {has('store') && r.treatments.length > 0 && <Button kind="alt" icon="store" title="Look for treatments in our store" onPress={() => go(pageLink(`/admin/store?q=${encodeURIComponent(r.treatments[0].active_ingredient)}`))} />}
      <AskAi about={`Doctor result: ${r.diagnosis}. ${r.explanation}`} />
      <Button kind="alt" icon="check" title={scan.review_status === 'unreviewed' ? 'Vet or agronomist: check this result' : 'The full report and its check'} onPress={() => go(pageLink(`/admin/doctor/${scan.id}`))} />
      <Button title="Follow-up scan" onPress={() => router.push({ pathname: '/doctor', params: { previous: String(scan.id) } })} />
    </Screen>
  );
}
