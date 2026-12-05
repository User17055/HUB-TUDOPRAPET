<?php
declare(strict_types=1);

// php backend/tests/reports_test.php
putenv('APP_KEY=chave-de-teste');
date_default_timezone_set('America/Sao_Paulo');

final class HubRepository
{
    public static array $settings = [];
    public static array $sends = [];
    public static array $profitCalls = [];
    public static array $profitCompanies = [];
    public static int $orders = 2;
    public static function setting(string $key): ?string { return self::$settings[$key] ?? null; }
    public static function setSetting(string $key, string $value): void { self::$settings[$key] = $value; }
    public static function companyIds(string $p): array { return [1, 2]; }
    public static function connectedCompanies(): array { return [1, 2]; }
    public static function companies(): array { return [['id' => 1, 'name' => 'Empresa A', 'short' => 'EA'], ['id' => 2, 'name' => 'Empresa B', 'short' => 'EB']]; }
    public static function lockReports(): bool { return true; }
    public static function reportLog(): array { return []; }
    public static array $due = [];
    public static array $marked = [];
    public static function fullAlertsDue(): array { return self::$due; }
    public static function markFullAlert(string $item, string $variation): void { self::$marked[] = "{$item}|{$variation}"; }
    public static function reportSends(string $kind, string $date): array { return self::$sends["{$kind}|{$date}"] ?? []; }
    public static function recordReport(string $kind, string $date, string $phone, string $name, ?string $error): void
    {
        $row = &self::$sends["{$kind}|{$date}"][$phone];
        $row = ['sent' => $error === null, 'attempts' => ($row['attempts'] ?? 0) + 1, 'error' => $error];
    }
    public static function profit(string $from, string $to, array $companies): array
    {
        self::$profitCalls[] = [$from, $to]; self::$profitCompanies[] = $companies;
        $products = [];
        for ($i = 1; $i <= self::$orders; $i++) $products[] = ['name' => "Produto\n  número {$i} com um título comprido de anúncio do Mercado Livre", 'units' => $i === 1 ? 10.0 : 1.5, 'revenue' => 100.0, 'profit' => -5.5, 'margin' => -5.5, 'missing_cost' => $i === 1, 'companies' => [1, 2]];
        return ['from' => $from, 'to' => $to, 'tax_configured' => true, 'products' => $products, 'channels' => [['channel' => 'Full (ML)', 'orders' => 1, 'revenue' => 100.0, 'profit' => 20.0, 'margin' => 20.0]],
            'sales' => array_map(static fn($i) => ['company_id' => $i % 2 + 1, 'sold_at' => "{$from} 10:00:00", 'revenue' => 100.0, 'profit' => $i % 2 ? -5.5 : 20.0], self::$orders ? range(1, self::$orders) : []),
            'totals' => ['orders' => self::$orders, 'revenue' => self::$orders * 100.0, 'fee' => 10.0, 'shipping' => 5.0, 'tax' => 3.0, 'cost' => 120.0, 'purchase_cost' => 100.0, 'operational_cost' => 20.0, 'profit' => 1234.5, 'margin' => 14.65, 'missing_cost_products' => 1, 'ml_pending' => 0]];
    }
}

final class Http
{
    public static array $requests = [];
    public static string $fail = '';
    public static array $existing = [];
    public static function request(string $method, string $url, array $options): array
    {
        self::$requests[] = compact('method', 'url', 'options');
        if (self::$fail !== '') throw new RuntimeException(self::$fail);
        if ($method === 'GET') return ['data' => self::$existing];
        return str_ends_with($url, '/messages') ? ['messages' => [['id' => 'wamid']]] : ['id' => '1', 'status' => 'PENDING'];
    }
}

require dirname(__DIR__) . '/app/Env.php';
require dirname(__DIR__) . '/app/Crypto.php';
require dirname(__DIR__) . '/app/Pdf.php';
require dirname(__DIR__) . '/app/Reports.php';

function check(bool $ok, string $what): void { if (!$ok) { fwrite(STDERR, "FALHOU: {$what}\n"); exit(1); } }
function refused(callable $fn): string { try { $fn(); } catch (InvalidArgumentException $e) { return $e->getMessage(); } return ''; }
function at(string $when): DateTimeImmutable { return new DateTimeImmutable($when); }

