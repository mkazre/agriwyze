import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { TicketForm } from '@/help';
import { api } from '@/lib/farm';
import { Card, go, Line, Note, Screen, T } from '@/ui';

type Ticket = { id: number; subject: string; status: string; unread: boolean; label: string; ago: string };

export default function Tickets() {
  const [list, setList] = useState<Ticket[] | null>(null);
  const [error, setError] = useState('');
  const load = useCallback(() => { api<{ tickets: Ticket[] }>('support').then(r => { setList(r.tickets); setError(''); }).catch(e => setError((e as Error).message)); }, []);
  useFocusEffect(load);
  return (
    <Screen>
      {error !== '' && <Note tone="warning">{error}</Note>}
      <TicketForm sent={load} />
      {list && list.length > 0 && <Card title="Your tickets">{list.map(t => <Line key={t.id} icon="chat" title={t.subject} about={`${t.label}, ${t.ago}`} badge={t.unread ? 'New' : undefined} onPress={() => go(`/support/${t.id}`)} />)}</Card>}
      {list?.length === 0 && <T soft>You have no tickets yet.</T>}
    </Screen>
  );
}
