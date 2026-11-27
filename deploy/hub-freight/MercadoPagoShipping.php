<?php
declare(strict_types=1);

/** Import of real freight credits only. Never creates or changes a payment at MP. */
final class MercadoPagoShipping
{
    public const PROVIDER = 'mercadopago_shipping';

    public static function receivable(array $payment, int $company, string $seller): ?array
    {
        if ((string)($payment['collector_id'] ?? '') !== $seller) throw new RuntimeException('Conta do crédito de frete divergente.');
        if (($payment['description'] ?? '') !== 'marketplace_shipment') return null;
        if (($payment['currency_id'] ?? '') !== 'BRL') throw new RuntimeException('Moeda do crédito de frete divergente.');
        if (($payment['live_mode'] ?? true) === false) throw new RuntimeException('Crédito de teste recusado.');
        $net = $payment['transaction_details']['net_received_amount'] ?? null;
        $gross = $payment['transaction_amount'] ?? null;
        if (!is_numeric($net) || !is_numeric($gross) || empty($payment['id'])) throw new RuntimeException('Crédito sem valor confirmado pelo Mercado Pago.');
        $date = static function (?string $value): ?string {
            return $value ? (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d H:i:s') : null;
        };
        $release = $payment['money_release_status'] ?? null;
        return ['company_id' => $company, 'provider' => self::PROVIDER, 'payment_id' => (string)$payment['id'],
            'order_id' => (string)($payment['order']['id'] ?? ''),
            'approved_at' => $date($payment['date_approved'] ?? null),
            'expected_release_at' => $date($payment['money_release_date'] ?? null),
            'released_at' => $release === 'released' ? $date($payment['money_release_date'] ?? null) : null,
            'release_status' => $release, 'status' => $payment['status'] ?? null,
            'gross_amount' => round((float)$gross, 2), 'net_amount' => round((float)$net, 2),
            'fees_amount' => round((float)$gross - (float)$net, 2), 'raw' => $payment];
    }

    public static function collect(string $seller, array $headers, DateTimeImmutable $today, ?callable $request = null): array
    {
        $request ??= static fn(string $url): array => Http::request('GET', $url, ['headers' => $headers]);
        $today = $today->setTimezone(new DateTimeZone('America/Sao_Paulo'))->setTime(0, 0);
        $params = ['collector.id' => $seller, 'range' => 'money_release_date',
            'begin_date' => $today->modify('-2 days')->format('Y-m-d\TH:i:s.000P'),
            'end_date' => $today->modify('+90 days')->setTime(23, 59, 59)->format('Y-m-d\TH:i:s.999P'),
            'sort' => 'money_release_date', 'criteria' => 'asc', 'limit' => 50];
        $credits = [];
        for ($offset = 0; $offset < 10000; $offset += 50) {
            $page = $request('https://api.mercadopago.com/v1/payments/search?' . http_build_query($params + ['offset' => $offset]));
            $total = (int)($page['paging']['total'] ?? 0);
            if ($total > 10000 || !isset($page['results']) || !is_array($page['results'])) throw new RuntimeException('Busca de créditos incompleta.');
            foreach ($page['results'] as $payment) {
                if ((string)($payment['collector_id'] ?? '') !== $seller) throw new RuntimeException('Conta inesperada na busca de créditos.');
                if (($payment['description'] ?? '') === 'marketplace_shipment') $credits[(string)$payment['id']] = $payment;
            }
            if ($offset + 50 >= $total) break;
            if (count($page['results']) === 0) throw new RuntimeException('Página de créditos ausente.');
        }
        return $credits;
    }

    public static function sync(int $company, array $headers, string $seller): int
    {
        $payments = self::collect($seller, $headers, new DateTimeImmutable('today'));
        $db = Database::connection();
        // A pending credit outside the search window must still be refreshed.
        $query = $db->prepare("SELECT payment_id FROM marketplace_receivables WHERE company_id=? AND provider=? AND reconciliation_status IN ('expected','divergent')");
        $query->execute([$company, self::PROVIDER]);
        foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $id) {
            if (isset($payments[(string)$id])) continue;
            $payments[(string)$id] = Http::request('GET', 'https://api.mercadopago.com/v1/payments/' . rawurlencode((string)$id), ['headers' => $headers]);
        }
        $rows = [];
        $existing = $db->prepare('SELECT provider,company_id FROM marketplace_receivables WHERE payment_id=?');
        foreach ($payments as $payment) {
            $row = self::receivable($payment, $company, $seller);
            if ($row === null) continue;
            $existing->execute([$row['payment_id']]);
            foreach ($existing->fetchAll() as $known) {
                if ((int)$known['company_id'] !== $company) throw new RuntimeException('Crédito já pertence a outra empresa.');
                if ($known['provider'] !== self::PROVIDER) throw new RuntimeException('Crédito já cadastrado em outra origem; revisar antes de duplicar.');
            }
            $rows[] = $row;
        }
        $db->beginTransaction();
        try {
            foreach ($rows as $row) HubRepository::upsertMarketplaceReceivable($row);
            HubRepository::setSetting('mp_shipping_synced_at:' . $company, date('Y-m-d H:i:s'));
            $db->commit();
        } catch (Throwable $error) { $db->rollBack(); throw $error; }
        return count($rows);
    }
}
