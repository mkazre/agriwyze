import { useEffect, useState } from 'react';
import { api, useFarm } from '@/lib/farm';
import { Button, Card, Choice, Field, Line, Note, Screen, T } from '@/ui';

type Pack = { slug: string; name: string; price_month: number; trial_days: number; highlight: boolean };

/** Every farm this person can open. Each one stands on its own. */
export default function Farms() {
  const { farm, farms, choose, addFarm, has } = useFarm();
  const [packs, setPacks] = useState<Pack[]>([]);
  const [pack, setPack] = useState<string | null>(null);
  const [name, setName] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  useEffect(() => { api<{ packages: Pack[] }>('farms').then(r => { setPacks(r.packages); setPack(r.packages.find(p => p.highlight)?.slug ?? r.packages[0]?.slug ?? null); }).catch(() => undefined); }, []);
  const add = async () => { setBusy(true); setError(''); try { await addFarm(name.trim(), pack); } catch (e) { setError((e as Error).message); setBusy(false); } };
  const chosen = packs.find(p => p.slug === pack);
  return (
    <Screen>
      <T soft>Each farm stands on its own: its records, money, stock, tasks, weather, team and package. Nothing you do on one changes another.</T>
      {error !== '' && <Note tone="critical">{error}</Note>}
      <Card title="Your farms" icon="home">{farms.map(f => <Line key={f.id} icon="home" title={f.name} about={`${f.id === farm?.farm.id ? 'Open now. ' : ''}You are the ${f.role} here`} onPress={() => { if (f.id !== farm?.farm.id) void choose(f.id).catch(e => setError((e as Error).message)); }} />)}</Card>
      {has('farms.add') && <Card title="Add another farm" icon="flag">
        <Field label="Farm name" value={name} onChangeText={setName} maxLength={120} />
        {packs.length > 0 && <Choice label="Package to try" options={packs.map(p => [p.slug, p.name] as [string, string])} value={pack} onChange={setPack} />}
        {chosen && <T soft>{`${chosen.price_month > 0 ? `$${chosen.price_month} a month` : 'Free'}${chosen.trial_days ? `, with ${chosen.trial_days} days free` : ''}.`}</T>}
        <Button title="Add this farm" busy={busy} disabled={!name.trim()} onPress={() => void add()} />
      </Card>}
    </Screen>
  );
}
