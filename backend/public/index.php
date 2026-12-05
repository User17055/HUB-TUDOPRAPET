<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';

function routePath(): string {
    $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
    $path=preg_replace('#^/api#','',$path)?:'/';
    return rtrim($path,'/')?:'/';
}
function authenticated(): bool { return !empty($_SESSION['authenticated']) && !empty($_SESSION['last_seen']) && $_SESSION['last_seen'] > time()-28800; }
function requireAuth(): void { if(!authenticated()) Http::json(['error'=>'Não autenticado.'],401); $_SESSION['last_seen']=time(); }
function csrf(): void { $sent=$_SERVER['HTTP_X_CSRF_TOKEN']??''; if(!$sent||!isset($_SESSION['csrf'])||!hash_equals($_SESSION['csrf'],$sent)) Http::json(['error'=>'Token CSRF inválido.'],419); }

$path=routePath(); $method=$_SERVER['REQUEST_METHOD']??'GET';
try {
    if($path==='/health') Http::json(['status'=>'ok','time'=>date(DATE_ATOM),'php'=>PHP_VERSION]);

    if($path==='/auth/status'&&$method==='GET') Http::json(['authenticated'=>authenticated(),'csrf'=>authenticated()?($_SESSION['csrf']??null):null,'email'=>authenticated()?($_SESSION['email']??null):null]);
    if($path==='/auth/login'&&$method==='POST'){
        $body=Http::body();$email=strtolower(trim((string)($body['email']??'')));$password=(string)($body['password']??'');
        $expected=strtolower((string)Env::require('ADMIN_EMAIL'));$hash=Env::require('ADMIN_PASSWORD_HASH');
        if(!hash_equals($expected,$email)||!password_verify($password,$hash)){usleep(400000);Http::json(['error'=>'E-mail ou senha inválidos.'],422);}
        session_regenerate_id(true);$_SESSION=['authenticated'=>true,'email'=>$email,'last_seen'=>time(),'csrf'=>bin2hex(random_bytes(24))];
        Http::json(['authenticated'=>true,'csrf'=>$_SESSION['csrf']]);
    }
    if($path==='/auth/logout'&&$method==='POST'){requireAuth();csrf();session_destroy();Http::json(['ok'=>true]);}

    if(str_starts_with($path,'/webhooks/')){
        $secret=$_GET['secret']??($_SERVER['HTTP_X_WEBHOOK_SECRET']??'');
        if(!hash_equals(Env::require('WEBHOOK_SECRET'),(string)$secret)) Http::json(['error'=>'Webhook não autorizado.'],401);
        $provider=basename($path);$body=Http::body();
        if($provider!=='mercadolivre')Http::json(['error'=>'Provedor inválido.'],404);
        $eventKey=(string)($body['id']??$body['resource']??$body['dados']['id']??hash('sha256',json_encode($body)));
        HubRepository::queueEvent($provider,$eventKey,(string)($body['topic']??$body['tipo']??''),$body);
        Http::json(['received'=>true],200);
    }

    if($path==='/oauth/mercadolivre/callback'&&$method==='GET'){
        try{MercadoLivre::callback((string)($_GET['code']??''),(string)($_GET['state']??''));$query='connected=1';}
        catch(RuntimeException|InvalidArgumentException $e){$query='error='.rawurlencode($e->getMessage());}
        header('Location: '.rtrim(Env::require('APP_URL'),'/').'/?integration=mercadolivre&'.$query);exit;
    }

    // PDF do relatório: o link assinado do WhatsApp abre sem login.
    if(str_starts_with($path,'/relatorios/')&&$method==='GET'){
        session_write_close();$file=basename($path);$pdf=Reports::pdfFromLink($file);
        header('Cache-Control: no-store');header('X-Robots-Tag: noindex, nofollow');header('Referrer-Policy: no-referrer');
        if($pdf===null){http_response_code(404);header('Content-Type: text/plain; charset=utf-8');exit('Link inválido ou vencido. Peça um novo relatório no Hub.');}
        header('Content-Type: application/pdf');header('Content-Length: '.strlen($pdf));header('Content-Disposition: inline; filename="relatorio-'.substr($file,0,-37).'.pdf"');
        echo $pdf;exit;
    }

    requireAuth();
    // Libera o arquivo de sessão logo após a autenticação: sem isso cada requisição esperava a anterior terminar
    // (o PHP trava a sessão), e o painel carregava em fila até estourar o tempo (HTTP 504).
    if($method==='GET'&&$path!=='/oauth/mercadolivre/start') session_write_close();
    $body=$method==='POST'?Http::body():[];
    try{
        // Empresa escolhida na tela: "all" junta as duas; num POST vem no corpo.
        $companies=HubRepository::companyIds((string)($method==='POST'?($body['company']??'all'):($_GET['company']??'all')));
        $from=(string)($_GET['from']??date('Y-m-01'));$to=(string)($_GET['to']??date('Y-m-t'));
        if($path==='/oauth/mercadolivre/start'&&$method==='GET') Http::json(['url'=>MercadoLivre::authorizationUrl((int)($_GET['company']??0))]);
        if($path==='/integrations'&&$method==='GET') Http::json(['configured'=>(bool)(Env::get('MELI_CLIENT_ID')&&Env::get('MELI_CLIENT_SECRET')),'companies'=>HubRepository::companies()]);
        if($path==='/profit'&&$method==='GET') Http::json(HubRepository::profit($from,$to,$companies));
        if($path==='/ml/receivables'&&$method==='GET') Http::json(HubRepository::mlReceivables($from,$to,$companies));
        if($path==='/ml/full'&&$method==='GET') Http::json(HubRepository::fullInventory($companies));
        if($path==='/ml/full/alert'&&$method==='POST'){
            csrf();$alert=$body['alert']??null;
            if($alert!==null&&$alert!==''&&!ctype_digit((string)$alert)) Http::json(['error'=>'O aviso deve ser um número inteiro de unidades.'],422);
            HubRepository::setFullAlert((string)($body['item_id']??''),(string)($body['variation_id']??''),$alert===null||$alert===''?null:(int)$alert,$companies);Http::json(['ok'=>true]);
        }
        if($path==='/ml/listings'&&$method==='GET') Http::json(HubRepository::mlListings($companies));
        if($path==='/ml/fees'&&$method==='GET') Http::json(MercadoLivre::fees((string)($_GET['item_id']??''),(float)($_GET['price']??0),$companies));
        if($path==='/mp/reconciliation'&&$method==='GET') Http::json(MpAccountReports::summary($companies));
        if($path==='/dre'&&$method==='GET') Http::json(HubRepository::dre((string)($_GET['month']??date('Y-m')),$companies));
        if($path==='/hub-products'&&$method==='GET') Http::json(['items'=>HubRepository::hubProducts($companies)]);
        if($path==='/hub-products/search'&&$method==='GET') Http::json(['items'=>HubRepository::searchHubProducts(mb_substr((string)($_GET['q']??''),0,100),$companies)]);
        if($path==='/ml/listings/associate'&&$method==='POST'){
            csrf();
            // parts = [{product_id, units}] (kit pode ter vários). Aba aberta com a versão antiga ainda manda product_id + units.
            $parts=$body['parts']??(($body['product_id']??null)===null||$body['product_id']===''?[]:[['product_id'=>$body['product_id'],'units'=>$body['units']??1]]);
            if(!is_array($parts)||!array_is_list($parts)) Http::json(['error'=>'Produtos do anúncio inválidos.'],422);
            foreach($parts as $p) if(!is_array($p)||!is_numeric($p['product_id']??null)||!is_numeric($p['units']??null)) Http::json(['error'=>'Informe o produto e as unidades por venda de cada item do kit.'],422);
            HubRepository::associateListing((string)($body['item_id']??''),(string)($body['variation_id']??''),array_map(static fn($p)=>['product_id'=>(int)$p['product_id'],'units'=>(float)$p['units']],$parts));Http::json(['ok'=>true]);
        }
        if($path==='/hub-products'&&$method==='POST'){
            csrf();
            foreach(['cost','extra_cost'] as $k) if(isset($body[$k])&&$body[$k]!==''&&!is_numeric($body[$k])) Http::json(['error'=>'Custo inválido.'],422);
            $owner=$body['company_id']??null;
            Http::json(['id'=>HubRepository::saveHubProduct(isset($body['id'])&&$body['id']!==''&&$body['id']!==null?(int)$body['id']:null,$owner===null||$owner===''?null:(int)$owner,
                (string)($body['sku']??''),(string)($body['title']??''),(float)($body['cost']??0),(float)($body['extra_cost']??0),(bool)($body['monofasico']??false),(bool)($body['icms']??true),
                is_string($body['cost_from']??null)&&$body['cost_from']!==''?$body['cost_from']:null,!empty($body['fix_past']))]);
        }
        if($path==='/hub-products/delete'&&$method==='POST'){csrf();HubRepository::deleteHubProduct((int)($body['id']??0));Http::json(['ok'=>true]);}
        if($path==='/expenses'&&$method==='POST'){
            csrf();
            if(!is_numeric($body['amount']??null)) Http::json(['error'=>'Informe um valor maior que zero.'],422);
            if(count($companies)!==1) Http::json(['error'=>'Escolha a empresa da despesa.'],422);
            HubRepository::addExpense($companies[0],(string)($body['date']??''),(string)($body['category']??''),(string)($body['description']??''),(float)$body['amount']);Http::json(['ok'=>true]);
        }
        if($path==='/expenses/delete'&&$method==='POST'){csrf();HubRepository::deleteExpense((int)($body['id']??0));Http::json(['ok'=>true]);}
        if($path==='/settings/reports'&&$method==='GET') Http::json(Reports::view());
        if($path==='/settings/reports'&&$method==='POST'){csrf();Reports::save($body);Http::json(Reports::view());}
        if($path==='/settings/reports/templates'&&$method==='POST'){csrf();Http::json(['status'=>Reports::templates()]);}
        if($path==='/settings/reports/send'&&$method==='POST'){csrf();Http::json(['results'=>Reports::sendNow((string)($body['kind']??''))]);}
        if($path==='/settings/profit'&&$method==='POST'){
            csrf();
            if(count($companies)!==1) Http::json(['error'=>'Escolha uma empresa para salvar a alíquota.'],422);
            $regime=$body['tax_regime']??'simples';
            if(!in_array($regime,['simples','real'],true))Http::json(['error'=>'Regime de imposto inválido.'],422);
            // campo do corpo => [chave da configuração, nome na mensagem]
            $fields=$regime==='real'?['pis_cofins'=>['tax_pis_cofins','PIS + COFINS'],'icms'=>['tax_icms','ICMS']]:['tax_rate'=>['tax_rate','imposto']];
            foreach($fields as $k=>[,$label]){$v=$body[$k]??null;if(!is_numeric($v)||(float)$v<0||(float)$v>50)Http::json(['error'=>"Informe a alíquota de {$label} entre 0% e 50%."],422);}
            HubRepository::setSetting('tax_regime:'.$companies[0],$regime);
            foreach($fields as $k=>[$key])HubRepository::setSetting($key.':'.$companies[0],(string)round((float)$body[$k],4));
            Http::json(HubRepository::taxSettings($companies[0]));
        }
    }catch(InvalidArgumentException $e){Http::json(['error'=>$e->getMessage()],422);}
    if($path==='/sync-cursor'&&$method==='GET') Http::json(['cursor'=>HubRepository::syncCursor()]);
    if($path==='/sync'&&$method==='POST'){
        csrf();HubRepository::queueEvent('mercadolivre','manual-'.bin2hex(random_bytes(8)),'manual',['manual'=>true]);
        Http::json(['queued'=>true],202);
    }
    if($path==='/events'&&$method==='GET'){
        // Mantido só para abas abertas com a versão antiga: responde na hora em vez de prender um worker do PHP-FPM por 20s.
        header('Content-Type: text/event-stream');header('Cache-Control: no-cache');header('X-Accel-Buffering: no');
        $since=(int)($_GET['since']??0);$last=(int)Database::connection()->query('SELECT COALESCE(MAX(id),0) FROM sync_runs')->fetchColumn();
        echo "retry: 30000\n\n";
        if($last>$since)echo "event: sync\ndata: ".json_encode(['cursor'=>$last],JSON_UNESCAPED_UNICODE)."\n\n";
        exit;
    }
    Http::json(['error'=>'Rota não encontrada.'],404);
} catch(Throwable $e) {
    error_log($e->__toString());
    Http::json(['error'=>Env::get('APP_ENV')==='production'?'Não foi possível concluir a operação.':$e->getMessage()],500);
}
