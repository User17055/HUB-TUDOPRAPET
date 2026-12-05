<?php
declare(strict_types=1);

/**
 * Relatórios de vendas pelo WhatsApp (API oficial da Meta): todo dia o dia anterior, toda segunda o fechamento da semana.
 * A mensagem cumprimenta quem recebe, diz as vendas, os descontos e o faturamento líquido e leva um botão para o PDF com tudo. run() é chamado no fim de cada sincronização (a cada 10 minutos). Teste: backend/tests/reports_test.php.
 */
final class Reports
{
    private const GRAPH = 'https://graph.facebook.com/v26.0/';
    private const HUB_URL = 'https://hub.saofranciscopet.com.br/';
    private const LANGUAGE = 'pt_BR';
    private const PDF_URL = self::HUB_URL . 'api/relatorios/';
    private const LINK_DAYS = 30; // o link abre sem senha: vence depois desse prazo
    private const MAX_NUMBERS = 10;
    private const MAX_ATTEMPTS = 5;

    // O texto fica aprovado na Meta com este nome: mudou o texto ou as variáveis, mude também o nome.
    private const TEMPLATES = [
        'daily' => ['name' => 'hub_vendas_diario', 'slug' => 'diario', 'title' => 'Relatório diário de vendas',
            'body' => "*Bom dia, {{1}}.*\n\nOntem, *{{2}}*, tivemos *{{3}}*.\n\nFaturamento: *{{4}}*\n\n*Descontos*\nTarifas: *{{5}}*\nFrete: *{{6}}*\nImpostos: *{{7}}*\nCusto dos produtos: *{{8}}*\n\n*Faturamento líquido: {{9}}*\n\nO *relatório completo* está no botão abaixo.",
            'example' => ['Marco', 'terça-feira, 01/12', '8 vendas', 'R$ 1.580,40', 'R$ 210,00', 'R$ 180,00', 'R$ 95,00', 'R$ 620,00', 'R$ 475,40']],
        'weekly' => ['name' => 'hub_fechamento_semanal', 'slug' => 'semanal', 'title' => 'Fechamento da semana',
            'body' => "*Bom dia, {{1}}.*\n\nNa semana de *{{2}}*, tivemos *{{3}}*.\n\nFaturamento: *{{4}}*\n({{5}} semana anterior)\n\n*Descontos*\nTarifas: *{{6}}*\nFrete: *{{7}}*\nImpostos: *{{8}}*\nCusto dos produtos: *{{9}}*\n\n*Faturamento líquido: {{10}}*\n\nO *fechamento completo* está no botão abaixo.",
            'example' => ['Marco', '23/11 a 29/11', '289 vendas', 'R$ 31.300,00', '6,2% acima da', 'R$ 5.100,00', 'R$ 3.200,00', 'R$ 1.900,00', 'R$ 12.000,00', 'R$ 9.100,00']],
    ];

    // Aviso do Inventário Full, a qualquer hora, sem botão; negrito só no título e nos rótulos. Criado no Gerenciador do WhatsApp em 04/12/2026.
    // Para a Meta aceitar como Utilidade: texto de alerta da conta, sem chamar para ação, e exemplo com o código do anúncio (com nome de produto ela classificava como Marketing). Mesma regra: mudou o texto, mude o nome.
    private const FULL_ALERT = ['name' => 'hub_alerta_estoque',
        'body' => "Olá, {{1}}.\n\n*Alerta de estoque da sua conta*\n\nO estoque de um anúncio atingiu o limite que você configurou no Hub.\n\n*Anúncio:* {{2}}\n*Empresa:* {{3}}\n*Disponível no Full:* {{4}}\n*Aviso em:* {{5}}\n\nVocê recebeu este alerta porque ativou o aviso de estoque deste anúncio.",
        'example' => ['Marco', 'MLB4012345678 (SKU A1029)', 'São Francisco Pet', '3 unidades', '5 unidades']];

