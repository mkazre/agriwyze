import { useState } from 'react';
import { money, today, useFarm } from '@/lib/farm';
import { useMenu } from '@/lib/menu';
import { pageLink, route } from '@/lib/pages';
import { Button, Card, Choice, Field, go, Kpis, Line, Note, num, Row, Screen } from '@/ui';

// Written by stock and depreciation entries, never by paying cash.
const NOT_CASH = ['5200', '5300', '6030'];

export default function Money() {
  const { farm, save, has } = useFarm();
  const links = useMenu('farm')?.find(s => s.name === 'Money')?.links ?? [];
  const [way, setWay] = useState<'in' | 'out'>('out');
  const [account, setAccount] = useState<number | null>(null);
  const [cash, setCash] = useState<number | null>(null);
  const [cycle, setCycle] = useState(0);
  const [amount, setAmount] = useState('');
  const [memo, setMemo] = useState('');
  const [note, setNote] = useState<['good' | 'critical', string] | null>(null);
  if (!farm?.money) return <Screen><Note tone="warning">Your role does not include money.</Note></Screen>;
  const cashAccounts = farm.accounts.filter(a => a.group === 'cash');
  const from = cash ?? cashAccounts[0]?.id ?? null;
  const choices = farm.accounts.filter(a => way === 'in' ? a.type === 'income' && a.group !== 'fx' && a.group !== 'fair_value' : a.type === 'expense' && !NOT_CASH.includes(a.code));
  const k = (label: string, value: number) => ({ label, value, unit: 'money', state: null, hint: null });
  const submit = async () => {
    const n = num(amount);
    if (n === null || n < 0.01) return setNote(['critical', 'Enter the amount.']);
    if (!account || !from) return setNote(['critical', 'Choose what the money was for.']);
    if (!memo.trim()) return setNote(['critical', 'Add a few words of detail.']);
    await save('money', { direction: way, date: today(), account_id: account, cash_id: from, amount: n, memo: memo.trim(), cycle_id: cycle || null });
    setAmount(''); setMemo(''); setNote(['good', `${money(n)} saved.`]);
  };
  return (
    <Screen>
      <Kpis items={[k('Cash on hand', farm.money.cash), k('Profit this month', farm.money.profit), k('Income this month', farm.money.income), k('Costs this month', farm.money.cost)]} />
      {has('receipts') && <Button kind="lime" icon="scan" title="Scan a receipt" onPress={() => go(pageLink('/admin/receipts'))} />}
      <Row>{links.some(l => l.url === '/admin/finance/invoices/sale') && <Button icon="plus" title="New sale" onPress={() => go(pageLink('/admin/finance/invoices/sale/new'))} />}{links.some(l => l.url === '/admin/finance/invoices/purchase') && <Button kind="alt" icon="plus" title="New purchase" onPress={() => go(pageLink('/admin/finance/invoices/purchase/new'))} />}</Row>
      <Card title="Add money in or out">
        {note && <Note tone={note[0]}>{note[1]}</Note>}
        <Choice label="Direction" options={[['out', 'Money out'], ['in', 'Money in']]} value={way} onChange={v => { setWay(v); setAccount(null); }} />
        <Field label="Amount ($)" keyboardType="decimal-pad" value={amount} onChangeText={setAmount} />
        <Choice label="What for?" options={choices.map(a => [a.id, a.name])} value={account} onChange={setAccount} />
        <Choice label="Which account?" options={cashAccounts.map(a => [a.id, a.name])} value={from} onChange={setCash} />
        <Choice label="Which cycle?" options={[[0, 'General farm'], ...farm.cycles.map(c => [c.id, c.name] as [number, string])]} value={cycle} onChange={setCycle} />
        <Field label="Details" value={memo} onChangeText={setMemo} />
        <Button icon="check" title="Save" onPress={() => void submit()} />
      </Card>
      {links.length > 0 && <Card title="All your money pages" icon="wallet">{links.map(l => <Line key={l.url} icon={l.icon} title={l.name} about={l.about} onPress={() => go(route(l.url)!)} />)}{has('advisor') && <Line icon="chart" title="Profit adviser" about="Ask about your own farm in plain words" onPress={() => go(pageLink('/admin/advisor'))} />}</Card>}
    </Screen>
  );
}
