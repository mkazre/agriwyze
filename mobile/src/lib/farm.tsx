import * as Crypto from 'expo-crypto';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { AppState } from 'react-native';
import * as notify from './notify';
import type { Reminder } from './reminders';
import * as storage from './storage';

export type Kpi = { label: string; value: number; unit: string; state: 'good' | 'warning' | 'critical' | null; hint: string | null };
export type Cycle = { id: number; name: string; enterprise: string; kind: string; icon: string; doctor: 'plant' | 'animal'; feeding: boolean; quantity: number; hectares: number | null; started_on: string; fields: string[]; kpis: Kpi[] };
export type Task = { id: number; title: string; instructions: string | null; priority: string; cycle_id: number | null; due_on: string };
export type Account = { id: number; code: string; name: string; type: string; group: string | null };
export type FarmDevice = { id: number; name: string; profile: string; external_id: string | null; cycle_id: number | null };
export type Farm = {
  farm: { id: number; name: string; region: string | null; currency: string };
  areas: string[];
  money: { cash: number; income: number; cost: number; profit: number } | null;
  accounts: Account[]; cycles: Cycle[]; tasks: Task[]; devices: FarmDevice[];
  reminders: Reminder[]; season: { title: string; name: string; weather: string; jobs: { for: string; title: string; why: string }[] };
  alerts: { id: number; title: string; body: string | null; level: string }[];
};
type Action = 'record' | 'task' | 'reminder' | 'animal_event' | 'money' | 'reading';

export const API = (process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8000').replace(/\/$/, '');
export class ApiError extends Error { constructor(message: string, public status: number) { super(message); } }

let token: string | null = null;

export async function api<T>(path: string, options: { method?: string; json?: unknown; form?: FormData; timeout?: number } = {}): Promise<T> {
  const stop = new AbortController();
  const timer = setTimeout(() => stop.abort(), options.timeout ?? 30000);
  let r: Response;
  try {
    r = await fetch(`${API}/api/v1/${path}`, {
      method: options.method ?? (options.json || options.form ? 'POST' : 'GET'),
      headers: { Accept: 'application/json', ...(options.json ? { 'Content-Type': 'application/json' } : {}), ...(token ? { Authorization: `Bearer ${token}` } : {}) },
      body: options.form ?? (options.json ? JSON.stringify(options.json) : undefined),
      signal: stop.signal,
    });
  } catch {
    throw new ApiError('No connection to the farm server.', 0);
  } finally {
    clearTimeout(timer);
  }
  const body = r.status === 204 ? null : await r.json().catch(() => null);
  if (!r.ok) {
    const first = body?.errors ? (Object.values(body.errors)[0] as string[])[0] : body?.message;
    throw new ApiError(first ?? 'Something went wrong. Please try again.', r.status);
  }
  return body as T;
}

export const today = () => { const d = new Date(); return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };
export const newId = () => Crypto.randomUUID();
export const money = (v: number) => `${v < 0 ? '-' : ''}$${Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

type Ctx = {
  state: 'loading' | 'out' | 'in'; farm: Farm | null; online: boolean; waiting: number; problems: string[];
  signIn: (path: 'login' | 'register', data: Record<string, string>) => Promise<void>; signOut: () => Promise<void>;
  save: (type: Action, data: Record<string, unknown>) => Promise<void>; refresh: () => Promise<void>; clearProblems: () => void;
  can: (area: string) => boolean;
};
const FarmContext = createContext<Ctx | null>(null);
export const useFarm = () => useContext(FarmContext)!;

export function FarmProvider({ children }: { children: ReactNode }) {
  const [state, setState] = useState<Ctx['state']>('loading');
  const [farm, setFarm] = useState<Farm | null>(null);
  const [online, setOnline] = useState(true);
  const [waiting, setWaiting] = useState(0);
  const [problems, setProblems] = useState<string[]>([]);
  const running = useRef<Promise<void> | null>(null);

  const reset = useCallback(async () => {
    token = null;
    await storage.secret.clear();
    await storage.wipe();
    await notify.clearAll();
    setFarm(null); setWaiting(0); setProblems([]); setState('out');
  }, []);

  const sync = useCallback(async () => {
    try {
      const queue = await storage.queueAll();
      for (let i = 0; i < queue.length; i += 100) {
        const actions = queue.slice(i, i + 100).map(q => ({ uuid: q.uuid, ...JSON.parse(q.body) }));
        const { results } = await api<{ results: { uuid: string; ok: boolean; error?: string }[] }>('sync', { json: { actions } });
        // A refused action will never succeed by retrying, so tell the farmer and drop it.
        const refused = results.filter(r => !r.ok).map(r => r.error ?? 'An item was refused.');
        if (refused.length) setProblems(p => [...p, ...refused]);
        for (const r of results) await storage.queueRemove(r.uuid);
      }
      const fresh = await api<Farm>('bootstrap');
      await storage.write('farm', fresh);
      setFarm(fresh); setOnline(true);
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) {
        // Keep unsent work on the phone: only the sign-in is cleared.
        token = null; await storage.secret.clear(); setState('out');
      } else if (e instanceof ApiError && e.status === 0) setOnline(false);
      else setProblems(p => [...new Set([...p, (e as Error).message])]);
    } finally {
      setWaiting((await storage.queueAll()).length);
    }
  }, []);

  /** One sync at a time. Callers share the run in progress. */
  const refresh = useCallback(() => (running.current ??= sync().finally(() => { running.current = null; })), [sync]);

  useEffect(() => {
    void (async () => {
      token = await storage.secret.get();
      if (!token) return setState('out');
      setFarm(await storage.read<Farm>('farm'));
      setState('in');
      void refresh();
    })();
  }, [refresh]);

  // The phone's own alarms ring with no signal and with the app closed.
  const reminders = farm?.reminders;
  useEffect(() => { if (state === 'in' && reminders) void notify.schedule(reminders); }, [state, reminders]);

  useEffect(() => {
    if (state !== 'in') return;
    const timer = setInterval(() => void refresh(), 60000);
    const sub = AppState.addEventListener('change', s => { if (s === 'active') void refresh(); });
    return () => { clearInterval(timer); sub.remove(); };
  }, [state, refresh]);

  const value = useMemo<Ctx>(() => ({
    state, farm, online, waiting, problems, refresh,
    clearProblems: () => setProblems([]),
    can: area => !!farm?.areas.includes(area),
    signIn: async (path, data) => {
      const r = await api<{ token: string; user: { id: number } }>(path, { json: data });
      // A different person must not inherit the last user's unsent work or cached farm.
      if ((await storage.read<number>('user')) !== r.user.id) await storage.wipe();
      await storage.write('user', r.user.id);
      token = r.token;
      await storage.secret.set(r.token);
      setState('in');
      await refresh();
    },
    signOut: async () => { await api('logout', { method: 'POST' }).catch(() => undefined); await reset(); },
    save: async (type, data) => {
      await storage.queueAdd(newId(), JSON.stringify({ type, data }));
      setWaiting(n => n + 1);
      if (type === 'task') setFarm(f => f && { ...f, tasks: f.tasks.filter(t => t.id !== data.task_id) });
      if (type === 'reminder') setFarm(f => f && { ...f, reminders: f.reminders.map(r => (r.id === data.reminder_id && r.date === data.date ? { ...r, done: true } : r)) });
      // A sync already running has read the queue, so send this item straight after it.
      void (running.current ? running.current.then(refresh) : refresh());
    },
  }), [state, farm, online, waiting, problems, refresh, reset]);

  return <FarmContext.Provider value={value}>{children}</FarmContext.Provider>;
}
