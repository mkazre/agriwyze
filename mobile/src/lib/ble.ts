import { PermissionsAndroid, Platform } from 'react-native';
import { BleManager, State, type Device } from 'react-native-ble-plx';
import { decodeBTHome, decodeThermometer, fromBase64, type Values } from './decoders';

export type Found = { id: string; name: string; profile: 'bthome' | 'ble_thermometer'; values: Values };

const BTHOME = '0000fcd2-0000-1000-8000-00805f9b34fb';
const THERMOMETER = '00001809-0000-1000-8000-00805f9b34fb';
const MEASUREMENT = '00002a1c-0000-1000-8000-00805f9b34fb';
let manager: BleManager | null = null;

async function ready(): Promise<BleManager> {
  if (Platform.OS === 'android') {
    const wanted = Number(Platform.Version) >= 31
      ? [PermissionsAndroid.PERMISSIONS.BLUETOOTH_SCAN, PermissionsAndroid.PERMISSIONS.BLUETOOTH_CONNECT]
      : [PermissionsAndroid.PERMISSIONS.ACCESS_FINE_LOCATION];
    const got = await PermissionsAndroid.requestMultiple(wanted);
    if (Object.values(got).some(v => v !== 'granted')) throw new Error('Allow Bluetooth for this app in your phone settings.');
  }
  try {
    manager ??= new BleManager();
  } catch {
    throw new Error('Bluetooth needs the installed app. It does not work inside Expo Go.');
  }
  const m = manager;
  const state = await new Promise<State>(resolve => {
    const timer = setTimeout(() => { sub.remove(); resolve(State.Unknown); }, 4000);
    const sub = m.onStateChange(s => {
      if (s === State.Unknown || s === State.Resetting) return;
      clearTimeout(timer); sub.remove(); resolve(s);
    }, true);
  });
  if (state !== State.PoweredOn) throw new Error('Turn on Bluetooth and try again.');
  return m;
}

/** Listens for sensors until the returned function is called. */
export async function scan(onFound: (f: Found) => void, onError: (message: string) => void): Promise<() => void> {
  const m = await ready();
  await m.startDeviceScan([BTHOME, THERMOMETER], { allowDuplicates: true }, (error, d) => {
    if (error) return onError(error.message);
    if (!d) return;
    const name = d.localName ?? d.name ?? 'Unnamed sensor';
    const data = Object.entries(d.serviceData ?? {}).find(([k]) => k.toLowerCase() === BTHOME)?.[1];
    const values = data ? decodeBTHome(fromBase64(data)) : null;
    if (values) onFound({ id: d.id, name, profile: 'bthome', values });
    else if (d.serviceUUIDs?.some(u => u.toLowerCase() === THERMOMETER)) onFound({ id: d.id, name, profile: 'ble_thermometer', values: {} });
  });
  return () => { void m.stopDeviceScan(); };
}

/** Connects to a standard thermometer and waits up to 60 seconds for one reading. */
export async function readThermometer(id: string): Promise<number> {
  const m = await ready();
  await m.stopDeviceScan();
  let device: Device | null = null;
  try {
    device = await m.connectToDevice(id, { timeout: 15000 });
    await device.discoverAllServicesAndCharacteristics();
    return await new Promise<number>((resolve, reject) => {
      const timer = setTimeout(() => { sub.remove(); reject(new Error('No reading arrived. Take the temperature, then try again.')); }, 60000);
      const sub = m.monitorCharacteristicForDevice(id, THERMOMETER, MEASUREMENT, (error, c) => {
        const value = c?.value ? decodeThermometer(fromBase64(c.value)) : null;
        if (!error && value === null) return;
        clearTimeout(timer); sub.remove();
        if (value !== null) resolve(value); else reject(new Error('The thermometer disconnected.'));
      });
    });
  } finally {
    await device?.cancelConnection().catch(() => undefined);
  }
}
