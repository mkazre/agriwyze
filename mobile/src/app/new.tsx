import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { api, today, useFarm } from '@/lib/farm';
import { Button, Card, Choice, Field, Note, num, Screen, T } from '@/ui';

type Kind = { key: string; name: string; icon: string; group: string; unit: string; crop: boolean; aged?: boolean; breeds?: string[]; suits?: 'good' | 'hard' | null };

export default function NewBatch() {
  const { refresh } = useFarm();
  const [kinds, setKinds] = useState<Kind[]>([]);
  const [group, setGroup] = useState('');
  const [key, setKey] = useState<string | null>(null);
  const [f, setF] = useState({ name: '', size: '', breed: '', age: '', on: today() });
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  useEffect(() => { api<{ types: Kind[] }>('enterprises').then(r => { setKinds(r.types); setGroup(r.types[0]?.group ?? ''); }).catch(e => setError((e as Error).message)); }, []);
  const kind = kinds.find(k => k.key === key);
  const start = async () => {
    const n = num(f.size);
    if (!kind) return;
    if (n === null || n <= 0) return setError(kind.crop ? 'Enter the size of the field.' : `Enter how many ${kind.unit}.`);
    if (!/^\d{4}-\d\d-\d\d$/.test(f.on)) return setError('Write the date as year-month-day, such as 2026-11-05.');
    setBusy(true); setError('');
    try {
      const c = await api<{ id: number }>('cycles', { json: { enterprise: kind.key, name: f.name.trim() || kind.name, started_on: f.on, breed_variety: f.breed.trim() || null, ...(kind.crop ? { hectares: n } : { quantity: Math.round(n), start_age: Math.round(num(f.age) ?? 0) }) } });
      await refresh();
      router.replace(`/cycle/${c.id}`);
    } catch (e) { setError((e as Error).message); }
    setBusy(false);
  };
  return (
    <Screen>
      {kinds.length > 0 && <Card title="What are you starting?"><Choice label="Group" options={[...new Set(kinds.map(k => k.group))].map(g => [g, g] as [string, string])} value={group} onChange={setGroup} /><Choice label="Kind" options={kinds.filter(k => k.group === group).map(k => [k.key, k.name] as [string, string])} value={key} onChange={setKey} /></Card>}
      {kinds.length === 0 && error === '' && <T soft>Loading what you can farm.</T>}
      {kind && <Card title={kind.name} icon={kind.icon}>
        <Field label={kind.crop ? 'Size of the field (hectares)' : `How many ${kind.unit}?`} keyboardType="decimal-pad" value={f.size} onChangeText={size => setF(x => ({ ...x, size }))} />
        <Field label="Give it a name" placeholder={kind.name} value={f.name} onChangeText={name => setF(x => ({ ...x, name }))} />
        <Field label="Start date" value={f.on} onChangeText={on => setF(x => ({ ...x, on }))} keyboardType="numbers-and-punctuation" />
        <Field label={kind.crop ? 'Variety, if you know it' : 'Breed, if you know it'} value={f.breed} onChangeText={breed => setF(x => ({ ...x, breed }))} />
        {(kind.breeds?.length ?? 0) > 0 && <Choice label="Common ones" options={kind.breeds!.map(b => [b, b] as [string, string])} value={f.breed} onChange={breed => setF(x => ({ ...x, breed }))} />}
        {kind.aged && <Field label="Age when they arrive, in days (0 for day-old)" keyboardType="number-pad" value={f.age} onChangeText={age => setF(x => ({ ...x, age }))} />}
        {kind.suits && <Note tone={kind.suits === 'good' ? 'good' : 'warning'}>{kind.suits === 'good' ? 'This suits your area.' : 'This is risky in your area. Start small, and plan for water.'}</Note>}
        <T soft>We plan its jobs, treatments and feeding from this date.</T>
      </Card>}
      {error !== '' && <Note tone="critical">{error}</Note>}
      {kind && <Button title="Start" busy={busy} onPress={() => void start()} />}
    </Screen>
  );
}
