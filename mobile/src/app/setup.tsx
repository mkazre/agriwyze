import { useState } from 'react';
import { View } from 'react-native';
import { api, useFarm } from '@/lib/farm';
import { stepPlace } from '@/lib/places';
import { Button, C, Card, Choice, go, Icon, Note, Screen, T } from '@/ui';

export default function Setup() {
  const { farm, refresh } = useFarm();
  const [error, setError] = useState('');
  if (!farm) return <Screen><T soft>Loading your farm.</T></Screen>;
  const level = async (n: number) => { try { await api('journey', { json: { do: 'level', level: n } }); await refresh(); setError(''); } catch (e) { setError((e as Error).message); } };
  return (
    <Screen>
      <Card title={`${farm.setup.filter(s => s.done).length} of ${farm.setup.length} steps done`} icon="flag">
        {farm.setup.map(s => { const to = stepPlace(s.key, farm); return (
          <View key={s.key} style={{ flexDirection: 'row', gap: 12 }}>
            <View style={{ width: 28, height: 28, borderRadius: 14, marginTop: 1, alignItems: 'center', justifyContent: 'center', backgroundColor: s.done ? C.leaf : '#fff', borderWidth: 1.5, borderColor: s.done ? C.leaf : C.field }}>{s.done && <Icon name="check" size={16} color="#fff" />}</View>
            <View style={{ flex: 1, gap: 6 }}><T bold={!s.done} soft={s.done}>{s.title}</T>{!s.done && <><T soft>{s.why}</T>{to ? <Button kind="alt" title="Do it now" onPress={() => go(to)} /> : <T soft>Do this one in a browser, at {farm.farm.address}.</T>}</>}</View>
          </View>); })}
      </Card>
      <Button icon="flag" title={farm.toured ? 'Take the tour again' : 'Take the guided tour'} onPress={() => go('/tour')} />
      <Card title="How much do you want to see?">
        {error !== '' && <Note tone="critical">{error}</Note>}
        <Choice label="Tools" options={[[1, 'Only the basics'], [2, 'More tools'], [3, 'Everything']]} value={farm.user.level} onChange={n => void level(n)} />
        <T soft>With fewer tools, we still show you a new one when your records say it will help.</T>
      </Card>
    </Screen>
  );
}
