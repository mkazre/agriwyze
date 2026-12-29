import { router } from 'expo-router';
import { Pressable, View } from 'react-native';
import { today, useFarm } from '@/lib/farm';
import { Button, Card, Kpis, Note, Row, Screen, T, Tag } from '@/ui';

export default function Today() {
  const { farm, save, signOut, waiting } = useFarm();
  if (!farm) return <Screen><T soft>Loading your farm. The first time needs a connection.</T></Screen>;
  const now = today();
  return (
    <Screen>
      <T big>{farm.farm.name}</T>
      {farm.alerts.map(a => <Note key={a.id} tone={a.level === 'critical' ? 'critical' : 'warning'}>{a.title}{a.body ? `\n${a.body}` : ''}</Note>)}
      <Row><Button kind="gold" title="Find an animal" onPress={() => router.push('/animal')} /><Button kind="alt" title="Calculators" onPress={() => router.push('/tools')} /></Row>
      <Card title="Tasks">
        {farm.tasks.length === 0 && <T soft>Nothing due in the next two weeks.</T>}
        {farm.tasks.slice(0, 8).map(t => (
          <View key={t.id} style={{ gap: 6 }}>
            <T bold>{t.title}</T>{t.instructions && <T soft>{t.instructions}</T>}
            <Row><Tag tone={t.due_on < now ? 'critical' : t.due_on === now ? 'warning' : 'plain'}>{t.due_on < now ? `Late: ${t.due_on}` : t.due_on === now ? 'Today' : t.due_on}</Tag><Button kind="alt" title="Done" onPress={() => void save('task', { task_id: t.id })} /></Row>
          </View>
        ))}
      </Card>
      {farm.cycles.length === 0 && <Card title="Nothing is running yet"><T soft>Open the admin panel on a computer or browser and choose what you farm. It will appear here.</T></Card>}
      {farm.cycles.map(c => (
        <Pressable key={c.id} accessibilityRole="button" accessibilityLabel={`Open ${c.name}`} onPress={() => router.push(`/cycle/${c.id}`)}>
          <Card title={`${c.icon} ${c.name}`}><Kpis items={c.kpis.slice(0, 4)} /><T soft>Tap to add today’s record</T></Card>
        </Pressable>
      ))}
      <Button kind="alt" title={waiting ? 'Send saved work before signing out' : 'Sign out'} disabled={waiting > 0} onPress={() => void signOut()} />
    </Screen>
  );
}
