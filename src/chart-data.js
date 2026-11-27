const number = value => Number.isFinite(Number(value)) ? Number(value) : 0;
const money = value => Math.round((value + Number.EPSILON) * 100) / 100;
const dateLabel = day => new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: 'short' }).format(new Date(`${day}T12:00:00`)).replace('.', '');

export function chartScale(values) {
  const low = Math.min(0, ...values.map(number));
  const high = Math.max(0, ...values.map(number));
  const raw = (high - low) / 4 || 1;
  const magnitude = 10 ** Math.floor(Math.log10(raw));
  const fraction = raw / magnitude;
  const step = Math.max(.01, (fraction <= 1 ? 1 : fraction <= 2 ? 2 : fraction <= 2.5 ? 2.5 : fraction <= 5 ? 5 : 10) * magnitude);
  const min = Math.floor(low / step) * step;
  const max = Math.max(min + step, Math.ceil(high / step) * step);
  const ticks = Array.from({ length: Math.round((max - min) / step) + 1 }, (_, i) => money(min + i * step));
  return { min, max, ticks };
}

// Agrupa os pedidos já filtrados e deduplicados pela API, sem recalcular o lucro.
export function profitTimeline(sales, from, to, group = 'day') {
  const daily = new Map();
  const date = new Date(`${from}T12:00:00Z`);
  while (Number.isFinite(date.getTime()) && date.toISOString().slice(0, 10) <= to) {
    const day = date.toISOString().slice(0, 10);
    daily.set(day, { day, until: day, revenue: 0, net: 0, profit: 0, orders: 0, units: 0 });
    date.setUTCDate(date.getUTCDate() + 1);
  }
  let undated = 0;
  for (const sale of sales) {
    const day = String(sale.sold_at || '').slice(0, 10);
    if (!day) { undated++; continue; }
    const row = daily.get(day);
    if (!row) continue;
    row.revenue += number(sale.revenue);
    row.net += number(sale.revenue) - number(sale.fee) - number(sale.shipping);
    row.profit += number(sale.profit);
    row.orders++;
    row.units += (sale.items || []).reduce((sum, item) => sum + number(item.qty), 0);
  }
  const days = [...daily.values()];
  const rows = [];
  const size = group === 'week' ? 7 : 1;
  for (let i = 0; i < days.length; i += size) {
    const part = days.slice(i, i + size);
    const row = { day: part[0].day, until: part.at(-1).day };
    for (const key of ['revenue', 'net', 'profit', 'orders', 'units']) row[key] = money(part.reduce((sum, day) => sum + day[key], 0));
    row.ticket = row.orders ? money(row.revenue / row.orders) : 0;
    row.shortLabel = dateLabel(row.day);
    row.label = row.day === row.until ? row.shortLabel : `${row.shortLabel} a ${dateLabel(row.until)}`;
    rows.push(row);
  }
  return { items: rows, undated };
}
