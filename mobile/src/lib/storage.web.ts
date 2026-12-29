// Browser preview only. The phone app uses encrypted storage and SQLite.
type Item = { uuid: string; body: string };
const load = <T,>(k: string): T | null => JSON.parse(localStorage.getItem(k) ?? 'null');

export const secret = {
  get: async () => sessionStorage.getItem('token'),
  set: async (v: string) => sessionStorage.setItem('token', v),
  clear: async () => sessionStorage.removeItem('token'),
};
export async function read<T>(k: string): Promise<T | null> { return load<T>('kv.' + k); }
export async function write(k: string, v: unknown) { localStorage.setItem('kv.' + k, JSON.stringify(v)); }
export async function queueAll(): Promise<Item[]> { return load<Item[]>('queue') ?? []; }
export async function queueAdd(uuid: string, body: string) { localStorage.setItem('queue', JSON.stringify([...(await queueAll()), { uuid, body }])); }
export async function queueRemove(uuid: string) { localStorage.setItem('queue', JSON.stringify((await queueAll()).filter(i => i.uuid !== uuid))); }
export async function wipe() { localStorage.clear(); }
