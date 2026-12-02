const money = value => Math.round((value + Number.EPSILON) * 100) / 100;

// Lucro de uma unidade vendida, com a mesma regra de imposto de backend/app/Profit.php:
// ICMS = débito da venda − crédito da compra; as demais alíquotas incidem sobre o lucro positivo antes do imposto.
export function saleProfit({ price, purchase, operational, feeRate, feeFixed, shipping, tax, monofasico, icms }) {
  const fee = money(price * feeRate / 100 + feeFixed);
  const beforeTax = price - purchase - operational - fee - shipping;
  const real = tax.tax_regime === 'real';
  const rate = real ? (monofasico ? 0 : tax.pis_cofins || 0) : tax.tax_rate || 0;
  const icmsBalance = real && icms ? money(money(price * (tax.icms || 0) / 100) - money(purchase * (tax.icms || 0) / 100)) : 0;
  const taxes = money(Math.max(0, beforeTax) * rate / 100 + icmsBalance);
  const profit = money(beforeTax - taxes);
  return { fee, taxes, profit, margin: price > 0 ? profit / price * 100 : 0 };
}

// Menor preço que entrega a margem (0 = empate), por busca binária: a margem sempre cresce com o preço. null = nenhum preço alcança.
export function priceForMargin(input, margin) {
  const reaches = cents => saleProfit({ ...input, price: cents / 100 }).margin >= margin;
  let low = 0, high = 100;
  while (!reaches(high)) { low = high; high *= 2; if (high > 1e9) return null; }
  while (high - low > 1) {
    const middle = Math.floor((low + high) / 2);
    if (reaches(middle)) high = middle; else low = middle;
  }
  return high / 100;
}
