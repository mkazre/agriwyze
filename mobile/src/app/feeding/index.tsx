import { useEffect, useState } from 'react';
import { api, useFarm } from '@/lib/farm';
import { Card, go, Line, Note, Screen, T } from '@/ui';

type Kind = { key: string; name: string; icon: string };

export default function Guides() {
  const { farm } = useFarm();
  const [kinds, setKinds] = useState<Kind[]>([]);
  const [error, setError] = useState('');
  useEffect(() => { api<{ types: Kind[]; feeding: string[] }>('enterprises').then(r => setKinds(r.types.filter(t => r.feeding.includes(t.key)))).catch(e => setError((e as Error).message)); }, []);
  const mine = farm?.cycles.filter(c => c.feeding) ?? [];
  return (
    <Screen>
      {mine.length > 0 && <Card title="Yours">{mine.map(c => <Line key={c.id} icon={c.icon} title={c.name} about={c.kind} onPress={() => go(`/feeding/${c.enterprise}?cycle=${c.id}`)} />)}</Card>}
      {error !== '' && <Note tone="warning">{error}</Note>}
      {kinds.length > 0 ? <Card title="All guides">{kinds.map(k => <Line key={k.key} icon={k.icon} title={k.name} onPress={() => go(`/feeding/${k.key}`)} />)}</Card> : error === '' && <T soft>Loading the guides.</T>}
    </Screen>
  );
}
