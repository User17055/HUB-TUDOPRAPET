<?php
declare(strict_types=1);
// php backend/tests/profit_test.php — sai com erro se algum cálculo mudar.
require $argv[1] ?? __DIR__ . '/../app/Profit.php';
// assert() não serve: em produção o PHP vem com zend.assertions=-1 e as asserções nem rodam.
function check(bool $ok): void { if (!$ok) { fwrite(STDERR, 'FALHOU na linha ' . debug_backtrace()[0]['line'] . PHP_EOL); exit(1); } }

$item = fn(string $id, string $sku, float $qty, float $price, float $fee, string $type = 'gold_pro') => ['item_id' => $id, 'variation_id' => '', 'sku' => $sku, 'title' => "Anúncio {$id}", 'qty' => $qty, 'unit_price' => $price, 'sale_fee' => $fee, 'listing_type' => $type];
$orders = [
    // Pedido real conferido com o Mercado Pago: 3 × 157,99 − 3 × 27,65 de tarifa − 57,15 de frete = 333,87 líquido.
    ['order_id' => '2000018734687236', 'pack_id' => null, 'shipment_id' => 'S1', 'status' => 'paid', 'sold_at' => '2026-10-05 10:00:00', 'buyer' => 'Larissa', 'items' => [$item('MLB1', 'BRAVEC2501', 3, 157.99, 27.65)]],
    // Pacote com dois pedidos no mesmo envio: frete contado uma vez. O segundo é um kit de 2 vinculado na mão (SKU que não existe na Olist).
    ['order_id' => 'A', 'pack_id' => 'P1', 'shipment_id' => 'S2', 'status' => 'paid', 'sold_at' => '2026-10-06 09:00:00', 'buyer' => 'Ana', 'items' => [$item('MLB2', '1801699', 1, 40.0, 5.0, 'gold_special')], 'tags' => ['catalog', 'order_has_discount', 'paid']],
    ['order_id' => 'B', 'pack_id' => 'P1', 'shipment_id' => 'S2', 'status' => 'paid', 'sold_at' => '2026-10-06 09:00:01', 'buyer' => 'Ana', 'items' => [$item('MLB3', 'KIT2', 1, 70.0, 9.0)]],
    ['order_id' => 'C', 'pack_id' => null, 'shipment_id' => 'S3', 'status' => 'cancelled', 'sold_at' => '2026-10-07', 'buyer' => 'X', 'items' => [$item('MLB1', 'BRAVEC2501', 1, 157.99, 27.65)]],
    // Frete ainda não consultado e anúncio sem vínculo nem SKU conhecido.
    ['order_id' => 'D', 'pack_id' => null, 'shipment_id' => 'S4', 'status' => 'paid', 'sold_at' => '2026-10-08', 'buyer' => 'Y', 'items' => [$item('MLB9', 'NAOEXISTE', 1, 50.0, 6.0)]],
];
$shipments = ['S1' => ['seller_cost' => 57.15, 'buyer_cost' => 0.0, 'logistic_type' => 'fulfillment'], 'S2' => ['seller_cost' => 20.0, 'buyer_cost' => 9.99, 'logistic_type' => 'xd_drop_off'], 'S4' => ['seller_cost' => null, 'buyer_cost' => null, 'logistic_type' => null]];
$omega = ['product_id' => '20', 'name' => 'Ômega 500', 'sku' => '1801699', 'cost' => 10.56];
$links = ['MLB3|' => [$omega + ['units' => 2.0]]];
$bySku = ['bravec2501' => ['product_id' => '10', 'name' => 'Bravecto 250', 'sku' => 'BRAVEC2501', 'cost' => 111.0], '1801699' => $omega];

