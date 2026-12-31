import { useLocalSearchParams } from 'expo-router';
import { Help } from '@/help';
import { PageView } from '@/page';
import { Button, go, Row } from '@/ui';

/** Any page of the website, drawn by the app. A few get a button for what only a phone can do. */
export default function PageScreen() {
  const url = String(useLocalSearchParams<{ url?: string }>().url ?? '/admin');
  const at = url.split('?')[0];
  return <PageView key={url} start={url}>
    {at === '/admin/m/animals' && <Row><Button icon="scan" title="Read an ear tag" onPress={() => go('/animal')} /></Row>}
    {/^\/admin\/devices\/\d+$/.test(at) && <Row><Button icon="bluetooth" title="Take a reading" onPress={() => go('/devices')} /><Help text="Sensors and Bluetooth instruments" /></Row>}
  </PageView>;
}
