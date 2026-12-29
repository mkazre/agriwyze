import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { View } from 'react-native';
import { REASONS, type Comment, type Post } from '@/lib/community';
import { api } from '@/lib/farm';
import { Button, Card, Choice, Field, Note, Row, Screen, T } from '@/ui';
import { PostCard } from '@/ui-post';

type Target = { kind: 'post' | 'comment'; id: number; author: string; author_id: number; mine: boolean };

const More = ({ t, onPick }: { t: Target; onPick: (t: Target) => void }) => <Button kind="alt" title={t.mine ? 'Delete' : 'Report or block'} onPress={() => onPick(t)} />;

export default function PostScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const [data, setData] = useState<{ post: Post; comments: Comment[] } | null>(null);
  const [text, setText] = useState('');
  const [message, setMessage] = useState<['good' | 'critical', string] | null>(null);
  const [target, setTarget] = useState<Target | null>(null);
  const [reason, setReason] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const load = useCallback(() => api<NonNullable<typeof data>>(`posts/${id}`).then(setData).catch(e => setMessage(['critical', (e as Error).message])), [id]);
  useEffect(() => { void load(); }, [load]);
  const act = async (path: string, json: unknown, done?: string) => {
    setBusy(true); setMessage(null);
    let ok = false;
    try { await api(path, { json }); ok = true; if (done) setMessage(['good', done]); } catch (e) { setMessage(['critical', (e as Error).message]); }
    setBusy(false);
    return ok;
  };
  if (!data) return <Screen>{message ? <Note tone={message[0]}>{message[1]}</Note> : <T soft>Loading.</T>}</Screen>;
  const { post, comments } = data;
  const comment = async () => { if (await act(`posts/${id}/comment`, { body: text.trim() })) { setText(''); await load(); } };
  const remove = async (t: Target) => { if (await act(`${t.kind}/${t.id}/delete`, {})) { setTarget(null); if (t.kind === 'post') router.back(); else await load(); } };
  const block = async (t: Target) => { if (await act(`block/${t.author_id}`, {})) { setTarget(null); if (t.kind === 'post') router.back(); else await load(); } };
  const report = async (t: Target) => { if (await act(`${t.kind}/${t.id}/report`, { reason }, 'Thank you. A moderator will check it.')) setTarget(null); };
  const choose = (t: Target) => { setReason(null); setTarget(t); };
  const about: Target = { kind: 'post', id: post.id, author: post.author, author_id: post.author_id, mine: post.mine };
  return (
    <Screen>
      {message && <Note tone={message[0]}>{message[1]}</Note>}
      {target && <Card title={target.mine ? `Delete your ${target.kind}?` : `About ${target.author}’s ${target.kind}`}>
        {target.mine ? <><T soft>This cannot be undone.</T><Button title="Delete" busy={busy} onPress={() => void remove(target)} /></> : <>
          <Choice label="What is wrong?" options={REASONS} value={reason} onChange={setReason} /><Button title="Send report" busy={busy} disabled={!reason} onPress={() => void report(target)} />
          <Button kind="alt" title={`Block ${target.author}`} disabled={busy} onPress={() => void block(target)} /></>}
        <Button kind="alt" title="Cancel" onPress={() => setTarget(null)} />
      </Card>}
      <PostCard post={post} full />
      <Row><Button kind={post.marked ? 'main' : 'alt'} title={`Helpful${post.helpful ? ` (${post.helpful})` : ''}`} disabled={busy} onPress={() => void act(`posts/${id}/helpful`, {}).then(ok => { if (ok) void load(); })} /><More t={about} onPick={choose} /></Row>
      <Card title="Comments">
        {comments.length === 0 && <T soft>No comments yet.</T>}
        {comments.map(c => <View key={c.id} style={{ gap: 4 }}><Row><T bold>{c.author}</T><T soft>{c.ago}</T></Row><T>{c.body}</T><Row><More t={{ kind: 'comment', id: c.id, author: c.author, author_id: c.author_id, mine: c.mine }} onPick={choose} /></Row></View>)}
        <Field label="Add a comment" multiline maxLength={3000} value={text} onChangeText={setText} /><Button title="Comment" busy={busy} disabled={!text.trim()} onPress={() => void comment()} />
        <T soft>Advice here comes from other farmers and is not checked by a vet or agronomist.</T>
      </Card>
    </Screen>
  );
}