$sales = Profit::mlSales($orders, $shipments, $links, $bySku);
check(count($sales) === 3);                                         // cancelado fora; pacote P1 vira uma venda
$r = Profit::compute($sales, 10.0);
$s = array_column($r['sales'], null, 'id');
check($s['2000018734687236']['revenue'] === 473.97 && $s['2000018734687236']['fee'] === 82.95 && $s['2000018734687236']['shipping'] === 57.15);
check($s['2000018734687236']['cost'] === 333.0 && $s['2000018734687236']['tax'] === 0.09 && $s['2000018734687236']['channel'] === 'Full');
check($s['2000018734687236']['profit_before_tax'] === 0.87 && $s['2000018734687236']['profit'] === 0.78);
// Pacote: receita 110 − custo 31,68 − tarifas 14 − frete 20 = lucro de 44,32; imposto de 10% = 4,43.
check($s['P1']['revenue'] === 110.0 && $s['P1']['fee'] === 14.0 && $s['P1']['shipping'] === 20.0 && $s['P1']['freight'] === 9.99);
check($s['P1']['cost'] === round(10.56 + 2 * 10.56, 2) && $s['P1']['tax'] === 4.43 && $s['P1']['profit_before_tax'] === 44.32 && $s['P1']['channel'] === 'Coleta / agência');
// Tags do ML: tipo do anúncio, catálogo, cupom e carrinho; tags internas (paid) não aparecem.
check($s['P1']['tags'] === ['Clássico', 'Catálogo', 'Cupom/desconto', 'Premium', 'Carrinho (2 pedidos)'] && $s['2000018734687236']['tags'] === ['Premium']);
check($s['D']['ml_pending'] === true && $s['D']['missing_cost'] === 1 && $s['D']['tax'] === 4.4 && $s['D']['channel'] === 'Envio não informado');
// Por produto: o Ômega soma o anúncio avulso (1 un.) e o kit (2 un.).
$p = array_column($r['products'], null, 'name');
check($p['Ômega 500']['units'] === 3.0 && $p['Ômega 500']['revenue'] === 110.0 && $p['Ômega 500']['orders'] === 2);
check($p['Bravecto 250']['abc'] === 'A' && $p['Anúncio MLB9']['missing_cost'] === true);
check($r['totals']['orders'] === 3 && $r['totals']['ml_pending'] === 1 && $r['totals']['missing_cost_products'] === 1);
check($r['totals']['profit'] === round(array_sum(array_column($r['sales'], 'profit')), 2));
check(abs(array_sum(array_column($r['products'], 'profit')) - $r['totals']['profit']) < 0.05);
// Anúncio desvinculado na tela não volta a casar pelo SKU.
$unlinked = Profit::compute(Profit::mlSales([$orders[0]], $shipments, ['MLB1|' => null], $bySku), 0.0);
check($unlinked['sales'][0]['cost'] === 0.0 && $unlinked['sales'][0]['missing_cost'] === 1);

// Duas empresas: cada venda usa a alíquota da sua empresa, e o produto lista as empresas que o venderam.
$two = Profit::compute([
    ['id' => 'X', 'company_id' => 1, 'tax_rate' => 10.0, 'sold_at' => null, 'customer' => null, 'ref' => 'X', 'channel' => 'Full', 'fee' => 0.0, 'shipping' => 0.0, 'freight' => 0.0, 'pending' => false, 'lines' => [['key' => 'p:1', 'code' => 'A', 'name' => 'A', 'qty' => 1.0, 'value' => 100.0, 'unit_cost' => 40.0]]],
    ['id' => 'Y', 'company_id' => 2, 'tax_rate' => 4.0, 'sold_at' => null, 'customer' => null, 'ref' => 'Y', 'channel' => 'Full', 'fee' => 0.0, 'shipping' => 0.0, 'freight' => 0.0, 'pending' => false, 'lines' => [['key' => 'p:1', 'code' => 'A', 'name' => 'A', 'qty' => 1.0, 'value' => 100.0, 'unit_cost' => 40.0]]],
], 0.0);
$byId = array_column($two['sales'], null, 'id');
check($byId['X']['tax'] === 6.0 && $byId['Y']['tax'] === 2.4 && $byId['X']['company_id'] === 1 && $two['products'][0]['companies'] === [1, 2] && $two['products'][0]['units'] === 2.0);

// Regra gerencial do Hub: alíquotas conforme as marcações, sobre o lucro de 60 por produto.
// Frete do comprador (60) não altera a base. A monofásico: 18%; B com ST: 9,25%; C sem marcações: 27,25%.
$line = fn(string $k, ?bool $mono, ?bool $icms) => ['key' => $k, 'code' => $k, 'name' => $k, 'qty' => 1.0, 'value' => 100.0, 'unit_cost' => 40.0]
    + array_filter(['monofasico' => $mono, 'icms' => $icms], fn($v) => $v !== null);
$sale = ['id' => 'R', 'tax_rate' => 12.0, 'sold_at' => null, 'customer' => null, 'ref' => 'R', 'channel' => 'Full', 'fee' => 0.0, 'shipping' => 0.0, 'freight' => 60.0, 'pending' => false,
    'lines' => [$line('A', true, true), $line('B', false, false), $line('C', null, null)]];
