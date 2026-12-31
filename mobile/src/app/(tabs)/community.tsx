import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, View } from 'react-native';
import { count, type Community, type Post } from '@/lib/community';
import { api } from '@/lib/farm';
import { pageLink } from '@/lib/pages';
import { Button, C, Card, Field, go, Icon, Note, Screen, T } from '@/ui';
import { PostCard } from '@/ui-post';

const Link = ({ c }: { c: Community }) => <Pressable accessibilityRole="button" onPress={() => router.push(`/community/${c.slug}`)} style={{ paddingVertical: 8, flexDirection: 'row', gap: 12, alignItems: 'center' }}><View style={{ width: 44, height: 44, borderRadius: 14, backgroundColor: C.leafL, alignItems: 'center', justifyContent: 'center' }}><Icon name={c.icon} color={C.leaf} /></View><View style={{ flex: 1 }}><T bold>{c.name}</T><T soft>{count(c.members, 'member')}, {count(c.posts, 'post')}</T></View></Pressable>;

export default function CommunityTab() {
  const [data, setData] = useState<{ communities: Community[]; feed: Post[]; name: string } | null>(null);
  const [error, setError] = useState('');
  const [q, setQ] = useState('');
  useFocusEffect(useCallback(() => { api<NonNullable<typeof data>>('communities').then(d => { setData(d); setError(''); }).catch(e => setError((e as Error).message)); }, []));
  const list = data?.communities.filter(c => c.name.toLowerCase().includes(q.trim().toLowerCase())) ?? [];
  return (
    <Screen>
      {error !== '' && <Note tone="warning">{error} Communities need a connection.</Note>}
      {!data && error === '' && <T soft>Loading communities.</T>}
      {data && <>
        <T soft>Other farmers see you as “{data.name}”. They never see your farm’s records or money.</T>
        {data.communities.some(c => c.joined) && <Card title="Yours">{data.communities.filter(c => c.joined).map(c => <Link key={c.slug} c={c} />)}</Card>}
        {data.feed.map(p => <PostCard key={p.id} post={p} />)}
        <Card title="Find a community"><Field label="Search" placeholder="Apples, goats, maize" value={q} onChangeText={setQ} />{list.filter(c => !c.joined).map(c => <Link key={c.slug} c={c} />)}{list.length === 0 && <T soft>No match. You can start a new community.</T>}</Card>
        <Button kind="alt" icon="plus" title="Start a community, or change your name" onPress={() => go(pageLink('/admin/community'))} />
      </>}
    </Screen>
  );
}
