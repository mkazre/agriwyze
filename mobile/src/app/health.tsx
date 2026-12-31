import { useCallback, useEffect, useState } from 'react';
import { View } from 'react-native';
import { api, day, useFarm, type Score } from '@/lib/farm';
import { pageLink } from '@/lib/pages';
import { Button, C, Card, Choice, go, Note, Screen, T, Tag } from '@/ui';
import { Job, ScoreCard } from '@/ui-job';

type Item = { id: number; cycle_id: number; cycle: string; title: string; why: string; mode: string; state: 'on' | 'past'; rhythm: string; next: string | null; how: string };
type Buy = { name: string; amount: string | null; for: string; vet: boolean };
type Plan = { score: Score; items: Item[]; shopping: { buy: Buy[]; maybe: Buy[] } };

/** The whole programme. The jobs themselves are on the phone and work without signal. */
export default function Health() {
  const { farm, refresh } = useFarm();
  const [plan, setPlan] = useState<Plan | null>(null);
  const [error, setError] = useState('');
  const [cycle, setCycle] = useState(0);
  const [open, setOpen] = useState<number | null>(null);
  const load = useCallback(() => api<Plan>('health').then(p => { setPlan(p); setError(''); }).catch(e => setError((e as Error).message)), []);
  const tasks = farm?.tasks;
  useEffect(() => { void load(); }, [load, tasks]);
  const answer = async (id: number, what: 'past-done' | 'past-now') => {
    try { await api(`health/${id}`, { method: 'POST', json: { do: what } }); await refresh(); await load(); } catch (e) { setError((e as Error).message); }
  };
  const past = (plan?.items ?? []).filter(i => i.state === 'past');
  const mine = (id: number | null) => !cycle || id === cycle;
  const jobs = (tasks ?? []).filter(t => t.mode && mine(t.cycle_id));
  return (
    <Screen>
      <T soft>We wrote this for what you farm. Do each job on its day and tick it off.</T>
      {(farm?.cycles.length ?? 0) > 1 && <Choice label="Show" options={[[0, 'All'], ...farm!.cycles.map(c => [c.id, c.name] as [number, string])]} value={cycle} onChange={setCycle} />}
      {past.some(i => mine(i.cycle_id)) && <Card title="Did you already do these?" icon="drop"><T soft>They were due before you joined us. Ask the person you bought from if you are not sure.</T>{past.filter(i => mine(i.cycle_id)).map(i => <View key={i.id} style={{ gap: 8, borderTopWidth: 1, borderColor: C.line, paddingTop: 10 }}><T bold>{i.title}</T><T soft>{i.cycle}</T><Button title="Yes, done" onPress={() => void answer(i.id, 'past-done')} /><Button kind="alt" title="No, add it to today" onPress={() => void answer(i.id, 'past-now')} /></View>)}</Card>}
      <Card title="Now, and the next two weeks" icon="drop">{jobs.length === 0 && <T soft>{farm?.cycles.length ? 'Nothing due.' : 'Your list starts when you start a batch or a field.'}</T>}{jobs.map(t => <Job key={t.id} task={t} />)}</Card>
      {plan && <ScoreCard score={plan.score} />}
      {plan && plan.shopping.buy.length > 0 && <Card title="Have ready for 30 days" icon="cart">{plan.shopping.buy.map(b => <View key={b.name}><T bold>{b.name}</T><T soft>{b.amount ?? 'See the label'}, for {b.for}{b.vet ? '. Get it from a vet' : ''}</T></View>)}</Card>}
      {plan && <Card title="The whole programme" icon="calendar">{plan.items.filter(i => i.state === 'on' && mine(i.cycle_id)).map(i => <View key={i.id} style={{ gap: 6, borderTopWidth: 1, borderColor: C.line, paddingTop: 10 }}><T bold>{i.title}</T><T soft>{i.cycle}. {i.rhythm}.</T><Tag tone={i.next ? 'plain' : 'good'}>{i.next ? `Next: ${day(i.next)}` : 'Finished'}</Tag>{open === i.id && <><T>{i.why}</T>{i.how.split('\n').map(x => <T key={x}>{x}</T>)}</>}<Button kind="alt" title={open === i.id ? 'Close' : 'Why and how much'} onPress={() => setOpen(open === i.id ? null : i.id)} /></View>)}<Button kind="alt" icon="sliders" title="Add or change treatments" onPress={() => go(pageLink('/admin/health'))} /></Card>}
      {error !== '' && <Note tone="warning">{error} Your jobs above still work.</Note>}
      <Note tone="plain">The label on the bottle always wins. If it says something else than we do, follow the label.</Note>
    </Screen>
  );
}