$real = Profit::compute([$sale + ['lucro_real' => ['pis_cofins' => 9.25, 'icms' => 18.0]]], 0.0);
$byName = array_column($real['products'], null, 'name');
check($real['sales'][0]['tax'] === 32.7 && $byName['A']['tax'] === 10.8 && $byName['B']['tax'] === 5.55 && $byName['C']['tax'] === 16.35 && $byName['A']['profit'] === 49.2);
check(Profit::compute([$sale], 0.0)['sales'][0]['tax'] === 21.6);           // Alíquota fixa de 12% sobre lucro de 180.
// Preço maior aumenta o lucro tributado; custo maior reduz a base. Frete do comprador não é receita do vendedor.
$repriced = array_replace($sale, ['freight' => 200.0, 'lines' => array_map(fn($l) => array_replace($l, ['value' => 900.0]), $sale['lines'])]);
check(Profit::compute([$repriced], 0.0)['sales'][0]['tax'] === 309.6);
check(Profit::compute([$repriced + ['lucro_real' => ['pis_cofins' => 9.25, 'icms' => 18.0]]], 0.0)['sales'][0]['tax'] === 468.7);
check(Profit::compute([array_replace($sale,['freight'=>500.0])],0.0)['sales'][0]['tax'] === 21.6);
$recosted = array_replace($sale, ['lines' => array_map(fn($l) => array_replace($l, ['unit_cost' => 80.0]), $sale['lines'])]);
check(Profit::compute([$recosted], 0.0)['sales'][0]['tax'] === 7.2);
$missingCost = array_replace($sale, ['lines' => [array_replace($line('M', false, true), ['unit_cost' => null])]]);
$missingReal = Profit::compute([$missingCost + ['lucro_real' => ['pis_cofins' => 9.25, 'icms' => 18.0]]], 0.0);
check($missingReal['sales'][0]['tax'] === 27.25 && $missingReal['sales'][0]['missing_cost'] === 1);

// Tarifa e frete do vendedor reduzem o lucro antes do imposto. Equilíbrio e prejuízo não geram imposto.
$fees = Profit::compute([array_replace($sale,['fee'=>30.0,'shipping'=>15.0])],0.0)['sales'][0];
check($fees['profit_before_tax'] === 135.0 && $fees['tax_base'] === 135.0 && $fees['tax'] === 16.2 && $fees['profit'] === 118.8);
foreach([180.0,200.0] as $fee){
    $loss=Profit::compute([array_replace($sale,['fee'=>$fee])],0.0)['sales'][0];
    check($loss['profit_before_tax'] === 180.0-$fee && $loss['tax_base'] === 0.0 && $loss['tax'] === 0.0 && $loss['profit'] === 180.0-$fee);
}
// O ICMS compensa débito/crédito mesmo quando tarifas causam prejuízo em outro componente.
$mixed=array_replace($sale,['fee'=>20.0,'shipping'=>20.0,'lines'=>[
    array_replace($line('A',true,true),['unit_cost'=>20.0]),array_replace($line('B',false,false),['unit_cost'=>120.0])
]]);
$mixedResult=Profit::compute([$mixed+['lucro_real'=>['pis_cofins'=>9.25,'icms'=>18.0]]],0.0);
$mixedProducts=array_column($mixedResult['products'],null,'name');
check($mixedResult['sales'][0]['profit_before_tax'] === 20.0 && $mixedResult['sales'][0]['tax'] === 14.4);
check($mixedProducts['A']['tax_base'] === 20.0 && $mixedProducts['B']['tax_base'] === 0.0 && $mixedProducts['B']['tax'] === 0.0);
check($mixedResult['totals']['tax_base'] === 20.0 && $mixedResult['totals']['profit_before_tax'] === 20.0);
// As marcações do produto vinculado chegam na linha da venda.
$l = Profit::mlSales([$orders[0]], $shipments, ['MLB1|' => [['product_id' => '10', 'name' => 'Bravecto 250', 'sku' => 'BRAVEC2501', 'cost' => 111.0, 'monofasico' => true, 'icms' => false, 'units' => 1.0]]], [])[0]['lines'][0];
check($l['monofasico'] === true && $l['icms'] === false);

// Kit com produtos diferentes: 3 vendas de 100 do anúncio KIT = 1 × A (custo 30) + 2 × B (custo 10).
// O valor vai pelo custo no kit (30 e 20 → 60% e 40%), cada produto com custo e imposto próprios.
$kit = ['MLBK|' => [['product_id' => '1', 'name' => 'A', 'sku' => 'A', 'cost' => 30.0, 'monofasico' => true, 'icms' => true, 'units' => 1.0],
    ['product_id' => '2', 'name' => 'B', 'sku' => 'B', 'cost' => 10.0, 'monofasico' => false, 'icms' => false, 'units' => 2.0]]];
