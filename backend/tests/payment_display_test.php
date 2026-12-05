<?php
declare(strict_types=1);
require __DIR__.'/../app/PaymentDisplay.php';
function ensure(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }

// Venda não entregue: o Mercado Pago mostra venda + 29 dias; não pode entrar em "libera em 7 dias" nem em "próxima".
$raw = fn(string $release) => json_encode(['status' => 'approved', 'money_release_status' => 'pending', 'money_release_date' => $release, 'transaction_details' => ['net_received_amount' => 10]]);
$today = new DateTimeImmutable('2026-12-05', new DateTimeZone('America/Sao_Paulo'));
$rows = [
    ['provider' => 'mercadolivre', 'gross_amount' => 15, 'expected_release_at' => '2026-12-08 10:00:00', 'raw_json' => $raw('2026-12-08'), 'shipment_status' => 'delivered'],
    ['provider' => 'mercadolivre', 'gross_amount' => 15, 'expected_release_at' => '2026-12-09 10:00:00', 'raw_json' => $raw('2026-12-09'), 'shipment_status' => 'ready_to_ship'],
    ['provider' => 'mercadopago_shipping', 'gross_amount' => 15, 'expected_release_at' => '2026-12-10 10:00:00', 'raw_json' => $raw('2026-12-10'), 'shipment_status' => 'shipped'],
];
$p = PaymentDisplay::pending($rows, $today);
ensure($p['amount'] === 30.0 && $p['count'] === 3, 'O total a liberar continua somando tudo.');
ensure($p['next_7_days'] === 20.0, 'A venda não entregue fica fora dos próximos 7 dias; crédito de frete não depende da entrega.');
ensure($p['awaiting_delivery_count'] === 1 && $p['awaiting_delivery_amount'] === 10.0, 'Conta a venda aguardando entrega.');
ensure($p['next_at'] === '2026-12-08 10:00:00', 'A próxima liberação ignora a data provisória.');
ensure(!PaymentDisplay::awaitingDelivery(['shipment_status' => null]), 'Envio ainda não consultado não vira "aguardando entrega".');
echo "ok\n";
