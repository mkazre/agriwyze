import { useEffect, useState } from 'react';
import { api } from '@/lib/farm';
import { Button, Card, go, Note, Screen, T } from '@/ui';

export default function Information() {
  const [data, setData] = useState<{ sources: Record<string, { use: string; list: string[] }>; email: string | null } | null>(null);
  const [error, setError] = useState('');
  useEffect(() => { api<{ sources: Record<string, { use: string; list: string[] }>; email: string | null }>('information').then(setData).catch(e => setError((e as Error).message)); }, []);
  return (
    <Screen>
      <Card title="How your data and photos are used" icon="lock"><T>Your records belong to you. Other farms cannot see them.</T><T>When you ask Agriwyze AI, scan a photo or write an AI report, we send your question or photo and a short summary of the batch or farm to an outside AI service, only to answer you.</T><T>Doses and waiting times never come from the AI. They come from our own table, and the label on the bottle always wins.</T><T>Our plans do not replace a vet, an agronomist or a laboratory.</T></Card>
      {error !== '' && <Note tone="warning">{error}</Note>}
      {data && Object.entries(data.sources).map(([k, s]) => <Card key={k} title={k}><T soft>{s.use}</T>{s.list.map(x => <T key={x}>• {x}</T>)}</Card>)}
      <Card title="Do you want the full details?"><T>We can send you the document behind any figure.{data?.email ? ` Write to ${data.email}.` : ''}</T><Button kind="alt" icon="mail" title="Send a help ticket" onPress={() => go('/support')} /></Card>
    </Screen>
  );
}
