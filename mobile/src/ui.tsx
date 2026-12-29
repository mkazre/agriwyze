import { useEffect, useRef, useState, type ReactNode } from 'react';
import { AccessibilityInfo, ActivityIndicator, Animated, Pressable, RefreshControl, ScrollView, StyleSheet, Text, TextInput, View, type TextInputProps } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { ICONS, type IconName } from './icons';
import { money, useFarm, type Kpi } from './lib/farm';

// "Field". Keep these the same as backend/public/css/app.css.
export const C = { ink: '#0e1a14', soft: '#4e5d55', line: '#e2e8e4', field: '#b7c4bc', bg: '#f6f8f7', leaf: '#0b6b45', leafL: '#eaf4ee', deep: '#0e1a14', lime: '#c8f169', good: '#0b6b45', goodB: '#e3f5e8', warn: '#9a3412', warnB: '#fff1e8', crit: '#b3261e', critB: '#fbe4e2' };
// Each weight is its own font, so never set fontWeight next to these.
export const F = { medium: 'Manrope_500Medium', semi: 'Manrope_600SemiBold', bold: 'Manrope_700Bold', heavy: 'Manrope_800ExtraBold' };
const tones = { good: [C.good, C.goodB], warning: [C.warn, C.warnB], critical: [C.crit, C.critB], plain: [C.soft, '#eef2ef'] } as const;
const toneIcons = { good: 'check', warning: 'alert', critical: 'alert', plain: null } as const;
export type Tone = keyof typeof tones;
export type { IconName };

/** A line icon from the shared set. Unknown names, such as ones saved before the set, show the sprout. */
export const Icon = ({ name, size = 20, color = C.ink }: { name: string; size?: number; color?: string }) => (
  <Svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
    <Path d={ICONS[name as IconName] ?? ICONS.sprout} />
  </Svg>
);

/** Fades and lifts its contents in once. Stays still when the phone asks for less motion. */
function Appear({ children }: { children: ReactNode }) {
  const [at] = useState(() => new Animated.Value(0));
  const running = useRef<Animated.CompositeAnimation | null>(null);
  useEffect(() => {
    void AccessibilityInfo.isReduceMotionEnabled().then(still => {
      if (still) return at.setValue(1);
      running.current = Animated.timing(at, { toValue: 1, duration: 320, useNativeDriver: true });
      running.current.start();
    });
    return () => running.current?.stop();
  }, [at]);
  return <Animated.View style={{ opacity: at, transform: [{ translateY: at.interpolate({ inputRange: [0, 1], outputRange: [12, 0] }) }] }}>{children}</Animated.View>;
}

export function Screen({ children }: { children: ReactNode }) {
  const { refresh, online, waiting, problems, clearProblems } = useFarm();
  return (
    <ScrollView style={{ backgroundColor: C.bg }} contentContainerStyle={s.screen} keyboardShouldPersistTaps="handled" refreshControl={<RefreshControl refreshing={false} onRefresh={() => void refresh()} />}>
      {(!online || waiting > 0) && <Note tone="warning" icon={online ? 'clock' : 'wifioff'}>{online ? '' : 'Working offline. '}{waiting ? `${waiting} saved on this phone, waiting to send.` : 'Showing your last saved data.'}</Note>}
      {problems.length > 0 && <Pressable accessibilityRole="button" accessibilityHint="Dismisses this message" onPress={clearProblems}><Note tone="critical">{`Not saved: ${problems.join(' ')} Tap to dismiss.`}</Note></Pressable>}
      {children}
    </ScrollView>
  );
}
export const Card = ({ title, icon, children }: { title?: string; icon?: string; children: ReactNode }) => <Appear><View style={s.card}>{title && <View style={s.title}>{icon && <View style={s.badge}><Icon name={icon} color={C.leaf} /></View>}<Text accessibilityRole="header" style={s.h2}>{title}</Text></View>}{children}</View></Appear>;
export const T = ({ children, soft, bold, big }: { children: ReactNode; soft?: boolean; bold?: boolean; big?: boolean }) => <Text style={[s.text, soft && { color: C.soft }, bold && { fontFamily: F.bold }, big && s.big]}>{children}</Text>;
export const Note = ({ tone, icon, children }: { tone: Tone; icon?: IconName; children: ReactNode }) => <View style={[s.note, { backgroundColor: tones[tone][1] }]}><Icon name={icon ?? toneIcons[tone] ?? 'bell'} color={tones[tone][0]} /><Text style={[s.text, { color: tones[tone][0], fontFamily: F.semi, flex: 1 }]}>{children}</Text></View>;
export const Tag = ({ tone = 'plain', children }: { tone?: Tone; children: ReactNode }) => { const icon = toneIcons[tone]; return <View style={[s.tag, { backgroundColor: tones[tone][1] }]}>{icon && <Icon name={icon} size={14} color={tones[tone][0]} />}<Text style={{ color: tones[tone][0], fontFamily: F.bold, fontSize: 14 }}>{children}</Text></View>; };
export const Row = ({ children }: { children: ReactNode }) => <View style={s.row}>{children}</View>;

