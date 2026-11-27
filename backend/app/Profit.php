<?php
declare(strict_types=1);

/**
 * Lucro das vendas do Mercado Livre por produto e por venda, no estilo GestorSeller. Cálculo puro (sem banco): backend/tests/profit_test.php.
 *
 * Venda = pacote do ML (carrinho), ou o pedido sozinho. Lucro = produtos − custo (informado em cada anúncio)
 * − tarifa de venda − frete pago pelo vendedor − imposto. O frete pago pelo comprador fica com o ML, mas entra na nota,
 * então entra na base do imposto (Simples: alíquota da empresa; Lucro Real: PIS/COFINS e ICMS conforme o produto).
 */
final class Profit
{
    public const ML = 'Mercado Livre';

    /**
     * @param list<array{id:string,sold_at:?string,customer:?string,ref:string,channel:string,fee:float,shipping:float,freight:float,pending:bool,
     *   lines:list<array{key:string,code:string,name:string,qty:float,value:float,unit_cost:?float}>}> $sales
     */
    public static function compute(array $sales, float $taxRate): array
    {
        $rows = []; $products = []; $channels = [];
        foreach ($sales as $sale) {
            $gross = 0.0; $cost = 0.0; $missing = 0; $lines = [];
            foreach ($sale['lines'] as $l) {
                $unitCost = $l['unit_cost'] !== null && $l['unit_cost'] > 0 ? $l['unit_cost'] : null;
                if ($unitCost === null) $missing++;
                $lineCost = $l['qty'] * ($unitCost ?? 0.0);
                $gross += $l['value']; $cost += $lineCost;
                $lines[] = $l + ['cost' => $lineCost, 'missing' => $unitCost === null];
            }
            $fee = $sale['fee']; $shipping = $sale['shipping'];
            // Simples: alíquota da empresa. Lucro Real ($real): PIS/COFINS se o produto não é monofásico + ICMS se ele paga ICMS na venda (sem ST).
            // Anúncio sem produto paga os dois. O frete pago pelo comprador entra na base de cada item na proporção do valor.
            $rate = $sale['tax_rate'] ?? $taxRate; $real = $sale['lucro_real'] ?? null; $tax = 0.0;
            foreach ($lines as &$l) {
                $l['share'] = $gross > 0 ? $l['value'] / $gross : 1 / count($lines);
                $lineRate = $real === null ? $rate : (($l['monofasico'] ?? false) ? 0.0 : $real['pis_cofins']) + (($l['icms'] ?? true) ? $real['icms'] : 0.0);
                $l['tax'] = ($l['value'] + $sale['freight'] * $l['share']) * $lineRate / 100;
                $tax += $l['tax'];
            }
            unset($l);
            $tax = round($tax, 2);
            $profit = $gross - $cost - $fee - $shipping - $tax;
            $rows[] = ['id' => $sale['id'], 'company_id' => $sale['company_id'] ?? null, 'sold_at' => $sale['sold_at'], 'customer' => $sale['customer'], 'channel' => $sale['channel'], 'order_ref' => $sale['ref'],
                'items' => array_map(static fn($l) => ['name' => $l['name'], 'qty' => $l['qty'], 'item_id' => $l['item_id'] ?? null], $lines),
                'revenue' => round($gross, 2), 'freight' => round($sale['freight'], 2), 'cost' => round($cost, 2), 'fee' => round($fee, 2),
                'shipping' => round($shipping, 2), 'tax' => $tax, 'profit' => round($profit, 2), 'margin' => self::margin($profit, $gross),
                'missing_cost' => $missing, 'ml_pending' => $sale['pending'], 'tags' => $sale['tags'] ?? []];
            $c = &$channels[$sale['channel']]; $c ??= ['channel' => $sale['channel'], 'orders' => 0, 'revenue' => 0.0, 'profit' => 0.0];
            $c['orders']++; $c['revenue'] += $gross; $c['profit'] += $profit; unset($c);
            // Tarifa e frete da venda vão para cada produto na proporção do valor do item; o imposto já é do item.
            foreach ($lines as $l) {
                $share = $l['share'];
                $p = &$products[$l['key']];
                $p ??= ['code' => $l['code'], 'name' => $l['name'], 'item_id' => $l['item_id'] ?? null, 'units' => 0.0, 'revenue' => 0.0, 'cost' => 0.0, 'fee' => 0.0, 'shipping' => 0.0, 'tax' => 0.0, 'orders' => 0, 'channels' => [], 'companies' => [], 'missing_cost' => false];
                $p['units'] += $l['qty']; $p['revenue'] += $l['value']; $p['cost'] += $l['cost'];
                $p['fee'] += $fee * $share; $p['shipping'] += $shipping * $share; $p['tax'] += $l['tax'];
                $p['orders']++; $p['channels'][$sale['channel']] = true; if (isset($sale['company_id'])) $p['companies'][$sale['company_id']] = true; $p['missing_cost'] = $p['missing_cost'] || $l['missing'];
                unset($p);
            }
        }
        $items = [];
        foreach ($products as $p) {
            $profit = $p['revenue'] - $p['cost'] - $p['fee'] - $p['shipping'] - $p['tax'];
            $items[] = ['code' => $p['code'], 'name' => $p['name'], 'item_id' => $p['item_id'], 'units' => round($p['units'], 3), 'revenue' => round($p['revenue'], 2), 'cost' => round($p['cost'], 2),
                'fee' => round($p['fee'], 2), 'shipping' => round($p['shipping'], 2), 'tax' => round($p['tax'], 2), 'profit' => round($profit, 2),
                'margin' => self::margin($profit, $p['revenue']), 'unit_profit' => $p['units'] > 0 ? round($profit / $p['units'], 2) : 0.0,
                'orders' => $p['orders'], 'channels' => array_keys($p['channels']), 'companies' => array_keys($p['companies']), 'missing_cost' => $p['missing_cost']];
        }
        // Curva ABC pelo faturamento: A = produtos que somam os primeiros 80%, B = até 95%, C = o resto.
        usort($items, static fn($a, $b) => $b['revenue'] <=> $a['revenue']);
        $total = array_sum(array_column($items, 'revenue')); $running = 0.0;
        foreach ($items as &$item) {
            $before = $total > 0 ? $running / $total : 1; $running += $item['revenue'];
            $item['abc'] = $before < 0.8 ? 'A' : ($before < 0.95 ? 'B' : 'C');
        }
        unset($item);
        usort($rows, static fn($a, $b) => strcmp((string)$b['sold_at'], (string)$a['sold_at']));
        $sum = static fn(string $k) => round(array_sum(array_column($rows, $k)), 2);
        $totals = ['orders' => count($rows), 'revenue' => $sum('revenue'), 'freight' => $sum('freight'), 'cost' => $sum('cost'),
            'fee' => $sum('fee'), 'shipping' => $sum('shipping'), 'tax' => $sum('tax'), 'profit' => $sum('profit'),
            'missing_cost_products' => count(array_filter($items, static fn($p) => $p['missing_cost'])),
            'ml_pending' => count(array_filter($rows, static fn($r) => $r['ml_pending']))];
        $totals['margin'] = self::margin($totals['profit'], $totals['revenue']);
        $byChannel = array_map(static fn($c) => ['channel' => $c['channel'], 'orders' => $c['orders'], 'revenue' => round($c['revenue'], 2), 'profit' => round($c['profit'], 2), 'margin' => self::margin($c['profit'], $c['revenue'])], array_values($channels));
        usort($byChannel, static fn($a, $b) => $b['revenue'] <=> $a['revenue']);
        return ['tax_rate' => $taxRate, 'totals' => $totals, 'channels' => $byChannel, 'products' => $items, 'sales' => $rows];
    }

