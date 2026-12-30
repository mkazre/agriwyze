import { ScrollView, Text, View } from 'react-native';
import { today, type Sky } from '@/lib/farm';
import { Button, C, Card, F, go, Icon, Row, T, Tag } from '@/ui';

const WEEK = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
export const short = (date: string) => (date === today() ? 'Today' : WEEK[new Date(`${date}T12:00:00`).getDay()]);
const TONE = { good: [C.good, C.goodB], warning: [C.warn, C.warnB], critical: [C.crit, C.critB] } as const;

/** The weather in one look. Kept on the phone, so it also shows without signal. */
export function SkyCard({ sky, small }: { sky: Sky; small?: boolean }) {
  // Days that have passed while the phone was offline are of no use.
  const from = sky.days.findIndex(d => d.date >= today());
  if (!sky.ready || from < 0) {
    return <Card title="Weather" icon="rain"><T soft>{sky.place ? `We are getting the weather for ${sky.place}. Look again in a minute.` : 'Tell us your district, and we warn you about cold, heat and storms.'}</T>{!sky.place && <Button kind="alt" title="Say where my farm is" onPress={() => go('/place')} />}</Card>;
  }
  const days = sky.days.slice(from);
  return (
    <View style={{ backgroundColor: C.deep, borderRadius: 22, padding: 18, gap: 14 }}>
      <View style={{ flexDirection: 'row', gap: 14, alignItems: 'center' }}>
        <Icon name={days[0].icon} color={C.lime} size={44} />
        <View style={{ flex: 1, gap: 2 }}><T big light>{from === 0 && sky.now ? `${sky.now.temp}°` : `${days[0].max}°`}</T><T light>{sky.place ? sky.place[0].toUpperCase() + sky.place.slice(1) : ''}</T></View>
      </View>
      <T bold light>{sky.headline}</T>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>
        {days.map(d => <View key={d.date} accessible accessibilityLabel={`${short(d.date)}: ${d.min} to ${d.max} degrees, ${d.rain < 0.5 ? 'dry' : `${Math.round(d.rain)} millimetres of rain`}`} style={{ width: 68, alignItems: 'center', gap: 6, backgroundColor: '#ffffff14', borderRadius: 16, paddingVertical: 12 }}>
          <T bold light>{short(d.date)}</T><Icon name={d.icon} color={C.lime} size={24} /><T bold light>{d.max}°</T><T light>{d.min}°</T><T light>{d.rain < 0.5 ? 'Dry' : `${Math.round(d.rain)} mm`}</T>
        </View>)}
      </ScrollView>
      {small && <Button kind="lime" title="What it means for my farm" onPress={() => go('/weather')} />}
    </View>
  );
}

/** Each animal and crop against the days ahead. */
export function SkyBoard({ sky }: { sky: Sky }) {
  const from = Math.max(0, sky.days.findIndex(d => d.date >= today()));
  return (
    <Card title="Good and bad days" icon="calendar">
      {sky.board.map(r => <View key={r.name} style={{ gap: 8 }}>
        <Row><Icon name={r.icon} color={C.leaf} size={20} /><T bold>{r.name}</T></Row>
        {r.days.slice(from).every(d => d.level === 'good') ? <Tag tone="good">Good weather on every day we can see</Tag>
          : <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 6 }}>{r.days.slice(from).map((d, i) => { const at = short(sky.days[from + i].date); return <View key={at + i} accessible accessibilityLabel={`${at}: ${d.word}${d.fact ? `, ${d.fact}` : ''}`} style={{ minWidth: 70, alignItems: 'center', backgroundColor: TONE[d.level][1], borderRadius: 12, padding: 8 }}><T soft>{at}</T><Text style={{ fontFamily: F.bold, fontSize: 15, color: TONE[d.level][0] }}>{d.word}</Text></View>; })}</ScrollView>}
      </View>)}
    </Card>
  );
}
