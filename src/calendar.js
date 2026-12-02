const iso = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

export const addDays = (day, delta) => { const d = new Date(`${day}T12:00:00`); d.setDate(d.getDate() + delta); return iso(d); };

// Dias do calendário de um mês ("AAAA-MM"), em semanas completas de domingo a sábado.
export function monthGrid(month) {
  const [year, m] = month.split('-').map(Number);
  const lead = new Date(year, m - 1, 1).getDay();
  const weeks = Math.ceil((lead + new Date(year, m, 0).getDate()) / 7);
  return Array.from({ length: weeks * 7 }, (_, i) => addDays(`${month}-01`, i - lead));
}

export const sortRange = (a, b) => a <= b ? [a, b] : [b, a];

// Atalhos do filtro "Por período"; todos terminam hoje ou antes.
export function rangePresets(today) {
  const month = today.slice(0, 7);
  const lastMonthEnd = addDays(`${month}-01`, -1);
  return [
    ['Hoje', today, today], ['Ontem', addDays(today, -1), addDays(today, -1)],
    ['Últimos 7 dias', addDays(today, -6), today], ['Últimos 15 dias', addDays(today, -14), today], ['Últimos 30 dias', addDays(today, -29), today],
    ['Este mês', `${month}-01`, today], ['Mês passado', `${lastMonthEnd.slice(0, 7)}-01`, lastMonthEnd],
  ];
}
