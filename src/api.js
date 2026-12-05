let csrfToken = null;

async function request(path, options = {}) {
  const response = await fetch(`/api${path}`, {
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {}), ...(options.headers || {}) },
    ...options,
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(data.error || `Erro HTTP ${response.status}`);
  if (data.csrf) csrfToken = data.csrf;
  return data;
}

// Cache curto do fluxo de caixa: permite pré-carregar o gráfico junto com o painel e voltar a períodos/dias já vistos sem esperar.
const cashFlowCache = new Map();
const CASH_FLOW_TTL = 60000;

function cachedRequest(key, path) {
  const hit = cashFlowCache.get(key);
  if (hit && Date.now() - hit.at < CASH_FLOW_TTL) return hit.promise;
  const entry = { at: Date.now(), data: hit?.data };
  entry.promise = request(path)
    .then((data) => { entry.data = data; return data; })
    .catch((error) => { if (cashFlowCache.get(key) === entry) cashFlowCache.delete(key); throw error; });
  cashFlowCache.set(key, entry);
  return entry.promise;
}

export const monthRange = (ym) => {
  const [year, month] = ym.split('-').map(Number);
  const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  return { from: iso(new Date(year, month - 1, 1)), to: iso(new Date(year, month, 0)) };
};

// Valor em reais digitado: "12,50" e "1.234,56" no jeito brasileiro; sem vírgula, o ponto é o decimal ("12.5"). Vazio = null; inválido = NaN.
export const parseMoney = (text) => {
  const t = text.trim().replace(/^R\$\s*/, '');
  if (t === '') return null;
  const n = Number(t.includes(',') ? t.replace(/\./g, '').replace(',', '.') : t);
  return Number.isFinite(n) ? n : NaN;
};

export const currentMonth = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`; };

// Parâmetros de uma chamada: a empresa ("all" = as duas juntas) e o resto.
const scoped = (company, params = {}) => new URLSearchParams({ company: String(company), ...params }).toString();

export const api = {
  status: () => request('/auth/status'),
  login: (email, password) => request('/auth/login', { method: 'POST', body: JSON.stringify({ email, password }) }),
  logout: () => request('/auth/logout', { method: 'POST', body: '{}' }),
  load: async () => ({ integrations: await request('/integrations') }),
  sync: () => request('/sync', { method: 'POST', body: '{}' }),
  syncCursor: () => request('/sync-cursor'),
  profit: (company, from, to) => cachedRequest(`profit|${company}|${from}|${to}`, `/profit?${scoped(company, { from, to })}`),
  peekProfit: (company, from, to) => cashFlowCache.get(`profit|${company}|${from}|${to}`)?.data,
  saveTaxRate: (company, settings) => request('/settings/profit', { method: 'POST', body: JSON.stringify({ company, ...settings }) }),
  reports: () => request('/settings/reports'),
  saveReports: (settings) => request('/settings/reports', { method: 'POST', body: JSON.stringify(settings) }),
  reportTemplates: () => request('/settings/reports/templates', { method: 'POST', body: '{}' }),
  sendReport: (kind) => request('/settings/reports/send', { method: 'POST', body: JSON.stringify({ kind }) }),
  mlListings: (company) => request(`/ml/listings?${scoped(company)}`),
  mlFees: (itemId, price) => request(`/ml/fees?${new URLSearchParams({ item_id: itemId, price })}`),
  associateListing: (itemId, variationId, parts) => request('/ml/listings/associate', { method: 'POST', body: JSON.stringify({ item_id: itemId, variation_id: variationId, parts }) }),
  hubProducts: (company) => request(`/hub-products?${scoped(company)}`),
  searchHubProducts: (company, text) => request(`/hub-products/search?${scoped(company, { q: text })}`),
  saveHubProduct: (product) => request('/hub-products', { method: 'POST', body: JSON.stringify(product) }),
  deleteHubProduct: (id) => request('/hub-products/delete', { method: 'POST', body: JSON.stringify({ id }) }),
  receivables: (company, from, to) => cachedRequest(`receivables|${company}|${from}|${to}`, `/ml/receivables?${scoped(company, { from, to })}`),
  peekReceivables: (company, from, to) => cashFlowCache.get(`receivables|${company}|${from}|${to}`)?.data,
  fullInventory: (company) => request(`/ml/full?${scoped(company)}`),
  setFullAlert: (company, itemId, variationId, alert) => request('/ml/full/alert', { method: 'POST', body: JSON.stringify({ company, item_id: itemId, variation_id: variationId, alert }) }),
  dre: (company, month) => request(`/dre?${scoped(company, { month })}`),
  addExpense: (company, expense) => request('/expenses', { method: 'POST', body: JSON.stringify({ ...expense, company }) }),
  deleteExpense: (id) => request('/expenses/delete', { method: 'POST', body: JSON.stringify({ id }) }),
  expireCashFlow: () => cashFlowCache.forEach((entry) => { entry.at = 0; }),
  startMeli: async (company) => { const { url } = await request(`/oauth/mercadolivre/start?${scoped(company)}`); window.location.href = url; },
};
