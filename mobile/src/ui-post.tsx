import { router } from 'expo-router';
import { Image, Pressable, ScrollView } from 'react-native';
import type { Post } from '@/lib/community';
import { KINDS } from '@/lib/community';
import { API } from '@/lib/farm';
import { Card, Row, T, Tag } from '@/ui';

export function PostCard({ post, full }: { post: Post; full?: boolean }) {
  const inside = (
    <Card>
      <Row><T bold>{post.author}</T><T soft>{post.community.icon} {post.community.name}, {post.ago}</T><Tag>{KINDS.find(k => k[0] === post.kind)?.[1] ?? ''}</Tag></Row>
      <T>{full || post.body.length < 400 ? post.body : `${post.body.slice(0, 400)}…`}</T>
      {post.photos.length > 0 && <ScrollView horizontal contentContainerStyle={{ gap: 8 }}>{post.photos.map((p, i) => <Image key={p} source={{ uri: API + p }} accessibilityLabel={`Photo ${i + 1} from ${post.author}`} style={{ width: full ? 300 : 180, height: full ? 230 : 130, borderRadius: 10 }} />)}</ScrollView>}
      {!full && <T soft>{post.helpful} helpful, {post.comments} {post.comments === 1 ? 'comment' : 'comments'}</T>}
    </Card>
  );
  return full ? inside : <Pressable accessibilityRole="button" accessibilityHint="Opens the post" onPress={() => router.push(`/post/${post.id}`)}>{inside}</Pressable>;
}
