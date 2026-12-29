import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useRef, useState } from 'react';
import { Image, Pressable } from 'react-native';
import { Told } from '@/help';
import { api, day, newId, useFarm } from '@/lib/farm';
import { photoPart } from '@/lib/photo';
import { pickPhotos } from '@/lib/pick';
import type { Scan } from '@/lib/scan';
import { Button, Card, Choice, Field, Note, Row, Screen, T, Tag } from '@/ui';

const MAX = 4;

export default function Doctor() {
  const { farm } = useFarm();
  const { cycle: fromCycle, previous } = useLocalSearchParams<{ cycle?: string; previous?: string }>();
  const [subject, setSubject] = useState<'plant' | 'animal'>('plant');
  const [cycleId, setCycleId] = useState<number>(0);
  const [species, setSpecies] = useState('');
  const [symptoms, setSymptoms] = useState('');
  const [photos, setPhotos] = useState<string[]>([]);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [scans, setScans] = useState<Scan[]>([]);
  const uuid = useRef(newId()); // kept until success, so a retry never creates a second scan

  const pick = useCallback((id: number) => {
    setCycleId(id);
    const c = farm?.cycles.find(x => x.id === id);
    if (c) { setSubject(c.doctor); setSpecies(c.kind); }
  }, [farm]);

  useFocusEffect(useCallback(() => {
    if (fromCycle) pick(Number(fromCycle));
    api<Scan[]>('scans').then(setScans).catch(() => undefined);
  }, [fromCycle, pick]));

  const add = async (camera: boolean) => {
    setError('');
    try { const more = await pickPhotos(camera, MAX - photos.length); setPhotos(p => [...p, ...more]); } catch (e) { setError((e as Error).message); }
  };

  const send = async () => {
    setBusy(true); setError('');
    try {
      const form = new FormData();
      form.append('uuid', uuid.current); form.append('subject', subject); form.append('species', species.trim());
      if (symptoms.trim()) form.append('symptoms', symptoms.trim());
      if (cycleId) form.append('cycle_id', String(cycleId));
      if (previous) form.append('previous_id', previous);
      for (const p of photos) form.append('photos[]', await photoPart(p), 'scan.jpg');
      const scan = await api<Scan>('scans', { form, timeout: 120000 });
      uuid.current = newId();
      setPhotos([]); setSymptoms('');
      router.push(`/scan/${scan.id}`);
    } catch (e) { setError(`${(e as Error).message} Your photos are still here.`); }
    setBusy(false);
  };

  return (
    <Screen>
      <Card title={previous ? 'Follow-up scan' : 'New scan'} icon="camera">
        {error !== '' && <Note tone="critical">{error}</Note>}
        <Choice label="What is it?" options={[['plant', 'Plant'], ['animal', 'Animal']]} value={subject} onChange={setSubject} />
        {!!farm?.cycles.length && <Choice label="Where is it from?" options={[[0, 'Other'], ...farm.cycles.map(c => [c.id, c.name] as [number, string])]} value={cycleId} onChange={pick} />}
        <Field label="Crop or species" placeholder="Tomato, broiler, goat" value={species} onChangeText={setSpecies} />
        <Told>One photo of the whole plant or animal, then close-ups in daylight. For leaves, include the underside.</Told>
        <Row>{photos.map((p, i) => <Pressable key={p} accessibilityRole="button" accessibilityLabel={`Remove photo ${i + 1}`} onPress={() => setPhotos(x => x.filter(y => y !== p))}><Image source={{ uri: p }} style={{ width: 82, height: 82, borderRadius: 10 }} /></Pressable>)}</Row>
        {photos.length > 0 && <T soft>Tap a photo to remove it.</T>}
        {photos.length < MAX && <Row><Button icon="camera" title="Take photo" onPress={() => void add(true)} /><Button kind="alt" icon="image" title="Choose photos" onPress={() => void add(false)} /></Row>}
        <Field label="What have you noticed?" multiline placeholder="When it started, how many are affected, what changed" value={symptoms} onChangeText={setSymptoms} />
        <Button title={busy ? 'Sending photos' : 'Diagnose'} busy={busy} disabled={!photos.length || !species.trim()} onPress={() => void send()} />
        <T soft>Guidance only, not a veterinary or laboratory diagnosis. Photos and linked farm records are sent to an outside AI service.</T>
      </Card>
      {scans.length > 0 && <Card title="Recent scans">{scans.map(x => <Pressable key={x.id} accessibilityRole="button" onPress={() => router.push(`/scan/${x.id}`)} style={{ gap: 4, paddingVertical: 6 }}><T bold>{x.result?.diagnosis ?? (x.status === 'failed' ? 'Did not finish' : 'Examining')}</T><Row><T soft>{x.species}, {day(x.created_at)}</T>{x.result?.urgency === 'emergency' && <Tag tone="critical">Emergency</Tag>}</Row></Pressable>)}</Card>}
    </Screen>
  );
}
