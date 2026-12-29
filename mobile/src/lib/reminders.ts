export type Reminder = { id: number; date: string; time: string; title: string; details: string | null; cycle_id: number | null; done: boolean };

/** iPhones keep at most 64 waiting notifications, so leave room for the closing one. */
export const LIMIT = 60;

/** The next alarms to set, soonest first: not done, still ahead, and within the phone's limit. */
export function nextAlarms(all: Reminder[], now: Date): { at: Date; title: string; body: string }[] {
  return all
    .filter(r => !r.done)
    .map(r => ({ at: new Date(`${r.date}T${r.time}:00`), title: r.title, body: r.details ?? '' }))
    .filter(r => r.at.getTime() > now.getTime())
    .sort((a, b) => a.at.getTime() - b.at.getTime())
    .slice(0, LIMIT);
}
