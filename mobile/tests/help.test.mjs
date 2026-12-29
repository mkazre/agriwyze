import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { findTopic } from '../src/lib/help.ts';

// Written by the server's own rules, so the phone and the website explain the same thing.
const { topics, cases } = JSON.parse(readFileSync(new URL('./help.fixture.json', import.meta.url), 'utf8'));

test('The phone finds the same explanation as the server', () => {
  assert.ok(cases.length > 100);
  for (const [text, key] of cases) assert.equal(findTopic(topics, text)?.key ?? null, key, text);
});
test('Words inside other words do not count', () => {
  assert.equal(findTopic([{ key: 'tank', words: ['vat'] }], 'Cultivate the soil'), null);
});
