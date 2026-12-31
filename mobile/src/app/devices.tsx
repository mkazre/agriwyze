import { router, useFocusEffect } from 'expo-router';
import { useCallback, useRef, useState } from 'react';
import { View } from 'react-native';
import * as ble from '@/lib/ble';
import { api, useFarm, type FarmDevice } from '@/lib/farm';
import { pageLink } from '@/lib/pages';
import { Button, Card, Choice, Field, go, Note, num, Row, Screen, T, Tag } from '@/ui';

const METRICS: [string, string][] = [['temperature', 'Temperature °C'], ['humidity', 'Humidity %'], ['soil_moisture', 'Soil moisture %'], ['ph', 'pH'], ['ec', 'Conductivity µS/cm'], ['ammonia', 'Ammonia ppm'], ['grain_moisture', 'Grain moisture %'], ['milk_fat', 'Milk fat %'], ['milk_snf', 'Milk solids %'], ['dissolved_oxygen', 'Dissolved oxygen mg/L'], ['weight', 'Weight kg'], ['rainfall', 'Rain mm']];

export default function Devices() {
  const { farm, save, can, refresh } = useFarm();
  const [found, setFound] = useState<Record<string, ble.Found>>({});
  const [scanning, setScanning] = useState(false);
  const [note, setNote] = useState<['good' | 'critical', string] | null>(null);
  const [busy, setBusy] = useState('');
  const [device, setDevice] = useState<number | null>(null);
  const [metric, setMetric] = useState('temperature');
  const [value, setValue] = useState('');
  const stop = useRef<(() => void) | null>(null);
  const halt = useCallback(() => { stop.current?.(); stop.current = null; setScanning(false); }, []);
  useFocusEffect(useCallback(() => halt, [halt]));

  const fail = (e: unknown) => setNote(['critical', (e as Error).message]);
  const start = async () => {
    setNote(null); setScanning(true);
    try { stop.current = await ble.scan(f => setFound(x => ({ ...x, [f.id]: f })), m => { halt(); setNote(['critical', m]); }); } catch (e) { setScanning(false); fail(e); }
  };
  const known = (f: ble.Found): FarmDevice | undefined => farm?.devices.find(d => d.external_id === f.id);
  const register = async (f: ble.Found) => {
    setBusy(f.id);
    try { await api('devices', { json: { name: f.name, profile: f.profile, external_id: f.id } }); await refresh(); setNote(['good', `${f.name} added.`]); } catch (e) { fail(e); }
    setBusy('');
  };
  const record = async (f: ble.Found, d: FarmDevice) => {
    setBusy(f.id);
    try {
      halt();
      const { packet: _packet, ...values } = f.profile === 'ble_thermometer' ? { temperature: await ble.readThermometer(f.id), packet: 0 } : f.values;
      await save('reading', { device_id: d.id, values, at: new Date().toISOString() });
      setNote(['good', `Saved: ${Object.entries(values).map(([k, v]) => `${k.replace('_', ' ')} ${v}`).join(', ')}`]);
    } catch (e) { fail(e); }
    setBusy('');
  };
  const typed = async () => {
    const n = num(value);
    if (!device || n === null) return setNote(['critical', 'Choose a device and enter the reading.']);
    await save('reading', { device_id: device, values: { [metric]: n }, at: new Date().toISOString() });
    setValue(''); setNote(['good', 'Reading saved.']);
  };
  const list = Object.values(found);
  return (
    <Screen>
      {note && <Note tone={note[0]}>{note[1]}</Note>}
      <Card title="Bluetooth sensors">
        <T soft>Stand within a few metres of the sensor.</T>
        <Button icon={scanning ? 'x' : 'bluetooth'} title={scanning ? 'Stop' : 'Look for sensors'} onPress={() => scanning ? halt() : void start()} />
        {scanning && list.length === 0 && <T soft>Listening.</T>}
        {list.map(f => { const d = known(f); return (
          <View key={f.id} style={{ gap: 6 }}><T bold>{d?.name ?? f.name}</T>
            <Row>{Object.entries(f.values).filter(([k]) => k !== 'packet').map(([k, v]) => <Tag key={k}>{k.replace('_', ' ')} {v}</Tag>)}{f.profile === 'ble_thermometer' && <Tag>Thermometer</Tag>}</Row>
            {d ? <Button kind="alt" busy={busy === f.id} title={f.profile === 'ble_thermometer' ? 'Connect and take reading' : 'Save this reading'} onPress={() => void record(f, d)} /> : can('devices') ? <Button kind="alt" busy={busy === f.id} title="Add to my farm" onPress={() => void register(f)} /> : <T soft>Ask your manager to add this sensor.</T>}
          </View>); })}
      </Card>
      <Card title="Ear tags"><T soft>Pair your tag reader as a Bluetooth keyboard in the phone settings, then scan.</T><Button kind="lime" icon="scan" title="Scan a tag" onPress={() => router.push('/animal')} /></Card>
      {can('devices') && <Button kind="alt" icon="chart" title="All devices and their readings" onPress={() => go(pageLink('/admin/devices'))} />}
      <Card title="Type a reading">
        {farm?.devices.length ? <><Choice label="Device" options={farm.devices.map(d => [d.id, d.name])} value={device} onChange={setDevice} /><Choice label="Reading" options={METRICS} value={metric} onChange={setMetric} /><Field label="Value" keyboardType="numbers-and-punctuation" value={value} onChangeText={setValue} /><Button title="Save reading" onPress={() => void typed()} /></> : <T soft>Add an instrument first. Choose “Any instrument, typed by hand”.</T>}
      </Card>
    </Screen>
  );
}
