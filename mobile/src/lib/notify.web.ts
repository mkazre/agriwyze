import type { Reminder } from './reminders';

// Browsers cannot hold alarms for a closed page, so reminders only show on the Today screen.
export const supported = false;
export const isOn = async () => false;
export const turnOn = async () => false;
export const schedule = async (_: Reminder[]) => undefined;
export const clearAll = async () => undefined;
