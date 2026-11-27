<?php
declare(strict_types=1);

/** Dated official account snapshots; never alter payment or debt records. */
final class MpBankReports
{
    private const URL='https://api.mercadopago.com/v1/account/release_report';
    private static function cents(?string $v): int {return (int)str_replace('.','',$v??'0');}
    private static function decimal(int $v): string {return ($v<0?'-':'').intdiv(abs($v),100).'.'.str_pad((string)(abs($v)%100),2,'0',STR_PAD_LEFT);}
    private static function utc(string $v): ?string {
        if(trim($v)==='')return null;
        return (new DateTimeImmutable($v,new DateTimeZone('America/Sao_Paulo')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function parse(string $csv, bool $withdrawals): array
    {
        $f=fopen('php://temp','w+b');fwrite($f,$csv);rewind($f);$first=fgets($f);
        if($first===false)throw new RuntimeException('Extrato vazio.');
        $separator=substr_count($first,';')>substr_count($first,',')?';':',';rewind($f);
        $headers=array_map(static fn($v)=>strtoupper(trim(ltrim((string)$v,"\xEF\xBB\xBF"))),fgetcsv($f,0,$separator,'"','')?:[]);
        if(count($headers)!==count(array_unique($headers)))throw new RuntimeException('Colunas duplicadas no extrato.');
        foreach(['DATE','SOURCE_ID','RECORD_TYPE','DESCRIPTION','NET_CREDIT_AMOUNT','NET_DEBIT_AMOUNT','BALANCE_AMOUNT'] as $key)
            if(!in_array($key,$headers,true))throw new RuntimeException('Coluna ausente: '.$key);
        $rows=[];$line=1;
        while(($values=fgetcsv($f,0,$separator,'"',''))!==false){
            $line++;if(!array_filter($values,static fn($v)=>trim((string)$v)!==''))continue;
            if(count($values)!==count($headers))throw new RuntimeException('Linha inconsistente no extrato: '.$line);
            $r=array_combine($headers,$values);$type=strtolower(trim((string)$r['RECORD_TYPE']));
            $rows[]=['source_row'=>$line,'source_id'=>$r['SOURCE_ID']?:null,'record_type'=>$type,'description'=>$r['DESCRIPTION']?:null,
                'transaction_at_utc'=>self::utc((string)$r['DATE']),
                'credit_amount'=>MpAccountReports::amount($r['NET_CREDIT_AMOUNT']),
                'debit_amount'=>MpAccountReports::amount($r['NET_DEBIT_AMOUNT']),
                'balance_amount'=>MpAccountReports::amount($r['BALANCE_AMOUNT']),
                'raw_data'=>json_encode($r,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)];
        }
        fclose($f);
        return ['rows'=>$rows,'summary'=>self::summarize($rows,$withdrawals)];
    }

    public static function summarize(array $rows,bool $withdrawals): array
    {
        $opening=null;$running=null;$explicit=null;$openCount=0;$totalCount=0;$valid=true;$credits=0;$debits=0;$groups=[];$last=null;
        foreach($rows as $r){
            $type=$r['record_type'];$credit=$r['credit_amount'];$debit=$r['debit_amount'];$balance=$r['balance_amount'];
            if($type==='initial_available_balance'){
                $openCount++;
                if($credit===null||$debit===null){$valid=false;continue;}
                $opening=self::cents($credit)-self::cents($debit);$running=$opening;
                if($balance!==null&&self::cents($balance)!==$opening)$valid=false;
                $explicit=$balance;continue;
            }
            if($type==='available_balance')continue; // Informational pre/post-withdrawal snapshots are not movements.
            if($type==='total'){
                $totalCount++;
                if($balance!==null){$explicit=$balance;if($running!==self::cents($balance))$valid=false;}
                continue; // GROSS_AMOUNT here is not the bank balance.
            }
            if($type!=='release'){$valid=false;continue;}
            if($credit===null||$debit===null||self::cents($credit)<0||self::cents($debit)<0){$valid=false;continue;}
            $c=self::cents($credit);$d=self::cents($debit);$credits+=$c;$debits+=$d;
            if($running===null)$valid=false;else $running+=$c-$d;
            if($balance!==null){$explicit=$balance;if($running!==self::cents($balance))$valid=false;}
            else $explicit=null; // Never carry an older transaction balance past a newer movement.
            $description=(string)$r['description'];
            $groups[$description]??=['description'=>$description,'credit_cents'=>0,'debit_cents'=>0,'count'=>0];
            $groups[$description]['credit_cents']+=$c;$groups[$description]['debit_cents']+=$d;$groups[$description]['count']++;
            if($r['transaction_at_utc']!==null&&($last===null||$r['transaction_at_utc']>$last))$last=$r['transaction_at_utc'];
        }
        $confirmed=$valid&&$openCount===1&&$totalCount===1&&$withdrawals&&$running!==null;
        $movements=[];
        foreach($groups as $g)$movements[]=['description'=>$g['description'],'label'=>self::label($g['description']),
            'credit'=>self::decimal($g['credit_cents']),'debit'=>self::decimal($g['debit_cents']),
            'net'=>self::decimal($g['credit_cents']-$g['debit_cents']),'count'=>$g['count']];
        return ['amount'=>$confirmed?self::decimal($running):null,'confirmed'=>$confirmed,
            'basis'=>$confirmed?($explicit!==null?'official_running_balance':'official_opening_plus_movements'):null,
            'opening'=>$opening===null?null:self::decimal($opening),'credits'=>self::decimal($credits),'debits'=>self::decimal($debits),
            'last_transaction_at_utc'=>$last,'groups'=>$movements,'withdrawals_included'=>$withdrawals,
            'reason'=>$confirmed?null:'O extrato ainda não permite confirmar o saldo completo.'];
    }

    private static function label(string $v): string
    {
        return match($v){
            'payment'=>'Pagamentos e liberações','reserve_for_debt_payment'=>'Reservas para pagamento de dívida',
            'credit_payment'=>'Pagamento de crédito','refund'=>'Reembolsos','mediation'=>'Mediações',
            'reserve_for_dispute'=>'Reservas por contestação','reserve_for_refund'=>'Reservas para reembolso',
            'reserve_for_bpp_shipping_return'=>'Reservas de frete de devolução','payout','withdrawal'=>'Saques e transferências',
            'shipping'=>'Frete','chargeback'=>'Contestações','fee_release_in_advance'=>'Tarifa de antecipação',
            'asset_management_gain'=>'Rendimentos',default=>$v?:'Outra movimentação'};
    }

    public static function import(int $id,string $csv): int
    {
        $db=Database::connection();$db->beginTransaction();
        try{
            $q=$db->prepare('SELECT * FROM mp_bank_reports WHERE id=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch();
            if(!$r)throw new RuntimeException('Extrato não registrado.');$hash=hash('sha256',$csv);
            if($r['status']==='imported'){
                if($r['source_sha256']!==$hash)throw new RuntimeException('Extrato importado foi alterado na origem.');
                $db->commit();return 0;
            }
            $parsed=self::parse($csv,(bool)$r['withdrawals_included']);
            $insert=$db->prepare('INSERT INTO mp_bank_entries(report_id,source_row,source_id,record_type,description,transaction_at_utc,credit_amount,debit_amount,balance_amount,raw_data) VALUES(?,?,?,?,?,?,?,?,?,?)');
            foreach($parsed['rows'] as $row)$insert->execute(array_merge([$id],array_values($row)));
            $db->prepare("UPDATE mp_bank_reports SET status='imported',source_sha256=?,record_count=?,summary_json=?,imported_at_utc=UTC_TIMESTAMP(),last_error=NULL WHERE id=?")
                ->execute([$hash,count($parsed['rows']),json_encode($parsed['summary']),$id]);
            $db->commit();return count($parsed['rows']);
        }catch(Throwable $e){$db->rollBack();throw $e;}
    }

    public static function summary(array $companies): array
    {
        if(!$companies)return self::combine([],$companies);
        $q=Database::connection()->prepare("SELECT id,company_id,requested_at_utc,period_from_utc,period_to_utc,summary_json FROM mp_bank_reports WHERE status='imported' AND company_id IN (".implode(',',array_fill(0,count($companies),'?')).') ORDER BY requested_at_utc DESC,id DESC');
        $q->execute($companies);$latest=[];
        foreach($q->fetchAll() as $r){$c=(int)$r['company_id'];if(isset($latest[$c]))continue;
            $s=json_decode($r['summary_json'],true)?:[];
            $latest[$c]=array_merge($s,['company_id'=>$c,'report_id'=>(int)$r['id'],
                'as_of'=>gmdate('Y-m-d\TH:i:s\Z',strtotime($r['requested_at_utc'].' UTC')),
                'period_from'=>gmdate('Y-m-d\TH:i:s\Z',strtotime($r['period_from_utc'].' UTC')),
                'stale'=>time()-strtotime($r['requested_at_utc'].' UTC')>7200]);
        }
        return self::combine($latest,$companies);
    }

    public static function combine(array $latest,array $companies): array
    {
        $sum=0;$missing=0;$asOf=null;$accounts=[];$stale=false;
        foreach($companies as $company){
            $r=$latest[$company]??null;
            if(!$r||!($r['confirmed']??false)||($r['amount']??null)===null)$missing++;else $sum+=self::cents((string)$r['amount']);
            if($r){$accounts[]=$r;$stale=$stale||$r['stale'];if($asOf===null||$r['as_of']<$asOf)$asOf=$r['as_of'];}
        }
        return ['amount'=>$companies&&$missing===0?(float)self::decimal($sum):null,'currency'=>'BRL',
            'as_of'=>$asOf,'stale'=>$stale,'missing_accounts'=>$missing,'accounts'=>$accounts,
            'debt_confirmed'=>false,'debt_amount'=>null];
    }

    /** Reserve accounts expose a different generated-file ID from the original request ID. */
    public static function matchReport(array $job,array $reports,string $seller): ?array
    {
        $metadata=json_decode((string)($job['provider_metadata']??''),true)?:[];$matches=[];
        foreach($reports as $r){
            if((string)($r['user_id']??'')!==$seller||($r['currency_id']??'')!=='BRL'||!empty($r['is_test']))continue;
            if((string)($r['id']??'')===(string)$job['provider_task_id'])return $r;
            if(empty($metadata['is_reserve']))continue;
            if(self::utc((string)($r['begin_date']??''))!==$job['period_from_utc']||self::utc((string)($r['end_date']??''))!==$job['period_to_utc'])continue;
            // Profile uses GMT-03. Filename time is the documented display time; the legacy date_created offset is inconsistent.
            if(!preg_match('/^reserve-videira-release-manual-(\d{4}-\d{2}-\d{2})-(\d{2})(\d{2})(\d{2})\.csv$/D',(string)($r['file_name']??''),$m))continue;
            $created=strtotime($m[1].'T'.$m[2].':'.$m[3].':'.$m[4].'-03:00');$requested=strtotime($job['requested_at_utc'].' UTC');
            if($created<$requested||$created>$requested+7200)continue;
            $matches[]=$r;
        }
        // An ambiguous match is kept pending for review rather than attributed to the wrong request.
        return count($matches)===1?$matches[0]:null;
    }

    /** Runs inside the existing synchronization. Only already enrolled accounts are refreshed. */
    public static function sync(int $company,array $headers,string $seller): int
    {
        $db=Database::connection();$lock='tpp-bank-report-'.$company;
        $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)return 0;
        try{
            $q=$db->prepare('SELECT * FROM mp_bank_reports WHERE company_id=? ORDER BY requested_at_utc DESC,id DESC');$q->execute([$company]);$jobs=$q->fetchAll();
            if(!$jobs)return 0; // Explicit enrollment only; no mutation of other report profiles.
            $reports=Http::request('GET',self::URL.'/list',['headers'=>$headers]);$count=0;
            foreach($jobs as $job){
                if($job['status']!=='pending')continue;
                $report=self::matchReport($job,$reports,$seller);
                if($report!==null){
                    $file=trim((string)($report['file_name']??''));$status=(string)($report['status']??'');
                    $metadata=json_decode((string)$job['provider_metadata'],true)?:[];
                    $metadata['generated_report']=$report;
                    $db->prepare('UPDATE mp_bank_reports SET source_file=?,provider_metadata=? WHERE id=?')->execute([$file?:null,json_encode($metadata),$job['id']]);
                    if($file===''||!in_array($status,['enabled','processed','completed','ready'],true))continue;
                    $ch=curl_init(self::URL.'/'.rawurlencode($file));
                    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>60,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_HTTPHEADER=>$headers]);
                    $csv=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$error=curl_error($ch);curl_close($ch);
                    if(!is_string($csv)||$http!==200||$error)throw new RuntimeException('Não foi possível baixar o extrato oficial.');
                    $count+=self::import((int)$job['id'],$csv);
                }
            }
            $latest=$jobs[0];
            // Reports are asynchronous. A request of uncertain outcome is never repeated automatically.
            $pending=array_filter($jobs,static fn($r)=>in_array($r['status'],['pending','requesting','request_uncertain'],true));
            if(!$pending&&time()-strtotime($latest['requested_at_utc'].' UTC')>=3600){
                $config=Http::request('GET',self::URL.'/config',['headers'=>$headers]);
                if(empty($config['include_withdrawal_at_end'])||!in_array('BALANCE_AMOUNT',array_column($config['columns']??[],'key'),true)||($config['display_timezone']??'')!=='GMT-03'||($config['file_name_prefix']??'')!=='videira-release')return $count;
                $from=gmdate('Y-m-d\TH:i:s\Z',strtotime('today -3 days',time()));$to=gmdate('Y-m-d\TH:i:s\Z');$key='hour-'.gmdate('YmdH');
                $insert=$db->prepare("INSERT INTO mp_bank_reports(company_id,request_key,period_from_utc,period_to_utc,requested_at_utc,status,withdrawals_included) VALUES(?,?,?,?,UTC_TIMESTAMP(),'requesting',1)");
                $insert->execute([$company,$key,self::utc($from),self::utc($to)]);$id=(int)$db->lastInsertId();
                try{
                    $r=Http::request('POST',self::URL,['headers'=>$headers,'json'=>['begin_date'=>$from,'end_date'=>$to]]);
                    if(empty($r['id']))throw new RuntimeException('Solicitação sem identificador.');
                    $db->prepare("UPDATE mp_bank_reports SET provider_task_id=?,status='pending',period_from_utc=?,period_to_utc=?,provider_metadata=? WHERE id=?")
                        ->execute([$r['id'],self::utc($r['begin_date']??$from),self::utc($r['end_date']??$to),json_encode($r),$id]);
                }catch(Throwable $e){$db->prepare("UPDATE mp_bank_reports SET status='request_uncertain',last_error=? WHERE id=?")->execute([substr($e->getMessage(),0,1000),$id]);throw $e;}
            }
            return $count;
        }finally{$db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
    }
}
