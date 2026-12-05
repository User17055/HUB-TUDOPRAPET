<?php
declare(strict_types=1);
require_once __DIR__ . '/ListingPhoto.php';
require_once __DIR__ . '/ListingPromotion.php';
require_once __DIR__ . '/MercadoPagoShipping.php';
require_once __DIR__ . '/MpAccountReports.php';
require_once __DIR__ . '/MpBankReports.php';

final class MercadoLivre
{
    // Limita o lote; contas com o multiget descontinuado usam a consulta individual abaixo.
    private const ITEMS_PER_REQUEST = 10;

    /** Empresa da sincronização em andamento: tudo o que for gravado leva este company_id. */
    private static int $company = 1;

    public static function authorizationUrl(int $company): string
    {
        HubRepository::companyIds((string)$company);
        // A empresa cuja conta do ML é a do robô do CONCILIA não conecta por aqui (o mesmo app renovaria o token dele).
        if((string)$company===(string)Env::get('MELI_RESERVED_COMPANY_ID','')) throw new InvalidArgumentException('A TudoPraPet usa a mesma conta do Mercado Livre que o robô do CONCILIA: por enquanto ela não se conecta por aqui, para não derrubar o robô.');
        $state=bin2hex(random_bytes(24)); $_SESSION['meli_oauth_state']=$state; $_SESSION['meli_oauth_company']=$company;
        // PKCE (o app do ML exige): o verificador fica na sessão e só o desafio (SHA-256) vai na URL.
        $verifier=rtrim(strtr(base64_encode(random_bytes(48)),'+/','-_'),'='); $_SESSION['meli_oauth_verifier']=$verifier;
        $challenge=rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=');
        return 'https://auth.mercadolivre.com.br/authorization?'.http_build_query(['response_type'=>'code','client_id'=>Env::require('MELI_CLIENT_ID'),'redirect_uri'=>Env::require('MELI_REDIRECT_URI'),'state'=>$state,'code_challenge'=>$challenge,'code_challenge_method'=>'S256']);
    }

    public static function callback(string $code, string $state): void
    {
        if (!isset($_SESSION['meli_oauth_state']) || !hash_equals($_SESSION['meli_oauth_state'],$state)) throw new RuntimeException('Estado OAuth inválido.');
        $data=Http::request('POST','https://api.mercadolibre.com/oauth/token',['headers'=>['Accept: application/json','Content-Type: application/x-www-form-urlencoded'],'form'=>['grant_type'=>'authorization_code','client_id'=>Env::require('MELI_CLIENT_ID'),'client_secret'=>Env::require('MELI_CLIENT_SECRET'),'code'=>$code,'redirect_uri'=>Env::require('MELI_REDIRECT_URI'),'code_verifier'=>(string)($_SESSION['meli_oauth_verifier']??'')]]);
        $company=(int)($_SESSION['meli_oauth_company']??0);HubRepository::companyIds((string)$company);
        $reserved=trim((string)Env::get('MELI_RESERVED_USER_ID',''));
        if($reserved!==''&&(string)($data['user_id']??'')===$reserved) throw new RuntimeException('Essa é a conta do Mercado Livre da TudoPraPet, que o robô do CONCILIA usa, e o Hub não guardou a conexão. Entre no Mercado Livre com a conta da empresa certa e clique em Conectar ML de novo.');
        // A mesma conta do ML não pode virar as duas empresas: as vendas apareceriam em dobro.
        foreach(HubRepository::companies() as $c) if($c['id']!==$company&&$c['ml_user_id']!==null&&(string)$c['ml_user_id']===(string)($data['user_id']??'')) throw new RuntimeException('Essa conta do Mercado Livre já está ligada à empresa '.$c['name'].'.');
        TokenStore::save('mercadolivre:'.$company,$data['access_token'],$data['refresh_token']??null,(int)($data['expires_in']??21600),(string)($data['user_id']??''));
        unset($_SESSION['meli_oauth_state'],$_SESSION['meli_oauth_company'],$_SESSION['meli_oauth_verifier']);
    }