    /**
     * Pedidos do ML → vendas para o compute(). Pedidos do mesmo pacote viram uma venda só, porque dividem o mesmo envio (frete contado uma vez).
     * Custo: o dos produtos do anúncio ($links: um produto, ou vários num kit, cada um × unidades por venda); anúncio fora de $links ainda pode casar pelo SKU em $bySku.
     * @param list<array{order_id:string,pack_id:?string,shipment_id:?string,status:?string,sold_at:?string,buyer:?string,items:list<array>}> $orders
     * @param array<string,array{seller_cost:?float,buyer_cost:?float,logistic_type:?string}> $shipments por shipment_id
     * @param array<string,?list<array{product_id:string,name:string,sku:?string,cost:float,units:float}>> $links por "item_id|variation_id" (null = desvinculado na tela)
     * @param array<string,array{product_id:string,name:string,sku:?string,cost:float}> $bySku custo por SKU (minúsculo)
     */
    public static function mlSales(array $orders, array $shipments, array $links, array $bySku): array
    {
        $groups = [];
        foreach ($orders as $o) {
            if (($o['status'] ?? '') === 'cancelled') continue;
            $groups[(string)($o['pack_id'] ?: $o['order_id'])][] = $o;
        }
        $sales = [];
        foreach ($groups as $ref => $group) {
            $lines = []; $fee = 0.0; $shipmentIds = [];
            foreach ($group as $o) {
                if ($o['shipment_id']) $shipmentIds[(string)$o['shipment_id']] = true;
                foreach ($o['items'] as $i) {
                    $qty = (float)$i['qty']; $fee += (float)($i['sale_fee'] ?? 0) * $qty;
                    $listing = $i['item_id'] . '|' . ($i['variation_id'] ?? '');
                    $value = $qty * (float)$i['unit_price'];
                    $parts = $links[$listing] ?? null;
                    // Vínculo desfeito na tela (null) não volta pelo SKU: o SKU era justamente o vínculo errado.
                    if (!array_key_exists($listing, $links) && ($i['sku'] ?? '') !== '' && ($p = $bySku[mb_strtolower(trim((string)$i['sku']))] ?? null)) $parts = [$p + ['units' => 1.0]];
                    if (!$parts) {
                        $lines[] = ['key' => 'ml:' . $listing, 'code' => (string)($i['sku'] ?? ''), 'name' => (string)$i['title'], 'qty' => $qty, 'value' => $value, 'unit_cost' => null, 'item_id' => (string)$i['item_id']];
                        continue;
                    }
                    // Kit com produtos diferentes: cada produto vira uma linha (custo e imposto próprios) e leva a parte do valor
                    // proporcional ao seu custo no kit; sem custo informado, proporcional às unidades.
                    $weights = array_map(static fn($p) => $p['cost'] * $p['units'], $parts);
                    if (array_sum($weights) <= 0) $weights = array_column($parts, 'units');
                    foreach ($parts as $n => $p) {
                        $lines[] = ['key' => 'p:' . $p['product_id'], 'code' => (string)($p['sku'] ?? $i['sku'] ?? ''), 'name' => $p['name'],
                            'qty' => $qty * $p['units'], 'value' => count($parts) === 1 ? $value : $value * $weights[$n] / array_sum($weights), 'unit_cost' => $p['cost'],
                            'monofasico' => $p['monofasico'] ?? false, 'icms' => $p['icms'] ?? true, 'item_id' => (string)$i['item_id']];
                    }
                }
            }
            $shipping = 0.0; $freight = 0.0; $pending = false; $logistic = null;
            foreach (array_keys($shipmentIds) as $id) {
                $s = $shipments[$id] ?? null;
                if (!$s || $s['seller_cost'] === null) { $pending = true; continue; }
                $shipping += $s['seller_cost']; $freight += (float)($s['buyer_cost'] ?? 0); $logistic ??= $s['logistic_type'];
            }
            // Tags como no painel do ML: tipo do anúncio (Premium/Clássico), catálogo, cupom, reclamação e carrinho.
            $tags = [];
            foreach ($group as $o) {
                foreach ($o['items'] as $i) if (($label = self::listingTypeLabel($i['listing_type'] ?? null)) !== null) $tags[] = $label;
                foreach ($o['tags'] ?? [] as $t) if (isset(self::ORDER_TAGS[$t])) $tags[] = self::ORDER_TAGS[$t];
            }
            if (count($group) > 1) $tags[] = 'Carrinho (' . count($group) . ' pedidos)';
            $sales[] = ['id' => (string)$ref, 'sold_at' => min(array_column($group, 'sold_at')), 'customer' => $group[0]['buyer'] ?? null, 'ref' => (string)$ref,
                'channel' => self::shippingLabel($logistic), 'fee' => $fee, 'shipping' => $shipping, 'freight' => $freight, 'pending' => $pending, 'lines' => $lines,
                'tags' => array_values(array_unique($tags))];
        }
        return $sales;
    }