export function Button({ title, onPress, kind = 'main', icon, busy, disabled }: { title: string; onPress: () => void; kind?: 'main' | 'alt' | 'lime'; icon?: IconName; busy?: boolean; disabled?: boolean }) {
  const off = busy || disabled;
  const color = kind === 'main' ? '#fff' : C.ink;
  return (
    <Pressable accessibilityRole="button" accessibilityState={{ disabled: !!off, busy: !!busy }} disabled={off} onPress={onPress}
      style={({ pressed }) => [s.btn, kind === 'alt' && s.alt, kind === 'lime' && { backgroundColor: C.lime }, { opacity: off ? 0.55 : 1, transform: [{ scale: pressed ? 0.97 : 1 }] }]}>
      {busy ? <ActivityIndicator color={color} /> : icon && <Icon name={icon} color={color} />}
      <Text style={[s.btnText, { color }]}>{title}</Text>
    </Pressable>
  );
}
export const Field = ({ label, ...props }: { label: string } & TextInputProps) => <View style={{ gap: 4 }}><Text style={s.label}>{label}</Text><TextInput accessibilityLabel={label} placeholderTextColor="#66756c" {...props} style={[s.input, props.multiline && { minHeight: 90, textAlignVertical: 'top' }]} /></View>;

/** Tap-to-choose list. Easier outdoors than a dropdown. */
export function Choice<V extends string | number>({ label, options, value, onChange }: { label: string; options: [V, string][]; value: V | null; onChange: (v: V) => void }) {
  return (
    <View style={{ gap: 6 }} accessibilityRole="radiogroup" accessibilityLabel={label}>
      <Text style={s.label}>{label}</Text>
      <View style={s.row}>{options.map(([v, text]) => (
        <Pressable key={v} accessibilityRole="radio" accessibilityState={{ checked: v === value }} onPress={() => onChange(v)} style={[s.chip, v === value && { backgroundColor: C.deep, borderColor: C.deep }]}>
          {v === value && <Icon name="check" size={16} color="#fff" />}<Text style={{ color: v === value ? '#fff' : C.ink, fontSize: 16, fontFamily: F.semi }}>{text}</Text>
        </Pressable>
      ))}</View>
    </View>
  );
}
export const show = (k: Kpi) => k.unit === 'money' ? (Math.abs(k.value) < 1 && k.value ? `$${k.value.toFixed(3)}` : money(k.value)) : `${k.value.toLocaleString('en-US')}${k.unit === '%' ? '%' : k.unit ? ' ' + k.unit : ''}`;
export const Kpis = ({ items }: { items: Kpi[] }) => <View style={s.row}>{items.map(k => <View key={k.label} style={s.kpi}><Text style={{ color: C.soft, fontSize: 14, fontFamily: F.semi }}>{k.label}</Text><Text style={{ fontSize: 22, color: C.ink, fontFamily: F.heavy, fontVariant: ['tabular-nums'] }}>{show(k)}</Text>{k.state && <Tag tone={k.state}>{{ good: 'On target', warning: 'Watch', critical: 'Act' }[k.state]}</Tag>}</View>)}</View>;
export const num = (t: string) => { const v = Number(t.replace(',', '.')); return t.trim() && Number.isFinite(v) ? v : null; };

const s = StyleSheet.create({
  screen: { padding: 16, gap: 14, paddingBottom: 48, width: '100%', maxWidth: 720, alignSelf: 'center' },
  card: { backgroundColor: '#fff', borderRadius: 18, borderWidth: 1, borderColor: C.line, padding: 16, gap: 12 },
  title: { flexDirection: 'row', alignItems: 'center', gap: 10 }, badge: { width: 40, height: 40, borderRadius: 13, backgroundColor: C.leafL, alignItems: 'center', justifyContent: 'center' },
  h2: { fontSize: 18, fontFamily: F.heavy, color: C.ink, flexShrink: 1 }, text: { fontSize: 16, lineHeight: 24, color: C.ink, flexShrink: 1, fontFamily: F.medium }, big: { fontSize: 26, lineHeight: 32, fontFamily: F.heavy, letterSpacing: -0.4 }, label: { fontFamily: F.bold, color: C.ink, fontSize: 14 },
  note: { borderRadius: 16, padding: 14, flexDirection: 'row', gap: 10 }, tag: { flexDirection: 'row', alignItems: 'center', gap: 5, borderRadius: 99, paddingHorizontal: 11, paddingVertical: 4, alignSelf: 'flex-start' },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, alignItems: 'center' },
  btn: { minHeight: 52, borderRadius: 14, backgroundColor: C.leaf, paddingHorizontal: 18, flexDirection: 'row', gap: 9, alignItems: 'center', justifyContent: 'center' }, alt: { backgroundColor: '#fff', borderWidth: 1, borderColor: '#cfd9d3' }, btnText: { fontFamily: F.bold, fontSize: 16 },
  input: { borderWidth: 1, borderColor: C.field, borderRadius: 12, minHeight: 50, paddingHorizontal: 12, paddingVertical: 10, fontSize: 16, color: C.ink, backgroundColor: '#fff', fontFamily: F.semi },
  chip: { flexDirection: 'row', gap: 6, borderWidth: 1, borderColor: C.field, borderRadius: 99, paddingHorizontal: 14, minHeight: 46, alignItems: 'center', justifyContent: 'center', backgroundColor: '#fff' },
  kpi: { flexGrow: 1, flexBasis: '45%', gap: 4, backgroundColor: '#fff', borderWidth: 1, borderColor: C.line, borderRadius: 14, padding: 12 },
});