    public static function token(?int $company=null): array
    {
        $key='mercadolivre:'.($company??self::$company);
        $token=TokenStore::get($key);
        if (!$token) throw new RuntimeException('Mercado Livre ainda não autorizado.');
        if ($token['expires_at'] && strtotime($token['expires_at']) <= time()) {
            if (!$token['refresh_token']) throw new RuntimeException('O acesso ao Mercado Livre venceu. Esta empresa usa a conexão do robô do CONCILIA: aguardando o robô renovar (alguns minutos).');
            $data=Http::request('POST','https://api.mercadolibre.com/oauth/token',['headers'=>['Accept: application/json','Content-Type: application/x-www-form-urlencoded'],'form'=>['grant_type'=>'refresh_token','client_id'=>Env::require('MELI_CLIENT_ID'),'client_secret'=>Env::require('MELI_CLIENT_SECRET'),'refresh_token'=>$token['refresh_token']]]);
            TokenStore::save($key,$data['access_token'],$data['refresh_token']??$token['refresh_token'],(int)($data['expires_in']??21600),$token['external_user_id']);
            $token=TokenStore::get($key);
        }
        return $token;
    }

    /** Tarifa de venda e frete que o vendedor paga neste anúncio, a este preço, como o ML cobra hoje (tela Calculadora). shipping null = o ML não cotou. */
    public static function fees(string $itemId, float $price, array $companies): array
    {
        $s=Database::connection()->prepare('SELECT company_id,listing_type,category_id FROM ml_listings WHERE item_id=? LIMIT 1');$s->execute([$itemId]);$item=$s->fetch();
        if(!$item||!in_array((int)$item['company_id'],$companies,true)) throw new InvalidArgumentException('Anúncio não encontrado.');$company=$item['company_id'];
        if(!($price>0&&$price<10000000)) throw new InvalidArgumentException('Informe o preço de venda.');
        $token=self::token((int)$company);$headers=['headers'=>['Authorization: Bearer '.$token['access_token'],'Accept: application/json']];
        // Categoria e tipo vêm da sincronização; o /items do ML leva de 4 a 6 s, então só é consultado antes de a sincronização gravar a categoria.
        if(!$item['category_id']||!$item['listing_type']){$b=Http::request('GET','https://api.mercadolibre.com/items/'.rawurlencode($itemId).'?attributes=category_id,listing_type_id',$headers);$item=['category_id'=>$b['category_id']??'','listing_type'=>$b['listing_type_id']??''];}
        $fee=Http::request('GET','https://api.mercadolibre.com/sites/MLB/listing_prices?'.http_build_query(['price'=>$price,'listing_type_id'=>$item['listing_type'],'category_id'=>$item['category_id']]),$headers);
        if(!isset($fee['sale_fee_details']['percentage_fee'])) throw new RuntimeException("O ML não devolveu a tarifa do anúncio {$itemId}.");
        // Frete grátis: o list_cost já vem com o desconto do ML; é o que sai do repasse por unidade (conferido com as vendas em 05/12/2026).
        try{$ship=Http::request('GET','https://api.mercadolibre.com/users/'.rawurlencode((string)$token['external_user_id']).'/shipping_options/free?'.http_build_query(['item_id'=>$itemId,'item_price'=>$price]),$headers);$shipping=$ship['coverage']['all_country']['list_cost']??null;}
        catch(RuntimeException $e){error_log("frete da calculadora {$itemId}: {$e->getMessage()}");$shipping=null;}
        return ['listing_type'=>(string)$item['listing_type'],'fee_rate'=>(float)$fee['sale_fee_details']['percentage_fee'],'fee_fixed'=>(float)($fee['sale_fee_details']['fixed_fee']??0),'shipping'=>$shipping===null?null:(float)$shipping];
    }

