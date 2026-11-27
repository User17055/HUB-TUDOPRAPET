import test from 'node:test';
import assert from 'node:assert/strict';
import { chartScale, profitTimeline } from '../src/chart-data.js';

const sale = (day, revenue, profit, extra = {}) => ({ sold_at: `${day} 14:30:00`, revenue, profit, fee: 10, shipping: 5, items: [{ qty: 2 }], ...extra });

test('daily chart preserves API profit and subtracts only marketplace fees from net', () => {
  const { items } = profitTimeline([sale('2026-11-01', 100, -25), sale('2026-11-01', 300, 20)], '2026-11-01', '2026-11-02');
  assert.equal(items[0].revenue, 400);
  assert.equal(items[0].net, 370);
  assert.equal(items[0].profit, -5);
  assert.equal(items[0].orders, 2);
  assert.equal(items[0].ticket, 200);
  assert.equal(items[0].units, 4);
  assert.equal(items[1].revenue, 0);
  assert.equal(items[1].ticket, 0);
});

test('weekly ticket is weighted by orders, including partial final weeks', () => {
  const orders = [sale('2026-11-01', 100, 20), sale('2026-11-02', 200, 30), sale('2026-11-02', 600, 40), sale('2026-11-08', 80, -10)];
  const daily = profitTimeline(orders, '2026-11-01', '2026-11-09').items;
  const weekly = profitTimeline(orders, '2026-11-01', '2026-11-09', 'week').items;
  assert.equal(weekly.length, 2);
  assert.equal(weekly[0].ticket, 300);
  assert.equal(weekly[1].until, '2026-11-09');
  for (const key of ['revenue', 'net', 'profit', 'orders', 'units']) {
    assert.equal(weekly.reduce((s, row) => s + row[key], 0), daily.reduce((s, row) => s + row[key], 0));
  }
});

test('days use the sale calendar date and cover leap day across month boundaries', () => {
  const { items } = profitTimeline([sale('2024-02-29', 100, 20, { sold_at: '2024-02-29T23:30:00-03:00' })], '2024-02-28', '2024-03-01');
  assert.deepEqual(items.map(row => row.day), ['2024-02-28', '2024-02-29', '2024-03-01']);
  assert.equal(items[1].orders, 1);
});

test('undated orders are reported and out-of-period orders stay outside the plot', () => {
  const { items, undated } = profitTimeline([sale('2026-10-31', 200, 50), sale('2026-11-01', 80, 10), { revenue: 500, profit: 100 }], '2026-11-01', '2026-11-02');
  assert.equal(undated, 1);
  assert.equal(items.reduce((s, row) => s + row.revenue, 0), 80);
});

test('chart rounds currency and accepts numeric API strings', () => {
  const { items } = profitTimeline([sale('2026-11-01', '10.10', '0.10', { fee: '0.10', shipping: '0.20' }), sale('2026-11-01', '20.20', '0.20', { fee: 0, shipping: 0 })], '2026-11-01', '2026-11-01');
  assert.equal(items[0].revenue, 30.3);
  assert.equal(items[0].net, 30);
  assert.equal(items[0].profit, 0.3);
});

test('scale includes zero, losses and high revenue with unique currency ticks', () => {
  for (const values of [[], [0], [-350, 1200], [-100, -5], [.01], [0, .03], [5000000]]) {
    const scale = chartScale(values);
    assert.ok(scale.min <= Math.min(0, ...values));
    assert.ok(scale.max >= Math.max(0, ...values));
    assert.ok(scale.max > scale.min);
    assert.equal(scale.ticks.length, new Set(scale.ticks).size);
    assert.ok(scale.ticks.every(Number.isFinite));
  }
});
