import * as SecureStore from 'expo-secure-store';
import * as SQLite from 'expo-sqlite';

// Phone storage: the sign-in token is encrypted, everything else is in SQLite.
const opening = (async () => {
  const db = await SQLite.openDatabaseAsync('farm.db');
  await db.execAsync(`CREATE TABLE IF NOT EXISTS kv (k TEXT PRIMARY KEY, v TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS queue (n INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT UNIQUE NOT NULL, body TEXT NOT NULL);`);
  return db;
})();

export const secret = {
  get: () => SecureStore.getItemAsync('token'),
  set: (v: string) => SecureStore.setItemAsync('token', v),
  clear: () => SecureStore.deleteItemAsync('token'),
};
export async function read<T>(k: string): Promise<T | null> {
  const [row] = await (await opening).getAllAsync<{ v: string }>('SELECT v FROM kv WHERE k = ?', [k]);
  return row ? JSON.parse(row.v) : null;
}
export async function write(k: string, v: unknown) {
  await (await opening).runAsync('INSERT OR REPLACE INTO kv (k, v) VALUES (?, ?)', [k, JSON.stringify(v)]);
}
export async function queueAll(): Promise<{ uuid: string; body: string }[]> {
  return (await opening).getAllAsync('SELECT uuid, body FROM queue ORDER BY n');
}
export async function queueAdd(uuid: string, body: string) {
  await (await opening).runAsync('INSERT INTO queue (uuid, body) VALUES (?, ?)', [uuid, body]);
}
export async function queueRemove(uuid: string) {
  await (await opening).runAsync('DELETE FROM queue WHERE uuid = ?', [uuid]);
}
export async function wipe() {
  await (await opening).execAsync('DELETE FROM kv; DELETE FROM queue;');
}
