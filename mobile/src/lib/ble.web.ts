import type { Values } from './decoders';

export type Found = { id: string; name: string; profile: 'bthome' | 'ble_thermometer'; values: Values };
const no = () => Promise.reject(new Error('Bluetooth works in the phone app, not in the browser preview.'));
export const scan = (_f: (f: Found) => void, _e: (m: string) => void): Promise<() => void> => no();
export const readThermometer = (_id: string): Promise<number> => no();
