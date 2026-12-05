<?php
declare(strict_types=1);

/** Read model only: keeps stored payments and the reconciliation ledger intact. */
final class PaymentDisplay
{
    public static function amounts(array $row): array
    {
        $raw = json_decode((string)($row['raw_json'] ?? ''), true) ?: [];
        $net = $raw['transaction_details']['net_received_amount'] ?? null;
        $net = is_numeric($net) ? round((float)$net, 2) : null;
        $gross = round((float)$row['gross_amount'], 2);
        $apiNet = $net;
        $source = 'mercado_pago_api';
        $entry = null;
        // A report adjustment applies only while the original API amounts still
        // match its recorded baseline. A later API update cannot be charged twice.
        if ($net !== null && isset($row['official_report_net'], $row['official_report_base_net'], $row['official_report_gross'])
            && abs($net - (float)$row['official_report_base_net']) < .005
            && abs($gross - (float)$row['official_report_gross']) < .005) {
            $net = round((float)$row['official_report_net'], 2);
            $source = 'official_report';
            $entry = (int)$row['official_report_entry_id'];
        }
        $cancelled = ($row['reconciliation_status'] ?? '') === 'cancelled'
            || in_array($raw['status'] ?? '', ['cancelled', 'refunded', 'rejected'], true);
        // "accredited" means payment approval, not proof that funds were released.
        $released = ($raw['money_release_status'] ?? $row['release_status'] ?? '') === 'released';
        return [
            'gross' => $gross,
            'net' => $net,
            'net_confirmed' => $net !== null,
            'api_net' => $apiNet,
            'net_source' => $source,
            'report_adjustment' => $net === null || $apiNet === null ? null : round($net - $apiNet, 2),
            'report_entry_id' => $entry,
            // Net already includes deductions. Do not add fee_details or freight again.
            'deductions' => $net === null ? null : round($gross - $net, 2),
            'status' => $cancelled ? 'cancelled' : ($released ? 'released' : 'pending'),
        ];
    }

    /** Venda ainda não entregue: o Mercado Pago só marca a liberação depois da entrega e até lá mostra venda + 29 dias (conferido em 05/12/2026). */
    public static function awaitingDelivery(array $row): bool
    {
        return ($row['provider'] ?? 'mercadolivre') === 'mercadolivre'
            && in_array($row['shipment_status'] ?? '', ['pending', 'handling', 'ready_to_ship', 'shipped'], true);
    }

    public static function pending(array $rows, DateTimeImmutable $today): array
    {
        $today = $today->setTime(0, 0);
        $end = $today->modify('+7 days');
        $all = ['amount' => 0.0, 'count' => 0, 'next_7_days' => 0.0,
            'next_at' => null, 'unconfirmed_count' => 0, 'overdue_amount' => 0.0, 'overdue_count' => 0,
            'report_adjustment' => 0.0, 'report_adjustment_count' => 0, 'awaiting_delivery_amount' => 0.0, 'awaiting_delivery_count' => 0];
        foreach ($rows as $row) {
            $amounts = self::amounts($row);
            if ($amounts['status'] !== 'pending') continue;
            if (!$amounts['net_confirmed']) { $all['unconfirmed_count']++; continue; }
            $net = $amounts['net'];
            $all['amount'] += $net;
            $all['count']++;
            if(abs((float)($amounts['report_adjustment']??0))>.005){$all['report_adjustment']+=$amounts['report_adjustment'];$all['report_adjustment_count']++;}
            // Data provisória não entra em "libera em 7 dias" nem em "próxima".
            if (self::awaitingDelivery($row)) { $all['awaiting_delivery_amount'] += $net; $all['awaiting_delivery_count']++; continue; }
            $value = $row['expected_release_at'] ?? null;
            if (!$value) continue;
            try { $date = new DateTimeImmutable($value, $today->getTimezone()); }
            catch (Exception) { continue; }
            if ($date < $today) {
                $all['overdue_amount'] += $net;
                $all['overdue_count']++;
                continue;
            }
            if ($date < $end) $all['next_7_days'] += $net;
            if ($all['next_at'] === null || $value < $all['next_at']) $all['next_at'] = $value;
        }
        foreach (['amount', 'next_7_days', 'overdue_amount','report_adjustment','awaiting_delivery_amount'] as $key) $all[$key] = round($all[$key], 2);
        return $all;
    }
}
