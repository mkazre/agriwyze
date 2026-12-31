import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import { Help } from '@/help';
import { day, today, useFarm } from '@/lib/farm';
import { pageLink } from '@/lib/pages';
import { Button, C, Card, Field, go, Icon, Kpis, Note, num, Row, Screen, T } from '@/ui';
import { Job } from '@/ui-job';

const LABELS: Record<string, string> = { deaths: 'Deaths', culls: 'Culled or sold', feed_kg: 'Feed (kg)', water_l: 'Water (L)', eggs: 'Eggs', eggs_broken: 'Broken eggs', milk_l: 'Milk (L)', avg_weight_kg: 'Average weight (kg)', temp_min: 'Lowest temperature (°C)', temp_max: 'Highest temperature (°C)', rain_mm: 'Rain (mm)' };

export default function CycleScreen() {
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const { farm, save, can, has } = useFarm();
  const cycle = farm?.cycles.find(c => c.id === id);
  const [v, setV] = useState<Record<string, string>>({});
  const [message, setMessage] = useState<['good' | 'critical', string] | null>(null);
  if (!cycle) return <Screen><T soft>This cycle is not running any more.</T></Screen>;
  const age = Math.floor((Date.parse(today()) - Date.parse(cycle.started_on)) / 86400000) + 1;
  const jobs = farm!.tasks.filter(t => t.cycle_id === id).slice(0, 5);
  const submit = async () => {
    const data: Record<string, unknown> = { cycle_id: id, date: today() };
    for (const f of cycle.fields) {
      if (!v[f]?.trim()) continue;
      const n = num(v[f]);
      if (n === null) return setMessage(['critical', `Check the number for ${LABELS[f]}.`]);
      data[f] = n;
    }
    if (v.notes?.trim()) data.notes = v.notes.trim();
    if (Object.keys(data).length === 2) return setMessage(['critical', 'Fill in at least one box.']);
    await save('record', data);
    setV({}); setMessage(['good', "Saved. Saving again today updates today's record."]);
  };
  return (
    <Screen>
      <View style={{ flexDirection: 'row', gap: 14, alignItems: 'center' }}><View style={{ width: 56, height: 56, borderRadius: 18, backgroundColor: C.leafL, alignItems: 'center', justifyContent: 'center' }}><Icon name={cycle.icon} size={30} color={C.leaf} /></View><View style={{ flex: 1 }}><T big>{cycle.name}</T><T soft>{cycle.kind}, {cycle.quantity ? `${cycle.quantity.toLocaleString('en-US')} at the start` : `${cycle.hectares} ha`}. Day {age}.</T></View></View>
      {cycle.waits?.meat && <Note tone="warning">{`${cycle.doctor === 'plant' ? 'Do not harvest yet.' : 'Do not slaughter or sell for meat yet.'} The waiting time after a treatment ends on ${day(cycle.waits.meat)}.`}</Note>}
      {cycle.waits?.milk && <Note tone="warning">{`Do not use or sell the ${cycle.enterprise === 'dairy' ? 'milk' : 'eggs'} yet. The waiting time ends on ${day(cycle.waits.milk)}.`}</Note>}
      <Kpis items={cycle.kpis} />
      {cycle.feeding && has('feeding') && <Button kind="alt" icon="book" title="Feeding plan" onPress={() => router.push({ pathname: '/feeding/[type]', params: { type: cycle.enterprise, cycle: String(id) } })} />}
      {jobs.length > 0 && <Card title="Next jobs" icon="calendar">{jobs.map(t => <Job key={t.id} task={t} />)}{has('health') && can('production') && <Button kind="alt" icon="drop" title="Treatments and sprays" onPress={() => go('/health')} />}</Card>}
      {can('production') && has('records') && <Card title="Today's record" icon="check">
        <Row><T soft>Fill in what you know.</T><Help text="Daily record for this batch" cycle={id} /></Row>
        {message && <Note tone={message[0]}>{message[1]}</Note>}
        {cycle.fields.map(f => <View key={f} style={{ gap: 4 }}><Field label={LABELS[f] ?? f} keyboardType={f.startsWith('temp') ? 'numbers-and-punctuation' : 'decimal-pad'} value={v[f] ?? ''} onChangeText={t => setV(x => ({ ...x, [f]: t }))} />{cycle.expect?.[f] !== undefined && !v[f] && <Pressable accessibilityRole="button" hitSlop={10} onPress={() => setV(x => ({ ...x, [f]: String(cycle.expect![f]) }))}><T soft>{`Expected today: ${cycle.expect[f]}. Tap to fill in.`}</T></Pressable>}</View>)}
        <Field label="Notes" value={v.notes ?? ''} onChangeText={t => setV(x => ({ ...x, notes: t }))} />
        <Button icon="check" title="Save record" onPress={() => void submit()} />
      </Card>}
      <Button kind="alt" icon="chart" title="Growth, money and everything about it" onPress={() => go(pageLink(`/admin/cycles/${id}`))} />
      {can('doctor') && has('doctor') && <Button icon="camera" title="Scan with Doctor" onPress={() => router.push({ pathname: '/doctor', params: { cycle: String(id) } })} />}
    </Screen>
  );
}
