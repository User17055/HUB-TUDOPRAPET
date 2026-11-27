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

$adjusted=payment(37.99,32.67,'pending');
$adjusted+=['official_report_net'=>'25.82','official_report_base_net'=>'32.67','official_report_gross'=>'37.99','official_report_entry_id'=>10];
$a=PaymentDisplay::amounts($adjusted);
verify($a['net']===25.82&&$a['api_net']===32.67&&$a['report_adjustment']===-6.85&&$a['deductions']===12.17,'Use the independently verified report net while preserving the API amount.');
verify(PaymentDisplay::amounts($adjusted)['net']===25.82,'Repeated reads must not subtract the adjustment again.');
$adjusted['raw_json']=payment(37.99,25.82,'pending')['raw_json'];
$a=PaymentDisplay::amounts($adjusted);
verify($a['net']===25.82&&$a['report_adjustment']===0.0&&$a['net_source']==='mercado_pago_api','Do not apply a report adjustment twice when the API catches up.');
$adjusted['raw_json']=payment(37.99,30.00,'pending')['raw_json'];
verify(PaymentDisplay::amounts($adjusted)['net']===30.0,'A changed API baseline invalidates the old report adjustment.');
$adjusted['raw_json']=payment(37.99,null,'pending')['raw_json'];
verify(PaymentDisplay::amounts($adjusted)['net']===null,'An unconfirmed API baseline must not be silently replaced.');
echo "Official adjustment checks passed.\n";
$three=[];
foreach([[37.99,32.67,25.82],[37.99,32.67,25.82],[35.88,30.86,23.91]] as $i=>$values){
    [$gross,$api,$official]=$values;$row=payment($gross,$api,'pending','2026-12-01 12:00:00');
    $row+=['official_report_net'=>$official,'official_report_base_net'=>$api,'official_report_gross'=>$gross,'official_report_entry_id'=>$i+1];$three[]=$row;
}
$threeTotal=PaymentDisplay::pending($three,new DateTimeImmutable('2026-11-20',new DateTimeZone('America/Sao_Paulo')));
verify($threeTotal['amount']===75.55&&$threeTotal['report_adjustment']===-20.65&&$threeTotal['report_adjustment_count']===3,'The three verified freight adjustments must reconcile without duplication.');
echo "Three-payment reconciliation checks passed.\n";