$kitOrder = ['order_id' => 'K', 'pack_id' => null, 'shipment_id' => 'S1', 'status' => 'paid', 'sold_at' => '2026-10-09', 'buyer' => 'Z', 'items' => [$item('MLBK', 'KIT', 3, 100.0, 0.0)]];
$kitLines = Profit::mlSales([$kitOrder], $shipments, $kit, [])[0]['lines'];
check(count($kitLines) === 2 && $kitLines[0]['value'] === 180.0 && $kitLines[1]['value'] === 120.0 && $kitLines[0]['qty'] === 3.0 && $kitLines[1]['qty'] === 6.0);
$k = Profit::compute(Profit::mlSales([$kitOrder], $shipments, $kit, []), 0.0) ;
$kp = array_column($k['products'], null, 'name');
check($k['sales'][0]['revenue'] === 300.0 && $k['sales'][0]['cost'] === 150.0 && $kp['A']['cost'] === 90.0 && $kp['B']['cost'] === 60.0 && $kp['B']['units'] === 6.0);
// Kit: A compensa ICMS de 180 na venda e 90 na compra; o frete não reduz esse débito. B mantém sua regra de PIS/COFINS.
$kr = Profit::compute(array_map(fn($s) => $s + ['lucro_real' => ['pis_cofins' => 9.25, 'icms' => 18.0]], Profit::mlSales([$kitOrder], $shipments, $kit, [])), 0.0);
check($kr['sales'][0]['tax'] === round(90 * 0.18 + 37.14 * 0.0925, 2));
// Kit sem custo em nenhum produto: o valor vai pelas unidades (1 e 2 → 1/3 e 2/3).
$free = array_map(fn($p) => ['cost' => 0.0] + $p, $kit['MLBK|']);
$freeLines = Profit::mlSales([$kitOrder], $shipments, ['MLBK|' => $free], [])[0]['lines'];
check(round($freeLines[0]['value'], 2) === 100.0 && round($freeLines[1]['value'], 2) === 200.0);

// Vigência do custo: a venda usa o custo do dia dela; mudar o custo depois não altera as vendas anteriores.
$history = ['10' => [['from' => '2000-01-01', 'purchase_cost' => 100.0, 'operational_cost' => 2.0], ['from' => '2026-10-06', 'purchase_cost' => 111.0, 'operational_cost' => 0.0]]];
$before = Profit::compute(Profit::mlSales([$orders[0]], $shipments, [], $bySku, $history), 0.0)['sales'][0];   // vendido em 05/10, 3 un.
check($before['cost'] === 306.0 && $before['purchase_cost'] === 300.0 && $before['operational_cost'] === 6.0);
$after = array_replace($orders[0], ['sold_at' => '2026-10-06 08:00:00']);
check(Profit::compute(Profit::mlSales([$after], $shipments, [], $bySku, $history), 0.0)['sales'][0]['cost'] === 333.0);
check(Profit::compute(Profit::mlSales([$orders[0]], $shipments, [], $bySku), 0.0)['sales'][0]['cost'] === 333.0);   // sem histórico: custo atual
check(Profit::costOn($history['10'], '1999-12-31')['purchase_cost'] === 100.0);                                   // antes da primeira: vale a primeira
// Kit: o custo do dia também decide a divisão do valor entre os produtos.
$kitHistory = ['1' => [['from' => '2000-01-01', 'purchase_cost' => 10.0, 'operational_cost' => 0.0], ['from' => '2026-10-10', 'purchase_cost' => 30.0, 'operational_cost' => 0.0]]];
$oldKit = Profit::mlSales([$kitOrder], $shipments, $kit, [], $kitHistory)[0]['lines'];                          // vendido em 09/10: A custa 10
check($oldKit[0]['unit_cost'] === 10.0 && $oldKit[0]['value'] === 100.0 && $oldKit[1]['value'] === 200.0);

// DRE: despesas somadas por categoria; resultado = lucro bruto − despesas.
$d = Profit::dre(['revenue' => 1000.0, 'fee' => 100.0, 'shipping' => 50.0, 'tax' => 60.0, 'cost' => 400.0, 'profit' => 390.0],
    [['category' => 'Aluguel', 'amount' => 200.0], ['category' => 'Embalagem', 'amount' => 30.0], ['category' => 'Aluguel', 'amount' => 50.0]]);
check($d['net_revenue'] === 790.0 && $d['gross_profit'] === 390.0 && $d['expenses_total'] === 280.0 && $d['result'] === 110.0 && $d['margin'] === 11.0);
check($d['expenses'] === [['category' => 'Aluguel', 'amount' => 250.0], ['category' => 'Embalagem', 'amount' => 30.0]]);
echo "profit_test OK\n";