    /** @param int|null $daysBack carga do histórico (php bin/sync.php mercadolivre-historico 120); o normal é SYNC_DAYS_BACK. */
    public static function sync(int $company, ?int $daysBack=null): int
    {
        self::$company=$company;
        $token=self::token(); $headers=['Authorization: Bearer '.$token['access_token'],'Accept: application/json']; $count=0;
        $mpHeaders=['Authorization: Bearer '.$token['access_token'],'Accept: application/json'];
        $seller=(string)$token['external_user_id'];$db=Database::connection();
        // Frete já consultado de pedido com mais de 10 dias não muda; repasse já liberado, conciliado ou cancelado não precisa voltar ao Mercado Pago.
        $knownShipments=array_flip($db->query("SELECT DISTINCT s.shipment_id FROM ml_shipments s JOIN ml_orders o ON o.shipment_id=s.shipment_id WHERE s.seller_cost IS NOT NULL AND o.sold_at<DATE_SUB(NOW(),INTERVAL 10 DAY)")->fetchAll(PDO::FETCH_COLUMN));
        // O envio volta a ser consultado até terminar: a data de liberação do Mercado Pago só vale depois da entrega.
        $doneShipments=array_flip($db->query("SELECT shipment_id FROM ml_shipments WHERE status IN ('delivered','not_delivered','cancelled')")->fetchAll(PDO::FETCH_COLUMN));
        $finalPayments=array_flip($db->query("SELECT payment_id FROM marketplace_receivables WHERE provider='mercadolivre' AND (reconciliation_status IN ('reconciled','cancelled') OR release_status='released')")->fetchAll(PDO::FETCH_COLUMN));
        $since=date('Y-m-d',strtotime('-'.($daysBack??(int)Env::get('SYNC_DAYS_BACK','45')).' days')).'T00:00:00.000-03:00';
        $seenShipments=[];
        for($offset=0;$offset<5000;$offset+=50){
          $orders=Http::request('GET','https://api.mercadolibre.com/orders/search?'.http_build_query(['seller'=>$seller,'order.date_created.from'=>$since,'sort'=>'date_desc','limit'=>50,'offset'=>$offset]),['headers'=>$headers]);
          foreach ($orders['results']??[] as $order) {
            // sale_fee é por unidade: tarifa × quantidade + frete do vendedor bate com o líquido do Mercado Pago (conferido em 17/11/2026).
            $items=[];
            foreach($order['order_items']??[] as $it){
                $i=['item_id'=>(string)($it['item']['id']??''),'variation_id'=>(string)($it['item']['variation_id']??''),'sku'=>(string)($it['item']['seller_sku']??$it['item']['seller_custom_field']??''),
                    'title'=>(string)($it['item']['title']??''),'qty'=>(float)($it['quantity']??1),'unit_price'=>(float)($it['unit_price']??0),'sale_fee'=>(float)($it['sale_fee']??0),'listing_type'=>$it['listing_type_id']??null];
                $items[]=$i;
                if($i['item_id']!=='')HubRepository::upsertMlListing(['company_id'=>self::$company,'item_id'=>$i['item_id'],'variation_id'=>$i['variation_id'],'title'=>$i['title'],'sku'=>$i['sku'],'listing_type'=>$i['listing_type']]);
            }
            $buyer=$order['buyer']??[];$shipmentId=(string)($order['shipping']['id']??'');
            HubRepository::upsertMlOrder(['company_id'=>self::$company,'order_id'=>$order['id'],'pack_id'=>$order['pack_id']??null,'shipment_id'=>$shipmentId,'status'=>$order['status']??null,'sold_at'=>self::date($order['date_created']??null),
                'buyer'=>trim(($buyer['first_name']??'').' '.($buyer['last_name']??''))?:($buyer['nickname']??null),'total_amount'=>$order['total_amount']??0,'items'=>$items,
                // Tags do pedido no ML (catalog, order_has_discount...) e reclamação aberta (mediations), para aparecer na venda.
                'tags'=>array_values(array_unique(array_merge(array_map('strval',$order['tags']??[]),empty($order['mediations'])?[]:['mediation'])))]); $count++;
            // Um envio pode ser de vários pedidos do mesmo pacote: consulta uma vez por rodada.
            if($shipmentId!==''&&!(isset($knownShipments[$shipmentId])&&isset($doneShipments[$shipmentId]))&&!isset($seenShipments[$shipmentId])){
                $seenShipments[$shipmentId]=true;$sellerCost=null;$buyerCost=null;$logistic=null;$shipStatus=null;$eta=null;
                try{
                    if(!isset($knownShipments[$shipmentId])){
                        $costs=Http::request('GET','https://api.mercadolibre.com/shipments/'.rawurlencode($shipmentId).'/costs',['headers'=>array_merge($headers,['x-format-new: true'])]);
                        $sellerCost=0.0;foreach($costs['senders']??[] as $sender)if((string)($sender['user_id']??'')===$seller)$sellerCost+=(float)($sender['cost']??0);
                        $buyerCost=(float)($costs['receiver']['cost']??0);
                    }
                    $shipment=Http::request('GET','https://api.mercadolibre.com/shipments/'.rawurlencode($shipmentId),['headers'=>array_merge($headers,['x-format-new: true'])]);
                    $logistic=(string)($shipment['logistic']['type']??'')?:null;$shipStatus=(string)($shipment['status']??'')?:null;
                    $eta=substr((string)($shipment['lead_time']['estimated_delivery_time']['date']??''),0,10)?:null;
                }catch(Throwable $e){if(str_contains($e->getMessage(),'HTTP 404')){if(!isset($knownShipments[$shipmentId])){$sellerCost=0.0;$buyerCost=0.0;}$shipStatus='cancelled';}/* outros erros: tenta na próxima sincronização */}
                HubRepository::upsertMlShipment($shipmentId,$logistic,$sellerCost,$buyerCost,$shipStatus,$eta);
            }
            foreach($order['payments']??[] as $payment){
                if(empty($payment['id'])||isset($finalPayments[(string)$payment['id']]))continue;$detail=$payment;
                try{$detail=Http::request('GET','https://api.mercadopago.com/v1/payments/'.rawurlencode((string)$payment['id']),['headers'=>$mpHeaders]);}catch(Throwable){/* usa os dados resumidos do pedido */}
                self::savePayment((string)$payment['id'],$detail,(string)$order['id']);$count++;
            }
          }
          if($offset+50>=(int)($orders['paging']['total']??0))break;
        }
        HubRepository::setSetting('ml_orders_synced_at:'.self::$company,date('Y-m-d H:i:s'));
        // Anúncios (preço, estoque, Full) a cada 6 horas; falha aqui não derruba as vendas. O custo inicial pelo SKU roda sempre.
        try{$count+=self::syncListings(self::$company,$headers,$seller);}catch(Throwable $e){error_log('Anúncios do ML: '.$e->getMessage());}
        try{$count+=self::syncPromotions(self::$company,$headers);}catch(Throwable $e){error_log('Promoções do ML: '.$e->getMessage());}
        try{$count+=self::fillListingDetails($headers);}catch(Throwable $e){error_log('Fotos dos anúncios do ML: '.$e->getMessage());}
        self::refreshProfile($headers);
        HubRepository::autoAssociateListings();
        // Repasse ainda não liberado de venda que já saiu da janela de pedidos: consulta direto no Mercado Pago até liberar.
        foreach($db->query("SELECT payment_id,order_id FROM marketplace_receivables WHERE provider='mercadolivre' AND company_id=".self::$company." AND reconciliation_status='expected' AND approved_at<DATE_SUB(NOW(),INTERVAL 40 DAY) ORDER BY approved_at LIMIT 100")->fetchAll() as $r){
            try{self::savePayment((string)$r['payment_id'],Http::request('GET','https://api.mercadopago.com/v1/payments/'.rawurlencode((string)$r['payment_id']),['headers'=>$mpHeaders]),(string)$r['order_id']);$count++;}
            catch(Throwable $e){error_log('Repasse '.$r['payment_id'].': '.$e->getMessage());}
        }
        try{$count+=MercadoPagoShipping::sync(self::$company,$headers,$seller);}catch(Throwable $e){error_log('Créditos de frete do MP: '.$e->getMessage());}
        try{$count+=MpAccountReports::syncPending(self::$company,$headers,$seller);}catch(Throwable $e){error_log('Relatório oficial do MP: '.$e->getMessage());}
        try{$count+=MpBankReports::sync(self::$company,$headers,$seller);}catch(Throwable $e){error_log('Extrato da conta MP: '.$e->getMessage());}
        return $count;
    }

