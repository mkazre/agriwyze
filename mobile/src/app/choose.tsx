import { useState } from 'react';
import { useFarm } from '@/lib/farm';
import { Button, Card, Line, Note, Screen, T } from '@/ui';

export default function Choose() {
  const { farms, choose, signOut } = useFarm();
  const [error, setError] = useState('');
  return (
    <Screen>
      <T big>Which farm?</T>
      {error !== '' && <Note tone="critical">{error}</Note>}
      <Card>{farms.map(f => <Line key={f.id} icon="home" title={f.name} about={`You are ${f.role === 'owner' ? 'the owner' : `a ${f.role}`} here`} onPress={() => void choose(f.id).catch(e => setError((e as Error).message))} />)}</Card>
      <T soft>You can change farm later under More.</T>
      <Button kind="alt" icon="logout" title="Sign out" onPress={() => void signOut()} />
    </Screen>
  );
}
