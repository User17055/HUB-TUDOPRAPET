<?php
declare(strict_types=1);

/** Official report snapshots. These records never replace or settle receivables. */
final class MpAccountReports
{
    public static function amount(?string $value): ?string
    {
        $value = trim((string)$value);
        if ($value === '') return null;
        if (str_contains($value, ',')) {
            if (str_contains($value, '.')) $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        }
        if (!preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/D', $value, $parts)) throw new RuntimeException('Valor monetário inválido no relatório.');
        $integer = ltrim($parts[2], '0') ?: '0';
        if (strlen($integer) > 16) throw new RuntimeException('Valor monetário fora da precisão do banco.');
        return $parts[1] . $integer . '.' . str_pad($parts[3] ?? '', 2, '0');
    }

    private static function cents(?string $value): int { return $value === null ? 0 : (int)str_replace('.', '', $value); }
    private static function decimal(int $cents): string { return ($cents < 0 ? '-' : '') . intdiv(abs($cents), 100) . '.' . str_pad((string)(abs($cents) % 100), 2, '0', STR_PAD_LEFT); }
    private static function date(?string $value): ?string {
        $value = trim((string)$value);
        return $value === '' ? null : (new DateTimeImmutable($value, new DateTimeZone('America/Sao_Paulo')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function parse(string $csv): array
    {
        $stream = fopen('php://temp', 'w+b'); fwrite($stream, $csv); rewind($stream);
        $first = fgets($stream);
        if ($first === false) throw new RuntimeException('Relatório vazio.');
        $separator = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
        rewind($stream);
        $headers = fgetcsv($stream, 0, $separator, '"', '');
        $headers = array_map(static fn($x) => strtoupper(trim(ltrim((string)$x, "\xEF\xBB\xBF"))), $headers ?: []);
        foreach (['SOURCE_ID','REAL_AMOUNT','SETTLEMENT_NET_AMOUNT','IS_RELEASED'] as $required) if (!in_array($required, $headers, true)) throw new RuntimeException('Coluna ausente: ' . $required);
        $rows = []; $line = 1;
        while (($values = fgetcsv($stream, 0, $separator, '"', '')) !== false) {
            $line++;
            if (count(array_filter($values, static fn($value) => $value !== null && trim((string)$value) !== '')) === 0) continue;
            if (count($values) !== count($headers)) throw new RuntimeException('Colunas inconsistentes na linha ' . $line);
            $raw = array_combine($headers, $values);
            $released = strtoupper(trim((string)$raw['IS_RELEASED']));
            $released = match ($released) { 'TRUE','1' => 1, 'FALSE','0' => 0, '' => null, default => throw new RuntimeException('Liberação inválida na linha ' . $line) };
            $real = self::amount($raw['REAL_AMOUNT']); $settlement = self::amount($raw['SETTLEMENT_NET_AMOUNT']);
            $rows[] = ['source_row' => $line, 'source_id' => $raw['SOURCE_ID'] ?: null,
                'external_reference' => ($raw['EXTERNAL_REFERENCE'] ?? '') ?: null,
                'transaction_type' => ($raw['TRANSACTION_TYPE'] ?? '') ?: null,
                'description' => ($raw['DESCRIPTION'] ?? '') ?: null,
                'gross_amount' => self::amount($raw['TRANSACTION_AMOUNT'] ?? null),
                'fee_amount' => self::amount($raw['FEE_AMOUNT'] ?? null),
                'settlement_net_amount' => $settlement, 'real_amount' => $real, 'is_released' => $released,
                'transaction_at_utc' => self::date($raw['TRANSACTION_DATE'] ?? null),
                'money_release_at_utc' => self::date($raw['MONEY_RELEASE_DATE'] ?? null),
                'raw_data' => json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)];
        }
        fclose($stream);
        return ['rows' => $rows, 'summary' => self::summarize($rows)];
    }

    public static function summarize(array $rows): array
    {
        $real=0;$net=0;$other=0;$unknown=0;$excluded=[];
        foreach($rows as $row){
            if($row['is_released']===null||(int)$row['is_released']!==0)continue;
            $type=(string)$row['transaction_type'];
            if(!in_array($type,['SETTLEMENT','SETTLEMENT_SHIPPING'],true)||$row['gross_amount']===null||self::cents($row['gross_amount'])<=0){
                $other+=self::cents($row['real_amount']);$excluded[$type]=($excluded[$type]??0)+1;continue;
            }
            if($row['real_amount']===null||$row['settlement_net_amount']===null){$unknown++;continue;}
            $real+=self::cents($row['real_amount']);$net+=self::cents($row['settlement_net_amount']);
        }
        return ['basis'=>'official_report_period_snapshot','unreleased_receipts_real_amount'=>self::decimal($real),
            'unreleased_receipts_settlement_amount'=>self::decimal($net),'difference_between_receipt_fields'=>self::decimal($net-$real),
            'unreleased_other_real_amount'=>self::decimal($other),'excluded_from_receipts'=>$excluded,'unconfirmed_receipt_rows'=>$unknown];
    }

    public static function indexAdjustments(int $reportId): int
    {
        $db=Database::connection();
        $q=$db->prepare("SELECT e.id source_entry_id,e.source_id,e.gross_amount report_gross,e.real_amount report_net,e.raw_data,
            p.company_id,p.provider,p.gross_amount,p.raw_json,p.reconciliation_status
            FROM mp_account_report_entries e JOIN mp_account_reports f ON f.id=e.report_id
            JOIN marketplace_receivables p ON p.payment_id=e.source_id AND p.company_id=f.company_id
            WHERE e.report_id=? AND e.transaction_type IN ('SETTLEMENT','SETTLEMENT_SHIPPING') AND e.gross_amount>0 AND e.real_amount>=0
            AND p.provider IN ('mercadolivre','mercadopago_shipping')");
        $q->execute([$reportId]);$rows=$q->fetchAll();$counts=[];
        foreach($rows as $row){$key=$row['company_id'].':'.$row['source_id'];$counts[$key]=($counts[$key]??0)+1;}
        $insert=$db->prepare('INSERT INTO mp_payment_report_adjustments(company_id,payment_id,source_entry_id,base_gross_amount,base_net_amount,official_net_amount,adjustment_kind) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE source_entry_id=VALUES(source_entry_id)');
        $count=0;
        foreach($rows as $row){
            if($counts[$row['company_id'].':'.$row['source_id']]!==1||$row['reconciliation_status']==='cancelled')continue;
            $raw=json_decode((string)$row['raw_json'],true)?:[];$api=$raw['transaction_details']['net_received_amount']??null;
            if(!is_numeric($api)||($raw['status']??'')!=='approved')continue;
            $gross=self::amount((string)$row['gross_amount']);$net=self::amount((string)$api);$official=self::amount($row['report_net']);
            if(self::cents($gross)!==self::cents($row['report_gross'])||self::cents($net)===self::cents($official))continue;
            $reportRaw=json_decode((string)$row['raw_data'],true)?:[];$shipping=self::amount($reportRaw['SHIPPING_FEE_AMOUNT']??null);
            $kind=$shipping!==null&&self::cents($official)-self::cents($net)===self::cents($shipping)?'shipping':'official_report';
            $insert->execute([$row['company_id'],$row['source_id'],$row['source_entry_id'],$gross,$net,$official,$kind]);$count++;
        }
        return $count;
    }

    public static function adjustments(array $companies): array
    {
        if(!$companies)return [];
        $q=Database::connection()->prepare('SELECT a.company_id,a.payment_id,a.source_entry_id official_report_entry_id,a.base_gross_amount official_report_gross,a.base_net_amount official_report_base_net,a.official_net_amount official_report_net,a.adjustment_kind official_report_adjustment_kind FROM mp_payment_report_adjustments a JOIN mp_account_report_entries e ON e.id=a.source_entry_id JOIN mp_account_reports f ON f.id=e.report_id WHERE f.status=\'imported\' AND a.company_id IN ('.implode(',',array_fill(0,count($companies),'?')).') ORDER BY f.id DESC,e.id DESC');
        $q->execute($companies);$map=[];
        foreach($q->fetchAll() as $row){$key=$row['company_id'].':'.$row['payment_id'];if(!isset($map[$key]))$map[$key]=$row;}
        return $map;
    }

    public static function rebuildSummary(int $reportId): void
    {
        $db=Database::connection();$q=$db->prepare('SELECT transaction_type,gross_amount,is_released,real_amount,settlement_net_amount FROM mp_account_report_entries WHERE report_id=?');$q->execute([$reportId]);
        $db->prepare('UPDATE mp_account_reports SET summary_json=? WHERE id=?')->execute([json_encode(self::summarize($q->fetchAll())),$reportId]);
    }

    public static function import(int $id, string $csv): int
    {
        $parsed = self::parse($csv); $hash = hash('sha256', $csv); $db = Database::connection();
        $db->beginTransaction();
        try {
            $q = $db->prepare('SELECT status,source_sha256 FROM mp_account_reports WHERE id=? FOR UPDATE'); $q->execute([$id]); $report = $q->fetch();
            if (!$report) throw new RuntimeException('Relatório não registrado no banco.');
            if ($report['status'] === 'imported') {
                if ($report['source_sha256'] !== $hash) throw new RuntimeException('O conteúdo do relatório já importado foi alterado na origem.');
                $db->commit(); return 0;
            }
            $sql = 'INSERT INTO mp_account_report_entries(report_id,source_row,source_id,external_reference,transaction_type,description,gross_amount,fee_amount,settlement_net_amount,real_amount,is_released,transaction_at_utc,money_release_at_utc,raw_data) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
            $insert = $db->prepare($sql);
            foreach ($parsed['rows'] as $row) $insert->execute(array_merge([$id], array_values($row)));
            $db->prepare("UPDATE mp_account_reports SET status='imported',source_sha256=?,record_count=?,summary_json=?,imported_at_utc=UTC_TIMESTAMP(),last_error=NULL WHERE id=?")
                ->execute([$hash, count($parsed['rows']), json_encode($parsed['summary']), $id]);
            self::indexAdjustments($id);
            $db->commit(); return count($parsed['rows']);
        } catch (Throwable $error) { $db->rollBack(); throw $error; }
    }

    public static function syncPending(int $company, array $headers, string $seller): int
    {
        $db = Database::connection();
        $q = $db->prepare("SELECT id,provider_task_id FROM mp_account_reports WHERE company_id=? AND status='pending'"); $q->execute([$company]); $pending = $q->fetchAll();
        if (!$pending) return 0;
        $reports = Http::request('GET', 'https://api.mercadopago.com/v1/account/settlement_report/list', ['headers' => $headers]);
        $count = 0;
        foreach ($pending as $job) {
            foreach ($reports as $report) {
                if ((string)($report['id'] ?? '') !== (string)$job['provider_task_id']) continue;
                $owner = (string)($report['user_id'] ?? $report['account_id'] ?? $seller);
                if ($owner !== $seller) throw new RuntimeException('Conta do relatório divergente.');
                $file = trim((string)($report['file_name'] ?? '')); $status = (string)($report['status'] ?? 'pending');
                $db->prepare('UPDATE mp_account_reports SET provider_status=?,provider_report_id=?,source_file=?,provider_metadata=? WHERE id=?')
                    ->execute([$status, $report['report_id'] ?? null, $file ?: null, json_encode($report), $job['id']]);
                if ($file === '' || !in_array($status, ['processed','completed','ready'], true)) continue;
                $url = 'https://api.mercadopago.com/v1/account/settlement_report/' . rawurlencode($file);
                $ch = curl_init($url);
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $headers]);
                $csv = curl_exec($ch); $http = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $error = curl_error($ch); curl_close($ch);
                if ($csv === false || $error || $http !== 200) throw new RuntimeException('Falha ao baixar relatório oficial (HTTP ' . $http . ').');
                if (strlen($csv) > 25000000) throw new RuntimeException('Relatório excede o limite desta importação.');
                $count += self::import((int)$job['id'], $csv);
            }
        }
        return $count;
    }

    public static function summary(array $companies): array
    {
        if (!$companies) return ['reports' => [], 'observations' => []];
        $params = implode(',', array_fill(0, count($companies), '?')); $db = Database::connection();
        $q = $db->prepare('SELECT id,company_id,period_from_utc,period_to_utc,status,provider_status,record_count,summary_json,imported_at_utc FROM mp_account_reports WHERE company_id IN (' . $params . ') ORDER BY id DESC LIMIT 20'); $q->execute($companies);
        $reports = $q->fetchAll();
        foreach ($reports as &$report) { $report['summary'] = json_decode((string)$report['summary_json'], true); unset($report['summary_json']); } unset($report);
        $q = $db->prepare('SELECT company_id,metric,amount,currency,observed_at,source_kind,source_label FROM mp_balance_observations WHERE company_id IN (' . $params . ') ORDER BY observed_at DESC LIMIT 20'); $q->execute($companies);
        return ['reports' => $reports, 'observations' => $q->fetchAll()];
    }
}
