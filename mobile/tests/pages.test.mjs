import assert from 'node:assert/strict';
import test from 'node:test';
import { collect, first, labels, month, place, prepare, query, resolve, route, rows, walk, widths } from '../src/lib/pages.ts';

const box = (i, n, more = {}) => ({ e: 'input', t: 'text', i, n, v: '', ...more });
const vals = o => p => ({ ...first(p), ...(o[p.i] ?? {}) });

test('A form sends what a browser would send', () => {
  const form = { e: 'form', m: 'post', a: '/x', c: [
    box(1, 'do', { t: 'hidden', v: 'post' }), { e: 'label', c: ['Name', box(2, 'name', { rq: true })] }, box(3, 'price', { t: 'number', v: '1' }),
    box(4, 'features[]', { t: 'checkbox', v: 'soil', on: true }), box(5, 'features[]', { t: 'checkbox', v: 'fires', on: true }), box(6, 'way', { t: 'radio', v: 'a' }), box(7, 'way', { t: 'radio', v: 'b' }), box(8, '', { v: 'no name' }), box(9, 'gone', { off: true }),
    { e: 'select', i: 10, n: 'kind', v: 'x', o: [['x', 'X']] },
  ] };
  const r = collect(form, vals({ 2: { v: 'Tatenda' }, 3: { v: ' 2,5 ' }, 5: { on: false }, 7: { on: true } }), {}, { e: 'btn', n: 'go', v: '1' });
  assert.deepEqual(r.fields, [['do', 'post'], ['name', 'Tatenda'], ['price', '2.5'], ['features[]', 'soil'], ['way', 'b'], ['kind', 'x'], ['go', '1']]);
  assert.equal(r.missing, null);
  assert.equal(collect(form, vals({}), {}).missing, 'Name');
});
test('Added lines are empty, have their own number, and are sent', () => {
  const line = n => ({ c: [{ c: [box(n * 2 + 1, `lines[${n}][what]`, { v: 'old' })] }, { c: [box(n * 2 + 2, `lines[${n}][qty]`, { v: '7', d: { default: '1' } })] }] });
  const table = { e: 'table', lines: 'lines', c: [{ c: [{ th: true, c: ['What'] }, { th: true, c: ['Qty'] }] }, line(0), line(1)] };
  assert.equal(rows(table, {}).length, 3);
  assert.equal(rows(table, { lines: 2 }).length, 5);
  const all = collect({ e: 'form', c: [table] }, vals({}), { lines: 2 }).fields;
  assert.deepEqual(all.slice(4), [['lines[2][what]', ''], ['lines[2][qty]', '1'], ['lines[3][what]', ''], ['lines[3][qty]', '1']]);
  const ids = [...walk([table], { lines: 2 })].filter(p => p.e === 'input').map(p => p.i);
  assert.equal(new Set(ids).size, ids.length);
});
test('Links open the right screen, page or file', () => {
  assert.equal(route('/admin/doctor?cycle=4'), '/doctor?cycle=4');
  assert.equal(route('/admin/doctor/12'), '/scan/12');
  assert.equal(route('/admin/soil'), '/live/soil');
  assert.equal(route('/admin/finance'), '/page?url=%2Fadmin%2Ffinance');
  assert.equal(route('/platform/orders/3#top'), '/page?url=%2Fplatform%2Forders%2F3');
  assert.deepEqual(place('/admin/m/tasks/export?q=a'), { file: '/admin/m/tasks/export?q=a' });
  assert.deepEqual(place('https://pay.example/1'), { away: 'https://pay.example/1' });
  assert.equal(route('tel:+263'), null);
});
test('Form addresses and searches', () => {
  assert.equal(resolve('', '/admin/settings?a=1'), '/admin/settings?a=1');
  assert.equal(resolve('?account=2', '/admin/finance/bank?x=1'), '/admin/finance/bank?account=2');
  assert.equal(query('/admin/m/tasks?page=3', [['q', 'a b'], ['cycle', '']]), '/admin/m/tasks?q=a%20b');
});
test('All on or off knows its boxes, and labels are read', () => {
  const button = { e: 'btn', d: { all: '' }, c: ['All'] };
  prepare({ url: '', status: 200, title: '', actions: [], body: [{ e: 'div', c: [{ e: 'div', c: ['Group', button] }, ' ', { e: 'div', c: [{ e: 'label', c: ['Soil', box(1, 'f[]', { t: 'checkbox' })] }, { e: 'label', c: ['Fires', box(2, 'f[]', { t: 'checkbox' })] }] }, { e: 'div', c: [box(3, 'f[]', { t: 'checkbox' })] }] }] });
  assert.deepEqual(button.boxes, [1, 2]);
  assert.equal(labels({ e: 'form', c: [{ e: 'label', c: ['Pay ', { e: 'span', c: ['by'] }, box(5, 'x')] }] }, {}).get(5), 'Pay by');
});
test('Tables fill the screen or stay wide enough to read', () => {
  const t = [{ c: [{ c: ['Date'] }, { c: ['A long description of something'] }] }];
  assert.ok(Math.abs(widths(t, 600).reduce((a, b) => a + b, 0) - 600) < 1);
  assert.ok(widths(t, 100).reduce((a, b) => a + b, 0) > 200);
});
test('Calendar weeks start on Monday', () => {
  assert.equal(month(2026, 11).filter(d => !d).length, 1); // 1 December 2026 is a Tuesday
  assert.equal(month(2028, 1).length - month(2028, 1).filter(d => !d).length, 29);
});
