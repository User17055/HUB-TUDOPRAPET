import test from 'node:test';
import assert from 'node:assert/strict';
import { addDays, monthGrid, rangePresets, sortRange } from '../src/calendar.js';

test('grade do mês começa no domingo e fecha semanas completas', () => {
  const grid = monthGrid('2026-12');
  assert.equal(grid.length, 35);
  assert.equal(grid[0], '2026-11-29');
  assert.equal(grid[34], '2027-01-02');
  assert.equal(monthGrid('2026-02').length, 28); // começa no domingo e tem 28 dias
  assert.equal(monthGrid('2026-08').length, 42); // começa no sábado e tem 31 dias
});

test('dias atravessam mês, ano e bissexto; o intervalo aceita clique invertido', () => {
  assert.equal(addDays('2026-12-31', 1), '2027-01-01');
  assert.equal(addDays('2028-03-01', -1), '2028-02-29');
  assert.deepEqual(sortRange('2026-12-10', '2026-12-02'), ['2026-12-02', '2026-12-10']);
});

test('atalhos contam o dia de hoje e "Mês passado" pega o mês inteiro', () => {
  const p = Object.fromEntries(rangePresets('2027-01-05').map(([label, ...range]) => [label, range]));
  assert.deepEqual(p['Últimos 7 dias'], ['2026-12-30', '2027-01-05']);
  assert.deepEqual(p['Este mês'], ['2027-01-01', '2027-01-05']);
  assert.deepEqual(p['Mês passado'], ['2026-12-01', '2026-12-31']);
});
