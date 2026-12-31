import { useEffect, useState } from 'react';
import { pageLink } from '@/lib/pages';
import { View } from 'react-native';
import { api, day, today, useFarm, type Sky } from '@/lib/farm';
import { Button, C, Card, Choice, go, Note, Row, Screen, T, Tag } from '@/ui';
import { Job } from '@/ui-job';
import { SkyBoard, SkyCard } from '@/ui-sky';

type Full = Sky & {
  chances: { icon: string; title: string; why: string }[]; watering: { name: string; mm: number; litres: number | null }[];
  season: { mm: number; usual: number; percent: number | null; until: string } | null;
  fields: { name: string; full: number; share: number; bad: number; good: number; price: number | null }[];
  parts: string[]; crop: string; crops: [string, string][]; rainfed: boolean; water: boolean; official: boolean;
  planting: { best: string; kg: number; bad: number; mm: number; week: number; frost: number; dates: string[] } | null;
};
const kg = (n: number) => (n >= 1000 ? `${Math.round(n / 100) / 10} t` : `${n} kg`);

export default function Weather() {
  const { farm, has } = useFarm();
  const [data, setData] = useState<Full | null>(null);
  const [crop, setCrop] = useState<string | null>(null);
  const [water, setWater] = useState(false);
  const [error, setError] = useState('');
  useEffect(() => { api<Full>(`weather?water=${water ? 1 : 0}${crop ? `&crop=${crop}` : ''}`).then(d => { setData(d); setError(''); }).catch(e => setError((e as Error).message)); }, [crop, water]);
  // Without signal the last forecast on the phone still helps.
  const sky = data ?? farm?.weather;
  const now = today();
  const jobs = (farm?.tasks ?? []).filter(t => t.sky);
  const soon = new Date(Date.parse(now) + 6 * 86400000).toISOString().slice(0, 10);
  const groups = [['Today', jobs.filter(t => t.due_on <= now)], ['This week', jobs.filter(t => t.due_on > now && t.due_on <= soon)], ['After that', jobs.filter(t => t.due_on > soon)]] as const;
  if (!sky) return <Screen>{error ? <Note tone="warning">{error}</Note> : <T soft>Getting your weather.</T>}</Screen>;
  return (
    <Screen>
      {!!sky.place && farm?.farm.pinned === false && farm.areas.includes('settings') && <Card icon="flag" title="Is this your farm?"><T soft>{`This is the weather for the middle of ${sky.place}. Pin your farm to get it for your own land.`}</T><Button title="Pin my farm" onPress={() => go('/place')} /></Card>}
      <SkyCard sky={sky} />
      {error !== '' && <Note tone="warning">{`This is the last forecast we saved. ${error}`}</Note>}
      {sky.ready && (jobs.length > 0 || data?.parts.includes('jobs')) && <Card title="What the weather asks of you" icon="check">
        {jobs.length === 0 && <T soft>Nothing in the days ahead is a danger to what you farm. We look again every few hours.</T>}
        {groups.map(([name, list]) => list.length > 0 && <View key={name} style={{ gap: 10 }}><T bold>{name}</T>{list.map(t => <Job key={t.id} task={t} />)}</View>)}
      </Card>}
      {sky.board.length > 0 && <SkyBoard sky={sky} />}
      {(data?.chances.length ?? 0) > 0 && <Card title="Use the good days" icon="sun">{data!.chances.map(c => <View key={c.title} style={{ gap: 3 }}><T bold>{c.title}</T><T soft>{c.why}</T></View>)}</Card>}
      {(data?.watering.length ?? 0) > 0 && <Card title="Water this week" icon="drop">{data!.watering.map(w => <Row key={w.name}><View style={{ flex: 1 }}><T bold>{w.name}</T>{w.mm >= 3 && w.litres !== null && <T soft>{`${w.litres.toLocaleString()} litres in all`}</T>}</View><Tag tone={w.mm >= 10 ? 'warning' : 'good'}>{w.mm < 3 ? 'No water needed' : `Give ${w.mm} mm`}</Tag></Row>)}<T soft>1 mm is 1 litre on each square metre.</T></Card>}
      {data?.season && <Card title="The rain season" icon="rain"><T>{`${data.season.mm} mm up to ${day(data.season.until)}. The usual is ${data.season.usual} mm.`}</T>{data.season.percent !== null && data.season.usual >= 20 && <View style={{ height: 12, borderRadius: 12, backgroundColor: C.line, overflow: 'hidden' }}><View style={{ height: 12, borderRadius: 12, width: `${Math.min(100, data.season.percent)}%`, backgroundColor: C.leaf }} /></View>}{data.season.percent !== null && data.season.usual >= 20 && <T bold>{`${data.season.percent}% of normal`}</T>}</Card>}
      {(data?.fields.length ?? 0) > 0 && <Card title="Harvest on rain alone" icon="wheat">{data!.fields.map(f => <View key={f.name} style={{ gap: 3 }}><T bold>{`${f.name}: about ${kg(f.share)}`}</T><T soft>{`${kg(f.bad)} in a bad year, ${kg(f.good)} in a good one. A full harvest is ${kg(f.full)}.`}</T>{!!f.price && <T soft>{`Worth about $${Math.round(f.share * f.price).toLocaleString()} at your price.`}</T>}</View>)}</Card>}
      {data?.parts.includes('plant') && <Card title="When to plant" icon="sprout"><Choice label="Crop" options={data.crops} value={data.crop} onChange={setCrop} />{data.rainfed ? <Choice label="Water" options={[['rain', 'On rain alone'], ['water', 'With watering']]} value={data.water ? 'water' : 'rain'} onChange={v => setWater(v === 'water')} /> : <T soft>This crop grows in the cool, dry months here, so it needs watering.</T>}{data.official && <T soft>This crop has an official planting season. Check this year&apos;s dates with your extension officer.</T>}{data.planting && data.water ? <><T bold>{data.planting.best}</T><T>{`Suits this crop best when you water. Give about ${data.planting.mm} mm in all, which is ${data.planting.week} mm in a usual week. That is ${(data.planting.mm * 100).toLocaleString()} litres on a bed of 10 by 10 metres.`}</T><T soft>{data.planting.frost ? `Harmful frost came in ${data.planting.frost} of 10 years.` : 'Harmful frost was rare or not seen.'}</T><T soft>{`Also good: ${data.planting.dates.filter(x => x !== data.planting!.best).join(', ') || 'no other time'}.`}</T></> : data.planting ? <><T bold>{data.planting.best}</T><T>{`In the last 20 years this gave the best harvest on rain alone: about ${kg(data.planting.kg)} a hectare, and ${kg(data.planting.bad)} in a bad year. It counts water only, not disease or weeds.`}</T><T soft>{`Also good: ${data.planting.dates.filter(x => x !== data.planting!.best).join(', ') || 'no other time'}.`}</T></> : <T soft>We are still reading the past weather for your place.</T>}</Card>}
      {has('insights.ai') && has('weather.ai') && sky.ready && <Card title="Your weather plan by Agriwyze AI" icon="star"><T soft>Tap Write my report on the next page. You get a plan for each day.</T><Button kind="alt" title="Open weather insights" onPress={() => go(pageLink('/admin/insights?theme=weather'))} /></Card>}
    </Screen>
  );
}
