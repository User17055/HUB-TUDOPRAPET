import test from 'node:test';
import assert from 'node:assert/strict';
import { parseMoney } from '../src/api.js';

test('custo digitado em reais', () => {
  assert.equal(parseMoney('12,50'), 12.5);
  assert.equal(parseMoney('1.234,56'), 1234.56);
  assert.equal(parseMoney('R$ 7,9'), 7.9);
  assert.equal(parseMoney('12.5'), 12.5);
  assert.equal(parseMoney('  '), null);
  assert.ok(Number.isNaN(parseMoney('abc')));
});