    /** Anúncios ativos e pausados, cada variação com o próprio SKU. Precisa da permissão "Publicação e sincronização" no app do ML. */
    public static function syncListings(int $company, ?array $headers=null,?string $seller=null,bool $force=false): int
    {
        self::$company=$company;
        $last=HubRepository::setting('ml_listings_synced_at:'.$company);
        if(!$force&&$last&&strtotime($last)>time()-21600)return 0;
        if($headers===null){$token=self::token();$headers=['Authorization: Bearer '.$token['access_token'],'Accept: application/json'];$seller=(string)$token['external_user_id'];}
        $ids=[];
        foreach(['active','paused'] as $status){
            for($offset=0;$offset<10000;$offset+=100){
                $page=Http::request('GET','https://api.mercadolibre.com/users/'.rawurlencode((string)$seller).'/items/search?'.http_build_query(['status'=>$status,'limit'=>100,'offset'=>$offset]),['headers'=>$headers]);
                array_push($ids,...($page['results']??[]));
                if($offset+100>=(int)($page['paging']['total']??0))break;
            }
        }
        $count=0;$skuOf=static function(array $x):string{
            $sku=trim((string)($x['seller_custom_field']??''));
            foreach($x['attributes']??[] as $a)if($sku===''&&($a['id']??'')==='SELLER_SKU')$sku=trim((string)($a['value_name']??''));
            return $sku;
        };
        foreach(array_chunk(array_values(array_unique($ids)),self::ITEMS_PER_REQUEST) as $chunk){
            foreach(self::listingItems($chunk,$headers,['include_attributes'=>'all']) as $wrapper){
                $b=$wrapper['body']??[];if(($wrapper['code']??0)!==200||empty($b['id']))continue;
                $base=['company_id'=>self::$company,'item_id'=>$b['id'],'status'=>$b['status']??null,'listing_type'=>$b['listing_type_id']??null,'category_id'=>$b['category_id']??null,'logistic_type'=>$b['shipping']['logistic_type']??null,'catalog_listing'=>!empty($b['catalog_listing']),'permalink'=>$b['permalink']??null,'thumbnail'=>ListingPhoto::fromItem($b)];
                if(empty($b['variations'])){HubRepository::upsertMlListing($base+['variation_id'=>'','title'=>$b['title']??'','sku'=>$skuOf($b),'price'=>$b['price']??null,'available_quantity'=>$b['available_quantity']??null]);$count++;continue;}
                foreach($b['variations'] as $v){
                    $names=implode(' / ',array_filter(array_map(static fn($c)=>$c['value_name']??null,$v['attribute_combinations']??[])));
                    HubRepository::upsertMlListing(array_replace($base,['thumbnail'=>ListingPhoto::fromItem($b,$v)])+['variation_id'=>(string)$v['id'],'title'=>trim(($b['title']??'').($names!==''?" — {$names}":'')),'sku'=>$skuOf($v),'price'=>$v['price']??$b['price']??null,'available_quantity'=>$v['available_quantity']??null]);$count++;
                }
            }
        }
        HubRepository::setSetting('ml_listings_synced_at:'.$company,date('Y-m-d H:i:s'));
        return $count;
    }