// Períodos: virada de mês/ano e semana de segunda a domingo, inclusive no domingo.
check(Reports::period('daily', at('2027-01-01 08:00')) === ['2026-12-31', '2026-12-31'], 'dia anterior na virada do ano');
check(Reports::period('weekly', at('2026-11-30 08:00')) === ['2026-11-23', '2026-11-29'], 'semana fechada na segunda');
check(Reports::period('weekly', at('2026-12-06 08:00')) === ['2026-11-23', '2026-11-29'], 'no domingo a semana ainda não fechou');

// Horário.
$config = ['daily' => true, 'weekly' => true, 'time' => '08:00'];
check(!Reports::due('daily', $config, at('2026-12-02 07:59:59')) && Reports::due('daily', $config, at('2026-12-02 08:00')) && Reports::due('daily', $config, at('2026-12-02 10:59')) && !Reports::due('daily', $config, at('2026-12-02 11:00')), 'janela do diário');
check(Reports::due('weekly', $config, at('2026-11-30 08:10')) && !Reports::due('weekly', $config, at('2026-12-01 08:10')), 'semanal só na segunda');
check(!Reports::due('daily', ['daily' => false] + $config, at('2026-12-02 08:10')), 'desligado não envia');

// Números.
foreach (['(11) 98888-7777' => '5511988887777', '1133334444' => '551133334444', '+55 11 98888-7777' => '5511988887777', '5511988887777' => '5511988887777', '+1 650 555 1234' => '16505551234'] as $raw => $expected) check(Reports::phone((string)$raw) === $expected, "telefone {$raw}");
foreach (['', '988887777', '99988887777666', 'abc', '+123'] as $raw) check(refused(fn() => Reports::phone($raw)) !== '', "telefone recusado {$raw}");

