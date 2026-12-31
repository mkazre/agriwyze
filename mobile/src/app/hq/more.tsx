import { useState } from 'react';
import { useFarm } from '@/lib/farm';
import { useMenu } from '@/lib/menu';
import { MenuList } from '@/ui-menu';
import { Button, Card, Line, Note, Screen } from '@/ui';

export default function HqMore() {
  const { farms, choose, signOut } = useFarm();
  const menu = useMenu('platform');
  const [error, setError] = useState('');
  return (
    <Screen>
      {error !== '' && <Note tone="critical">{error}</Note>}
      <MenuList menu={menu} skip={['/platform', '/platform/customers', '/platform/tickets', '/platform/orders']} />
      {farms.length > 0 && <Card title="Open a farm" icon="home">{farms.map(f => <Line key={f.id} icon="home" title={f.name} about={`You are the ${f.role} here`} onPress={() => void choose(f.id).catch(e => setError((e as Error).message))} />)}</Card>}
      <Button kind="alt" icon="logout" title="Sign out" onPress={() => void signOut()} />
    </Screen>
  );
}