    /** Promoção em andamento de cada anúncio ativo, a cada hora. A falha de um anúncio mantém o que já estava gravado nele. */
    public static function syncPromotions(int $company, ?array $headers=null, bool $force=false): int
    {
        self::$company=$company;$key='ml_promos_synced_at:'.$company;
        $last=HubRepository::setting($key);
        if(!$force&&$last&&strtotime($last)>time()-3600)return 0;
        if($headers===null)$headers=['Authorization: Bearer '.self::token()['access_token'],'Accept: application/json'];
        $ids=HubRepository::activeListingIds($company);$count=0;$failed=0;$campaigns=true;
        foreach($ids as $id){
            $item=rawurlencode((string)$id);
            try{
                $price=Http::request('GET','https://api.mercadolibre.com/items/'.$item.'/sale_price?context=channel_marketplace',['headers'=>$headers]);
                $offers=[];
                // Nome e prazo da campanha são um complemento: sem eles, o desconto continua aparecendo pelo preço.
                // A API responde 409 quando está sobrecarregada, então tenta mais uma vez; sem permissão, não insiste nos outros anúncios.
                for($try=0;$campaigns&&$try<2;$try++)try{
                    $offers=Http::request('GET','https://api.mercadolibre.com/seller-promotions/items/'.$item.'?app_version=v2',['headers'=>$headers]);break;
                }catch(Throwable $e){
                    if(str_contains($e->getMessage(),'HTTP 404'))break;
                    if(str_contains($e->getMessage(),'HTTP 403')||str_contains($e->getMessage(),'HTTP 401'))$campaigns=false;
                    if($try===1||!$campaigns)error_log('Campanhas do anúncio '.$id.': '.$e->getMessage());else usleep(500000);
                }
                HubRepository::saveListingPromotion($company,(string)$id,ListingPromotion::fromApi($price,$offers));$count++;
            }catch(Throwable $e){
                // Sem nenhum sucesso, o problema é do acesso e não de um anúncio: para e tenta na próxima rodada.
                if($count===0&&++$failed>=3)throw $e;
                error_log('Promoção do anúncio '.$id.': '.$e->getMessage());
            }
        }
        if($count>0||!$ids)HubRepository::setSetting($key,date('Y-m-d H:i:s'));
        return $count;
    }

