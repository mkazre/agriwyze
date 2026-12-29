import { useState } from 'react';
import { StatusBar } from 'expo-status-bar';
import { ScrollView, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useFarm } from '@/lib/farm';
import { Button, C, Card, Choice, F, Field, Icon, Note } from '@/ui';

export default function Login() {
  const { signIn } = useFarm();
  const top = useSafeAreaInsets().top;
  const [isNew, setNew] = useState(false);
  const [f, setF] = useState({ name: '', farm: '', email: '', password: '', purpose: 'both', experience: 'new' });
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const set = (k: keyof typeof f) => (v: string) => setF(x => ({ ...x, [k]: v }));
  const go = async () => {
    setBusy(true); setError('');
    try { await signIn(isNew ? 'register' : 'login', isNew ? f : { email: f.email, password: f.password }); } catch (e) { setError((e as Error).message); }
    setBusy(false);
  };
  return (
    <ScrollView style={{ backgroundColor: C.deep }} contentContainerStyle={{ padding: 20, paddingTop: top + 60, gap: 20, width: '100%', maxWidth: 480, alignSelf: 'center' }} keyboardShouldPersistTaps="handled">
      <StatusBar style="light" />
      <View style={{ gap: 8 }}><View style={{ width: 56, height: 56, borderRadius: 17, backgroundColor: C.lime, alignItems: 'center', justifyContent: 'center' }}><Icon name="leaf" size={32} /></View><Text accessibilityRole="header" style={{ color: '#fff', fontSize: 34, fontFamily: F.heavy }}>Agriwyze</Text><Text style={{ color: '#c3d2ca', fontSize: 17, fontFamily: F.medium }}>Farm for profit</Text></View>
      <Card title={isNew ? 'Create your farm' : 'Sign in'}>
        {error !== '' && <Note tone="critical">{error}</Note>}
        {isNew && <><Field label="Your name" value={f.name} onChangeText={set('name')} autoComplete="name" /><Field label="Farm name" value={f.farm} onChangeText={set('farm')} /><Choice label="Why do you farm?" options={[['home', 'To feed my family'], ['market', 'To sell'], ['both', 'Both']]} value={f.purpose} onChange={set('purpose')} /><Choice label="Your experience" options={[['new', 'I am new to this'], ['experienced', 'I am experienced']]} value={f.experience} onChange={set('experience')} /></>}
        <Field label="Email" value={f.email} onChangeText={set('email')} autoCapitalize="none" keyboardType="email-address" autoComplete="email" />
        <Field label={isNew ? 'Password (at least 8 characters)' : 'Password'} value={f.password} onChangeText={set('password')} secureTextEntry autoComplete={isNew ? 'new-password' : 'current-password'} />
        <Button title={isNew ? 'Create farm' : 'Sign in'} busy={busy} onPress={() => void go()} />
        <Button kind="alt" title={isNew ? 'I already have an account' : 'Create a new farm'} onPress={() => setNew(!isNew)} />
      </Card>
    </ScrollView>
  );
}
