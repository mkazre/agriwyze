import { useEffect, useState } from 'react';
import { api, money } from '@/lib/farm';
import { pageLink } from '@/lib/pages';
import { Card, Choice, go, Line, Note, Screen, T } from '@/ui';

type Type = { key: string; name: string; icon: string; group: string };
type Design = { id: number; enterprise: string; name: string; label: string; estimate: number; quote: number | null; quote_note: string | null; date: string };

export default function Builder() {
  const [data, setData] = useState<{ mine: string[]; types: Type[]; designs: Design[] } | null>(null);
  const [group, setGroup] = useState('');
  const [error, setError] = useState('');
  useEffect(() => { api<{ mine: string[]; types: Type[]; designs: Design[] }>('builder').then(d => { setData(d); setGroup(d.types[0].group); }).catch(e => setError((e as Error).message)); }, []);
  if (!data) return <Screen>{error ? <Note tone="warning">{error}</Note> : <T soft>Opening the builder.</T>}</Screen>;
  const open = (t: Type) => <Line key={t.key} icon={t.icon} title={t.name} onPress={() => go(`/builder/${t.key}`)} />;
  const mine = data.types.filter(t => data.mine.includes(t.key));
  return (
    <Screen>
      <T soft>Say how many animals or hectares you want. You get a drawing to scale, the materials and the cost. Then build it, or ask us to.</T>
      {data.designs.length > 0 && <Card title="Your plans">{data.designs.map(d => <Line key={d.id} icon="home" title={d.name} about={d.quote ? `Our price: ${money(d.quote)}. ${d.quote_note ?? ''} Tap to accept it.` : `${d.date}, about ${money(d.estimate)}`} badge={d.label} onPress={() => go(pageLink(`/admin/designs/${d.id}`))} />)}</Card>}
      {mine.length > 0 && <Card title="For what you farm" icon="sprout">{mine.map(open)}</Card>}
      <Card title="Everything"><Choice label="Group" options={[...new Set(data.types.map(t => t.group))].map(g => [g, g] as [string, string])} value={group} onChange={setGroup} />{data.types.filter(t => t.group === group).map(open)}</Card>
    </Screen>
  );
}
