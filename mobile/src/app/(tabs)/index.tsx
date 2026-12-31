import { useEffect, useState } from 'react';
import { Pressable, View } from 'react-native';
import { Help, Told } from '@/help';
import { api, today, useFarm } from '@/lib/farm';
import * as notify from '@/lib/notify';
import { register } from '@/lib/push';
import { jobAlarms } from '@/lib/reminders';
import { Job, ScoreCard } from '@/ui-job';
import { SkyCard } from '@/ui-sky';
import { pageLink, route } from '@/lib/pages';
import { PageView } from '@/page';
import { stepPlace, tools } from '@/lib/places';
import { Bell, Button, C, Card, go, Icon, Note, Nudge, Row, Screen, show, T, Tag } from '@/ui';

export default function Today() {
  const { farm, save, signOut, refresh, locked, can, has } = useFarm();
  const [alarms, setAlarms] = useState(true);
  const [blocked, setBlocked] = useState(false);
  const [gone, setGone] = useState('');
  const [all, setAll] = useState(false);
  const [next, setNext] = useState(false);
  useEffect(() => { if (notify.supported) void notify.isOn().then(setAlarms); }, []);
  if (!farm?.user) return <Screen>{!locked && <T soft>Loading your farm. The first time needs a connection.</T>}<Button kind="alt" icon="logout" title="Sign out" onPress={() => void signOut()} /></Screen>;
  if (!farm.farm.onboarded && farm.farm.owner) return <Screen><Nudge small="Two minutes" title="Set up your farm" why="Tell us who you farm for and what you keep. Then everything here fits you."><Button kind="lime" title="Start" onPress={() => go('/welcome')} /></Nudge></Screen>;

  if (farm.farm.company) return <PageView start="/admin/finance" />;

  const now = today();
  const reminders = farm.reminders.filter(r => r.date === now);
  const turnOn = async () => { const ok = await notify.turnOn(); setAlarms(ok); setBlocked(!ok); if (ok) { void register(); await notify.schedule([...farm.reminders, ...jobAlarms(farm.tasks)]); } };
  const step = farm.setup.find(s => !s.done && stepPlace(s.key, farm));
  const hint = farm.hint && farm.hint.url !== gone ? farm.hint : null;
  const answer = async (what: 'open' | 'later', url: string) => { setGone(url); await api('journey', { json: { do: what, url } }).catch(() => undefined); void refresh(); };
  const quick = tools(farm).filter(t => t.ready && ['/admin/health', '/admin/weather', '/admin/insights', '/admin/feeding', '/admin/builder'].includes(t.tool.url)).slice(0, 4);
  const due = farm.tasks.filter(t => t.due_on <= now); const later = farm.tasks.filter(t => t.due_on > now);
  return (
    <Screen>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}><View style={{ flex: 1 }}><T big>{farm.farm.name}</T></View><Bell n={farm.news ?? 0} /></View>
      {has('say') && <Button kind="lime" icon="chat" title="Say what happened" onPress={() => go(pageLink('/admin/say'))} />}
      {farm.answers > 0 && <Card><Row><Icon name="mail" color={C.leaf} /><T bold>Our team has answered your question.</T></Row><Button title="Read it" onPress={() => go('/support')} /></Card>}
      {farm.alerts.map(a => <Note key={a.id} tone={a.level === 'critical' ? 'critical' : 'warning'} end={<Help text={`${a.title}. ${a.body ?? ''}`} />}>{a.title}{a.body ? `\n${a.body}` : ''}</Note>)}
      {farm.urgent?.map(u => { const to = route(u.url); return <Pressable key={u.title} accessibilityRole="button" onPress={() => to && go(to)}><Note tone="critical">{`${u.title}\n${u.why} ${u.do}`}</Note></Pressable>; })}
      {farm.weather && <SkyCard sky={farm.weather} small />}
      {step ? <Nudge small={`Next step, ${farm.setup.filter(s => s.done).length} of ${farm.setup.length} done`} title={step.title} why={step.why}><Row><Button kind="lime" title="Do it now" onPress={() => go(stepPlace(step.key, farm)!)} /><Button kind="alt" title="See all steps" onPress={() => go('/setup')} /></Row></Nudge>
        : hint && <Nudge small={hint.new ? 'You are ready for a new tool' : 'A tool you have not tried'} title={hint.name} why={hint.why}><Row><Button kind="lime" title="Show me" onPress={() => { void answer('open', hint.url); go(route(hint.url) ?? '/more'); }} /><Button kind="alt" title="Not now" onPress={() => void answer('later', hint.url)} /></Row></Nudge>}

      <Card title="Your jobs" icon="check">
        {farm.tasks.length === 0 && <T soft>{farm.cycles.length ? 'Nothing due in the next two weeks.' : 'Jobs appear here when you start a batch or a field.'}</T>}
        {farm.tasks.length > 0 && due.length === 0 && <T soft>All done for today. Well kept up.</T>}
        {(all ? due : due.slice(0, 8)).map(t => <Job key={t.id} task={t} />)}
        {due.length > 8 && !all && <Button kind="alt" title={`Show ${due.length - 8} more for today`} onPress={() => setAll(true)} />}
        {later.length > 0 && (next ? later.slice(0, 20).map(t => <Job key={t.id} task={t} />) : <Button kind="alt" title={`Next two weeks (${later.length})`} onPress={() => setNext(true)} />)}
      </Card>
      {farm.score && <ScoreCard score={farm.score} />}
      {farm.cycles.length > 0 && <Card title="Running now" icon="sprout">
        {farm.cycles.map(c => { const bad = c.kpis.find(k => k.state === 'critical') ?? c.kpis.find(k => k.state === 'warning'); const margin = c.kpis.find(k => k.label.startsWith('Margin')); return (
          <Pressable key={c.id} accessibilityRole="button" accessibilityLabel={`Open ${c.name}`} onPress={() => go(`/cycle/${c.id}`)} style={({ pressed }) => ({ flexDirection: 'row', gap: 12, alignItems: 'center', borderTopWidth: 1, borderColor: C.line, paddingTop: 12, opacity: pressed ? 0.6 : 1 })}>
            <View style={{ width: 44, height: 44, borderRadius: 14, backgroundColor: C.leafL, alignItems: 'center', justifyContent: 'center' }}><Icon name={c.icon} color={C.leaf} size={24} /></View>
            <View style={{ flex: 1, gap: 5 }}><T bold>{c.name}</T><T soft>{c.kind}, day {Math.floor((Date.parse(now) - Date.parse(c.started_on)) / 86400000) + 1}</T>{bad ? <Tag tone={bad.state!}>{`${bad.label} ${show(bad)}`}</Tag> : <Tag tone="good">On target</Tag>}</View>
            {margin && <View style={{ alignItems: 'flex-end' }}><T bold>{show(margin)}</T><T soft>margin</T></View>}
            <Icon name="arrow" size={18} color={C.soft} />
          </Pressable>); })}
      </Card>}
      {can('production') && has('batches') && <Button kind={farm.cycles.length ? 'alt' : 'main'} icon="plus" title={farm.cycles.length ? 'Start something new' : 'Start your first batch or field'} onPress={() => go('/new')} />}

      <Card title="Reminders today" icon="bell">
        {!alarms && <Button icon="bell" title="Ring my phone for reminders" onPress={() => void turnOn()} />}
        {blocked && <Note tone="warning">Allow notifications for this app in your phone settings.</Note>}
        {reminders.length === 0 && <T soft>None today. Save a feeding plan to get feeding times here.</T>}
        {reminders.map(r => <View key={r.id} style={{ gap: 6 }}>{r.done ? <T soft>{r.time}  {r.title}</T> : <Told bold about={`${r.title}. ${r.details ?? ''}`} cycle={r.cycle_id ?? undefined}>{`${r.time}  ${r.title}`}</Told>}{!r.done && r.details && <T soft>{r.details}</T>}{r.done ? <Tag tone="good">Done</Tag> : <Row><Button kind="alt" icon="check" title="Done" onPress={() => void save('reminder', { reminder_id: r.id, date: r.date })} /></Row>}</View>)}
      </Card>
      {(farm.insights?.length ?? 0) > 0 && <Card title="Worth knowing" icon="star">{farm.insights!.map(x => <Pressable key={x.title} accessibilityRole="button" onPress={() => { const to = route(x.url); if (to) go(to); }} style={{ gap: 4 }}><T bold>{x.title}</T><T soft>{x.do}</T></Pressable>)}<Button kind="alt" title="All insights" onPress={() => go(pageLink('/admin/insights'))} /></Card>}
      {has('season') && farm.season?.jobs.length > 0 && <Card title={`${farm.season.title}: ${farm.season.name.toLowerCase()}`} icon="calendar"><T soft>{farm.season.weather}</T>{farm.season.jobs.slice(0, farm.user.level < 2 ? 3 : 8).map(j => <View key={j.title}><Told bold about={`${j.title}. ${j.why}`}>{j.title}</Told><T soft>{j.why}</T></View>)}<Button kind="alt" title="The whole farming year" onPress={() => go(pageLink('/admin/season'))} /></Card>}
      {quick.length > 0 && <Row>{quick.map(({ tool: t }) => <Button key={t.to} kind="alt" icon={t.icon as never} title={t.name} onPress={() => go(t.to)} />)}</Row>}
    </Screen>
  );
}
