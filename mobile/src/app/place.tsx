import * as Location from 'expo-location';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { View } from 'react-native';
import { api, useFarm } from '@/lib/farm';
import { Button, Card, Field, Line, Note, Screen, T } from '@/ui';
import { PinMap, type MapAt, type Pin } from '@/ui-map';

type Saved = { region: string | null; street: string | null; latitude: number | null; longitude: number | null; weather: string | null; start: Pin & { zoom: number }; map: boolean };
type Found = { exact: boolean; places: { name: string; about: string; lat: number; lon: number }[] };

/** Where the farm is: type the address, tap the map, or stand on the farm and use the phone's position. */
export default function Place() {
  const { refresh } = useFarm();
  const [d, setD] = useState<Saved | null>(null);
  const [region, setRegion] = useState('');
  const [street, setStreet] = useState('');
  const [pin, setPin] = useState<Pin | null>(null);
  const [at, setAt] = useState<MapAt | null>(null);
  const [found, setFound] = useState<Found | null>(null);
  const [say, setSay] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState('');
  useEffect(() => {
    api<Saved>('place').then(r => {
      setD(r); setRegion(r.region ?? ''); setStreet(r.street ?? '');
      const p = r.latitude !== null && r.longitude !== null ? { lat: r.latitude, lon: r.longitude } : null;
      setPin(p); setAt(p ? { ...p, zoom: 14, pinned: true } : { ...r.start, pinned: false });
    }).catch(e => setError((e as Error).message));
  }, []);
  const run = async (name: string, job: () => Promise<void>) => { setBusy(name); setError(''); try { await job(); } catch (e) { setError((e as Error).message); } setBusy(''); };
  const put = (p: Pin, text: string) => { setPin(p); setAt({ ...p, zoom: 15, pinned: true }); setFound(null); setSay(text); };

  const find = () => run('find', async () => {
    const q = [street.trim(), street.toLowerCase().includes(region.trim().toLowerCase()) ? '' : region.trim()].filter(Boolean).join(', ').slice(0, 200);
    const r = await api<Found>(`place/find?q=${encodeURIComponent(q)}`);
    setFound(r);
    setSay(!r.places.length ? 'We could not find that address. Try the road, village or nearest town, or tap the map.' : r.exact ? 'Choose the right one.' : 'We could not find the exact address. Choose the nearest one, then move the pin to your farm.');
  });
  const here = () => run('here', async () => {
    if (!(await Location.requestForegroundPermissionsAsync()).granted) throw new Error('We may not see where you are. Search your address or tap the map.');
    const p = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.High });
    put({ lat: +p.coords.latitude.toFixed(6), lon: +p.coords.longitude.toFixed(6) }, (p.coords.accuracy ?? 0) > 1000 ? 'This is only a rough position. Move the pin to your farm, then save.' : 'Found. Check the pin, then save.');
  });
  const save = () => run('save', async () => {
    await api('place', { json: { region: region.trim() || null, street: street.trim() || null, latitude: pin?.lat ?? null, longitude: pin?.lon ?? null } });
    await refresh();
    router.back();
  });

  if (!d) return <Screen>{error ? <Note tone="warning">{error}</Note> : <T soft>Loading.</T>}</Screen>;
  return (
    <Screen>
      <T soft>Pin your farm, so that the weather and advice are for your own land and not for the whole district.</T>
      <Card>
        <Field label="District or region" placeholder="Goromonzi" value={region} onChangeText={setRegion} />
        <Field label="Farm address" placeholder="Plot 12, Shamva Road, Bindura" value={street} onChangeText={setStreet} maxLength={200} />
        {d.map && <Button kind="alt" title="Find it on the map" busy={busy === 'find'} disabled={street.trim().length < 3 && region.trim().length < 3} onPress={() => void find()} />}
        <Button kind="alt" icon="flag" title="Use where I am now" busy={busy === 'here'} onPress={() => void here()} />
        {say !== '' && <T>{say}</T>}
        {found?.places.map((p, i) => <Line key={i} icon="flag" title={p.name} about={p.about} onPress={() => put(p, `The pin is at ${p.name}. Move it to your farm if it is not exact, then save.`)} />)}
      </Card>
      {d.map && at && <View style={{ gap: 8 }}><PinMap at={at} onPin={p => { setPin(p); setSay('The pin is set. Save to keep it.'); }} /><T soft>Tap the map to put the pin on your farm, or drag the pin to your gate or homestead.</T></View>}
      {pin && <T soft>{`GPS: ${pin.lat}, ${pin.lon}`}</T>}
      {error !== '' && <Note tone="critical">{error}</Note>}
      <Button title="Save the place" busy={busy === 'save'} onPress={() => void save()} />
      {pin && <Button kind="alt" icon="x" title="Remove the pin" onPress={() => { setPin(null); setAt({ ...d.start, pinned: false }); setSay('The pin is removed. Save to keep it that way.'); }} />}
    </Screen>
  );
}
