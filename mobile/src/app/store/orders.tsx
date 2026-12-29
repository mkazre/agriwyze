import { useFocusEffect } from 'expo-router';
import * as Linking from 'expo-linking';
import { useCallback, useState } from 'react';
import { api, day, money } from '@/lib/farm';
import type { Order } from '@/lib/shop';
import { Button, Card, Note, Screen, T, Tag } from '@/ui';

export default function Orders() {
  const [list, setList] = useState<Order[] | null>(null);
  const [error, setError] = useState('');
  useFocusEffect(useCallback(() => { api<{ orders: Order[] }>('store/orders').then(r => { setList(r.orders); setError(''); }).catch(e => setError((e as Error).message)); }, []));
  return (
    <Screen>
      {error !== '' && <Note tone="warning">{error}</Note>}
      {!list && !error && <T soft>Loading your orders.</T>}
      {list?.length === 0 && <T soft>No orders yet.</T>}
      {list?.map(o => <Card key={o.number} title={`Order ${o.number}`} icon="truck">
        <Tag tone={o.status === 'delivered' ? 'good' : o.status === 'placed' ? 'warning' : 'plain'}>{o.label}</Tag>
        {o.items.map(i => <T key={i}>{i}</T>)}
        <T bold>{money(o.total)}, {day(o.date)}</T>
        {o.tracking && <T soft>Tracking: {o.tracking}</T>}
        {o.pay && <Button title="Pay now" onPress={() => void Linking.openURL(o.pay!)} />}
      </Card>)}
    </Screen>
  );
}