// Texto: uma linha por variável, dentro do limite da Meta, com ou sem vendas.
foreach ([0, 2, 60] as $orders) {
    HubRepository::$orders = $orders;
    foreach (['daily', 'weekly'] as $kind) {
        $data = HubRepository::profit('2026-11-23', $kind === 'daily' ? '2026-11-23' : '2026-11-29', [1, 2]);
        $params = Reports::params($kind, $data, $data, ' (dados incompletos: o Mercado Livre não sincronizou hoje)');
        $text = Reports::render($kind, ['Marco', ...$params]);
        check(!str_contains($text, '{{') && mb_strlen($text) <= 1024, "{$kind} com {$orders} vendas cabe (" . mb_strlen($text) . ')');
        foreach ($params as $p) check($p !== '' && !preg_match('/[\n\r\t]| {2}/', $p), "variável em uma linha: {$p}");
        check((bool)preg_match('#^https://hub\.saofranciscopet\.com\.br/api/relatorios/(diario-2026-11-23|semanal-2026-11-29)-[a-f0-9]{32}\.pdf$#', end($params)) && !str_contains($text, 'http'), 'link só no botão');
        check(str_starts_with($text, "*Bom dia, Marco.*\n\n") && !preg_match('/[\x{2600}-\x{1FAFF}]/u', $text), 'cumprimenta pelo nome, sem ícones');
        $plain = str_replace("\u{00A0}", ' ', $text); check(!str_contains($text, 'R$ '), 'R$ não se separa do valor');
        if ($orders === 2) check(str_contains($plain, $kind === 'daily' ? "Ontem, *segunda-feira, 23/11 (dados incompletos: o Mercado Livre não sincronizou hoje)*, tivemos *2 vendas*.\n\nFaturamento: *R$ 200,00*\n" : "tivemos *2 vendas*.\n\nFaturamento: *R$ 200,00*\n(igual à semana anterior)\n") && str_contains($plain, "*Descontos*\nTarifas: *R$ 10,00*\nFrete: *R$ 5,00*\nImpostos: *R$ 3,00*\nCusto dos produtos: *R$ 120,00 (1 sem custo)*\n\n*Faturamento líquido: R$ 1.234,50*\n"), 'texto da mensagem: ' . $text);
        $pending = $data; $pending['tax_configured'] = false; $pending['totals']['ml_pending'] = 1; $pending['totals']['profit'] = -8.5;
        $text = str_replace("\u{00A0}", ' ', Reports::render($kind, ['Marco', ...Reports::params($kind, $pending, $pending)]));
        check(str_contains($text, "Frete: *R$ 5,00 (parcial)*\nImpostos: *R$ 3,00 (não configurados)*\n") && str_contains($text, 'líquido: -R$ 8,50*'), 'avisos e prejuízo');
        // PDF do link: com a lista inteira, por mais longa que seja.
        $file = basename(end($params)); HubRepository::$profitCompanies = []; $pdf = Reports::pdfFromLink($file, at('2026-12-02'));
        check(str_starts_with((string)$pdf, '%PDF-1.4') && str_ends_with($pdf, "%%EOF\n"), 'PDF gerado');
        check(array_unique(HubRepository::$profitCompanies, SORT_REGULAR) == ($kind === 'daily' ? [[1], [2]] : [0 => [1], 2 => [2]]), 'cada empresa separada, sem somar');
        check(substr_count($pdf, '/Subtype /Image') === 3 && str_contains($pdf, '(Empresa A)') && str_contains($pdf, '(Empresa B)') && str_contains($pdf, '/BaseFont /Poppins-Regular'), 'logo do Hub, logo e nome de cada empresa, em Poppins');
        preg_match('/startxref\n(\d+)/', $pdf, $x); check(substr($pdf, (int)$x[1], 4) === 'xref', 'índice do PDF');
        preg_match_all('/^(\d{10}) 00000 n /m', $pdf, $offsets);
        foreach ($offsets[1] as $n => $offset) check(str_starts_with(substr($pdf, (int)$offset), ($n + 1) . ' 0 obj'), 'objeto do PDF no lugar');
        for ($i = 1; $i <= $orders; $i++) check(str_contains($pdf, mb_convert_encoding("(Produto número {$i} com um", 'Windows-1252', 'UTF-8')), "produto {$i} no PDF");
        check(preg_match_all('/Página/u', mb_convert_encoding($pdf, 'UTF-8', 'Windows-1252')) === preg_match_all('#/Type /Page /#', $pdf) && substr_count($pdf, '/Type /Page /') >= ($orders < 60 ? 2 : 6), 'páginas numeradas');
        // Outra data, outro tipo, assinatura errada, caminho e link vencido.
        foreach ([str_replace('2026-11-2', '2026-11-1', $file), strtr($file, ['diario' => 'semanal', 'semanal' => 'diario']), substr($file, 0, -5) . (substr($file, -5, 1) === '0' ? '1' : '0') . '.pdf', '../' . $file, $file . "\n", ''] as $bad) check(Reports::pdfFromLink($bad, at('2026-12-02')) === null, "link recusado: {$bad}");
        check(Reports::pdfFromLink($file, at('2027-02-01')) === null, 'link vencido');
    }
}
HubRepository::$orders = 2;
$compare = static fn(float $revenue) => Reports::params('weekly', HubRepository::profit('2026-11-23', '2026-11-29', []), ['totals' => ['revenue' => $revenue]]);
check($compare(250.0)[3] === '20,0% abaixo da' && $compare(100.0)[3] === '100,0% acima da' && $compare(0.0)[3] === 'sem vendas na' && $compare(100.0)[0] === '23/11 a 29/11', 'comparação com a semana anterior');
HubRepository::$orders = 1;
check(Reports::params('daily', HubRepository::profit('2026-11-29', '2026-11-29', []), null)[0] === 'domingo, 29/11' && Reports::params('daily', HubRepository::profit('2026-11-29', '2026-11-29', []), null)[1] === '1 venda', 'uma venda no singular');
HubRepository::$orders = 2;

