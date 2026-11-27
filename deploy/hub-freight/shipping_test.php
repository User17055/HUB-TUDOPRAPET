<?php
declare(strict_types=1);
require_once __DIR__ . '/MercadoPagoShipping.php';
function checkShipping(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$payment = ['id' => 100, 'collector_id' => 10, 'description' => 'marketplace_shipment', 'currency_id' => 'BRL', 'live_mode' => true,
    'transaction_amount' => 9.99, 'transaction_details' => ['net_received_amount' => 9.99], 'status' => 'approved',
    'money_release_status' => 'pending', 'date_approved' => '2026-11-12T15:32:51-04:00',
    'money_release_date' => '2026-11-23T10:50:54-04:00', 'order' => ['id' => 'SHIP1']];
$row = MercadoPagoShipping::receivable($payment, 1, '10');
checkShipping($row['provider'] === 'mercadopago_shipping' && $row['net_amount'] === 9.99, 'Freight must keep its own origin and exact amount.');
checkShipping($row['expected_release_at'] === '2026-11-23 11:50:54' && $row['order_id'] === 'SHIP1', 'Keep the reference and convert release time correctly.');
checkShipping(MercadoPagoShipping::receivable(array_replace($payment, ['description' => 'ordinary_sale']), 1, '10') === null, 'Do not import ordinary sales twice.');
foreach ([['collector_id' => 20], ['currency_id' => 'USD'], ['live_mode' => false], ['transaction_details' => []]] as $bad) {
    $rejected = false;
    try { MercadoPagoShipping::receivable(array_replace($payment, $bad), 1, '10'); } catch (RuntimeException) { $rejected = true; }
    checkShipping($rejected, 'Reject wrong account, currency, test data and missing net.');
}
$requests = 0;
$credits = MercadoPagoShipping::collect('10', [], new DateTimeImmutable('2026-11-20'), function ($url) use (&$requests, $payment) {
    parse_str((string)parse_url($url, PHP_URL_QUERY), $query); $requests++;
    checkShipping(str_contains($query['begin_date'], '.000-03:00') && str_contains($query['end_date'], '.999-03:00'), 'The API requires milliseconds in date parameters.');
    return ['paging' => ['total' => 51], 'results' => (int)$query['offset'] === 0 ? [$payment] : [$payment, array_replace($payment, ['id' => 101])]];
});
checkShipping($requests === 2 && count($credits) === 2, 'Read all pages and deduplicate payment IDs.');
echo "Shipping credit checks passed.\n";