    /** Multiget pode retornar ResourceDeprecated mesmo quando os mesmos anúncios continuam disponíveis por /items/{id}. */
    private static function listingItems(array $ids, array $headers, array $params): array
    {
        try {
            return Http::request('GET','https://api.mercadolibre.com/items?'.http_build_query(['ids'=>implode(',',$ids)]+$params),['headers'=>$headers]);
        } catch (Throwable $e) {
            // Erros de autorização, limite ou rede continuam sendo propagados; só muda a rota quando o lote foi descontinuado.
            if (!str_contains($e->getMessage(),'ResourceDeprecated')) throw $e;
        }
        $items=[];
        foreach ($ids as $id) {
            $body=Http::request('GET','https://api.mercadolibre.com/items/'.rawurlencode((string)$id).'?'.http_build_query($params),['headers'=>$headers]);
            $items[]=['code'=>200,'body'=>$body];
        }
        return $items;
    }

    /**
     * Foto, link, preço, estoque e tipo de envio dos anúncios vistos nos pedidos que ainda não têm foto.
     * Precisa da permissão "Publicação e sincronização" no app; sem ela o ML responde 403 e tenta de novo na próxima rodada.
     */
    private static function fillListingDetails(array $headers): int
    {
        $db=Database::connection();$count=0;
        $ids=$db->query('SELECT item_id FROM ml_listings WHERE company_id='.self::$company.' AND (thumbnail IS NULL OR LENGTH(thumbnail)=0) GROUP BY item_id ORDER BY MAX(updated_at) DESC, item_id ASC LIMIT 200')->fetchAll(PDO::FETCH_COLUMN);
        $update=$db->prepare('UPDATE ml_listings SET thumbnail=?,permalink=COALESCE(?,permalink),status=COALESCE(?,status),logistic_type=COALESCE(?,logistic_type),listing_type=COALESCE(?,listing_type),catalog_listing=COALESCE(?,catalog_listing) WHERE company_id=? AND item_id=?');
        $stock=$db->prepare('UPDATE ml_listings SET thumbnail=COALESCE(?,thumbnail),price=COALESCE(?,price),available_quantity=COALESCE(?,available_quantity) WHERE company_id=? AND item_id=? AND variation_id=?');
        foreach(array_chunk($ids,self::ITEMS_PER_REQUEST) as $chunk){
            $page=self::listingItems($chunk,$headers,['attributes'=>'id,price,status,available_quantity,listing_type_id,catalog_listing,permalink,secure_thumbnail,thumbnail,pictures,shipping,variations']);
            foreach($page as $w){
                $b=$w['body']??[];if(($w['code']??0)!==200||empty($b['id']))continue;
                $pic=ListingPhoto::fromItem($b);
                $update->execute([$pic,$b['permalink']??null,$b['status']??null,$b['shipping']['logistic_type']??null,$b['listing_type_id']??null,isset($b['catalog_listing'])?(int)(bool)$b['catalog_listing']:null,self::$company,(string)$b['id']]);
                $stock->execute([ListingPhoto::fromItem($b),$b['price']??null,$b['available_quantity']??null,self::$company,(string)$b['id'],'']);
                foreach($b['variations']??[] as $v)$stock->execute([ListingPhoto::fromItem($b,$v),$v['price']??null,$v['available_quantity']??null,self::$company,(string)$b['id'],(string)($v['id']??'')]);
                $count++;
            }
        }
        return $count;
    }

