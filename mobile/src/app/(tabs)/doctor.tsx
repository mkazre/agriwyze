import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useRef, useState } from 'react';
import { Image, Pressable } from 'react-native';
import { api, newId, useFarm } from '@/lib/farm';
import { photoPart } from '@/lib/photo';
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
    try {
      const permission = camera ? await ImagePicker.requestCameraPermissionsAsync() : await ImagePicker.requestMediaLibraryPermissionsAsync();
      if (!permission.granted) return setError(`Allow ${camera ? 'the camera' : 'photos'} for this app in your phone settings.`);
      const r = camera
        ? await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 1 })
        : await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], allowsMultipleSelection: true, selectionLimit: MAX - photos.length, quality: 1 });
      if (r.canceled) return;
      const small: string[] = [];
      for (const a of r.assets.slice(0, MAX - photos.length)) {
        // Large enough to show lesions and mites, small enough for a weak signal.
        const context = ImageManipulator.manipulate(a.uri);
        if (Math.max(a.width, a.height) > 1568) context.resize(a.width >= a.height ? { width: 1568 } : { height: 1568 });
        small.push((await (await context.renderAsync()).saveAsync({ format: SaveFormat.JPEG, compress: 0.8 })).uri);
      }
      setPhotos(p => [...p, ...small]);
    } catch (e) { setError(`Could not use that photo. ${(e as Error).message}`); }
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
      <Card title={previous ? 'Follow-up scan' : 'New scan'}>
        {error !== '' && <Note tone="critical">{error}</Note>}
        <Choice label="What is it?" options={[['plant', 'Plant'], ['animal', 'Animal']]} value={subject} onChange={setSubject} />
        {!!farm?.cycles.length && <Choice label="Where is it from?" options={[[0, 'Other'], ...farm.cycles.map(c => [c.id, c.name] as [number, string])]} value={cycleId} onChange={pick} />}
        <Field label="Crop or species" placeholder="Tomato, broiler, goat" value={species} onChangeText={setSpecies} />
        <T soft>One photo of the whole plant or animal, then close-ups in daylight. For leaves, include the underside.</T>
        <Row>{photos.map((p, i) => <Pressable key={p} accessibilityRole="button" accessibilityLabel={`Remove photo ${i + 1}`} onPress={() => setPhotos(x => x.filter(y => y !== p))}><Image source={{ uri: p }} style={{ width: 82, height: 82, borderRadius: 10 }} /></Pressable>)}</Row>
        {photos.length > 0 && <T soft>Tap a photo to remove it.</T>}
        {photos.length < MAX && <Row><Button kind="gold" title="Take photo" onPress={() => void add(true)} /><Button kind="alt" title="Choose photos" onPress={() => void add(false)} /></Row>}
        <Field label="What have you noticed?" multiline placeholder="When it started, how many are affected, what changed" value={symptoms} onChangeText={setSymptoms} />
        <Button title={busy ? 'Sending photos' : 'Diagnose'} busy={busy} disabled={!photos.length || !species.trim()} onPress={() => void send()} />
        <T soft>Guidance only, not a veterinary or laboratory diagnosis. Photos and linked farm records are sent to Anthropic’s Claude.</T>
      </Card>
      {scans.length > 0 && <Card title="Recent scans">{scans.map(x => <Pressable key={x.id} accessibilityRole="button" onPress={() => router.push(`/scan/${x.id}`)} style={{ gap: 4, paddingVertical: 6 }}><T bold>{x.result?.diagnosis ?? (x.status === 'failed' ? 'Did not finish' : 'Examining')}</T><Row><T soft>{x.species}, {x.created_at.slice(0, 10)}</T>{x.result?.urgency === 'emergency' && <Tag tone="critical">Emergency</Tag>}</Row></Pressable>)}</Card>}
    </Screen>
  );
}
