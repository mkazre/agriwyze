import { router } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { api, useFarm } from '@/lib/farm';
import { useMenu } from '@/lib/menu';
import { route } from '@/lib/pages';
import { stepPlace } from '@/lib/places';
import { Button, C, Card, go, Icon, Row, Screen, T, Tag } from '@/ui';

/** First the settings everything else needs, then one stop for each tool this person has. */
export default function Tour() {
  const { farm, refresh } = useFarm();
  // Carry on at the first setup step that is still open.
  const [at, setAt] = useState(() => { const must = farm?.setup.filter(s => s.must && stepPlace(s.key, farm)) ?? []; const open = must.findIndex(s => !s.done); return open < 0 ? must.length : open; });
  const menu = useMenu('farm');
  if (!farm || !menu) return <Screen><T soft>Loading your farm.</T></Screen>;
  const steps = farm.setup.filter(s => s.must && stepPlace(s.key, farm));
  const stops = [
    ...steps.map(s => ({ icon: 'flag', small: 'Set up first', title: s.title, body: s.why, to: stepPlace(s.key, farm)!, done: s.done as boolean | null })),
    { icon: 'sun', small: 'Your tools', title: 'Today', body: 'Start here each morning: warnings, reminders, jobs due and how each batch is doing.', to: '/', done: null },
    { icon: 'bell', small: 'Good to know', title: 'The small ? button', body: 'Every instruction has one. Tap it for a plain explanation. You can also ask Agriwyze AI, or send our team a ticket.', to: '', done: null },
    ...menu.flatMap(s => s.links.filter(l => l.ready && l.url !== '/admin').map(l => ({ icon: l.icon, small: s.name, title: l.name, body: l.about, to: route(l.url)!, done: null }))),
  ];
  const i = Math.min(at, stops.length - 1); const stop = stops[i]; const last = i === stops.length - 1;
  const finish = async () => { await api('journey', { json: { do: 'tour-done' } }).catch(() => undefined); void refresh(); router.dismissTo('/'); };
  return (
    <Screen>
      <View accessible accessibilityLabel={`Stop ${i + 1} of ${stops.length}`} style={{ height: 8, borderRadius: 8, backgroundColor: '#e4ebe6', overflow: 'hidden' }}><View style={{ height: 8, width: `${((i + 1) / stops.length) * 100}%`, backgroundColor: C.leaf }} /></View>
      <T soft>{i + 1} of {stops.length}. {stop.small}.</T>
      <Card key={i}>
        <View style={{ width: 64, height: 64, borderRadius: 20, backgroundColor: C.leafL, alignItems: 'center', justifyContent: 'center' }}><Icon name={stop.icon} size={32} color={C.leaf} /></View>
        <T big>{stop.title}</T><T>{stop.body}</T>
        {stop.done ? <Tag tone="good">Done</Tag> : stop.done === false ? <Button title="Do it now" onPress={() => go(stop.to)} /> : stop.to !== '' && stop.to !== '/' && <Button kind="alt" title="Take a look" onPress={() => go(stop.to)} />}
      </Card>
      <Row>{i > 0 && <Button kind="alt" title="Back" onPress={() => setAt(i - 1)} />}<Button kind={stop.done === false ? 'alt' : 'main'} title={last ? 'Finish' : stop.done === false ? 'Later' : 'Next'} onPress={() => (last ? void finish() : setAt(i + 1))} /></Row>
      {!last && <Button kind="alt" title="Stop the tour" onPress={() => router.dismissTo('/')} />}
    </Screen>
  );
}
