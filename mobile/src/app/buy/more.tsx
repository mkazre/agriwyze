import { useEffect, useState } from 'react';
import { PageView } from '@/page';
import { useFarm } from '@/lib/farm';
import * as notify from '@/lib/notify';
import { register } from '@/lib/push';
import { Button, Note, Row } from '@/ui';

export default function Account() {
  const { signOut } = useFarm();
  const [on, setOn] = useState(true);
  const [blocked, setBlocked] = useState(false);
  useEffect(() => { if (notify.supported) void notify.isOn().then(setOn); }, []);
  const turnOn = async () => { const ok = await notify.turnOn(); setOn(ok); setBlocked(!ok); if (ok) await register(); };
  return (
    <PageView start="/buyer">
      {!on && <Button icon="bell" title="Tell me about my orders on this phone" onPress={() => void turnOn()} />}
      {blocked && <Note tone="warning">Allow notifications for this app in your phone settings.</Note>}
      <Row><Button kind="alt" icon="logout" title="Sign out" onPress={() => void signOut()} /></Row>
    </PageView>
  );
}
