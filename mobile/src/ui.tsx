import type { ReactNode } from 'react';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, StyleSheet, Text, TextInput, View, type TextInputProps } from 'react-native';
import { money, useFarm, type Kpi } from './lib/farm';

export const C = { ink: '#17211b', soft: '#55635a', line: '#dbe2d9', bg: '#f3f6f1', leaf: '#1c6b3c', deep: '#124629', maize: '#f5bd1f', good: '#1c7a3e', goodB: '#e2f3e6', warn: '#9a5b00', warnB: '#fdf0d5', crit: '#b3261e', critB: '#fbe4e2' };
const tones = { good: [C.good, C.goodB], warning: [C.warn, C.warnB], critical: [C.crit, C.critB], plain: [C.soft, '#e9eee8'] } as const;
export type Tone = keyof typeof tones;

export function Screen({ children }: { children: ReactNode }) {
  const { refresh, online, waiting, problems, clearProblems } = useFarm();
  return (
    <ScrollView style={{ backgroundColor: C.bg }} contentContainerStyle={s.screen} keyboardShouldPersistTaps="handled" refreshControl={<RefreshControl refreshing={false} onRefresh={() => void refresh()} />}>
      {(!online || waiting > 0) && <Note tone="warning">{online ? '' : 'Working offline. '}{waiting ? `${waiting} saved on this phone, waiting to send.` : 'Showing your last saved data.'}</Note>}
      {problems.length > 0 && <Pressable accessibilityRole="button" accessibilityHint="Dismisses this message" onPress={clearProblems}><Note tone="critical">{`Not saved: ${problems.join(' ')} Tap to dismiss.`}</Note></Pressable>}
      {children}
    </ScrollView>
  );
}
export const Card = ({ title, children }: { title?: string; children: ReactNode }) => <View style={s.card}>{title && <Text accessibilityRole="header" style={s.h2}>{title}</Text>}{children}</View>;
export const T = ({ children, soft, bold, big }: { children: ReactNode; soft?: boolean; bold?: boolean; big?: boolean }) => <Text style={[s.text, soft && { color: C.soft }, bold && { fontWeight: '700' }, big && { fontSize: 24, lineHeight: 30, fontWeight: '700' }]}>{children}</Text>;
export const Note = ({ tone, children }: { tone: Tone; children: ReactNode }) => <View style={[s.note, { backgroundColor: tones[tone][1] }]}><Text style={[s.text, { color: tones[tone][0] }]}>{children}</Text></View>;
export const Tag = ({ tone = 'plain', children }: { tone?: Tone; children: ReactNode }) => <View style={[s.tag, { backgroundColor: tones[tone][1] }]}><Text style={{ color: tones[tone][0], fontWeight: '600', fontSize: 13 }}>{children}</Text></View>;
export const Row = ({ children }: { children: ReactNode }) => <View style={s.row}>{children}</View>;

export function Button({ title, onPress, kind = 'main', busy, disabled }: { title: string; onPress: () => void; kind?: 'main' | 'alt' | 'gold'; busy?: boolean; disabled?: boolean }) {
  const off = busy || disabled;
  return (
    <Pressable accessibilityRole="button" accessibilityState={{ disabled: !!off, busy: !!busy }} disabled={off} onPress={onPress}
      style={({ pressed }) => [s.btn, kind === 'alt' && s.alt, kind === 'gold' && { backgroundColor: C.maize }, { opacity: off ? 0.55 : pressed ? 0.8 : 1 }]}>
      {busy && <ActivityIndicator color={kind === 'main' ? '#fff' : C.leaf} />}
      <Text style={[s.btnText, kind === 'alt' && { color: C.leaf }, kind === 'gold' && { color: C.ink }]}>{title}</Text>
    </Pressable>
  );
}
export const Field = ({ label, ...props }: { label: string } & TextInputProps) => <View style={{ gap: 4 }}><Text style={s.label}>{label}</Text><TextInput accessibilityLabel={label} placeholderTextColor="#7d8a81" {...props} style={[s.input, props.multiline && { minHeight: 90, textAlignVertical: 'top' }]} /></View>;

/** Tap-to-choose list. Easier outdoors than a dropdown. */
export function Choice<V extends string | number>({ label, options, value, onChange }: { label: string; options: [V, string][]; value: V | null; onChange: (v: V) => void }) {
  return (
    <View style={{ gap: 6 }} accessibilityRole="radiogroup" accessibilityLabel={label}>
      <Text style={s.label}>{label}</Text>
      <View style={s.row}>{options.map(([v, text]) => (
        <Pressable key={v} accessibilityRole="radio" accessibilityState={{ checked: v === value }} onPress={() => onChange(v)} style={[s.chip, v === value && { backgroundColor: C.leaf, borderColor: C.leaf }]}>
          <Text style={{ color: v === value ? '#fff' : C.ink, fontSize: 15 }}>{text}</Text>
        </Pressable>
      ))}</View>
    </View>
  );
}
export const show = (k: Kpi) => k.unit === 'money' ? (Math.abs(k.value) < 1 && k.value ? `$${k.value.toFixed(3)}` : money(k.value)) : `${k.value.toLocaleString('en-US')}${k.unit === '%' ? '%' : k.unit ? ' ' + k.unit : ''}`;
export const Kpis = ({ items }: { items: Kpi[] }) => <View style={s.row}>{items.map(k => <View key={k.label} style={s.kpi}><Text style={{ color: C.soft, fontSize: 13 }}>{k.label}</Text><Text style={{ fontSize: 18, fontWeight: '700', color: C.ink }}>{show(k)}</Text>{k.state && <Tag tone={k.state}>{{ good: '✓ On target', warning: '! Watch', critical: '✕ Act' }[k.state]}</Tag>}</View>)}</View>;
export const num = (t: string) => { const v = Number(t.replace(',', '.')); return t.trim() && Number.isFinite(v) ? v : null; };

const s = StyleSheet.create({
  screen: { padding: 16, gap: 14, paddingBottom: 48, width: '100%', maxWidth: 720, alignSelf: 'center' },
  card: { backgroundColor: '#fff', borderRadius: 14, borderWidth: 1, borderColor: C.line, padding: 16, gap: 12 },
  h2: { fontSize: 18, fontWeight: '700', color: C.ink }, text: { fontSize: 16, lineHeight: 23, color: C.ink, flexShrink: 1 }, label: { fontWeight: '600', color: C.ink, fontSize: 14 },
  note: { borderRadius: 10, padding: 12 }, tag: { borderRadius: 99, paddingHorizontal: 9, paddingVertical: 3, alignSelf: 'flex-start' },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, alignItems: 'center' },
  btn: { minHeight: 50, borderRadius: 11, backgroundColor: C.leaf, paddingHorizontal: 18, flexDirection: 'row', gap: 8, alignItems: 'center', justifyContent: 'center' }, alt: { backgroundColor: '#fff', borderWidth: 1, borderColor: C.leaf }, btnText: { color: '#fff', fontWeight: '700', fontSize: 16 },
  input: { borderWidth: 1, borderColor: '#b9c5b9', borderRadius: 10, minHeight: 48, paddingHorizontal: 12, paddingVertical: 10, fontSize: 16, color: C.ink, backgroundColor: '#fff' },
  chip: { borderWidth: 1, borderColor: '#b9c5b9', borderRadius: 99, paddingHorizontal: 14, minHeight: 44, justifyContent: 'center', backgroundColor: '#fff' },
  kpi: { flexGrow: 1, flexBasis: '45%', gap: 3, backgroundColor: C.bg, borderRadius: 10, padding: 10 },
});