    private const ORDER_TAGS = ['catalog' => 'Catálogo', 'order_has_discount' => 'Cupom/desconto', 'mediation' => 'Reclamação', 'fraud_risk_detected' => 'Risco de fraude'];

    /** Tipo do anúncio como aparece no ML. */
    public static function listingTypeLabel(?string $type): ?string
    {
        return match ($type) { 'gold_pro' => 'Premium', 'gold_special' => 'Clássico', 'free' => 'Grátis', null, '' => null, default => $type };
    }

    /** Tipo de envio do ML com o nome que aparece no painel do vendedor. */
    public static function shippingLabel(?string $logisticType): string
    {
        return match ($logisticType) {
            'fulfillment' => 'Full',
            'self_service' => 'Flex',
            'xd_drop_off', 'drop_off', 'cross_docking' => 'Coleta / agência',
            null, '' => 'Envio não informado',
            default => 'Outro envio',
        };
    }

    /**
     * DRE simplificado: totais do compute() menos as despesas operacionais (somadas por categoria, da maior para a menor).
     * @param array{revenue:float,fee:float,shipping:float,tax:float,cost:float,profit:float} $totals
     * @param list<array{category:string,amount:float}> $expenses
     */
    public static function dre(array $totals, array $expenses): array
    {
        $byCategory = [];
        foreach ($expenses as $e) $byCategory[$e['category']] = ($byCategory[$e['category']] ?? 0.0) + (float)$e['amount'];
        arsort($byCategory);
        $opex = array_sum($byCategory); $result = $totals['profit'] - $opex;
        return ['revenue' => round($totals['revenue'], 2), 'fee' => round($totals['fee'], 2), 'shipping' => round($totals['shipping'], 2), 'tax' => round($totals['tax'], 2),
            'net_revenue' => round($totals['revenue'] - $totals['fee'] - $totals['shipping'] - $totals['tax'], 2), 'cost' => round($totals['cost'], 2),
            'gross_profit' => round($totals['profit'], 2), 'expenses' => array_map(static fn($c, $v) => ['category' => (string)$c, 'amount' => round($v, 2)], array_keys($byCategory), $byCategory),
            'expenses_total' => round($opex, 2), 'result' => round($result, 2), 'margin' => self::margin($result, $totals['revenue'])];
    }

    private static function margin(float $profit, float $revenue): float { return $revenue > 0 ? round($profit / $revenue * 100, 2) : 0.0; }
}
