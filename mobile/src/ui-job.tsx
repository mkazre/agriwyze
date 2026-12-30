import { useState } from 'react';
import { View } from 'react-native';
import { Told } from '@/help';
import { day, today, useFarm, type Score, type Task } from '@/lib/farm';
import { Button, C, Card, Choice, Field, go, Ring, Row, T, Tag } from '@/ui';

/** One job: what, how, how much, and one tap to tick it off. */
export function Job({ task: t }: { task: Task }) {
  const { farm, save, can, has } = useFarm();
  const now = today();
  const check = t.mode === 'check';
  const planned = !!t.mode;
  const [how, setHow] = useState(false);
  const [more, setMore] = useState(false);
  const [use, setUse] = useState(t.uses?.[0]?.key ?? null);
  const [product, setProduct] = useState('');
  const done = (data: Record<string, unknown> = {}) => void save('task', { task_id: t.id, ...data });
  const lines = (t.instructions ?? '').split('\n').filter(Boolean);
  const name = farm?.cycles.find(c => c.id === t.cycle_id)?.name;
  return (
    <View style={{ gap: 8, borderTopWidth: 1, borderColor: C.line, paddingTop: 12 }}>
      <Told bold about={`${t.title}. ${lines[0] ?? ''}`} cycle={t.cycle_id ?? undefined}>{t.title}</Told>
      {!!name && <T soft>{name}{t.uses?.[0] && !check ? `: ${t.uses[0].name.toLowerCase()}` : ''}</T>}
      {!!t.when && <T soft>{t.when}</T>}
      {t.sky && <Tag tone="plain">From the forecast</Tag>}
      {how && lines.map(x => <T key={x}>{x}</T>)}
      <Row>
        <Tag mid tone={t.due_on < now ? 'critical' : t.due_on === now ? 'warning' : 'plain'}>{t.due_on < now ? `Late: ${day(t.due_on)}` : t.due_on === now ? 'Today' : day(t.due_on)}</Tag>
        {can('production') && <Button kind={t.due_on <= now ? 'main' : 'alt'} icon="check" title={check ? 'Looked, all fine' : 'Done'} label={`${check ? 'Looked, all fine' : 'Done'}: ${t.title}`} onPress={() => done(planned ? { outcome: check ? 'clear' : 'done' } : {})} />}
        {lines.length > 0 && <Button kind="alt" title={how ? 'Close' : check ? 'What to look for' : 'How'} onPress={() => setHow(!how)} />}
        {planned && can('production') && <Button kind="alt" title={check ? 'I found it' : 'Other'} onPress={() => setMore(!more)} />}
      </Row>
      {more && <View style={{ gap: 10, backgroundColor: C.bg, borderRadius: 14, padding: 12 }}>
        {(t.uses?.length ?? 0) > 0 && <Choice label="What did you give?" options={t.uses!.map(u => [u.key, u.name] as [string, string])} value={use} onChange={setUse} />}
        {(t.uses?.length ?? 0) > 0 && <><Field label="Name on the bottle, if it is different" value={product} onChangeText={setProduct} /><Button icon="check" title="I treated them" onPress={() => done({ outcome: 'done', use, ...(product.trim() ? { product: product.trim() } : {}) })} /></>}
        {check && can('doctor') && has('doctor') && <Button kind="alt" icon="camera" title="Not sure? Ask the Doctor" onPress={() => go(`/doctor?cycle=${t.cycle_id}`)} />}
        <Button kind="alt" title="Skip it this time" onPress={() => done({ outcome: 'skipped' })} />
      </View>}
    </View>
  );
}

export function ScoreCard({ score: s }: { score: Score }) {
  if (s.percent === null && s.streak < 2) return null;
  const p = s.percent ?? 100;
  return (
    <Card>
      <View style={{ flexDirection: 'row', gap: 16, alignItems: 'center' }}>{s.percent !== null && <Ring value={p} size={96} word="on time" />}<View style={{ flex: 1, gap: 6 }}><T bold>{s.percent === null ? 'Your programme is ready' : p >= 80 ? 'You are following the programme' : p >= 50 ? 'Close. Catch up on the late jobs' : 'Start with the late jobs'}</T><T soft>{s.due ? `${s.done} of ${s.due} jobs on time in 30 days.` : 'Your first jobs are coming up.'}{s.late ? ` ${s.late} late now.` : ''}</T>{s.streak > 1 && <Tag tone="good">{`${s.streak} days of records in a row`}</Tag>}</View></View>
    </Card>
  );
}
