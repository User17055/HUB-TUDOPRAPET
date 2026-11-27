<?php
declare(strict_types=1);
require_once __DIR__ . '/PaymentDisplay.php';
function verify(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function payment(float $gross, ?float $net, string $release, ?string $date = null, string $status = 'approved'): array {
    $raw = ['status' => $status, 'status_detail' => 'accredited', 'fee_details' => []];
    if ($net !== null) $raw['transaction_details']['net_received_amount'] = $net;
    if ($release !== '') $raw['money_release_status'] = $release;
    return ['gross_amount' => $gross, 'net_amount' => $net ?? $gross,
        'fees_amount' => 0, 'release_status' => $release ?: 'accredited',
        'reconciliation_status' => $release === 'released' || $release === '' ? 'available' : 'expected',
        'expected_release_at' => $date, 'raw_json' => json_encode($raw)];
}
$r = PaymentDisplay::amounts(payment(141.53, 118.31, 'released'));
verify($r['deductions'] === 23.22 && $r['net'] === 118.31, 'Empty fee_details must not turn deductions into zero.');
$r = PaymentDisplay::amounts(payment(37.99, 26.12, 'released'));
verify($r['deductions'] === 11.87, 'Buyer freight must not be added to deductions again.');
$r = PaymentDisplay::amounts(payment(141.53, null, ''));
verify($r['net'] === null && $r['deductions'] === null && $r['status'] === 'pending', 'Approval cannot prove either net or release.');
$r = PaymentDisplay::amounts(payment(10, 0, 'pending'));
verify($r['net_confirmed'] && $r['net'] === 0.0, 'A confirmed zero is different from missing data.');
$r = PaymentDisplay::amounts(payment(100, 105, 'released'));
verify($r['deductions'] === -5.0, 'Credits must not be clamped or invented away.');
$r = PaymentDisplay::amounts(payment(141.53, 118.31, 'released', null, 'refunded'));
verify($r['status'] === 'cancelled', 'Refunded payments must stay outside release totals.');
$rows = [
    payment(100, 90, 'pending', '2026-11-19 10:00:00'),
    payment(100, 80, 'pending', '2026-11-20 10:00:00'),
    payment(100, 70, 'pending', '2026-11-26 23:59:59'),
    payment(100, 60, 'pending', '2026-11-27 00:00:00'),
    payment(100, 50, 'released', '2026-11-21 10:00:00'),
    payment(100, 40, 'pending', '2026-11-22 10:00:00', 'refunded'),
    payment(100, null, '', '2026-11-23 10:00:00'),
];
$r = PaymentDisplay::pending($rows, new DateTimeImmutable('2026-11-20 12:00:00', new DateTimeZone('America/Sao_Paulo')));
verify($r['amount'] === 300.0 && $r['count'] === 4, 'Only confirmed pending amounts enter the total.');
verify($r['next_7_days'] === 150.0, 'Overdue and eighth-day releases must not count as the next seven days.');
verify($r['overdue_amount'] === 90.0 && $r['overdue_count'] === 1, 'Overdue releases must be tracked separately.');
verify($r['next_at'] === '2026-11-20 10:00:00' && $r['unconfirmed_count'] === 1, 'The next release and unknown amounts must remain explicit.');
echo "Payment presentation checks passed.\n";