    private const ERRORS = [
        10 => 'O token da Meta não tem permissão para esta conta do WhatsApp.',
        190 => 'O token da Meta é inválido ou expirou. Gere um token permanente e salve de novo.',
        200 => 'O token da Meta não tem permissão para esta conta do WhatsApp.',
        131026 => 'A Meta não conseguiu entregar: confira se este número tem WhatsApp.',
        131030 => 'O app da Meta está em modo de teste e este número não está na lista de permitidos.',
        131042 => 'Falta uma forma de pagamento válida na conta do WhatsApp na Meta.',
        132000 => 'O modelo aprovado na Meta é diferente do texto do Hub.',
        132001 => 'O modelo ainda não existe ou não foi aprovado pela Meta.',
        132012 => 'O modelo aprovado na Meta é diferente do texto do Hub.',
        132015 => 'A Meta pausou este modelo por baixa qualidade.',
        132016 => 'A Meta desativou este modelo por baixa qualidade.',
        132018 => 'O modelo aprovado na Meta é diferente do texto do Hub.',
        133010 => 'O número que envia ainda não está registrado na API da Meta.',
    ];

    public static function config(): array
    {
        $saved = json_decode(HubRepository::setting('reports') ?? '', true) ?: [];
        return $saved + ['daily' => true, 'weekly' => true, 'time' => '08:00', 'numbers' => [], 'phone_number_id' => '', 'waba_id' => ''];
    }

    /** O que a tela mostra; o token nunca sai do servidor. */
    public static function view(): array
    {
        $today = new DateTimeImmutable('today');
        $previews = []; $pdfs = []; $config = self::config();
        foreach (array_keys(self::TEMPLATES) as $kind) {
            $previews[$kind] = self::render($kind, [self::greeting($config['numbers'][0]['name'] ?? ''), ...self::build($kind, $today)]);
            $pdfs[$kind] = self::link($kind, self::period($kind, $today)[1]);
        }
        return $config + ['has_token' => self::token() !== null, 'previews' => $previews, 'pdfs' => $pdfs, 'log' => HubRepository::reportLog()];
    }

