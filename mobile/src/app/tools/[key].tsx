import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { api } from '@/lib/farm';
import { useTools } from '@/lib/tools';
import { Button, Card, Field, Note, num, Screen, T } from '@/ui';

export default function ToolScreen() {
  const { key } = useLocalSearchParams<{ key: string }>();
  const { tools, error } = useTools();
  const tool = tools.find(t => t.key === key);
  const [v, setV] = useState<Record<string, string>>({});
  const [result, setResult] = useState<{ label: string; value: string }[]>([]);
  const [problem, setProblem] = useState('');
  const [busy, setBusy] = useState(false);
  if (!tool) return <Screen>{error !== '' && <Note tone="warning">{error}</Note>}{error === '' && <T soft>{tools.length ? 'This calculator does not exist.' : 'Loading.'}</T>}</Screen>;
  const run = async () => {
    setBusy(true); setProblem('');
    try { setResult((await api<{ result: typeof result }>(`tools/${key}`, { json: Object.fromEntries(tool.inputs.map(([k, , d]) => [k, num(v[k] ?? '') ?? d])) })).result); } catch (e) { setProblem((e as Error).message); }
    setBusy(false);
  };
  return (
    <Screen>
      <T big>{tool.name}</T><T soft>{tool.about}</T>
      {result.length > 0 && <Card title="Result">{result.map(r => <View key={r.label}><T soft>{r.label}</T><T bold>{r.value}</T></View>)}</Card>}
      {problem !== '' && <Note tone="critical">{problem}</Note>}
      <Card>{tool.inputs.map(([k, label, d, unit]) => <Field key={k} label={unit ? `${label} (${unit})` : label} keyboardType="decimal-pad" value={v[k] ?? String(d)} onChangeText={t => setV(x => ({ ...x, [k]: t }))} />)}<Button title="Calculate" busy={busy} onPress={() => void run()} /></Card>
    </Screen>
  );
}
