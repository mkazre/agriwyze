import assert from 'node:assert/strict';
import test from 'node:test';
import { cleanTag, decodeBTHome, decodeThermometer, fromBase64 } from '../src/lib/decoders.ts';

const hex = s => Uint8Array.from(s.match(/../g), x => parseInt(x, 16));

test('BTHome v2: temperature and humidity', () => {
  assert.deepEqual(decodeBTHome(hex('4002ca0903bf13')), { temperature: 25.06, humidity: 50.55 });
});
test('BTHome v2: negative temperature, and stops at an unknown object', () => {
  assert.deepEqual(decodeBTHome(hex('4045f6ff')), { temperature: -1 });
  assert.deepEqual(decodeBTHome(hex('400161f10102')), { battery: 97 });
});
test('BTHome: encrypted, wrong version and cut-off packets give no reading', () => {
  assert.equal(decodeBTHome(hex('4102ca09')), null);
  assert.equal(decodeBTHome(hex('2002ca09')), null);
  assert.equal(decodeBTHome(hex('4002ca')), null);
});
test('Health thermometer: Celsius, Fahrenheit and not-a-number', () => {
  assert.equal(decodeThermometer(hex('00860100ff')), 39);
  assert.equal(decodeThermometer(hex('01fe0300ff')), 39);
  assert.equal(decodeThermometer(hex('00ffff7f00')), null);
});
test('Ear tags and base64', () => {
  assert.equal(cleanTag(' 716 000000000123\n'), '716000000000123');
  assert.equal(cleanTag('DF001 '), 'DF001');
  assert.deepEqual([...fromBase64('QAE=')], [0x40, 1]);
});
