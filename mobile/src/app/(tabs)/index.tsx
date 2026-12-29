import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, View } from 'react-native';
import { today, useFarm } from '@/lib/farm';
import * as notify from '@/lib/notify';
import { Button, C, Card, Icon, Kpis, Note, Row, Screen, T, Tag } from '@/ui';

export default function Today() {
  const { farm, save, signOut, waiting } = useFarm();
  const [alarms, setAlarms] = useState(true);
  const [blocked, setBlocked] = useState(false);
  useEffect(() => { if (notify.supported) void notify.isOn().then(setAlarms); }, []);
  if (!farm) return <Screen><T soft>Loading your farm. The first time needs a connection.</T></Screen>;
  const now = today();
  // An older saved copy on the phone may not have these yet.
  const reminders = (farm.reminders ?? []).filter(r => r.date === now);
  const turnOn = async () => { const ok = await notify.turnOn(); setAlarms(ok); setBlocked(!ok); if (ok) await notify.schedule(farm.reminders ?? []); };
  return (
    <Screen>
      <T big>{farm.farm.name}</T>
      {farm.alerts.map(a => <Note key={a.id} tone={a.level === 'critical' ? 'critical' : 'warning'}>{a.title}{a.body ? `\n${a.body}` : ''}</Note>)}
      <Row><Button kind="lime" icon="scan" title="Find an animal" onPress={() => router.push('/animal')} /><Button kind="alt" icon="calc" title="Calculators" onPress={() => router.push('/tools')} /></Row>
      <Card title="Reminders today" icon="bell">
        {!alarms && <Button icon="bell" title="Ring my phone for reminders" onPress={() => void turnOn()} />}
        {blocked && <Note tone="warning">Allow notifications for this app in your phone settings.</Note>}
        {reminders.length === 0 && <T soft>None today. Save a feeding plan to get feeding times here.</T>}
        {reminders.map(r => <View key={r.id} style={{ gap: 6 }}><T bold={!r.done} soft={r.done}>{r.time}  {r.title}</T>{!r.done && r.details && <T soft>{r.details}</T>}{r.done ? <Tag tone="good">Done</Tag> : <Row><Button kind="alt" icon="check" title="Done" onPress={() => void save('reminder', { reminder_id: r.id, date: r.date })} /></Row>}</View>)}
      </Card>
      {farm.season && farm.season.jobs.length > 0 && <Card title={`${farm.season.title}: ${farm.season.name.toLowerCase()}`} icon="calendar"><T soft>{farm.season.weather}</T>{farm.season.jobs.map(j => <View key={j.title}><T bold>{j.title}</T><T soft>{j.why}</T></View>)}</Card>}
      <Card title="Tasks" icon="check">
        {farm.tasks.length === 0 && <T soft>Nothing due in the next two weeks.</T>}
        {farm.tasks.slice(0, 8).map(t => (
          <View key={t.id} style={{ gap: 6 }}>
            <T bold>{t.title}</T>{t.instructions && <T soft>{t.instructions}</T>}
            <Row><Tag tone={t.due_on < now ? 'critical' : t.due_on === now ? 'warning' : 'plain'}>{t.due_on < now ? `Late: ${t.due_on}` : t.due_on === now ? 'Today' : t.due_on}</Tag><Button kind="alt" icon="check" title="Done" onPress={() => void save('task', { task_id: t.id })} /></Row>
          </View>
        ))}
      </Card>
      {farm.cycles.length === 0 && <Card title="Nothing is running yet"><T soft>Open the admin panel on a computer or browser and choose what you farm. It will appear here.</T></Card>}
      {farm.cycles.map(c => (
        <Pressable key={c.id} accessibilityRole="button" accessibilityLabel={`Open ${c.name}`} onPress={() => router.push(`/cycle/${c.id}`)}>
          <Card title={c.name} icon={c.icon}><Kpis items={c.kpis.slice(0, 4)} /><Row><T soft>Tap to add today’s record</T><Icon name="arrow" size={18} color={C.soft} /></Row></Card>
        </Pressable>
      ))}
      <Button kind="alt" title={waiting ? 'Send saved work before signing out' : 'Sign out'} disabled={waiting > 0} onPress={() => void signOut()} />
    </Screen>
  );
}
