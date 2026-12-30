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

/** One alarm at seven for each day that has jobs, so treatments are not forgotten. */
export function jobAlarms(tasks: { title: string; due_on: string; priority?: string; sky?: boolean }[]): Reminder[] {
  const days: Record<string, string[]> = {};
  for (const t of tasks) (days[t.due_on] ??= []).push(t.title);
  // Danger from the weather rings again at three, while there is still light to act.
  const danger = tasks.filter(t => t.sky && t.priority === 'high').map(t => ({ id: 0, date: t.due_on, time: '15:00', title: t.title, details: 'Bad weather is coming. Open the app to see what to do.', cycle_id: null, done: false }));
  return [...danger, ...Object.entries(days).map(([date, titles]) => ({ id: 0, date, time: '07:00', title: titles.length === 1 ? titles[0] : `${titles.length} farm jobs today`, details: titles.length === 1 ? 'Open the app to see how, and tick it off.' : titles.join('. ') + '.', cycle_id: null, done: false }))];
}

/** Alarms of every farm on this phone. With more than one, each says which farm it is for. */
export function farmAlarms(farms: { name: string; reminders?: Reminder[]; tasks?: Parameters<typeof jobAlarms>[0] }[]): Reminder[] {
  return farms.flatMap(f => [...(f.reminders ?? []), ...jobAlarms(f.tasks ?? [])].map(r => (farms.length > 1 ? { ...r, title: `${f.name}: ${r.title}` } : r)));
}
