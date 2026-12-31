/* eslint-disable import/namespace -- the enums exist at run time, but the linter cannot follow the package's `export *` */
import Constants from 'expo-constants';
import * as Notifications from 'expo-notifications';
import { useEffect, useRef } from 'react';
import { Platform } from 'react-native';
import { api, useFarm } from './farm';
import { isOn } from './notify';
import { route } from './pages';
import { read, write } from './storage';
import { go } from '@/ui';

const projectId = Constants.expoConfig?.extra?.eas?.projectId as string | undefined;
let sent = '';

/** Tells our server where this phone can be reached. Asks nothing: people allow it with the button on Today. */
export async function register(): Promise<void> {
  try {
    if (!projectId || !(await isOn())) return;
    if (Platform.OS === 'android') {
      await Notifications.setNotificationChannelAsync('warnings', { name: 'Warnings', importance: Notifications.AndroidImportance.MAX });
      await Notifications.setNotificationChannelAsync('news', { name: 'News from your farm and the market', importance: Notifications.AndroidImportance.DEFAULT });
    }
    const { data } = await Notifications.getExpoPushTokenAsync({ projectId });
    if (data === sent) return;
    await api('push/devices', { json: { kind: 'expo', address: data, name: Platform.OS === 'ios' ? 'iPhone app' : 'Android app' } });
    await write('push', data);
    sent = data;
  } catch { /* no signal, or this build has no push service: the alarms of the phone still ring */ }
}

/** Before signing out, so that the next person on this phone does not get this person's news. */
export async function forget(): Promise<void> {
  const address = sent || await read<string>('push');
  sent = '';
  if (address) await api('push/devices', { method: 'DELETE', json: { address } }).catch(() => undefined);
}

type Told = { path?: string | null; farm?: number | null };

/** Opens what a notification is about, in the right farm. Also when the tap started the app. */
export function Taps() {
  const { state, farm, farms, choose } = useFarm();
  const last = Notifications.useLastNotificationResponse();
  const done = useRef('');
  const id = last?.notification.request.identifier ?? '';
  const here = farm?.farm?.id;
  const ready = state === 'in' || state === 'hq' || state === 'buy';
  useEffect(() => { if (ready) void register(); }, [ready]);
  useEffect(() => {
    if (!ready || !id || done.current === id || last?.actionIdentifier !== Notifications.DEFAULT_ACTION_IDENTIFIER) return;
    const data = (last.notification.request.content.data ?? {}) as Told;
    if (!data.path) return;
    if (data.farm && data.farm !== here && farms.some(f => f.id === data.farm)) { void choose(data.farm).catch(() => { done.current = id; }); return; }
    // Our own team in its panel has no farm open, and a farm cannot open pages of the team.
    if (data.path.startsWith('/platform') !== (state === 'hq')) { done.current = id; return; }
    done.current = id;
    Notifications.clearLastNotificationResponse();
    const to = route(data.path);
    if (to) go(to);
  }, [ready, state, id, here, farms, last, choose]);
  return null;
}
