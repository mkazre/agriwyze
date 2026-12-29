import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { Help, Told } from '@/help';
import { day, today, useFarm } from '@/lib/farm';
import { Button, C, Card, Field, Icon, Kpis, Note, num, Row, Screen, T, Tag } from '@/ui';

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
      <Kpis items={cycle.kpis} />
      {cycle.feeding && has('feeding') && <Button kind="alt" icon="book" title="Feeding plan" onPress={() => router.push({ pathname: '/feeding/[type]', params: { type: cycle.enterprise, cycle: String(id) } })} />}
      {jobs.length > 0 && <Card title="Next jobs" icon="calendar">{jobs.map(t => <View key={t.id} style={{ gap: 6 }}><Told bold about={`${t.title}. ${t.instructions ?? ''}`} cycle={id}>{t.title}</Told>{!!t.instructions && <T soft>{t.instructions}</T>}<Row><Tag mid tone={t.due_on < today() ? 'critical' : t.due_on === today() ? 'warning' : 'plain'}>{t.due_on === today() ? 'Today' : day(t.due_on)}</Tag><Button kind="alt" icon="check" title="Done" onPress={() => void save('task', { task_id: t.id })} /></Row></View>)}</Card>}
      {can('production') && has('records') && <Card title="Today's record" icon="check">
        <Row><T soft>Fill in what you know.</T><Help text="Daily record for this batch" cycle={id} /></Row>
        {message && <Note tone={message[0]}>{message[1]}</Note>}
        {cycle.fields.map(f => <Field key={f} label={LABELS[f] ?? f} keyboardType={f.startsWith('temp') ? 'numbers-and-punctuation' : 'decimal-pad'} value={v[f] ?? ''} onChangeText={t => setV(x => ({ ...x, [f]: t }))} />)}
        <Field label="Notes" value={v.notes ?? ''} onChangeText={t => setV(x => ({ ...x, notes: t }))} />
        <Button icon="check" title="Save record" onPress={() => void submit()} />
      </Card>}
      {can('doctor') && has('doctor') && <Button icon="camera" title="Scan with Doctor" onPress={() => router.push({ pathname: '/doctor', params: { cycle: String(id) } })} />}
    </Screen>
  );
}
