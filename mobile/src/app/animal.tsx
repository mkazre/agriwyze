import { useState } from 'react';
import { cleanTag } from '@/lib/decoders';
import { api, today, useFarm } from '@/lib/farm';
import * as ble from '@/lib/ble';
import { Button, Card, Choice, Field, Note, num, Row, Screen, T, Tag } from '@/ui';

type Animal = { id: number; tag: string; name: string | null; species: string; breed: string | null; sex: string; status: string; born_on: string | null; group: string | null; events: { date: string; type: string; value: number | null; detail: string | null }[]; treatments: { date: string; product: string; reason: string | null; clear_on: string }[] };

export default function AnimalScreen() {
  const { farm, save } = useFarm();
  const [code, setCode] = useState('');
  const [animal, setAnimal] = useState<Animal | null>(null);
  const [type, setType] = useState('weight');
  const [value, setValue] = useState('');
  const [detail, setDetail] = useState('');
  const [note, setNote] = useState<['good' | 'critical', string] | null>(null);
  const [busy, setBusy] = useState(false);
  const thermometer = farm?.devices.find(d => d.profile === 'ble_thermometer');

  const find = async (text: string) => {
    const tag = cleanTag(text);
    if (!tag) return;
    setBusy(true); setNote(null); setAnimal(null);
    try { setAnimal(await api<Animal>(`animals/${encodeURIComponent(tag)}`)); } catch (e) { setNote(['critical', (e as { status?: number }).status === 404 ? `No animal has the tag ${tag}.` : (e as Error).message]); }
    setBusy(false); setCode('');
  };
  const add = async () => {
    const n = value.trim() ? num(value) : null;
    if (value.trim() && n === null) return setNote(['critical', 'Check the number.']);
    if (n === null && !detail.trim()) return setNote(['critical', 'Enter a value or some details.']);
    await save('animal_event', { animal_id: animal!.id, date: today(), type, value: n, detail: detail.trim() || null });
    setValue(''); setDetail(''); setNote(['good', `Saved for ${animal!.tag}. Scan the next animal.`]);
  };
  const takeTemperature = async () => {
    setBusy(true); setNote(null);
    try {
      const t = await ble.readThermometer(thermometer!.external_id!);
      await save('reading', { device_id: thermometer!.id, animal_id: animal!.id, values: { body_temperature: t }, at: new Date().toISOString() });
      setNote(['good', `${t}°C saved for ${animal!.tag}.`]);
    } catch (e) { setNote(['critical', (e as Error).message]); }
    setBusy(false);
  };
  const blocked = animal?.treatments.find(t => t.clear_on > today());
  return (
    <Screen>
      {note && <Note tone={note[0]}>{note[1]}</Note>}
      <Card title="Scan or type a tag"><Field label="Tag" autoFocus autoCapitalize="characters" value={code} onChangeText={setCode} onSubmitEditing={e => void find(e.nativeEvent.text)} submitBehavior="submit" returnKeyType="search" /><Button title="Find" busy={busy} onPress={() => void find(code)} /></Card>
      {animal && <>
        <T big>{animal.tag} {animal.name}</T>
        <Row><Tag tone={animal.status === 'active' ? 'good' : 'critical'}>{animal.status}</Tag><T soft>{[animal.breed, animal.species, animal.sex === 'F' ? 'female' : 'male', animal.born_on && `born ${animal.born_on}`, animal.group].filter(Boolean).join(', ')}</T></Row>
        {blocked && <Note tone="critical">Do not sell or slaughter until {blocked.clear_on}: {blocked.product}.</Note>}
        <Card title="Add a record">
          <Choice label="What?" options={[['weight', 'Weight (kg)'], ['milk', 'Milk (L)'], ['body_condition', 'Condition score'], ['mating', 'Mating'], ['pregnancy_check', 'Pregnancy check'], ['birth', 'Birth'], ['dip', 'Dip'], ['vaccination', 'Vaccination'], ['movement', 'Movement']]} value={type} onChange={setType} />
          <Field label="Value" keyboardType="decimal-pad" value={value} onChangeText={setValue} /><Field label="Details" value={detail} onChangeText={setDetail} />
          <Button title="Save" onPress={() => void add()} />
          {thermometer?.external_id && <Button kind="alt" title="Take temperature by Bluetooth" busy={busy} onPress={() => void takeTemperature()} />}
        </Card>
        <Card title="History">{animal.events.length === 0 && <T soft>No events yet.</T>}{animal.events.map((e, i) => <T key={i}>{e.date}: {e.type.replace('_', ' ')} {e.value ?? ''} {e.detail ?? ''}</T>)}</Card>
      </>}
    </Screen>
  );
}
