import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { Modal, Pressable, ScrollView, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { api, ApiError, useFarm } from './lib/farm';
import { findTopic, type Topic } from './lib/help';
import { read, write } from './lib/storage';
import { Button, C, Card, F, Field, Icon, Note, Row, T } from './ui';

type Asked = { text: string; cycle?: number };
const HelpContext = createContext<{ open: (a: Asked) => void }>({ open: () => undefined });

/** The small ? beside an instruction. */
export function Help({ text, cycle }: { text: string; cycle?: number }) {
  const { open } = useContext(HelpContext);
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={`Explain: ${text.slice(0, 80)}`} hitSlop={12} onPress={() => open({ text, cycle })}
      style={({ pressed }) => ({ width: 26, height: 26, borderRadius: 13, borderWidth: 1.5, borderColor: C.leaf, alignItems: 'center', justifyContent: 'center', backgroundColor: pressed ? C.leafL : '#fff' })}>
      <Text maxFontSizeMultiplier={1.2} style={{ color: C.leaf, fontFamily: F.heavy, fontSize: 14, lineHeight: 18 }}>?</Text>
    </Pressable>
  );
}
/** An instruction with its ? on the same line. */
export const Told = ({ children, about, cycle, bold }: { children: string; about?: string; cycle?: number; bold?: boolean }) => (
  <View style={{ flexDirection: 'row', gap: 10, alignItems: 'flex-start' }}><View style={{ flex: 1 }}><T bold={bold}>{children}</T></View><Help text={about ?? children} cycle={cycle} /></View>
);

export function HelpProvider({ children }: { children: ReactNode }) {
  const { state } = useFarm();
  const [topics, setTopics] = useState<Topic[]>([]);
  const [asked, setAsked] = useState<Asked | null>(null);
  useEffect(() => {
    if (state !== 'in') return;
    void (async () => {
      // Kept on the phone, so explanations open with no signal.
      const saved = await read<Topic[]>('help');
      if (saved) setTopics(saved);
      try { const { topics: fresh } = await api<{ topics: Topic[] }>('help'); setTopics(fresh); await write('help', fresh); } catch { /* the saved ones stay */ }
    })();
  }, [state]);
  const value = useMemo(() => ({ open: setAsked }), []);
  return <HelpContext.Provider value={value}>{children}{asked && <Panel asked={asked} topic={findTopic(topics, asked.text)} close={() => setAsked(null)} />}</HelpContext.Provider>;
}

function Panel({ asked, topic, close }: { asked: Asked; topic: Topic | null; close: () => void }) {
  const { has } = useFarm();
  const edge = useSafeAreaInsets();
  return (
    <Modal visible animationType="slide" onRequestClose={close} presentationStyle="pageSheet">
      <ScrollView style={{ backgroundColor: C.bg }} automaticallyAdjustKeyboardInsets keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 16, paddingTop: Math.max(16, edge.top), paddingBottom: edge.bottom + 32, gap: 14, width: '100%', maxWidth: 720, alignSelf: 'center' }}>
        <View style={{ flexDirection: 'row', gap: 12, alignItems: 'center' }}><View style={{ flex: 1 }}><T big>{topic?.title ?? 'About this'}</T></View><Pressable accessibilityRole="button" accessibilityLabel="Close" hitSlop={10} onPress={close} style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}><Icon name="x" size={24} /></Pressable></View>
        <T soft>{asked.text}</T>
        {topic ? <Card>
          <T bold>What it means</T><T>{topic.means}</T>
          <T bold>Why it matters</T><T>{topic.why}</T>
          <T bold>How to do it</T>{topic.how.map((h, i) => <T key={h}>{i + 1}. {h}</T>)}
          {topic.call && <Note tone="warning">{topic.call}</Note>}
        </Card> : <T>We have not written an explanation for this one yet.{has('help.chat') ? ' Ask below.' : ' Ask our team below.'}</T>}
        <AskAi about={asked.text} cycle={asked.cycle} />
      </ScrollView>
    </Modal>
  );
}

/** A chat about one instruction. When there is no answer, it offers a help ticket. */
export function AskAi({ about, cycle }: { about: string; cycle?: number }) {
  const { has } = useFarm();
  const [q, setQ] = useState('');
  const [log, setLog] = useState<{ q: string; a: string }[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [ticket, setTicket] = useState(false);
  const [thread, setThread] = useState<string>();
  const chat = has('help.chat');
  const ask = async () => {
    setBusy(true); setError('');
    try {
      const r = await api<{ answer: string; ticket: boolean; thread: string }>('help/ask', { json: { text: about, question: q.trim(), thread, cycle }, timeout: 200000 });
      setThread(r.thread); setLog(l => [...l, { q: q.trim(), a: r.answer }]); setQ('');
      if (r.ticket) setTicket(true);
    } catch (e) { setError((e as Error).message); if (e instanceof ApiError && e.status !== 0) setTicket(true); }
    setBusy(false);
  };
  return (
    <>
      {chat && <Card title="Ask Agriwyze AI" icon="chat">
        {log.map((x, i) => <View key={i} style={{ gap: 8 }}>
          <View style={{ alignSelf: 'flex-end', maxWidth: '88%', backgroundColor: C.leaf, borderRadius: 16, padding: 12 }}><Text style={{ color: '#fff', fontSize: 16, lineHeight: 23, fontFamily: F.medium }}>{x.q}</Text></View>
          <View accessibilityLiveRegion="polite" style={{ alignSelf: 'flex-start', maxWidth: '92%', backgroundColor: C.bg, borderWidth: 1, borderColor: C.line, borderRadius: 16, padding: 12 }}><T>{x.a}</T></View>
        </View>)}
        {error !== '' && <Note tone="critical">{error}</Note>}
        <Field label={log.length ? 'Ask more' : 'What is not clear?'} multiline maxLength={1000} value={q} onChangeText={setQ} placeholder="Ask in your own words" />
        <Button title={busy ? 'Thinking' : 'Ask'} busy={busy} disabled={!q.trim()} onPress={() => void ask()} />
        <T soft>Your question and a short summary of the batch go to an outside AI service. AI can be wrong.</T>
      </Card>}
      {ticket || !chat ? <TicketForm about={about} thread={thread} first={log.length ? log[log.length - 1].q : q} /> : <Row><Button kind="alt" icon="mail" title="Ask our team instead" onPress={() => setTicket(true)} /></Row>}
    </>
  );
}

export function TicketForm({ about, thread, first = '', sent }: { about?: string; thread?: string; first?: string; sent?: () => void }) {
  const { refresh } = useFarm();
  const [body, setBody] = useState(first);
  const [note, setNote] = useState<['good' | 'critical', string] | null>(null);
  const [busy, setBusy] = useState(false);
  const send = useCallback(async () => {
    setBusy(true);
    try { const r = await api<{ message: string }>('support', { json: { body: body.trim(), about, thread } }); setNote(['good', r.message]); setBody(''); void refresh(); sent?.(); } catch (e) { setNote(['critical', (e as Error).message]); }
    setBusy(false);
  }, [body, about, thread, refresh, sent]);
  return (
    <Card title="Send a help ticket" icon="mail">
      {note && <Note tone={note[0]}>{note[1]}</Note>}
      {note?.[0] !== 'good' && <><T soft>A person on our team reads it and answers you here.</T><Field label="Your question" multiline maxLength={5000} value={body} onChangeText={setBody} /><Button title="Send to our team" busy={busy} disabled={!body.trim()} onPress={() => void send()} /></>}
    </Card>
  );
}
