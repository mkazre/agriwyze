import * as Crypto from 'expo-crypto';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { AppState } from 'react-native';
import * as notify from './notify';
import { jobAlarms, type Reminder } from './reminders';
import * as storage from './storage';

export type Kpi = { label: string; value: number; unit: string; state: 'good' | 'warning' | 'critical' | null; hint: string | null };
export type Cycle = { id: number; name: string; enterprise: string; kind: string; icon: string; doctor: 'plant' | 'animal'; feeding: boolean; quantity: number; hectares: number | null; started_on: string; fields: string[]; kpis: Kpi[]; expect?: Record<string, number>; waits?: { meat: string | null; milk: string | null } };
export type Task = { id: number; title: string; instructions: string | null; priority: string; cycle_id: number | null; due_on: string; mode?: 'do' | 'check' | 'vet' | null; uses?: { key: string; name: string }[] };
export type Score = { percent: number | null; done: number; due: number; late: number; streak: number };
export type Insight = { theme: string; level: 'critical' | 'warning' | 'good' | 'info'; title: string; why: string; do: string; url: string; link: string };
export type Account = { id: number; code: string; name: string; type: string; group: string | null };
export type FarmDevice = { id: number; name: string; profile: string; external_id: string | null; cycle_id: number | null };
export type Farm = {
  farm: { id: number; name: string; region: string | null; currency: string; purpose: string | null; experience: string | null; address: string; onboarded: boolean; owner: boolean };
  user: { id: number; name: string; level: number }; plan: { name: string | null; state: string; ends: string | null };
  features: string[]; shown: string[]; toured: boolean; setup: Step[]; hint: Hint | null; answers: number;
  areas: string[];
  money: { cash: number; income: number; cost: number; profit: number } | null;
  accounts: Account[]; cycles: Cycle[]; tasks: Task[]; devices: FarmDevice[];
  reminders: Reminder[]; season: { title: string; name: string; weather: string; jobs: { for: string; title: string; why: string }[] };
  score?: Score; insights?: Insight[];
  alerts: { id: number; title: string; body: string | null; level: string }[];
};
export type Step = { key: string; title: string; why: string; url: string; done: boolean; must: boolean };
export type Hint = { url: string; name: string; icon: string; why: string; new: boolean };
export type Place = { id: number; name: string; role: string; address: string };
type Session = { token: string; user: { id: number }; farms: Place[] };
type Action = 'record' | 'task' | 'reminder' | 'animal_event' | 'money' | 'reading';

