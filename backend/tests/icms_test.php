<?php
declare(strict_types=1);
require $argv[1] ?? __DIR__.'/../app/Profit.php';
function ensure(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }

// Exemplo informado: compra 132 com crédito de 18%, venda 150 com débito de 18%.
ensure(Profit::icmsBalance(150,132,18) === ['debit'=>27.0,'credit'=>23.76,'balance'=>3.24], 'O exemplo deve compensar 27,00 menos 23,76.');
ensure(Profit::icmsBalance(150,132,18,12) === ['debit'=>27.0,'credit'=>15.84,'balance'=>11.16], 'Alíquotas diferentes não podem virar 18% da diferença de preços.');
ensure(Profit::icmsBalance(120,132,18)['balance'] === -2.16, 'O saldo credor não pode ser descartado ou cobrado como imposto positivo.');

$sale=['id'=>'I','sold_at'=>null,'customer'=>null,'ref'=>'I','channel'=>'Full','fee'=>0.0,'shipping'=>0.0,'freight'=>0.0,'pending'=>false,
    'lucro_real'=>['pis_cofins'=>9.25,'icms'=>18.0],
    'lines'=>[['key'=>'p:1','code'=>'A','name'=>'A','qty'=>1.0,'value'=>150.0,'unit_cost'=>132.0,'unit_purchase_cost'=>132.0,'monofasico'=>true,'icms'=>true]]];
$r=Profit::compute([$sale],0.0);
ensure($r['sales'][0]['icms_debit'] === 27.0 && $r['sales'][0]['icms_credit'] === 23.76 && $r['sales'][0]['tax'] === 3.24 && $r['sales'][0]['profit'] === 14.76,'O resultado deve descontar somente a diferença de ICMS.');
ensure($r['products'][0]['icms_balance'] === 3.24 && $r['totals']['icms_balance'] === 3.24,'O saldo deve aparecer no produto e nos totais.');

// Tarifas podem consumir toda a margem; ainda existe diferença de ICMS sobre os mesmos preços de compra e venda.
$fees=Profit::compute([array_replace($sale,['fee'=>20.0,'shipping'=>5.0])],0.0)['sales'][0];
ensure($fees['tax'] === 3.24 && $fees['profit_before_tax'] === -7.0 && $fees['profit'] === -10.24,'Tarifas e frete não podem reduzir o ICMS compensado.');
$extra=$sale;$extra['lines'][0]['unit_cost']=137.0;
$operational=Profit::compute([$extra],0.0)['sales'][0];
ensure($operational['tax'] === 3.24 && $operational['profit'] === 9.76,'Custo operacional de 5 reduz o lucro de 14,76 para 9,76 sem alterar o ICMS.');
ensure($operational['purchase_cost'] === 132.0 && $operational['operational_cost'] === 5.0 && $operational['cost'] === 137.0,'A venda deve exibir compra, operacional e total separadamente.');
$st=$sale;$st['lines'][0]['icms']=false;
ensure(Profit::compute([$st],0.0)['sales'][0]['icms_debit'] === 0.0 && Profit::compute([$st],0.0)['sales'][0]['icms_credit'] === 0.0,'Produto sem incidência não deve gerar débito ou crédito estimado.');
$different=$sale;$different['lines'][0]['icms_credit_rate']=12.0;
ensure(Profit::compute([$different],0.0)['sales'][0]['tax'] === 11.16,'A alíquota específica da entrada deve ser respeitada.');
$qty=$sale;$qty['lines'][0]['qty']=3.0;$qty['lines'][0]['value']=450.0;
ensure(Profit::compute([$qty],0.0)['sales'][0]['icms_credit'] === 71.28 && Profit::compute([$qty],0.0)['sales'][0]['icms_balance'] === 9.72,'O crédito deve acompanhar as unidades vendidas.');

// A separação do custo de compra precisa chegar ao compute tanto por vínculo quanto por SKU.
$order=['order_id'=>'K','pack_id'=>null,'shipment_id'=>null,'status'=>'paid','sold_at'=>null,'buyer'=>null,
    'items'=>[['item_id'=>'MLB1','variation_id'=>'','sku'=>'A','title'=>'Kit','qty'=>2.0,'unit_price'=>150.0,'sale_fee'=>0.0]]];
$product=['product_id'=>'1','name'=>'A','sku'=>'A','cost'=>137.0,'purchase_cost'=>132.0,'units'=>1.0,'monofasico'=>true,'icms'=>true];
foreach([Profit::mlSales([$order],[],['MLB1|'=>[$product]],[]),Profit::mlSales([$order],[],[],['a'=>$product])] as $sales){
    $sales[0]['lucro_real']=['pis_cofins'=>9.25,'icms'=>18.0];
    $result=Profit::compute($sales,0.0)['sales'][0];
    ensure($result['cost'] === 274.0 && $result['icms_credit'] === 47.52 && $result['icms_balance'] === 6.48,'Vínculos e SKU devem separar custo de compra e custo extra.');
    ensure($result['purchase_cost'] === 264.0 && $result['operational_cost'] === 10.0,'Compra e operacional devem acompanhar a quantidade da venda.');
    $summary=Profit::compute($sales,0.0);
    ensure($summary['products'][0]['purchase_cost'] === 264.0 && $summary['products'][0]['operational_cost'] === 10.0 && $summary['totals']['operational_cost'] === 10.0,'Produtos e totais devem usar o mesmo operacional das vendas.');
    ensure($result['items'][0]['operational_cost'] === 10.0,'O item da venda também deve expor o custo operacional.');
    $dre=Profit::dre($summary['totals'],[]);
    ensure($dre['purchase_cost'] === 264.0 && $dre['operational_cost'] === 10.0 && $dre['result'] === $summary['totals']['profit'],'O DRE deve separar os custos sem descontar o operacional duas vezes.');
}
echo "icms_test OK\n";
