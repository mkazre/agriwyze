import { useEffect, useState } from 'react';
import { View } from 'react-native';
import { useLocalSearchParams } from 'expo-router';
import { TicketForm } from '@/help';
import { api, ApiError, useFarm, type Insight, type Score } from '@/lib/farm';
import { Button, C, Card, Choice, DataLink, Note, Screen, T, Tag } from '@/ui';
import { ScoreCard } from '@/ui-job';

type Report = { id: number; theme: string; date: string; body: { headline: string; summary: string; findings: { title: string; explanation: string; action: string; money_effect: string }[]; season: string; place: string; plan: { week: number; jobs: string[] }[]; days?: { date: string; job: string; for: string; why: string }[] } };
type Data = { themes: Record<string, [string, string]>; insights: Insight[]; score: Score; reports: Report[] };
const LEVEL = { critical: ['critical', 'Act now'], warning: ['warning', 'Watch'], good: ['good', 'Going well'], info: ['plain', 'Good to know'] } as const;

export default function Insights() {
  const { has, can } = useFarm();
  const [data, setData] = useState<Data | null>(null);
  const [theme, setTheme] = useState(String(useLocalSearchParams().theme ?? 'all'));
  const [open, setOpen] = useState<number | null>(null);
  const [busy, setBusy] = useState(false);
  const [offer, setOffer] = useState(false);
  const [error, setError] = useState('');
  useEffect(() => { api<Data>('insights').then(setData).catch(e => setError((e as Error).message)); }, []);
  const write = async () => {
    setBusy(true); setError(''); setOffer(false);
    try { const r = await api<Report>('insights', { json: { theme }, timeout: 300000 }); setData(d => d && { ...d, reports: [r, ...d.reports] }); setOpen(r.id); } catch (e) { setError((e as Error).message); setOffer(e instanceof ApiError && e.ticket); }
    setBusy(false);
  };
  if (!data) return <Screen>{error ? <Note tone="warning">{error}</Note> : <T soft>Reading your records.</T>}</Screen>;
  const themes = Object.entries(data.themes);
  const list = data.insights.filter(x => theme === 'all' || x.theme === theme);
  return (
    <Screen>
      <Choice label="About" options={[['all', 'Everything'], ...themes.filter(([k]) => k !== 'money' || can('finance')).map(([k, [n]]) => [k, n] as [string, string])]} value={theme} onChange={setTheme} />
      <ScoreCard score={data.score} />
      {list.length === 0 && <Card><T soft>Nothing to report here yet. Save a record each day, and insights appear.</T></Card>}
      {list.map((x, i) => <Card key={`${i}${x.title}`}><Tag tone={LEVEL[x.level][0]}>{LEVEL[x.level][1]}</Tag><T bold>{x.title}</T><T>{x.why}</T><T bold>What to do</T><T>{x.do}</T></Card>)}
      {error !== '' && <Note tone="critical">{error}</Note>}
      {offer && <TicketForm />}
      {has('insights.ai') && <Card title="A full report by Agriwyze AI" icon="star"><T soft>It writes what goes well, what costs you money, and a plan for four weeks.</T><Button title={busy ? 'Reading your records' : 'Write my report'} busy={busy} onPress={() => void write()} /><DataLink /></Card>}
      {data.reports.map(r => <Card key={r.id} title={r.body.headline}><T soft>{r.date}</T><T>{r.body.summary}</T>{open === r.id && <>{r.body.findings.map(f => <View key={f.title} style={{ gap: 4, borderTopWidth: 1, borderColor: C.line, paddingTop: 10 }}><T bold>{f.title}</T><T>{f.explanation}</T><T>What to do: {f.action}</T>{!!f.money_effect && <T soft>{f.money_effect}</T>}</View>)}{!!r.body.season && <T>{r.body.season}</T>}{!!r.body.place && <T>{r.body.place}</T>}{r.body.days?.map(d => <View key={d.date + d.job}><T bold>{`${d.date}: ${d.job}`}</T><T soft>{`${d.for}. ${d.why}`}</T></View>)}{r.body.plan.map(w => <View key={w.week}><T bold>Week {w.week}</T>{w.jobs.map(j => <T key={j}>• {j}</T>)}</View>)}</>}<Button kind="alt" title={open === r.id ? 'Close' : 'Read it'} onPress={() => setOpen(open === r.id ? null : r.id)} /></Card>)}
    </Screen>
  );
}
