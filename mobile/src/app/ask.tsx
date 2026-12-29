import { useState } from 'react';
import { TicketForm } from '@/help';
import { api, ApiError } from '@/lib/farm';
import { Button, Card, Field, Note, Screen, T } from '@/ui';

export default function Ask() {
  const [q, setQ] = useState('');
  const [log, setLog] = useState<{ q: string; a: string }[]>([]);
  const [offer, setOffer] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const ask = async () => {
    setBusy(true); setError('');
    try { const r = await api<{ answer: string }>('ask', { json: { question: q.trim() }, timeout: 300000 }); setLog(l => [{ q: q.trim(), a: r.answer }, ...l]); setQ(''); } catch (e) { setError((e as Error).message); setOffer(e instanceof ApiError && e.ticket); }
    setBusy(false);
  };
  return (
    <Screen>
      <Card title="Ask Agriwyze AI about your farm" icon="chart">{error !== '' && <Note tone="critical">{error}</Note>}<Field label="Question" multiline value={q} onChangeText={setQ} placeholder="Which batch made the most money, and why?" /><Button title={busy ? 'Reading your books' : 'Ask'} busy={busy} disabled={!q.trim()} onPress={() => void ask()} /><T soft>Uses your own accounts and records. A summary is sent to an outside AI service.</T></Card>
      {offer && <TicketForm first={q} />}
      {log.map((x, i) => <Card key={log.length - i} title={x.q}><T>{x.a}</T></Card>)}
    </Screen>
  );
}