    /** Foto do perfil do ML vira a foto da empresa no Hub (uma vez por dia). */
    private static function refreshProfile(array $headers): void
    {
        $key='ml_profile_synced_at:'.self::$company;$last=HubRepository::setting($key);
        if($last&&strtotime($last)>time()-86400)return;
        try{$me=Http::request('GET','https://api.mercadolibre.com/users/me',['headers'=>$headers]);
            $pic=str_replace('http://','https://',(string)($me['thumbnail']['picture_url']??''));if($pic!=='')HubRepository::setCompanyLogo(self::$company,$pic);}
        catch(Throwable $e){error_log('Perfil do ML: '.$e->getMessage());}
        HubRepository::setSetting($key,date('Y-m-d H:i:s'));
    }

    /** Grava o repasse de um pagamento do Mercado Pago: bruto, tarifas, líquido e quando libera (ou liberou). */
    private static function savePayment(string $paymentId, array $detail, string $orderId): void
    {
        $fees=0.0;foreach($detail['fee_details']??[] as $fee)$fees+=(float)($fee['amount']??0);
        $gross=(float)($detail['transaction_amount']??0);
        $net=(float)($detail['transaction_details']['net_received_amount']??($gross-$fees));
        $releaseStatus=$detail['money_release_status']??$detail['status_detail']??null;
        HubRepository::upsertMarketplaceReceivable(['company_id'=>self::$company,'payment_id'=>$paymentId,'order_id'=>$orderId,'approved_at'=>self::date($detail['date_approved']??null),'expected_release_at'=>self::date($detail['money_release_date']??null),
            'released_at'=>in_array($releaseStatus,['released','accredited'],true)?self::date($detail['money_release_date']??null):null,'release_status'=>$releaseStatus,'status'=>$detail['status']??null,
            'gross_amount'=>$gross,'fees_amount'=>$fees,'net_amount'=>$net,'raw'=>$detail]);
    }

    private static function date(?string $value): ?string { return $value ? date('Y-m-d H:i:s',strtotime($value)) : null; }
}
