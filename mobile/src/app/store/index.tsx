import { useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useState } from 'react';
import { Image, Pressable, View } from 'react-native';
import { api, money } from '@/lib/farm';
import type { Product } from '@/lib/shop';
import { Button, C, Card, Choice, Field, go, Icon, Note, Row, Screen, T, Tag } from '@/ui';

type Page = { products: Product[]; next: number | null; categories: Record<string, string>; basket: number };

export default function Store() {
  const given = useLocalSearchParams<{ q?: string }>().q ?? '';
  const [q, setQ] = useState(given);
  const [asked, setAsked] = useState(given);
  const [category, setCategory] = useState('');
  const [page, setPage] = useState<Page | null>(null);
  const [open, setOpen] = useState(0);
  const [note, setNote] = useState<['good' | 'critical', string] | null>(null);
  const [busy, setBusy] = useState(0);
  const load = useCallback(async (n = 1) => {
    try {
      const r = await api<Page>(`store?page=${n}&q=${encodeURIComponent(asked)}&category=${category}`);
      setPage(p => (n > 1 && p ? { ...r, products: [...p.products, ...r.products] } : r));
      if (n === 1) setNote(x => (x?.[0] === 'critical' ? null : x));
    } catch (e) { setNote(['critical', (e as Error).message]); }
  }, [asked, category]);
  useFocusEffect(useCallback(() => { void load(); }, [load]));
  const add = async (p: Product) => {
    setBusy(p.id);
    try { await api('store/cart', { json: { product: p.id, quantity: 1 } }); setPage(x => x && { ...x, basket: x.basket + 1 }); setNote(['good', `${p.name} is in your basket.`]); } catch (e) { setNote(['critical', (e as Error).message]); }
    setBusy(0);
  };
  return (
    <Screen>
      <Row><Button icon="cart" title={`Basket${page?.basket ? ` (${page.basket})` : ''}`} onPress={() => go('/store/basket')} /><Button kind="alt" icon="truck" title="My orders" onPress={() => go('/store/orders')} /></Row>
      <Field label="Search" placeholder="Feed, medicine, equipment" value={q} onChangeText={setQ} returnKeyType="search" onSubmitEditing={() => setAsked(q.trim())} onBlur={() => setAsked(q.trim())} />
      {page && <Choice label="Show" options={[['', 'All'], ...Object.entries(page.categories)] as [string, string][]} value={category} onChange={setCategory} />}
      {note && <Note tone={note[0]}>{note[1]}</Note>}
      {page?.products.map(p => <Card key={p.id}>
        <Pressable accessibilityRole="button" accessibilityState={{ expanded: open === p.id }} onPress={() => setOpen(open === p.id ? 0 : p.id)} style={{ flexDirection: 'row', gap: 14, alignItems: 'center' }}>
          <View style={{ width: 72, height: 72, borderRadius: 14, backgroundColor: C.leafL, alignItems: 'center', justifyContent: 'center', overflow: 'hidden' }}>{p.image ? <Image source={{ uri: p.image }} style={{ width: 72, height: 72 }} /> : <Icon name={p.icon} size={30} color={C.leaf} />}</View>
          <View style={{ flex: 1, gap: 3 }}>{p.partner && <Tag>Paid partner</Tag>}<T bold>{p.name}</T><T soft>{[p.brand, p.pack].filter(Boolean).join(', ')}</T><T bold>{money(p.price)}{p.full_price > p.price ? `  (was ${money(p.full_price)})` : ''}</T></View>
        </Pressable>
        {open === p.id && <>{!!p.description && <T>{p.description}</T>}{p.prescription && <Note tone="warning">Needs a prescription from a vet.</Note>}{(p.withdrawal_days > 0 || p.milk_egg_withdrawal_days > 0) && <T soft>Waiting time: {p.withdrawal_days} days before meat, {p.milk_egg_withdrawal_days} days before milk or eggs.</T>}</>}
        {p.available === 0 ? <T soft>Out of stock.</T> : <Button kind="alt" icon="plus" title="Add to basket" busy={busy === p.id} onPress={() => void add(p)} />}
      </Card>)}
      {page?.products.length === 0 && <T soft>Nothing found. Try another word, or send us a help ticket and we will look for it.</T>}
      {page?.next && <Button kind="alt" title="Show more" onPress={() => void load(page.next!)} />}
      <T soft>Prices include tax. “Paid partner” means the supplier pays us to be shown first.</T>
    </Screen>
  );
}
