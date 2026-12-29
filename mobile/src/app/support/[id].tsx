import { useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Image, View } from 'react-native';
import { API, api, keys, useFarm } from '@/lib/farm';
import { photoPart } from '@/lib/photo';
import { pickPhotos } from '@/lib/pick';
import { Button, C, Card, Field, Note, Row, Screen, T, Tag } from '@/ui';

type Message = { id: number; body: string; staff: boolean; from: string; ago: string; photo: string | null };
type Ticket = { id: number; subject: string; status: string; label: string; messages: Message[] };

export default function TicketScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { refresh } = useFarm();
  const [t, setT] = useState<Ticket | null>(null);
  const [body, setBody] = useState('');
  const [photo, setPhoto] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const load = useCallback(() => api<Ticket>(`support/${id}`).then(r => { setT(r); void refresh(); }).catch(e => setError((e as Error).message)), [id, refresh]);
  useEffect(() => { void load(); }, [load]);
  const run = async (job: () => Promise<unknown>) => { setBusy(true); setError(''); try { await job(); await load(); } catch (e) { setError((e as Error).message); } setBusy(false); };
  const send = () => run(async () => {
    const form = new FormData(); form.append('body', body.trim());
    if (photo) form.append('photo', await photoPart(photo), 'ticket.jpg');
    await api(`support/${id}`, { form, timeout: 120000 }); setBody(''); setPhoto('');
  });
  if (!t) return <Screen>{error ? <Note tone="warning">{error}</Note> : <T soft>Loading.</T>}</Screen>;
  return (
    <Screen>
      <T big>{t.subject}</T><Tag tone={t.status === 'answered' ? 'good' : 'plain'}>{t.label}</Tag>
      {t.messages.map(m => <View key={m.id} style={{ alignSelf: m.staff ? 'flex-start' : 'flex-end', maxWidth: '90%', gap: 6, backgroundColor: m.staff ? C.leafL : '#fff', borderWidth: 1, borderColor: C.line, borderRadius: 18, padding: 14 }}><T soft>{m.from}, {m.ago}</T><T>{m.body}</T>{m.photo && <Image accessibilityLabel="Photo in this message" source={{ uri: `${API}/api/v1/${m.photo}`, headers: keys() }} style={{ width: 220, height: 220, borderRadius: 12 }} />}</View>)}
      <Card title={t.status === 'closed' ? 'Ask again' : 'Reply'}>
        {error !== '' && <Note tone="critical">{error}</Note>}
        <Field label="Message" multiline maxLength={5000} value={body} onChangeText={setBody} />
        {photo !== '' && <Image source={{ uri: photo }} style={{ width: 90, height: 90, borderRadius: 12 }} />}
        <Row><Button title="Send" busy={busy} disabled={!body.trim()} onPress={() => void send()} /><Button kind="alt" icon="image" title={photo ? 'Remove photo' : 'Add a photo'} onPress={() => (photo ? setPhoto('') : void pickPhotos(false, 1).then(p => setPhoto(p[0] ?? ''), e => setError((e as Error).message)))} /></Row>
        {t.status !== 'closed' && <Button kind="alt" icon="check" title="My problem is solved" disabled={busy} onPress={() => void run(() => api(`support/${id}`, { json: { close: true } }))} />}
      </Card>
    </Screen>
  );
}
