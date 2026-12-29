/* eslint-disable import/namespace -- the enums exist at run time, but the linter cannot follow the package's `export *` */
import * as Notifications from 'expo-notifications';
import { nextAlarms, type Reminder } from './reminders';

Notifications.setNotificationHandler({ handleNotification: async () => ({ shouldPlaySound: true, shouldSetBadge: false, shouldShowBanner: true, shouldShowList: true }) });

const CHANNEL = 'reminders';
let last = '';
let work: Promise<void> = Promise.resolve();

const allowed = (p: Notifications.NotificationPermissionsStatus) => p.granted || p.ios?.status === Notifications.IosAuthorizationStatus.PROVISIONAL;
export const supported = true;
export const isOn = async () => allowed(await Notifications.getPermissionsAsync());

export async function turnOn(): Promise<boolean> {
  // Android only shows the permission question once a channel exists.
  await Notifications.setNotificationChannelAsync(CHANNEL, { name: 'Farm reminders', importance: Notifications.AndroidImportance.HIGH });
  return allowed(await Notifications.requestPermissionsAsync());
}

/** Replaces the phone's alarms with the current list. Works with no signal once set. */
export function schedule(reminders: Reminder[]): Promise<void> {
  const alarms = nextAlarms(reminders, new Date());
  const key = JSON.stringify(alarms);
  // One at a time, or two runs could leave doubles behind.
  work = work.then(async () => {
    if (key === last || !(await isOn())) return;
    await Notifications.setNotificationChannelAsync(CHANNEL, { name: 'Farm reminders', importance: Notifications.AndroidImportance.HIGH });
    await Notifications.cancelAllScheduledNotificationsAsync();
    const set = (title: string, body: string, date: Date) => Notifications.scheduleNotificationAsync({ content: { title, body, sound: true }, trigger: { type: Notifications.SchedulableTriggerInputTypes.DATE, date, channelId: CHANNEL } });
    for (const a of alarms) await set(a.title, a.body, a.at);
    const end = alarms.at(-1);
    if (end) await set('Open the app to keep your reminders coming', 'It sets the next two weeks each time you open it.', new Date(end.at.getTime() + 3600_000));
    last = key;
  }).catch(() => undefined);
  return work;
}

export async function clearAll() { last = ''; await work; await Notifications.cancelAllScheduledNotificationsAsync().catch(() => undefined); }
