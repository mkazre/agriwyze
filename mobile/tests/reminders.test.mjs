import assert from 'node:assert/strict';
import test from 'node:test';
import { LIMIT, nextAlarms } from '../src/lib/reminders.ts';

const r = (date, time, more = {}) => ({ id: 1, date, time, title: `${date} ${time}`, details: null, cycle_id: null, done: false, ...more });

test('Only future, unfinished reminders become alarms, soonest first', () => {
  const now = new Date('2026-08-10T12:00:00');
  const got = nextAlarms([r('2026-08-11', '06:00'), r('2026-08-10', '06:00'), r('2026-08-10', '16:00'), r('2026-08-10', '18:00', { done: true })], now);
  assert.deepEqual(got.map(a => a.title), ['2026-08-10 16:00', '2026-08-11 06:00']);
});

test('Never more alarms than an iPhone can hold', () => {
  const many = Array.from({ length: 200 }, (_, i) => r('2026-09-01', `${String(i % 24).padStart(2, '0')}:00`));
  assert.equal(nextAlarms(many, new Date('2026-08-01T00:00:00')).length, LIMIT);
  assert.ok(LIMIT < 64);
});

test('a danger from the weather rings again in the afternoon', async () => {
  const { jobAlarms } = await import('../src/lib/reminders.ts');
  const a = jobAlarms([{ title: 'Keep the chicks warm tonight', due_on: '2027-06-05', priority: 'high', sky: true }, { title: 'Weigh', due_on: '2027-06-05', priority: 'high' }]);
  assert.deepEqual(a.map(x => [x.time, x.title]), [['15:00', 'Keep the chicks warm tonight'], ['07:00', '2 farm jobs today']]);
});

test('jobs ring once a day at seven', async () => {
  const { jobAlarms } = await import('../src/lib/reminders.ts');
  const a = jobAlarms([{ title: 'Dip', due_on: '2027-01-05' }, { title: 'Deworm', due_on: '2027-01-05' }, { title: 'Spray', due_on: '2027-01-06' }]);
  assert.deepEqual(a.map(x => [x.date, x.time, x.title]), [['2027-01-05', '07:00', '2 farm jobs today'], ['2027-01-06', '07:00', 'Spray']]);
});

test('every farm on the phone rings, and says which farm it is', async () => {
  const { farmAlarms } = await import('../src/lib/reminders.ts');
  const one = { name: 'Home', reminders: [r('2027-01-05', '06:00', { title: 'Feed' })], tasks: [] };
  assert.deepEqual(farmAlarms([one]).map(x => x.title), ['Feed']);
  assert.deepEqual(farmAlarms([one, { name: 'Plot', tasks: [{ title: 'Spray', due_on: '2027-01-06' }] }]).map(x => x.title), ['Home: Feed', 'Plot: Spray']);
});

test('unsent work goes to the farm it was written for', async () => {
  const { byFarm } = await import('../src/lib/queue.ts');
  const q = (uuid, farm) => ({ uuid, body: JSON.stringify({ type: 'task', data: { task_id: 1 }, ...(farm ? { farm } : {}) }) });
  const got = byFarm([q('a', 1), q('b', 2), q('c', 1), q('old')], 2);
  assert.deepEqual(got.map(([f, l]) => [f, l.map(x => x.uuid)]), [[1, ['a', 'c']], [2, ['b', 'old']]]);
  assert.deepEqual(got[0][1][0], { uuid: 'a', type: 'task', data: { task_id: 1 } });
});
