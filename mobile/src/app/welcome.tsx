import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { View } from 'react-native';
import { api, useFarm } from '@/lib/farm';
import { Button, Card, Choice, Field, go, Note, num, Screen, T } from '@/ui';

type Kind = { key: string; name: string; icon: string; group: string; unit: string; crop: boolean; aged?: boolean };

/** The first questions. The answers decide what the farmer sees, and how it is explained. */
export default function Welcome() {
  const { farm, refresh } = useFarm();
  const first = !farm?.farm.onboarded;
  const [kinds, setKinds] = useState<Kind[]>([]);
  const [purpose, setPurpose] = useState(farm?.farm.purpose ?? 'both');
  const [experience, setExperience] = useState(farm?.farm.experience ?? 'new');
  const [region, setRegion] = useState(farm?.farm.region ?? '');
  const [size, setSize] = useState('');
  const [ages, setAges] = useState<Record<string, string>>({});
  const [mine, setMine] = useState<Record<string, string>>({});
  const [group, setGroup] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  useEffect(() => { api<{ types: Kind[] }>('enterprises').then(r => { setKinds(r.types); setGroup(r.types[0]?.group ?? ''); }).catch(e => setError((e as Error).message)); }, []);

  const save = async () => {
    const hectares = size.trim() ? num(size) : null;
    if (size.trim() && hectares === null) return setError('Check the size of the farm.');
    const running: Record<string, number> = {};
    for (const [k, v] of Object.entries(mine)) {
      if (!v.trim()) continue;
      const n = num(v);
      if (n === null || n < 0) return setError(`Check the number for ${kinds.find(x => x.key === k)?.name}.`);
      running[k] = n;
    }
    const age: Record<string, number> = {};
    for (const [k, v] of Object.entries(ages)) if (k in mine && num(v) !== null) age[k] = Math.max(0, Math.round(num(v)!));
    setBusy(true); setError('');
    try {
      await api('welcome', { json: { purpose, experience, region: region.trim(), hectares, ...(Object.keys(mine).length ? { enterprises: Object.keys(mine), running, age } : {}) } });
      await refresh();
      if (first) router.replace('/tour'); else router.back();
    } catch (e) { setError((e as Error).message); }
    setBusy(false);
  };
  const toggle = (k: string) => setMine(m => { const next = { ...m }; if (k in next) delete next[k]; else next[k] = ''; return next; });

  return (
    <Screen>
      <T big>{first ? 'Welcome. Let us set up your farm.' : 'About your farm'}</T>
      <T soft>About two minutes. You can change every answer later.</T>
      <Card><Choice label="Who do you farm for?" options={[['home', 'My family'], ['market', 'A business'], ['both', 'Both']]} value={purpose} onChange={setPurpose} /><T soft>{purpose === 'home' ? 'We leave out business words and show ways to spend less.' : purpose === 'market' ? 'Profit, invoices and buyers come first.' : 'Food at home, and the rest to sell.'}</T></Card>
      <Card><Choice label="How much farming have you done?" options={[['new', 'I am starting out'], ['experienced', 'I have done this for years']]} value={experience} onChange={setExperience} /><T soft>{experience === 'new' ? 'You begin with a few simple tools. When your records show you are ready for another, we show you.' : 'You see every tool now. We only point out useful ones you have not opened.'}</T></Card>
      <Card><Field label="District or region" placeholder="Goromonzi" value={region} onChangeText={setRegion} /><Field label={first ? 'Size in hectares, if you know it' : 'New size in hectares, or leave empty to keep it'} keyboardType="decimal-pad" value={size} onChangeText={setSize} /><T soft>A football field is about 0.7 of a hectare. A back yard is about 0.05.</T></Card>
      {kinds.length > 0 && <Card title="What do you farm, or want to start with?">
        <Choice label="Group" options={[...new Set(kinds.map(k => k.group))].map(g => [g, g] as [string, string])} value={group} onChange={setGroup} />
        <Choice label="Tap all that fit" options={kinds.filter(k => k.group === group).map(k => [k.key, k.name] as [string, string])} value={null} many={Object.keys(mine)} onChange={toggle} />
        {Object.keys(mine).length > 0 && <View style={{ gap: 12 }}><T soft>If you already have some, type how many. We work out what is due next. Leave it empty if you only plan to start.</T>{kinds.filter(k => k.key in mine).map(k => <View key={k.key} style={{ gap: 6 }}><Field label={`${k.name} (${k.crop ? 'hectares' : k.unit})`} keyboardType="decimal-pad" value={mine[k.key]} onChangeText={v => setMine(m => ({ ...m, [k.key]: v }))} />{!!mine[k.key]?.trim() && (k.aged || k.crop) && <Field label={k.crop ? 'Weeks since planting' : 'How old, in weeks?'} keyboardType="number-pad" value={ages[k.key] ?? ''} onChangeText={v => setAges(m => ({ ...m, [k.key]: v }))} />}<Button kind="alt" icon="x" title={`Remove ${k.name.toLowerCase()}`} onPress={() => toggle(k.key)} /></View>)}</View>}
      </Card>}
      {error !== '' && <Note tone="critical">{error}</Note>}
      <Button title={first ? 'Open my farm' : 'Save'} busy={busy} disabled={!region.trim()} onPress={() => void save()} />
      {!first && <Button kind="alt" title="See the tour again" onPress={() => go('/tour')} />}
    </Screen>
  );
}