export const API = (process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8000').replace(/\/$/, '');
export class ApiError extends Error { constructor(message: string, public status: number, public ticket = false) { super(message); } }

let token: string | null = null;
let farmId: number | null = null;

/** Signs the request in, and says which farm it is for. */
export const keys = (): Record<string, string> => ({ ...(token ? { Authorization: `Bearer ${token}` } : {}), ...(farmId ? { 'X-Farm-Id': String(farmId) } : {}) });

export async function api<T>(path: string, options: { method?: string; json?: unknown; form?: FormData; timeout?: number } = {}): Promise<T> {
  const stop = new AbortController();
  const timer = setTimeout(() => stop.abort(), options.timeout ?? 30000);
  let r: Response;
  try {
    r = await fetch(`${API}/api/v1/${path}`, {
      method: options.method ?? (options.json || options.form ? 'POST' : 'GET'),
      headers: { Accept: 'application/json', ...(options.json ? { 'Content-Type': 'application/json' } : {}), ...keys() },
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
    throw new ApiError(first ?? 'Something went wrong. Please try again.', r.status, !!body?.ticket);
  }
  return body as T;
}

/** Refused because of the package or the subscription. */
export const isLocked = (e: ApiError) => e.status === 402 || e.status === 403;
export const today = () => { const d = new Date(); return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
/** 2026-12-30 as "30 Dec", with the year when it is not this one. */
export const day = (d: string) => `${Number(d.slice(8, 10))} ${MONTHS[Number(d.slice(5, 7)) - 1]}${d.slice(0, 4) === today().slice(0, 4) ? '' : ` ${d.slice(0, 4)}`}`;
export const newId = () => Crypto.randomUUID();
export const money = (v: number) => `${v < 0 ? '-' : ''}$${Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

type Ctx = {
  state: 'loading' | 'out' | 'choose' | 'in'; farms: Place[]; locked: string; farm: Farm | null; online: boolean; waiting: number; problems: string[];
  signIn: (path: 'login' | 'register' | 'login/check', data: Record<string, string>) => Promise<void>; signOut: () => Promise<void>; choose: (id: number) => Promise<void>;
  save: (type: Action, data: Record<string, unknown>) => Promise<void>; refresh: () => Promise<void>; clearProblems: () => void;
  can: (area: string) => boolean;
  /** True when the package includes it. */
  has: (feature: string) => boolean;
};
const FarmContext = createContext<Ctx | null>(null);
export const useFarm = () => useContext(FarmContext)!;

export function FarmProvider({ children }: { children: ReactNode }) {
  const [state, setState] = useState<Ctx['state']>('loading');
  const [farm, setFarm] = useState<Farm | null>(null);
  const [farms, setFarms] = useState<Place[]>([]);
  const [locked, setLocked] = useState('');
  const [online, setOnline] = useState(true);
  const [waiting, setWaiting] = useState(0);
  const [problems, setProblems] = useState<string[]>([]);
  const running = useRef<Promise<void> | null>(null);

  const reset = useCallback(async () => {
    token = null; farmId = null;
    await storage.secret.clear();
    await storage.wipe();
    await notify.clearAll();
    setFarm(null); setFarms([]); setLocked(''); setWaiting(0); setProblems([]); setState('out');
  }, []);

  const sync = useCallback(async () => {
    try {
      const queue = await storage.queueAll();
      try {
        for (let i = 0; i < queue.length; i += 100) {
          const actions = queue.slice(i, i + 100).map(q => ({ uuid: q.uuid, ...JSON.parse(q.body) }));
          const { results } = await api<{ results: { uuid: string; ok: boolean; error?: string }[] }>('sync', { json: { actions } });
          // A refused action will never succeed by retrying, so tell the farmer and drop it.
          const refused = results.filter(r => !r.ok).map(r => r.error ?? 'An item was refused.');
          if (refused.length) setProblems(p => [...p, ...refused]);
          for (const r of results) await storage.queueRemove(r.uuid);
        }
      } catch (e) {
        // After a subscription ends, saved work waits on the phone and the farm can still be read.
        if (!(e instanceof ApiError && isLocked(e))) throw e;
      }
      const fresh = await api<Farm>('bootstrap');
      await storage.write('farm', fresh);
      setFarm(fresh); setOnline(true); setLocked(fresh.plan.state === 'ended' ? 'Your subscription has ended. You can read everything, but nothing new is saved until you renew.' : '');
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) {
        // Keep unsent work on the phone: only the sign-in is cleared.
        token = null; await storage.secret.clear(); setState('out');
      } else if (e instanceof ApiError && e.status === 0) setOnline(false);
      else if (e instanceof ApiError && isLocked(e)) setLocked(e.message);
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
      farmId = await storage.read<number>('farmId');
      const places = await storage.read<Place[]>('farms') ?? [];
      setFarms(places);
      if (!farmId && places.length > 1) return setState('choose');
      setFarm(await storage.read<Farm>('farm'));
      setState('in');
      void refresh();
    })();
  }, [refresh]);

  // The phone's own alarms ring with no signal and with the app closed.
  const reminders = farm?.reminders; const tasks = farm?.tasks;
  useEffect(() => { if (state === 'in' && reminders) void notify.schedule([...reminders, ...jobAlarms(tasks ?? [])]); }, [state, reminders, tasks]);

  useEffect(() => {
    if (state !== 'in') return;
    const timer = setInterval(() => void refresh(), 60000);
    const sub = AppState.addEventListener('change', s => { if (s === 'active') void refresh(); });
    return () => { clearInterval(timer); sub.remove(); };
  }, [state, refresh]);

  const value = useMemo<Ctx>(() => ({
    state, farms, locked, farm, online, waiting, problems, refresh,
    clearProblems: () => setProblems([]),
    can: area => !!farm?.areas.includes(area),
    // A copy saved by an older version of the app has no list: the server still decides.
    has: feature => farm?.features?.includes(feature) ?? true,
    signIn: async (path, data) => {
      farmId = null;
      const r = await api<Session>(path, { json: data });
      // A different person must not inherit the last user's unsent work or cached farm.
      if ((await storage.read<number>('user')) !== r.user.id) await storage.wipe();
      await storage.write('user', r.user.id);
      token = r.token;
      await storage.secret.set(r.token);
      // The email decides the farm. Only people with more than one are asked.
      const last = await storage.read<number>('farmId');
      const pick = r.farms.length === 1 ? r.farms[0].id : r.farms.find(f => f.id === last)?.id ?? null;
      farmId = pick;
      await storage.write('farms', r.farms); setFarms(r.farms);
      if (!pick) { setFarm(null); return setState(r.farms.length ? 'choose' : 'in'); }
      await storage.write('farmId', pick);
      setState('in');
      await refresh();
    },
    choose: async id => {
      await running.current;
      // Unsent work belongs to the farm it was written for.
      if ((await storage.queueAll()).length) throw new Error('Some work has not been sent yet. Connect first, then change farm.');
      farmId = id;
      await storage.write('farmId', id); await storage.write('farm', null);
      setFarm(null); setLocked(''); setState('in');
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
  }), [state, farms, locked, farm, online, waiting, problems, refresh, reset]);

  return <FarmContext.Provider value={value}>{children}</FarmContext.Provider>;
}
