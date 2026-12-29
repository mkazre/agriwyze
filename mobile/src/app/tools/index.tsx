import { router } from 'expo-router';
import { Pressable } from 'react-native';
import { useTools } from '@/lib/tools';
import { Card, Note, Screen, T } from '@/ui';

export default function Tools() {
  const { tools, error } = useTools();
  return <Screen>{error !== '' && <Note tone="warning">{error}</Note>}{[...new Set(tools.map(t => t.group))].map(g => <Card key={g} title={g}>{tools.filter(t => t.group === g).map(t => <Pressable key={t.key} accessibilityRole="button" onPress={() => router.push(`/tools/${t.key}`)} style={{ paddingVertical: 6 }}><T bold>{t.name}</T><T soft>{t.about}</T></Pressable>)}</Card>)}</Screen>;
}