    public static function save(array $body): void
    {
        $time = (string)($body['time'] ?? '');
        if (!preg_match('/^(0[6-9]|1[0-2]):(00|30)$/', $time)) throw new InvalidArgumentException('Escolha um horário entre 06:00 e 12:30.');
        $numbers = [];
        $list = $body['numbers'] ?? null;
        if (!is_array($list) || count($list) > self::MAX_NUMBERS) throw new InvalidArgumentException('Informe até ' . self::MAX_NUMBERS . ' números.');
        foreach ($list as $n) {
            $phone = self::phone(is_array($n) ? (string)($n['phone'] ?? '') : '');
            $numbers[$phone] = ['name' => mb_substr(self::line((string)($n['name'] ?? '')), 0, 60), 'phone' => $phone];
        }
        $ids = [];
        foreach (['phone_number_id' => 'Phone Number ID', 'waba_id' => 'ID da conta do WhatsApp'] as $key => $label) {
            $ids[$key] = trim((string)($body[$key] ?? ''));
            if ($ids[$key] !== '' && !preg_match('/^\d{5,25}$/', $ids[$key])) throw new InvalidArgumentException("{$label} deve ter só números.");
        }
        $token = trim((string)($body['token'] ?? ''));
        if ($token !== '' && !preg_match('/^[\x21-\x7e]{20,1000}$/', $token)) throw new InvalidArgumentException('Token da Meta inválido.');
        if ($token !== '') HubRepository::setSetting('reports_token', Crypto::encrypt($token));
        HubRepository::setSetting('reports', json_encode(['daily' => !empty($body['daily']), 'weekly' => !empty($body['weekly']), 'time' => $time, 'numbers' => array_values($numbers)] + $ids, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Envio pedido na tela, para os números salvos. Não conta como o envio automático do dia. */
    public static function sendNow(string $kind): array
    {
        if (!isset(self::TEMPLATES[$kind])) throw new InvalidArgumentException('Relatório inválido.');
        $config = self::config();
        if (!self::ready($config)) throw new InvalidArgumentException('Salve o Phone Number ID, o token e ao menos um número antes de enviar.');
        $params = self::build($kind, new DateTimeImmutable('today'));
        return array_map(static fn($n) => ['phone' => $n['phone'], 'name' => $n['name'], 'error' => self::send($kind, $n, $params, $config)], $config['numbers']);
    }

    /** Cria na Meta os modelos que faltam e devolve a situação de cada um. */
    public static function templates(): array
    {
        $config = self::config(); $token = self::token();
        if ($config['waba_id'] === '' || $token === null) throw new InvalidArgumentException('Salve o ID da conta do WhatsApp e o token antes de criar os modelos.');
        $url = self::GRAPH . $config['waba_id'] . '/message_templates'; $status = [];
        try {
            foreach (self::TEMPLATES + ['full' => self::FULL_ALERT] as $kind => $t) {
                $found = self::graph('GET', $url . '?' . http_build_query(['name' => $t['name'], 'fields' => 'name,status,language', 'limit' => 50]), $token);
                foreach ($found['data'] ?? [] as $row) if (($row['name'] ?? '') === $t['name'] && ($row['language'] ?? '') === self::LANGUAGE) $status[$kind] = (string)$row['status'];
                $button = isset($t['slug']) ? [['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'text' => 'Abrir relatório', 'url' => self::PDF_URL . '{{1}}', 'example' => [self::PDF_URL . $t['slug'] . '-2026-11-29-0123456789abcdef0123456789abcdef.pdf']]]]] : [];
                $status[$kind] ??= (string)(self::graph('POST', $url, $token, ['name' => $t['name'], 'language' => self::LANGUAGE, 'category' => 'UTILITY', 'cta_url_link_tracking_opted_out' => true, 'components' => [
                    ['type' => 'BODY', 'text' => $t['body'], 'example' => ['body_text' => [$t['example']]]], ...$button,
                ]])['status'] ?? 'PENDING');
            }
        } catch (RuntimeException $e) { throw new InvalidArgumentException(self::reason($e->getMessage())); }
        return $status;
    }

    /** Envia o que está na hora. Falha de um número é registrada e tentada de novo pelo worker a cada 10 minutos. */
    public static function run(?DateTimeImmutable $now = null): int
    {
        $now ??= new DateTimeImmutable(); $config = self::config(); $sent = 0;
        $kinds = array_filter(array_keys(self::TEMPLATES), static fn($kind) => self::due($kind, $config, $now));
        if (!$kinds || !self::ready($config) || !HubRepository::lockReports()) return 0;
        foreach ($kinds as $kind) {
            [, $to] = self::period($kind, $now);
            $done = HubRepository::reportSends($kind, $to);
            $pending = array_filter($config['numbers'], static fn($n) => !($s = $done[$n['phone']] ?? null) || (!$s['sent'] && $s['attempts'] < self::MAX_ATTEMPTS));
            if (!$pending) continue;
            // Sem sincronizar hoje, as vendas de ontem podem estar incompletas: espera até 2 horas e depois envia avisando.
            $stale = array_filter(HubRepository::connectedCompanies(), static fn($c) => (string)HubRepository::setting('ml_orders_synced_at:' . $c) < $now->format('Y-m-d'));
            if ($stale && $now < $now->modify($config['time'])->modify('+2 hours')) continue;
            $params = self::build($kind, $now, $stale ? ' (dados incompletos: o Mercado Livre não sincronizou hoje)' : '');
            foreach ($pending as $n) {
                $error = self::send($kind, $n, $params, $config);
                HubRepository::recordReport($kind, $to, $n['phone'], $n['name'], $error);
                if ($error === null) $sent++;
            }
        }
        return $sent;
    }

    /** Aviso do Inventário Full para os números dos relatórios. Avisa uma vez; volta a avisar quando o estoque sobe acima do número e chega nele de novo. Sem nenhum envio aceito, tenta de novo em 10 minutos. */
    public static function fullAlerts(): int
    {
        $config = self::config(); $sent = 0;
        if (!self::ready($config)) return 0;
        $names = array_column(HubRepository::companies(), 'name', 'id');
        $units = static fn(int $n) => $n . ($n === 1 ? ' unidade' : ' unidades');
        foreach (HubRepository::fullAlertsDue() as $l) {
            $params = array_map(self::line(...), [mb_substr((string)$l['title'], 0, 120) . ($l['sku'] ? " (SKU {$l['sku']})" : ''), (string)($names[$l['company_id']] ?? "Empresa {$l['company_id']}"), $units((int)$l['available_quantity']), $units((int)$l['full_alert'])]);
            $ok = false;
            foreach ($config['numbers'] as $n) {
                if (($error = self::send('full', $n, $params, $config)) === null) { $ok = true; $sent++; }
                else error_log("aviso do Full {$l['item_id']} para {$n['phone']}: {$error}");
            }
            if ($ok) HubRepository::markFullAlert((string)$l['item_id'], (string)$l['variation_id']);
        }
        return $sent;
    }

    /** Na hora marcada e nas 3 horas seguintes (para as novas tentativas); o semanal só na segunda. */
    public static function due(string $kind, array $config, DateTimeImmutable $now): bool
    {
        $start = $now->modify($config['time']);
        return $config[$kind] && $now >= $start && $now < $start->modify('+3 hours') && ($kind === 'daily' || $now->format('N') === '1');
    }

    /** @return array{0:string,1:string} o dia anterior, ou a última semana completa de segunda a domingo */
    public static function period(string $kind, DateTimeImmutable $now): array
    {
        if ($kind === 'daily') return [$day = $now->modify('-1 day')->format('Y-m-d'), $day];
        $monday = $now->modify('monday this week');
        return [$monday->modify('-7 days')->format('Y-m-d'), $monday->modify('-1 day')->format('Y-m-d')];
    }

    private static function build(string $kind, DateTimeImmutable $now, string $note = ''): array
    {
        $all = HubRepository::companyIds('all'); [$from, $to] = self::period($kind, $now);
        $previous = $kind === 'weekly' ? HubRepository::profit(...[...self::period('weekly', $now->modify('-7 days')), $all]) : null;
        return self::params($kind, HubRepository::profit($from, $to, $all), $previous, $note);
    }

    /** Variáveis do texto depois do nome, na ordem, e por último o link do botão. $data e $previous são o retorno de HubRepository::profit(). */
    public static function params(string $kind, array $data, ?array $previous, string $note = ''): array
    {
        $t = $data['totals']; $revenue = self::money($t['revenue']); $missing = $t['missing_cost_products'];
        $sales = $t['orders'] . ($t['orders'] === 1 ? ' venda' : ' vendas');
        // O faturamento líquido da mensagem é o lucro do Hub: estas parcelas somadas a ele dão o faturamento.
        $discounts = [self::money($t['fee']), self::money($t['shipping']) . ($t['ml_pending'] > 0 ? ' (parcial)' : ''), self::money($t['tax']) . ($data['tax_configured'] ? '' : ' (não configurados)'), self::money($t['cost']) . ($missing > 0 ? " ({$missing} sem custo)" : '')];
        $short = static fn(string $date) => date('d/m', strtotime($date));
        if ($kind === 'daily') {
            $weekday = (int)date('w', strtotime($data['from']));
            $params = [['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'][$weekday] . ', ' . $short($data['from']) . $note, $sales, $revenue];
        } else {
            $before = $previous['totals']['revenue']; $change = $before > 0 ? round(($t['revenue'] / $before - 1) * 100, 1) : 0.0;
            $params = [$short($data['from']) . ' a ' . $short($data['to']) . $note, $sales, $revenue,
                $before <= 0 ? 'sem vendas na' : ($change == 0.0 ? 'igual à' : self::decimal(abs($change)) . '% ' . ($change > 0 ? 'acima da' : 'abaixo da'))];
        }
        array_push($params, ...$discounts, ...[self::money($t['profit'])]);
        $params[] = self::link($kind, $data['to']);
        // Espaço que não quebra: no celular o "R$" ficava em uma linha e o valor na outra.
        return array_map(static fn($p) => str_replace('R$ ', "R$\u{00A0}", self::line($p)), $params);
    }

    private static function greeting(string $name): string { return self::line($name) ?: 'equipe'; }

    /** Endereço público do PDF. A assinatura impede adivinhar ou trocar a data. */
    private static function link(string $kind, string $to): string
    {
        $name = self::TEMPLATES[$kind]['slug'] . '-' . $to;
        return self::PDF_URL . "{$name}-" . self::sign($name) . '.pdf';
    }

    private static function sign(string $name): string { return substr(hash_hmac('sha256', 'relatorio|' . $name, Env::require('APP_KEY')), 0, 32); }

    /** PDF do link público; null = link inválido ou vencido. Os números são os do momento em que ele é aberto. */
    public static function pdfFromLink(string $file, ?DateTimeImmutable $now = null): ?string
    {
        if (!preg_match('/^((diario|semanal)-(\d{4}-\d{2}-\d{2}))-([a-f0-9]{32})\.pdf$/D', $file, $m) || !hash_equals(self::sign($m[1]), $m[4])) return null;
        $now ??= new DateTimeImmutable();
        if ($now > (new DateTimeImmutable($m[3]))->modify('+' . (self::LINK_DAYS + 1) . ' days')) return null;
        return self::pdf($m[2] === 'diario' ? 'daily' : 'weekly', $m[3], $now);
    }

    /** Um PDF só, com uma parte independente para cada empresa (sem somar as duas), cada uma começando em página nova com a sua logo de fundo. */
    private static function pdf(string $kind, string $to, DateTimeImmutable $now): string
    {
        $pdf = new Pdf();
        foreach (HubRepository::companies() as $company) self::companyPages($pdf, $company, $kind, $to);
        for ($i = 0, $n = $pdf->pageCount(); $i < $n; $i++) {
            $pdf->goTo($i);
            $pdf->text(56, Pdf::HEIGHT - 44, 'Gerado em ' . $now->format('d/m/Y \à\s H:i') . ' com os dados do Mercado Livre. Vendas canceladas não entram. Página ' . ($i + 1) . ' de ' . $n, 7, '#667085');
        }
        return $pdf->output();
    }

    private static function companyPages(Pdf $pdf, array $company, string $kind, string $to): void
    {
        $from = $kind === 'daily' ? $to : (new DateTimeImmutable($to))->modify('-6 days')->format('Y-m-d');
        $only = [(int)$company['id']]; $data = HubRepository::profit($from, $to, $only); $t = $data['totals'];
        $ink = '#172033'; $muted = '#667085'; $red = '#d92d20';
        $left = 56.0; $right = Pdf::WIDTH - 56.0; $y = 0.0;
        $title = self::TEMPLATES[$kind]['title']; $period = $kind === 'daily' ? self::day($from) : self::br($from) . ' a ' . self::br($to);
        // Verde só nos cantos da folha; a logo da empresa fica clara no fundo e a do Hub, meio transparente, no canto de baixo.
        $newPage = static function () use ($pdf, $company): void {
            $pdf->addPage(); $logos = __DIR__ . '/../assets/logos/';
            if (is_file($file = $logos . (int)$company['id'] . '.jpg')) $pdf->image($file, Pdf::WIDTH / 2, Pdf::HEIGHT / 2, 400, 0.09);
            $pdf->image($logos . 'hub.jpg', Pdf::WIDTH - 56 - 15, Pdf::HEIGHT - 56, 30, 0.5);
            foreach ([[24, 1], [Pdf::WIDTH - 24, -1]] as [$x, $dx]) foreach ([[24, 1], [Pdf::HEIGHT - 24, -1]] as [$top, $dy]) {
                $pdf->line($x, $top, $x + 34 * $dx, $top, '#2fb371', 2); $pdf->line($x, $top, $x, $top + 34 * $dy, '#2fb371', 2);
            }
        };
        $continue = static function () use ($newPage, $pdf, $company, $title, $period, $left, $right, $muted, $ink, &$y): void {
            $newPage(); $pdf->text($left, 66, (string)$company['name'], 11, $ink, true); $pdf->text($right, 66, $title . ' · ' . $period, 8, $muted, false, 'R');
            $y = 76.0;
        };

        $newPage();
        $pdf->text($left, 84, (string)$company['name'], 24, $ink, true);
        $pdf->text($left, 104, $title . ' · ' . $period, 10, $muted);
        $cards = [['Faturamento', self::money($t['revenue']), 'no dia'], ['Pedidos', (string)$t['orders'], self::units(array_sum(array_column($data['products'], 'units'))) . ' unidades'],
            ['Ticket médio', self::money($t['orders'] > 0 ? $t['revenue'] / $t['orders'] : 0.0), 'por pedido'], ['Lucro', self::money($t['profit']), 'margem ' . self::decimal($t['margin']) . '%']];
        if ($kind === 'weekly') {
            $before = HubRepository::profit(...[...self::period('weekly', new DateTimeImmutable($to)), $only])['totals']['revenue'];
            $cards[0][2] = $before > 0 ? ($t['revenue'] >= $before ? '+' : '') . self::decimal(($t['revenue'] / $before - 1) * 100) . '% sobre a anterior' : '';
        }
        foreach ($cards as $i => [$label, $value, $note]) {
            $x = $left + $i * ($right - $left) / 4;
            $pdf->text($x, 148, $label, 8, $muted); $pdf->text($x, 169, $value, 14, str_starts_with($value, '-') ? $red : $ink, true); $pdf->text($x, 184, $note, 7.5, $muted);
        }
        $y = 196.0;
        if (!$data['sales']) { $pdf->text($left, 240, 'Nenhuma venda no período.', 10, $muted); return; }
        $warnings = [];
        if ($t['missing_cost_products'] > 0) $warnings[] = $t['missing_cost_products'] . ($t['missing_cost_products'] === 1 ? ' produto sem custo cadastrado' : ' produtos sem custo cadastrado') . ' (o lucro real é menor)';
        if ($t['ml_pending'] > 0) $warnings[] = $t['ml_pending'] . ($t['ml_pending'] === 1 ? ' venda com frete ainda não informado' : ' vendas com frete ainda não informado');
        if (!$data['tax_configured']) $warnings[] = 'imposto não configurado';
        if ($warnings) { $pdf->text($left, $y + 12, 'Atenção: ' . implode('; ', $warnings) . '.', 8, $muted); $y += 14; }

        // $columns = [título, largura, alinhamento]; com $total, a última linha sai em negrito; sem título na primeira coluna, sai sem cabeçalho. $losses = colunas em que o negativo é prejuízo (vermelho).
        $table = static function (string $title, array $columns, array $rows, array $losses, bool $total = false) use ($pdf, $continue, &$y, $left, $muted, $ink, $red): void {
            $head = static function () use ($pdf, &$y, $columns, $left, $muted): void {
                $x = $left;
                foreach ($columns as [$label, $w, $align]) { $pdf->text($align === 'R' ? $x + $w : $x, $y + 11, $label, 7.5, $muted, false, $align); $x += $w; }
                $y += 16;
            };
            if ($y > Pdf::HEIGHT - 170) $continue();
            $y += 30; $pdf->text($left, $y, $title, 11, $ink, true); $y += 6; if (trim($columns[0][0]) !== '') $head();
            foreach ($rows as $n => $row) {
                if ($y > Pdf::HEIGHT - 84) { $continue(); $y += 8; $head(); }
                $bold = $total && $n === count($rows) - 1; $x = $left;
                foreach ($columns as $i => [, $w, $align]) {
                    $value = Pdf::fit(self::line((string)$row[$i]), $i === 0 ? $w - 4 : $w, 8, $bold);
                    $pdf->text($align === 'R' ? $x + $w : $x, $y + 11.5, $value, 8, str_starts_with($value, '-') && ($bold || in_array($i, $losses, true)) ? $red : $ink, $bold, $align);
                    $x += $w;
                }
                $y += 17;
            }
        };
        $summary = static fn(string $label) => [[$label, 183, 'L'], ['Pedidos', 70, 'R'], ['Faturamento', 90, 'R'], ['Lucro', 85, 'R'], ['Margem', 55, 'R']];

        $table('Do faturamento ao lucro', [['', 363, 'L'], ['', 120, 'R']], [['Faturamento', self::money($t['revenue'])], ['Tarifas do Mercado Livre', self::money(-$t['fee'])], ['Frete pago pelo vendedor', self::money(-$t['shipping'])],
            ['Impostos', self::money(-$t['tax'])], ['Custo de compra', self::money(-$t['purchase_cost'])], ['Custo operacional', self::money(-$t['operational_cost'])], ['Lucro', self::money($t['profit'])]], [], true);
        $table('Por tipo de envio', $summary('Envio'), array_map(static fn($c) => [$c['channel'], (string)$c['orders'], self::money($c['revenue']), self::money($c['profit']), self::decimal($c['margin']) . '%'], $data['channels']), [3, 4]);
        if ($kind === 'weekly') {
            $days = [];
            for ($i = 0; $i < 7; $i++) {
                $day = (new DateTimeImmutable($from))->modify("+{$i} days")->format('Y-m-d');
                $sales = array_filter($data['sales'], static fn($s) => str_starts_with((string)$s['sold_at'], $day));
                $revenue = array_sum(array_column($sales, 'revenue')); $profit = array_sum(array_column($sales, 'profit'));
                $days[] = [self::day($day), (string)count($sales), self::money($revenue), self::money($profit), $revenue > 0 ? self::decimal($profit / $revenue * 100) . '%' : '-'];
            }
            $table('Por dia', $summary('Dia'), $days, [3, 4]);
        }
        $rows = array_map(static fn($p) => [$p['name'], self::units($p['units']), self::money($p['revenue']), self::money($p['profit']), $p['missing_cost'] ? 'sem custo' : self::decimal($p['margin']) . '%'], $data['products']);
        $rows[] = ['Total: ' . count($rows) . (count($rows) === 1 ? ' produto' : ' produtos'), self::units(array_sum(array_column($data['products'], 'units'))), self::money($t['revenue']), self::money($t['profit']), self::decimal($t['margin']) . '%'];
        $table('Tudo que foi vendido', [['Produto', 283, 'L'], ['Qtd.', 26, 'R'], ['Faturamento', 64, 'R'], ['Lucro', 60, 'R'], ['Margem', 50, 'R']], $rows, [3, 4], true);
    }

    public static function render(string $kind, array $params): string
    {
        $values = [];
        foreach ($params as $n => $value) $values['{{' . ($n + 1) . '}}'] = $value;
        return strtr(self::TEMPLATES[$kind]['body'], $values);
    }

    /** Brasil sem código do país ganha o 55; outro país só com + na frente. */
    public static function phone(string $raw): string
    {
        $digits = preg_replace('/\D/', '', $raw);
        if (!str_starts_with(trim($raw), '+')) {
            if (strlen($digits) === 10 || strlen($digits) === 11) $digits = '55' . $digits;
            if (!preg_match('/^55\d{10,11}$/', $digits)) $digits = '';
        }
        if (strlen($digits) < 8 || strlen($digits) > 15) throw new InvalidArgumentException('Número de WhatsApp inválido: "' . mb_substr($raw, 0, 30) . '". Use DDD + número.');
        return $digits;
    }

    /** null = aceito pela Meta; texto = motivo da recusa. */
    private static function send(string $kind, array $number, array $params, array $config): ?string
    {
        $template = self::TEMPLATES[$kind] ?? self::FULL_ALERT;
        // o botão do PDF já traz o começo do endereço; o aviso do Full não tem botão
        $button = isset($template['slug']) ? [['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => basename(array_pop($params))]]]] : [];
        try {
            self::graph('POST', self::GRAPH . $config['phone_number_id'] . '/messages', (string)self::token(), ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $number['phone'], 'type' => 'template',
                'template' => ['name' => $template['name'], 'language' => ['code' => self::LANGUAGE],
                    'components' => [['type' => 'body', 'parameters' => array_map(static fn($text) => ['type' => 'text', 'text' => $text], [self::greeting($number['name']), ...$params])], ...$button]]]);
            return null;
        } catch (RuntimeException $e) { return self::reason($e->getMessage()); }
    }

    private static function graph(string $method, string $url, string $token, ?array $json = null): array
    {
        return Http::request($method, $url, ['headers' => ['Accept: application/json', 'Authorization: Bearer ' . $token]] + ($json === null ? [] : ['json' => $json]));
    }

    /** Erro da Meta em português; código desconhecido mostra a mensagem original. */
    public static function reason(string $error): string
    {
        $code = preg_match('/"code":\s*(\d+)/', $error, $m) ? (int)$m[1] : 0;
        if (isset(self::ERRORS[$code])) return self::ERRORS[$code];
        $text = preg_match('/"(?:error_user_msg|details)":\s*("(?:[^"\\\\]|\\\\.)*")/', $error, $m) || preg_match('/"message":\s*("(?:[^"\\\\]|\\\\.)*")/', $error, $m) ? (string)json_decode($m[1]) : $error;
        return mb_substr('A Meta recusou: ' . $text, 0, 300);
    }

    private static function ready(array $config): bool { return $config['numbers'] && $config['phone_number_id'] !== '' && self::token() !== null; }

    private static function token(): ?string
    {
        $encrypted = HubRepository::setting('reports_token');
        return $encrypted === null ? null : Crypto::decrypt($encrypted);
    }

    /** A Meta recusa variável vazia, com quebra de linha, tabulação ou espaços repetidos. */
    private static function line(string $text): string { return trim((string)preg_replace('/\s+/u', ' ', $text)); }
    private static function br(string $date): string { return implode('/', array_reverse(explode('-', $date))); }
    private static function day(string $date): string { return self::br($date) . ' (' . ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'][(int)date('w', strtotime($date))] . ')'; }
    private static function money(float $v): string { return (round($v, 2) < 0 ? '-' : '') . 'R$ ' . number_format(abs($v), 2, ',', '.'); }
    private static function decimal(float $v): string { return number_format($v, 1, ',', '.'); }
    private static function units(float $v): string { return rtrim(rtrim(number_format($v, 3, ',', '.'), '0'), ','); }
}
