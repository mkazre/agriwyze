import { useState } from 'react';
import { StatusBar } from 'expo-status-bar';
import { ScrollView, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { api, useFarm } from '@/lib/farm';
import { Button, C, Card, F, Field, Icon, Note, T } from '@/ui';

/** The email is all we need to find the farm. Nobody types a web address. */
export default function Login() {
  const { signIn } = useFarm();
  const top = useSafeAreaInsets().top;
  const [way, setWay] = useState<'password' | 'code' | 'new'>('password');
  const [f, setF] = useState({ name: '', farm: '', email: '', password: '', code: '' });
  const [note, setNote] = useState<['good' | 'critical', string] | null>(null);
  const [busy, setBusy] = useState(false);
  const set = (k: keyof typeof f) => (v: string) => setF(x => ({ ...x, [k]: v }));
  const email = f.email.trim();
  const run = async (job: () => Promise<unknown>) => { setBusy(true); setNote(null); try { await job(); } catch (e) { setNote(['critical', (e as Error).message]); } setBusy(false); };
  const send = () => run(async () => { const r = await api<{ message: string }>('login/code', { json: { email } }); setF(x => ({ ...x, code: '' })); setWay('code'); setNote(['good', r.message]); });
  const switchTo = (w: typeof way) => { setWay(w); setNote(null); };
  return (
    <ScrollView style={{ backgroundColor: C.deep }} automaticallyAdjustKeyboardInsets contentContainerStyle={{ padding: 20, paddingTop: top + 48, gap: 20, width: '100%', maxWidth: 480, alignSelf: 'center' }} keyboardShouldPersistTaps="handled">
      <StatusBar style="light" />
      <View style={{ gap: 8 }}><View style={{ width: 56, height: 56, borderRadius: 17, backgroundColor: C.lime, alignItems: 'center', justifyContent: 'center' }}><Icon name="leaf" size={32} /></View><Text accessibilityRole="header" style={{ color: '#fff', fontSize: 34, fontFamily: F.heavy }}>Agriwyze</Text><Text style={{ color: '#c3d2ca', fontSize: 17, fontFamily: F.medium }}>For the farm that feeds your family, and the farm that is your business.</Text></View>
      <Card title={way === 'new' ? 'Create your farm' : way === 'code' ? 'Enter the code' : 'Sign in'}>
        {note && <Note tone={note[0]}>{note[1]}</Note>}
        {way === 'new' && <><Field label="Your name" value={f.name} onChangeText={set('name')} autoComplete="name" /><Field label="Farm name" value={f.farm} onChangeText={set('farm')} placeholder="Your surname is fine" /></>}
        {way === 'code' ? <>
          <T soft>We sent six numbers to {email}. They work for a few minutes.</T>
          <Field label="Code from the email" value={f.code} onChangeText={set('code')} keyboardType="number-pad" autoComplete="one-time-code" textContentType="oneTimeCode" maxLength={6} autoFocus />
          <Button title="Sign in" busy={busy} disabled={f.code.trim().length < 6} onPress={() => void run(() => signIn('login/check', { email, code: f.code.trim() }))} />
          <Button kind="alt" title="Send a new code" disabled={busy} onPress={() => void send()} />
          <Button kind="alt" title="Back" onPress={() => switchTo('password')} />
        </> : <>
          <Field label="Email" value={f.email} onChangeText={set('email')} autoCapitalize="none" autoCorrect={false} keyboardType="email-address" autoComplete="email" />
          <Field label={way === 'new' ? 'Password (at least 8 characters)' : 'Password'} value={f.password} onChangeText={set('password')} secureTextEntry autoComplete={way === 'new' ? 'new-password' : 'current-password'} />
          {way === 'new'
            ? <><Button title="Create my farm" busy={busy} disabled={!f.name.trim() || !f.farm.trim() || !email || f.password.length < 8} onPress={() => void run(() => signIn('register', { name: f.name.trim(), farm: f.farm.trim(), email, password: f.password }))} /><Button kind="alt" title="I already have an account" onPress={() => switchTo('password')} /></>
            : <><Button title="Sign in" busy={busy} disabled={!email || !f.password} onPress={() => void run(() => signIn('login', { email, password: f.password }))} /><Button kind="alt" icon="mail" title="Email me a code instead" disabled={busy || !email.includes('@')} onPress={() => void send()} /><Button kind="alt" title="Create a new farm" onPress={() => switchTo('new')} /></>}
          <T soft>{way === 'new' ? 'You start with a free trial. No card needed.' : 'Use the email you signed up with. We find your farm for you.'}</T>
        </>}
      </Card>
    </ScrollView>
  );
}
