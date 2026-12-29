import { router, Stack, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useRef, useState } from 'react';
import { Image, Pressable } from 'react-native';
import { count, KINDS, type Community, type Kind, type Post } from '@/lib/community';
import { api, newId } from '@/lib/farm';
import { photoPart } from '@/lib/photo';
import { pickPhotos } from '@/lib/pick';
import { Button, C, Card, Choice, Field, Icon, Note, Row, Screen, T } from '@/ui';
import { PostCard } from '@/ui-post';

export default function CommunityScreen() {
  const { slug } = useLocalSearchParams<{ slug: string }>();
  const [data, setData] = useState<{ community: Community; posts: Post[]; more: boolean } | null>(null);
  const [page, setPage] = useState(1);
  const [kind, setKind] = useState<Kind>('question');
  const [body, setBody] = useState('');
  const [photos, setPhotos] = useState<string[]>([]);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const uuid = useRef(newId());
  const load = useCallback(async (n: number) => {
    try {
      const d = await api<NonNullable<typeof data>>(`communities/${slug}?page=${n}`);
      setData(old => (n > 1 && old ? { ...d, posts: [...old.posts, ...d.posts.filter(p => !old.posts.some(o => o.id === p.id))] } : d));
      setPage(n); setError('');
    } catch (e) { setError((e as Error).message); }
  }, [slug]);
  useFocusEffect(useCallback(() => { void load(1); }, [load]));

  const add = async (camera: boolean) => { try { const more = await pickPhotos(camera, 4 - photos.length); setPhotos(p => [...p, ...more]); } catch (e) { setError((e as Error).message); } };
  const join = async (leave: boolean) => { try { await api(`communities/${slug}/join`, { json: { leave } }); await load(1); } catch (e) { setError((e as Error).message); } };
  const send = async () => {
    setBusy(true); setError('');
    try {
      const form = new FormData();
      form.append('uuid', uuid.current); form.append('kind', kind); form.append('body', body.trim());
      for (const p of photos) form.append('photos[]', await photoPart(p), 'photo.jpg');
      const { id } = await api<{ id: number }>(`communities/${slug}`, { form, timeout: 120000 });
      uuid.current = newId(); setBody(''); setPhotos([]);
      router.push(`/post/${id}`);
    } catch (e) { setError(`${(e as Error).message} Your post is still here.`); }
    setBusy(false);
  };

  return (
    <Screen>
      {data && <Stack.Screen options={{ title: data.community.name }} />}
      {error !== '' && <Note tone="critical">{error}</Note>}
      {!data ? <T soft>Loading.</T> : <>
        <Row><Icon name={data.community.icon} size={28} color={C.leaf} /><T big>{data.community.name}</T></Row><T soft>{data.community.about} {count(data.community.members, 'member')}.</T>
        <Button kind={data.community.joined ? 'alt' : 'main'} title={data.community.joined ? 'Leave' : 'Join'} onPress={() => void join(data.community.joined)} />
        <Card title="Ask or share">
          <Choice label="This is a" options={KINDS} value={kind} onChange={setKind} />
          <Field label="What would you like to say?" multiline maxLength={5000} value={body} onChangeText={setBody} />
          <Row>{photos.map((p, i) => <Pressable key={p} accessibilityRole="button" accessibilityLabel={`Remove photo ${i + 1}`} onPress={() => setPhotos(x => x.filter(y => y !== p))}><Image source={{ uri: p }} style={{ width: 82, height: 82, borderRadius: 10 }} /></Pressable>)}</Row>
          {photos.length < 4 && <Row><Button kind="alt" icon="camera" title="Take photo" onPress={() => void add(true)} /><Button kind="alt" icon="image" title="Choose photos" onPress={() => void add(false)} /></Row>}
          <T soft>Leave out phone numbers, ID numbers and your exact location. Everyone in the app can read this.</T>
          <Button title={busy ? 'Posting' : 'Post'} busy={busy} disabled={!body.trim()} onPress={() => void send()} />
        </Card>
        {data.posts.length === 0 && <T soft>No posts yet. Be the first to ask or share.</T>}
        {data.posts.map(p => <PostCard key={p.id} post={p} />)}
        {data.more && <Button kind="alt" title="Show older posts" onPress={() => void load(page + 1)} />}
      </>}
    </Screen>
  );
}
