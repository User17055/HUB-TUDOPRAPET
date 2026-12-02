import test from 'node:test';
import assert from 'node:assert/strict';
import { priceForMargin, saleProfit } from '../src/calculator.js';

const real = { tax_regime: 'real', tax_rate: null, pis_cofins: 9.25, icms: 18 };
const input = { price: 150, purchase: 132, operational: 5, feeRate: 0, feeFixed: 0, shipping: 0, tax: real, monofasico: true, icms: true };

test('exemplo do README: venda 150, compra 132, operacional 5', () => {
  const r = saleProfit(input);
  assert.equal(r.taxes, 3.24);
  assert.equal(r.profit, 9.76);
});

test('PIS/COFINS só sobre lucro positivo, e prejuízo continua com o saldo de ICMS', () => {
  assert.equal(saleProfit({ ...input, monofasico: false }).taxes, 4.44); // 13,00 × 9,25% + 3,24
  assert.equal(saleProfit({ ...input, monofasico: false, shipping: 30 }).taxes, 3.24);
});

test('Simples: alíquota sobre o lucro positivo, com tarifa percentual e fixa', () => {
  const r = saleProfit({ ...input, price: 100, purchase: 40, feeRate: 14, feeFixed: 6, shipping: 5, tax: { tax_regime: 'simples', tax_rate: 10 } });
  assert.equal(r.fee, 20);
  assert.equal(r.taxes, 3);
  assert.equal(r.profit, 27);
  assert.equal(saleProfit({ ...input, tax: { tax_regime: 'simples', tax_rate: null } }).taxes, 0);
});

test('preço para a margem é o menor centavo que alcança, ou null quando é impossível', () => {
  const base = { ...input, monofasico: false, feeRate: 16, shipping: 12 };
  for (const margin of [0, 10, 25]) {
    const price = priceForMargin(base, margin);
    assert.ok(saleProfit({ ...base, price }).margin >= margin);
    assert.ok(saleProfit({ ...base, price: price - 0.02 }).margin < margin);
  }
  assert.equal(priceForMargin(base, 80), null);
});
