import { router } from 'expo-router';
import * as Linking from 'expo-linking';
import { useCallback, useEffect, useState } from 'react';
import { View } from 'react-native';
import { api, money, useFarm } from '@/lib/farm';
import { photoPart } from '@/lib/photo';
import { pickPhotos } from '@/lib/pick';
import type { Basket } from '@/lib/shop';
import { Button, C, Card, Field, Icon, Note, Row, Screen, T } from '@/ui';

export default function BasketScreen() {
  const { farm, can } = useFarm();
  const [b, setB] = useState<Basket | null>(null);
  const [f, setF] = useState({ contact_name: farm?.user.name ?? '', phone: '', address: [farm?.farm.street, farm?.farm.region].filter(Boolean).join(', ') });
  const [script, setScript] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  useEffect(() => { api<Basket>('store/cart').then(setB).catch(e => setError((e as Error).message)); }, []);
  const put = useCallback(async (product: number, quantity: number) => {
    setBusy(true); setError('');
    try { setB(await api<Basket>('store/cart', { json: { product, quantity, set: true } })); } catch (e) { setError((e as Error).message); }
    setBusy(false);
  }, []);
  const order = async () => {
    setBusy(true); setError('');
    try {
      const form = new FormData();
      for (const [k, v] of Object.entries(f)) form.append(k, v.trim());
      if (script) form.append('prescription', await photoPart(script), 'prescription.jpg');
      const r = await api<{ number: string; pay: string }>('store/orders', { form, timeout: 120000 });
      router.replace('/store/orders');
      // Our own payment page.
      void Linking.openURL(r.pay);
    } catch (e) { setError((e as Error).message); }
    setBusy(false);
  };
  if (!b) return <Screen>{error ? <Note tone="warning">{error}</Note> : <T soft>Loading your basket.</T>}</Screen>;
  if (!b.lines.length) return <Screen><T>Your basket is empty.</T><Button title="Go to the store" onPress={() => router.back()} /></Screen>;
  const buyer = can('stock') || can('settings');
  return (
    <Screen>
      {error !== '' && <Note tone="critical">{error}</Note>}
      <Card title="Your basket" icon="cart">
        {b.lines.map(l => <View key={l.product} style={{ gap: 8, borderTopWidth: 1, borderColor: C.line, paddingTop: 10 }}>
          <View style={{ flexDirection: 'row', gap: 10 }}><Icon name={l.icon} color={C.leaf} /><View style={{ flex: 1 }}><T bold>{l.name}</T><T soft>{l.pack}</T></View><T bold>{money(l.total)}</T></View>
          <Row><Button kind="alt" title="−" label={`One ${l.name} less`} disabled={busy} onPress={() => void put(l.product, l.quantity - 1)} /><T bold>{l.quantity}</T><Button kind="alt" title="+" label={`One ${l.name} more`} disabled={busy} onPress={() => void put(l.product, l.quantity + 1)} /></Row>
        </View>)}
      </Card>
      <Card>{b.discount > 0 && <T>You save {money(b.discount)}</T>}<T>Tax: {money(b.tax)}</T><T big>Total {money(b.total)}</T></Card>
      {buyer ? <Card title="Where do we deliver?" icon="truck">
        <Field label="Name" value={f.contact_name} onChangeText={v => setF(x => ({ ...x, contact_name: v }))} />
        <Field label="Phone" keyboardType="phone-pad" autoComplete="tel" value={f.phone} onChangeText={v => setF(x => ({ ...x, phone: v }))} />
        <Field label="Address or directions" multiline value={f.address} onChangeText={v => setF(x => ({ ...x, address: v }))} />
        {b.prescription && <><Note tone="warning">Something in your basket needs a prescription. Add a photo of it.</Note><Button kind="alt" icon="camera" title={script ? 'Prescription added. Change it' : 'Photograph the prescription'} onPress={() => void pickPhotos(true, 1).then(p => p[0] && setScript(p[0]), e => setError((e as Error).message))} /></>}
        <Button title="Place the order and pay" busy={busy} disabled={!f.contact_name.trim() || !f.phone.trim() || !f.address.trim() || (b.prescription && !script)} onPress={() => void order()} />
      </Card> : <Note tone="warning">Ask the farm owner to place this order. The basket is shared.</Note>}
    </Screen>
  );
}
