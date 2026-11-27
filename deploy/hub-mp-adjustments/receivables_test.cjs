const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(process.argv[2], 'utf8');
const begin = source.indexOf('function gs({setPage:');
const end = source.indexOf('}function ', begin) + 1;
assert(begin >= 0 && end > begin, 'Receivables component must exist.');
const component = source.slice(begin, end);
const rows = [
  {kind: 'sale', status: 'pending', ref: 'SALE', sold_at: '2026-11-20', buyer: 'Buyer', items: ['Product'], gross: 100, deductions: 20, net: 80, release_at: '2026-11-24'},
  {kind: 'freight_credit', status: 'pending', ref: 'SHIP', sold_at: '2026-11-12', buyer: 'Mercado Pago', items: ['Crédito de frete'], gross: 9.99, deductions: 0, net: 9.99, release_at: '2026-11-23'},
  {kind: 'freight_credit', status: 'cancelled', ref: 'VOID', sold_at: '2026-11-10', buyer: 'Mercado Pago', items: ['Crédito de frete'], gross: 4, deductions: 0, net: 4},
];
for (const [filter, expected] of [['all', 2], ['sale', 1], ['freight_credit', 1]]) {
  let hook = 0;
  let exported;
  const context = {
    Date, Intl, Number, String,
    _: {useState: value => [hook++ === 3 ? filter : value, () => {}], useEffect() {}, useMemo: callback => callback()},
    W: {Fragment: 'fragment', jsx: (type, props) => ({type, props}), jsxs: (type, props) => ({type, props})},
    Yo: () => ({range: {from: '2026-11-01', to: '2026-11-30'}}),
    Go: () => ({data: {items: rows, ml_connected: true, totals: {released: 0, released_count: 0, pending: 89.99, pending_count: 2, shipping_count: 1, shipping_pending: 9.99, shipping_released: 0}, pending_all: {amount: 89.99, count: 2, next_7_days: 89.99}}}),
    G: {}, K: new Intl.NumberFormat('pt-BR', {style: 'currency', currency: 'BRL'}),
    ha: 'released-icon', ya: 'pending-icon', Ta: 'total-icon', U: 'calendar-icon',
    Ko: (name, headers, data) => { exported = {name, headers, data}; },
    Vo: text => String(text).toLowerCase(), Jo: value => value || '', Do: value => value || '',
    zo: () => '2026-11-20', Zo: (count, singular, plural) => `${count} ${count === 1 ? singular : plural}`, qo: value => String(value),
  };
  // JSX component references are opaque: these tests exercise the report's real
  // filtering/export logic without loading the app or connecting to a browser.
  for (const match of component.matchAll(/\)\(([A-Za-z_$][\w$]*),\{/g)) {
    if (!(match[1] in context)) context[match[1]] = match[1];
  }
  vm.createContext(context);
  vm.runInContext(component, context);
  const tree = context.gs({setPage() {}, company: '1', companies: []});
  const nodes = [];
  function walk(node) {
    if (!node || typeof node !== 'object') return;
    if (Array.isArray(node)) { node.forEach(walk); return; }
    nodes.push(node);
    walk(node.props?.children);
  }
  walk(tree);
  const button = nodes.find(node => node.props?.className === 'export');
  assert(button, 'Export button must be present.');
  button.props.onClick();
  assert.equal(exported.data.length, expected, `Wrong row count for ${filter}.`);
  assert.equal(exported.headers[0], 'Tipo');
  assert.equal(exported.headers.length, exported.data[0].length);
  assert(exported.name.startsWith('recebimentos-mercado-pago-'));
  if (filter === 'freight_credit') {
    assert.equal(exported.data[0][0], 'Crédito de frete');
    assert.equal(exported.data[0][2], 'SHIP');
    assert.equal(exported.data[0][7], '9.99');
  }
}
console.log('Receivables filtering and CSV checks passed.');