// Salvar: token criptografado, vazio mantém o salvo, dados ruins são recusados.
$form = ['daily' => true, 'weekly' => true, 'time' => '08:00', 'numbers' => [['name' => 'Sócio', 'phone' => '11988887777'], ['name' => 'Gerente', 'phone' => '11977776666'], ['name' => 'Repetido', 'phone' => '+5511977776666']], 'phone_number_id' => '123456', 'waba_id' => '654321', 'token' => str_repeat('T', 40)];
Reports::save($form);
check(count(Reports::config()['numbers']) === 2, 'número repetido entra uma vez');
check(!str_contains(implode(HubRepository::$settings), 'TTTT') && !str_contains(json_encode(Reports::view()), 'TTTT') && Reports::view()['has_token'], 'token não fica em texto nem volta para a tela');
$before = HubRepository::$settings['reports_token']; Reports::save(['token' => ''] + $form);
check(HubRepository::$settings['reports_token'] === $before, 'token vazio mantém o salvo');
foreach ([['time' => '25:00'], ['time' => '08:10'], ['numbers' => 'x'], ['numbers' => [['phone' => '1']]], ['numbers' => array_fill(0, 11, ['phone' => '11988887777'])], ['phone_number_id' => '../me'], ['waba_id' => '12 3456'], ['token' => "curto"], ['token' => str_repeat('T', 30) . "\r\nX: y"]] as $bad) check(refused(fn() => Reports::save($bad + $form)) !== '', 'recusa ' . json_encode($bad));

// Envio: um por número e período, com nova tentativa só para quem falhou.
foreach ([1, 2] as $c) HubRepository::setSetting("ml_orders_synced_at:{$c}", '2026-12-02 07:55:00');
check(Reports::run(at('2026-12-02 07:50')) === 0 && Http::$requests === [], 'antes da hora não envia');
check(Reports::run(at('2026-12-02 08:00')) === 2 && Reports::run(at('2026-12-02 08:10')) === 0 && count(Http::$requests) === 2, 'diário sai uma vez por número');
$message = Http::$requests[0];
check($message['url'] === 'https://graph.facebook.com/v26.0/123456/messages' && $message['options']['json']['to'] === '5511988887777' && $message['options']['json']['template']['name'] === 'hub_vendas_diario' && count($message['options']['json']['template']['components'][0]['parameters']) === 9 && preg_match('/^diario-2026-12-01-[a-f0-9]{32}\.pdf$/D', $message['options']['json']['template']['components'][1]['parameters'][0]['text']) && array_slice($message['options']['json']['template']['components'][1], 0, 3) === ['type' => 'button', 'sub_type' => 'url', 'index' => '0'] && $message['options']['json']['template']['components'][0]['parameters'][0]['text'] === 'Sócio' && Http::$requests[1]['options']['json']['template']['components'][0]['parameters'][0]['text'] === 'Repetido' && in_array('Authorization: Bearer ' . str_repeat('T', 40), $message['options']['headers'], true), 'formato da Meta');
HubRepository::$sends = []; Http::$requests = []; Http::$fail = 'API retornou HTTP 400: {"error":{"message":"(#132001) x","code":132001}}';
for ($i = 0; $i < 8; $i++) Reports::run(at('2026-12-02 08:00')->modify("+{$i}0 minutes"));
check(count(Http::$requests) === 10 && str_contains(HubRepository::$sends['daily|2026-12-01']['5511988887777']['error'], 'aprovado'), 'falha tenta 5 vezes e guarda o motivo');
Http::$fail = ''; HubRepository::$sends = []; Http::$requests = []; HubRepository::$profitCalls = [];
foreach ([1, 2] as $c) HubRepository::setSetting("ml_orders_synced_at:{$c}", '2026-11-30 07:55:00');
check(Reports::run(at('2026-11-30 08:00')) === 4 && Http::$requests[2]['options']['json']['template']['name'] === 'hub_fechamento_semanal' && count(Http::$requests[2]['options']['json']['template']['components'][0]['parameters']) === 10, 'segunda sai diário e fechamento');
check(HubRepository::$profitCalls === [['2026-11-29', '2026-11-29'], ['2026-11-16', '2026-11-22'], ['2026-11-23', '2026-11-29']], 'períodos consultados');

// Sem sincronizar hoje: espera 2 horas e depois envia avisando.
HubRepository::$sends = []; Http::$requests = [];
check(Reports::run(at('2026-12-02 09:59')) === 0 && Reports::run(at('2026-12-02 10:00')) === 2 && str_contains(Http::$requests[0]['options']['json']['template']['components'][0]['parameters'][1]['text'], 'dados incompletos'), 'venda incompleta espera e avisa');

