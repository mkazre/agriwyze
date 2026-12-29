import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { ActivityIndicator, View } from 'react-native';
import { api } from '@/lib/farm';
import type { Scan } from '@/lib/scan';
import { Button, C, Card, Note, Row, Screen, T, Tag } from '@/ui';

const List = ({ title, items }: { title: string; items: string[] }) => items.length ? <View style={{ gap: 4 }}><T bold>{title}</T>{items.map((x, i) => <T key={i}>{i + 1}. {x}</T>)}</View> : null;

export default function ScanScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const [scan, setScan] = useState<Scan | null>(null);
  const [error, setError] = useState('');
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
      <T big>{r.diagnosis}</T>
      <Row><Tag tone={r.confidence >= 70 ? 'good' : 'warning'}>{r.confidence}% sure</Tag><Tag>Severity: {r.severity}</Tag><Tag tone={r.urgency === 'emergency' || r.urgency === 'today' ? 'critical' : 'plain'}>{{ emergency: 'Emergency', today: 'Act today', this_week: 'Act this week', monitor: 'Monitor' }[r.urgency]}</Tag>{r.contagious && <Tag tone="warning">Spreads</Tag>}{scan.review_status !== 'unreviewed' && <Tag tone="good">Checked: {scan.confirmed_diagnosis ?? 'confirmed'}</Tag>}</Row>
      {r.call_professional && <Note tone="warning">Call a vet or agronomist about this one.</Note>}
      <Card title="What to do"><List title="In the next hour" items={r.actions_now} /><List title="Today" items={r.actions_today} /><List title="This week" items={r.actions_week} /></Card>
      <Card title="Why"><T>{r.explanation}</T><List title="Seen in the photos" items={r.observed} />{r.progress !== '' && <T>Since last scan: {r.progress}</T>}<T>To be sure: {r.confirm_with}</T></Card>
      {r.treatments.length > 0 && <Card title="Treatment options">{r.treatments.map(t => <View key={t.name} style={{ gap: 4 }}><T bold>{t.name}</T><T soft>{t.active_ingredient}</T><T>{t.how}</T><T soft>Withdrawal: {t.withdrawal}. Cost: {t.relative_cost}.{t.needs_vet ? ' A vet must prescribe this.' : ''}</T></View>)}</Card>}
      {r.alternatives.length > 0 && <Card title="It could also be">{r.alternatives.map(a => <View key={a.name}><T bold>{a.name}</T><T soft>{a.how_to_tell}</T></View>)}</Card>}
      <Card title="Money, people and prevention">{r.money_impact !== '' && <T>{r.money_impact}</T>}{r.human_risk !== '' && <Note tone="warning">Risk to people: {r.human_risk}</Note>}<List title="Prevention" items={r.prevention} /><List title="Answer these next time" items={r.questions} /></Card>
      <Button title="Follow-up scan" onPress={() => router.push({ pathname: '/doctor', params: { previous: String(scan.id) } })} />
    </Screen>
  );
}