// Enviar agora, modelos e erros.
Http::$requests = []; HubRepository::$sends = [];
check(array_column(Reports::sendNow('weekly'), 'error') === [null, null] && HubRepository::$sends === [], 'envio manual não conta como o automático');
check(refused(fn() => Reports::sendNow('x')) !== '', 'relatório desconhecido');
Http::$requests = []; Http::$existing = [['name' => 'hub_vendas_diario', 'language' => 'pt_BR', 'status' => 'APPROVED'], ['name' => 'hub_fechamento_semanal_antigo', 'language' => 'pt_BR', 'status' => 'APPROVED']];
check(Reports::templates() === ['daily' => 'APPROVED', 'weekly' => 'PENDING', 'full' => 'PENDING'], 'cria só os modelos que faltam');
foreach (array_filter(Http::$requests, static fn($r) => $r['method'] === 'POST') as $r) {
    $body = $r['options']['json']['components'][0];
    check(preg_match_all('/\{\{\d+\}\}/', $body['text']) === count($body['example']['body_text'][0]) && !preg_match('/^\{\{|\}\}$/', $body['text']), 'modelo com exemplo por variável');
    if ($r['options']['json']['name'] === 'hub_alerta_estoque') { check(count($r['options']['json']['components']) === 1 && $r['options']['json']['category'] === 'UTILITY', 'aviso do Full sem botão, como Utilidade'); continue; }
    $button = $r['options']['json']['components'][1]['buttons'][0];
    check($button['url'] === 'https://hub.saofranciscopet.com.br/api/relatorios/{{1}}' && str_starts_with($button['example'][0], 'https://hub.saofranciscopet.com.br/api/relatorios/semanal-') && mb_strlen($button['text']) <= 25, 'botão do PDF');
}
// Aviso do Inventário Full: uma mensagem por anúncio e número; marca só quando alguma foi aceita.
Http::$requests = []; HubRepository::$due = [['company_id' => '1', 'item_id' => 'MLB1', 'variation_id' => '', 'title' => "Ração  Golden
15 kg", 'sku' => 'GOLD15', 'available_quantity' => '3', 'full_alert' => '5'], ['company_id' => '2', 'item_id' => 'MLB2', 'variation_id' => '77', 'title' => 'Areia', 'sku' => null, 'available_quantity' => '1', 'full_alert' => '1']];
check(Reports::fullAlerts() === 4 && HubRepository::$marked === ['MLB1|', 'MLB2|77'], 'aviso do Full para cada número');
$alert = Http::$requests[0]['options']['json']['template'];
check($alert['name'] === 'hub_alerta_estoque' && count($alert['components']) === 1 && array_column($alert['components'][0]['parameters'], 'text') === ['Sócio', 'Ração Golden 15 kg (SKU GOLD15)', 'Empresa A', '3 unidades', '5 unidades'], 'texto do aviso do Full: ' . json_encode($alert));
check(array_column(Http::$requests[2]['options']['json']['template']['components'][0]['parameters'], 'text') === ['Sócio', 'Areia', 'Empresa B', '1 unidade', '1 unidade'], 'aviso sem SKU, no singular');
HubRepository::$marked = []; Http::$fail = 'API retornou HTTP 400: {"error":{"message":"x","code":132001}}';
check(Reports::fullAlerts() === 0 && HubRepository::$marked === [], 'aviso recusado fica para a próxima rodada');
Http::$fail = '';
check(str_contains(Reports::reason('API retornou HTTP 401: {"error":{"message":"x","code":190}}'), 'token'), 'erro conhecido em português');
check(Reports::reason('API retornou HTTP 400: {"error":{"message":"Olá \"x\"","code":999}}') === 'A Meta recusou: Olá "x"', 'erro desconhecido mostra o texto da Meta');
check(str_contains(Reports::reason('Falha HTTP: timeout'), 'Falha HTTP: timeout'), 'falha de rede');
HubRepository::$settings = [];
check(Reports::run(at('2026-12-02 08:00')) === 0 && Reports::fullAlerts() === 0 && refused(fn() => Reports::sendNow('daily')) !== '' && refused(fn() => Reports::templates()) !== '', 'sem configurar não envia nada');

echo "reports_test ok\n";
