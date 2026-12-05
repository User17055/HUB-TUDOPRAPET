<?php
declare(strict_types=1);
require_once __DIR__ . '/PaymentDisplay.php';

final class TokenStore
{
    public static function save(string $provider, string $access, ?string $refresh, ?int $expiresIn, ?string $userId = null): void
    {
        $expires = $expiresIn ? date('Y-m-d H:i:s', time() + $expiresIn - 120) : null;
        $sql = 'INSERT INTO oauth_tokens(provider,access_token,refresh_token,expires_at,external_user_id) VALUES(?,?,?,?,?)
                ON DUPLICATE KEY UPDATE access_token=VALUES(access_token),refresh_token=COALESCE(VALUES(refresh_token),refresh_token),expires_at=VALUES(expires_at),external_user_id=COALESCE(VALUES(external_user_id),external_user_id)';
        Database::connection()->prepare($sql)->execute([$provider, Crypto::encrypt($access), $refresh ? Crypto::encrypt($refresh) : null, $expires, $userId]);
    }

    public static function get(string $provider): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM oauth_tokens WHERE provider=?');
        $stmt->execute([$provider]);
        $row = $stmt->fetch();
        if (!$row) return null;
        $row['access_token'] = Crypto::decrypt($row['access_token']);
        $row['refresh_token'] = $row['refresh_token'] ? Crypto::decrypt($row['refresh_token']) : null;
        return $row;
    }
}

final class HubRepository
{
    private const FORECAST_ORIGINS = ['Conta a Pagar','Conta a Receber'];

    /** Contraparte fora do painel: EBAZAR (Mercado Livre), pelo nome ou pela raiz do CNPJ. Os dados seguem gravados, só saem de totais e listas. */
    private const IGNORED_NAME='EBAZAR';
    private const IGNORED_CNPJ_ROOT='03007331';

    public static function upsertMarketplaceReceivable(array $x): void
    {
        $release=strtolower((string)($x['release_status']??''));
        $status=in_array(strtolower((string)($x['status']??'')),['cancelled','refunded','rejected'],true)?'cancelled':(in_array($release,['released','accredited'],true)?'available':'expected');
        $sql='INSERT INTO marketplace_receivables(company_id,provider,payment_id,order_id,approved_at,expected_release_at,released_at,release_status,gross_amount,fees_amount,net_amount,reconciliation_status,raw_json)
          VALUES(:company_id,:provider,:payment_id,:order_id,:approved_at,:expected_release_at,:released_at,:release_status,:gross_amount,:fees_amount,:net_amount,:reconciliation_status,:raw_json)
          ON DUPLICATE KEY UPDATE order_id=VALUES(order_id),approved_at=VALUES(approved_at),expected_release_at=VALUES(expected_release_at),released_at=VALUES(released_at),release_status=VALUES(release_status),gross_amount=VALUES(gross_amount),fees_amount=VALUES(fees_amount),net_amount=VALUES(net_amount),reconciliation_status=IF(reconciliation_status="reconciled",reconciliation_status,VALUES(reconciliation_status)),raw_json=VALUES(raw_json)';
        Database::connection()->prepare($sql)->execute(['company_id'=>(int)$x['company_id'],'provider'=>$x['provider']??'mercadolivre','payment_id'=>(string)$x['payment_id'],'order_id'=>(string)($x['order_id']??''),'approved_at'=>$x['approved_at']??null,'expected_release_at'=>$x['expected_release_at']??null,'released_at'=>$x['released_at']??null,'release_status'=>$x['release_status']??null,'gross_amount'=>(float)($x['gross_amount']??0),'fees_amount'=>(float)($x['fees_amount']??0),'net_amount'=>(float)($x['net_amount']??0),'reconciliation_status'=>$status,'raw_json'=>json_encode($x['raw']??$x,JSON_UNESCAPED_UNICODE)]);
    }

    public static function upsertMlOrder(array $x): void
    {
        $sql='INSERT INTO ml_orders(company_id,order_id,pack_id,shipment_id,status,sold_at,buyer,total_amount,items_json,tags_json) VALUES(?,?,?,?,?,?,?,?,?,?)
          ON DUPLICATE KEY UPDATE pack_id=VALUES(pack_id),shipment_id=VALUES(shipment_id),status=VALUES(status),sold_at=VALUES(sold_at),buyer=VALUES(buyer),total_amount=VALUES(total_amount),items_json=VALUES(items_json),tags_json=VALUES(tags_json)';
        Database::connection()->prepare($sql)->execute([(int)$x['company_id'],(string)$x['order_id'],$x['pack_id']?:null,$x['shipment_id']?:null,$x['status']??null,$x['sold_at']??null,$x['buyer']??null,(float)($x['total_amount']??0),json_encode($x['items'],JSON_UNESCAPED_UNICODE),json_encode(array_values($x['tags']??[]))]);
    }

    /** Valor ausente (null) não apaga o que já foi consultado. */
    public static function upsertMlShipment(string $id, ?string $logisticType, ?float $sellerCost, ?float $buyerCost, ?string $status=null, ?string $estimatedDelivery=null): void
    {
        Database::connection()->prepare('INSERT INTO ml_shipments(shipment_id,logistic_type,seller_cost,buyer_cost,status,estimated_delivery) VALUES(?,?,?,?,?,?)
          ON DUPLICATE KEY UPDATE logistic_type=COALESCE(VALUES(logistic_type),logistic_type),seller_cost=COALESCE(VALUES(seller_cost),seller_cost),buyer_cost=COALESCE(VALUES(buyer_cost),buyer_cost),status=COALESCE(VALUES(status),status),estimated_delivery=COALESCE(VALUES(estimated_delivery),estimated_delivery)')->execute([$id,$logisticType,$sellerCost,$buyerCost,$status,$estimatedDelivery]);
    }

    /** Anúncio visto num pedido ou na lista de anúncios do ML. Nunca mexe na associação com o produto; campo ausente fica como está. */
    public static function upsertMlListing(array $x): void
    {
        $sql='INSERT INTO ml_listings(company_id,item_id,variation_id,title,sku,price,available_quantity,status,listing_type,category_id,logistic_type,catalog_listing,permalink,thumbnail) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)
          ON DUPLICATE KEY UPDATE title=VALUES(title),sku=COALESCE(VALUES(sku),sku),price=COALESCE(VALUES(price),price),available_quantity=COALESCE(VALUES(available_quantity),available_quantity),status=COALESCE(VALUES(status),status),
          listing_type=COALESCE(VALUES(listing_type),listing_type),category_id=COALESCE(VALUES(category_id),category_id),logistic_type=COALESCE(VALUES(logistic_type),logistic_type),catalog_listing=COALESCE(VALUES(catalog_listing),catalog_listing),permalink=COALESCE(VALUES(permalink),permalink),thumbnail=COALESCE(VALUES(thumbnail),thumbnail)';
        $sku=trim((string)($x['sku']??''));
        Database::connection()->prepare($sql)->execute([(int)$x['company_id'],(string)$x['item_id'],(string)($x['variation_id']??''),mb_substr((string)($x['title']??'Anúncio sem título'),0,255),$sku!==''?$sku:null,
            $x['price']??null,$x['available_quantity']??null,$x['status']??null,$x['listing_type']??null,$x['category_id']??null,$x['logistic_type']??null,isset($x['catalog_listing'])?(int)(bool)$x['catalog_listing']:null,$x['permalink']??null,$x['thumbnail']??null]);
    }

    /** Anúncios ativos da empresa, um por item_id (as variações dividem a mesma promoção). Os que saíram do ar perdem a promoção gravada. */
    public static function activeListingIds(int $company): array
    {
        $db=Database::connection();
        $db->prepare("UPDATE ml_listings SET promotion_json=NULL WHERE company_id=? AND promotion_json IS NOT NULL AND COALESCE(status,'')<>'active'")->execute([$company]);
        $s=$db->prepare("SELECT DISTINCT item_id FROM ml_listings WHERE company_id=? AND status='active' ORDER BY item_id");
        $s->execute([$company]);
        return $s->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function saveListingPromotion(int $company, string $itemId, ?array $promotion): void
    {
        Database::connection()->prepare('UPDATE ml_listings SET promotion_json=? WHERE company_id=? AND item_id=?')
            ->execute([$promotion===null?null:json_encode($promotion,JSON_UNESCAPED_UNICODE),$company,$itemId]);
    }

    /** Empresas do Hub com a conta do ML conectada a cada uma. */
    public static function companies(): array
    {
        $rows=Database::connection()->query('SELECT id,name,short,color,logo_url FROM companies ORDER BY id')->fetchAll();
        $robot=(string)Env::get('MELI_RESERVED_COMPANY_ID','');
        return array_map(static function(array $c)use($robot){$t=TokenStore::get('mercadolivre:'.$c['id']);
            return ['id'=>(int)$c['id'],'name'=>$c['name'],'short'=>$c['short'],'color'=>$c['color'],'logo_url'=>$c['logo_url'],'via_concilia'=>(string)$c['id']===$robot,
                'connected'=>(bool)$t,'ml_user_id'=>$t['external_user_id']??null,'expires_at'=>$t['expires_at']??null,'tax'=>self::taxSettings((int)$c['id'])];},$rows);
    }

    /** Foto do perfil do ML da empresa (aparece no lugar das iniciais). */
    public static function setCompanyLogo(int $company, string $url): void
    {
        if(!preg_match('#^https://[^\s"\']{8,480}$#',$url)) return;
        Database::connection()->prepare('UPDATE companies SET logo_url=? WHERE id=?')->execute([$url,$company]);
    }

    /** Foto de cada anúncio (item do ML) das empresas escolhidas. */
    private static function thumbnails(array $companies): array
    {
        $map=[];
        foreach(Database::connection()->query('SELECT item_id,MAX(thumbnail) t FROM ml_listings WHERE thumbnail IS NOT NULL AND '.self::inCompanies($companies,'company_id').' GROUP BY item_id')->fetchAll() as $r)$map[(string)$r['item_id']]=$r['t'];
        return $map;
    }

    /** "all" (ou vazio) = todas as empresas juntas; senão o id de uma empresa. */
    public static function companyIds(string $param): array
    {
        $all=array_map('intval',Database::connection()->query('SELECT id FROM companies ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
        if($param===''||$param==='all')return $all;
        if(!ctype_digit($param)||!in_array((int)$param,$all,true)) throw new InvalidArgumentException('Empresa inválida.');
        return [(int)$param];
    }

    /** Empresas com o ML conectado (as que a sincronização percorre). */
    public static function connectedCompanies(): array
    {
        return array_values(array_map(static fn($c)=>$c['id'],array_filter(self::companies(),static fn($c)=>$c['connected'])));
    }

    /** Filtro SQL por empresa; os ids já vêm validados por companyIds() (inteiros). */
    private static function inCompanies(array $ids, string $column): string
    {
        return $column.' IN ('.implode(',',array_map('intval',$ids?:[0])).')';
    }

    private static function anyConnected(array $companies): bool
    {
        foreach($companies as $c) if(TokenStore::get('mercadolivre:'.$c)) return true;
        return false;
    }

    /** Data da última sincronização das empresas escolhidas (a mais antiga, para não dar falsa impressão de atualizado). */
    private static function syncedAt(string $key, array $companies): ?string
    {
        $values=array_filter(array_map(static fn($c)=>self::setting($key.':'.$c),$companies));
        return $values?min($values):null;
    }

    /** Associação automática anúncio → produto pelo SKU (produto da mesma empresa ou das duas), só em anúncio que ninguém associou na tela. */
    public static function autoAssociateListings(): int
    {
        return (int)Database::connection()->exec("UPDATE ml_listings l JOIN hub_products p ON LOWER(TRIM(p.sku))=LOWER(TRIM(l.sku)) AND (p.company_id IS NULL OR p.company_id=l.company_id)
            SET l.product_id=p.id,l.link_source='auto' WHERE l.link_source IS NULL AND l.product_id IS NULL AND l.sku IS NOT NULL AND TRIM(l.sku)<>''");
    }

    /**
     * Produtos do anúncio escolhidos na tela, cada um com as unidades que saem em cada venda: um produto, ou vários num kit. Lista vazia desassocia.
     * O primeiro fica em ml_listings.product_id (como a associação pelo SKU); os demais do kit em ml_listing_components.
     * @param list<array{product_id:int,units:float}> $parts
     */
    public static function associateListing(string $itemId, string $variationId, array $parts): void
    {
        if(count($parts)>20) throw new InvalidArgumentException('Um kit pode ter até 20 produtos.');
        $db=Database::connection();
        $s=$db->prepare('SELECT company_id FROM ml_listings WHERE item_id=? AND variation_id=?');$s->execute([$itemId,$variationId]);
        $listingCompany=$s->fetchColumn();
        if($listingCompany===false) throw new InvalidArgumentException('Anúncio não encontrado.');
        $seen=[];
        foreach($parts as $p){
            if(!is_finite($p['units'])||$p['units']<=0||$p['units']>1000) throw new InvalidArgumentException('Informe de 1 a 1000 unidades por venda.');
            if(isset($seen[$p['product_id']])) throw new InvalidArgumentException('O mesmo produto está duas vezes no kit: some as unidades numa linha só.');
            $seen[$p['product_id']]=true;
            $s=$db->prepare('SELECT company_id FROM hub_products WHERE id=?');$s->execute([$p['product_id']]);$productCompany=$s->fetchColumn();
            if($productCompany===false) throw new InvalidArgumentException('Produto não encontrado.');
            if($productCompany!==null&&(int)$productCompany!==(int)$listingCompany) throw new InvalidArgumentException('Esse produto é de outra empresa.');
        }
        $db->beginTransaction();
        try{
            $db->prepare("UPDATE ml_listings SET product_id=?,units_per_sale=?,link_source='manual' WHERE item_id=? AND variation_id=?")->execute([$parts[0]['product_id']??null,$parts[0]['units']??1,$itemId,$variationId]);
            $db->prepare('DELETE FROM ml_listing_components WHERE item_id=? AND variation_id=?')->execute([$itemId,$variationId]);
            $add=$db->prepare('INSERT INTO ml_listing_components(item_id,variation_id,product_id,units) VALUES(?,?,?,?)');
            foreach(array_slice($parts,1) as $p)$add->execute([$itemId,$variationId,$p['product_id'],$p['units']]);
            $db->commit();
        }catch(Throwable $e){$db->rollBack();throw $e;}
    }

    /**
     * Produtos de cada anúncio ("item_id|variation_id" => lista), o principal primeiro e depois os demais do kit, cada um com custo (custo + custo extra),
     * unidades por venda e as marcações de imposto. Anúncio sem produto não aparece.
     */
    private static function listingParts(): array
    {
        $db=Database::connection();$products=[];$parts=[];
        foreach($db->query('SELECT id,sku,title,cost,extra_cost,monofasico,icms FROM hub_products') as $p)
            $products[(int)$p['id']]=['product_id'=>(string)$p['id'],'name'=>$p['title'],'sku'=>$p['sku'],'cost'=>(float)$p['cost']+(float)$p['extra_cost'],'purchase_cost'=>(float)$p['cost'],'operational_cost'=>(float)$p['extra_cost'],'monofasico'=>(bool)$p['monofasico'],'icms'=>(bool)$p['icms']];
        foreach($db->query('SELECT item_id,variation_id,product_id,units_per_sale units,0 kit FROM ml_listings WHERE product_id IS NOT NULL
            UNION ALL SELECT item_id,variation_id,product_id,units,1 kit FROM ml_listing_components ORDER BY kit,product_id') as $r)
            if(isset($products[(int)$r['product_id']]))$parts[$r['item_id'].'|'.$r['variation_id']][]=$products[(int)$r['product_id']]+['units'=>(float)$r['units']];
        return $parts;
    }

    /** Custo de uma venda do anúncio: soma de custo × unidades dos produtos; null se algum produto está sem custo. */
    private static function saleCost(array $parts): ?float
    {
        foreach($parts as $p) if($p['cost']<=0) return null;
        return $parts?round(array_sum(array_map(static fn($p)=>$p['cost']*$p['units'],$parts)),2):null;
    }

    /** Produtos das empresas escolhidas (os "das duas" sempre aparecem), com quantos anúncios estão associados. */
    public static function hubProducts(array $companies): array
    {
        $rows=Database::connection()->query('SELECT p.id,p.company_id,p.sku,p.title,p.cost,p.extra_cost,p.monofasico,p.icms,
            (SELECT COUNT(*) FROM ml_listings l WHERE l.product_id=p.id)+(SELECT COUNT(*) FROM ml_listing_components k WHERE k.product_id=p.id) listings FROM hub_products p
            WHERE p.company_id IS NULL OR '.self::inCompanies($companies,'p.company_id').' ORDER BY p.title')->fetchAll();
        $history=self::costHistory();
        return array_map(static fn($r)=>['id'=>(int)$r['id'],'company_id'=>$r['company_id']===null?null:(int)$r['company_id'],'sku'=>$r['sku'],'title'=>$r['title'],'cost'=>(float)$r['cost'],'extra_cost'=>(float)$r['extra_cost'],
            'monofasico'=>(bool)$r['monofasico'],'icms'=>(bool)$r['icms'],'listings'=>(int)$r['listings'],'cost_history'=>$history[(string)$r['id']]??[]],$rows);
    }

    /** Vigência do custo por product_id, em ordem de data (formato do Profit::mlSales). */
    private static function costHistory(): array
    {
        $history=[];
        foreach(Database::connection()->query('SELECT product_id,valid_from,cost,extra_cost FROM hub_product_costs ORDER BY product_id,valid_from') as $h)
            $history[(string)$h['product_id']][]=['from'=>(string)$h['valid_from'],'purchase_cost'=>(float)$h['cost'],'operational_cost'=>(float)$h['extra_cost']];
        return $history;
    }

    /** Primeiro dia do histórico: o custo gravado com essa data vale para todas as vendas anteriores à mudança seguinte. */
    private const COST_EPOCH='2000-01-01';

    /**
     * Grava o custo a partir de $from (null = corrige todas as vendas, apagando o histórico). Na primeira mudança, o custo anterior
     * fica valendo para as vendas de antes. Custo igual ao vigente na data não cria linha. Depois, o produto guarda o custo vigente hoje.
     */
    private static function recordCost(int $id, float $cost, float $extra, ?string $from): void
    {
        $db=Database::connection();
        if($from===null){$db->prepare('DELETE FROM hub_product_costs WHERE product_id=?')->execute([$id]);$from=self::COST_EPOCH;}
        else{
            $history=self::costHistory()[(string)$id]??[];
            if(!$history){
                $s=$db->prepare('SELECT cost,extra_cost FROM hub_products WHERE id=?');$s->execute([$id]);$old=$s->fetch();
                if((float)$old['cost']===$cost&&(float)$old['extra_cost']===$extra) return;
                $db->prepare('INSERT INTO hub_product_costs(product_id,valid_from,cost,extra_cost) VALUES(?,?,?,?)')->execute([$id,self::COST_EPOCH,$old['cost'],$old['extra_cost']]);
            }else{
                $now=Profit::costOn($history,$from);
                if($now['purchase_cost']===$cost&&$now['operational_cost']===$extra) return;
            }
        }
        $db->prepare('INSERT INTO hub_product_costs(product_id,valid_from,cost,extra_cost) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE cost=VALUES(cost),extra_cost=VALUES(extra_cost)')->execute([$id,$from,$cost,$extra]);
        $today=Profit::costOn(self::costHistory()[(string)$id],date('Y-m-d'));
        $db->prepare('UPDATE hub_products SET cost=?,extra_cost=? WHERE id=?')->execute([$today['purchase_cost'],$today['operational_cost'],$id]);
    }

    public static function searchHubProducts(string $query, array $companies): array
    {
        $like='%'.addcslashes(trim($query),'%_\\').'%';
        $s=Database::connection()->prepare('SELECT id,company_id,sku,title,cost,extra_cost FROM hub_products WHERE (company_id IS NULL OR '.self::inCompanies($companies,'company_id').') AND (title LIKE ? OR sku LIKE ?) ORDER BY title LIMIT 20');$s->execute([$like,$like]);
        return array_map(static fn($r)=>['id'=>(int)$r['id'],'company_id'=>$r['company_id']===null?null:(int)$r['company_id'],'sku'=>$r['sku'],'title'=>$r['title'],'cost'=>(float)$r['cost'],'extra_cost'=>(float)$r['extra_cost']],$s->fetchAll());
    }

    /**
     * Cria (id null) ou altera um produto. Empresa null = das duas. Custo e custo extra são por unidade; monofásico e ICMS valem no Lucro Real.
     * Na alteração, o custo vale a partir de $costFrom (Y-m-d, padrão hoje) e as vendas anteriores mantêm o custo antigo; $fixPast corrige todas.
     */
    public static function saveHubProduct(?int $id, ?int $company, string $sku, string $title, float $cost, float $extra, bool $monofasico, bool $icms, ?string $costFrom = null, bool $fixPast = false): int
    {
        $sku=trim($sku);$title=trim($title);$costFrom??=date('Y-m-d');
        if($company!==null) self::companyIds((string)$company);
        if($title===''||mb_strlen($title)>255) throw new InvalidArgumentException('Informe o nome do produto.');
        if(mb_strlen($sku)>150) throw new InvalidArgumentException('SKU muito longo.');
        foreach([$cost,$extra] as $v) if(!is_finite($v)||$v<0||$v>1000000) throw new InvalidArgumentException('Custo inválido.');
        $d=DateTimeImmutable::createFromFormat('!Y-m-d',$costFrom);
        if(!$d||$d->format('Y-m-d')!==$costFrom||$costFrom<self::COST_EPOCH) throw new InvalidArgumentException('Data de vigência do custo inválida.');
        $db=Database::connection();$cost=round($cost,2);$extra=round($extra,2);
        // O mesmo SKU pode existir em empresas diferentes; produto das duas não repete o SKU de nenhum outro (o anúncio não saberia qual custo usar).
        if($sku!==''){$s=$db->prepare('SELECT COUNT(*) FROM hub_products WHERE sku=? AND id<>? AND (company_id IS NULL OR ? IS NULL OR company_id=?)');$s->execute([$sku,$id??0,$company,$company]);
            if((int)$s->fetchColumn()>0) throw new InvalidArgumentException($company===null?'Esse SKU já está em um produto de uma das empresas: um produto das duas empresas não pode repetir o SKU.':'Já existe um produto com esse SKU nessa empresa (ou cadastrado para as duas).');}
        try{
            if($id===null){$db->prepare('INSERT INTO hub_products(company_id,sku,title,cost,extra_cost,monofasico,icms) VALUES(?,?,?,?,?,?,?)')->execute([$company,$sku!==''?$sku:null,$title,$cost,$extra,(int)$monofasico,(int)$icms]);return (int)$db->lastInsertId();}
            $s=$db->prepare('SELECT 1 FROM hub_products WHERE id=?');$s->execute([$id]);if(!$s->fetchColumn()) throw new InvalidArgumentException('Produto não encontrado.');
            if($company!==null){$s=$db->prepare('SELECT COUNT(*) FROM ml_listings l WHERE l.company_id<>? AND (l.product_id=? OR EXISTS(SELECT 1 FROM ml_listing_components k WHERE k.item_id=l.item_id AND k.variation_id=l.variation_id AND k.product_id=?))');$s->execute([$company,$id,$id]);
                if((int)$s->fetchColumn()>0) throw new InvalidArgumentException('Há anúncios da outra empresa associados a este produto: desassocie antes ou deixe o produto para as duas empresas.');}
            $db->beginTransaction();
            try{
                $db->prepare('UPDATE hub_products SET company_id=?,sku=?,title=?,monofasico=?,icms=? WHERE id=?')->execute([$company,$sku!==''?$sku:null,$title,(int)$monofasico,(int)$icms,$id]);
                self::recordCost($id,$cost,$extra,$fixPast?null:$costFrom);
                $db->commit();
            }catch(Throwable $e){$db->rollBack();throw $e;}
            return $id;
        }catch(PDOException $e){if($e->getCode()==='23000') throw new InvalidArgumentException('Já existe um produto com esse SKU nessa empresa.');throw $e;}
    }

    /** Anúncios do ML das empresas escolhidas, com o produto associado, o custo de cada venda e o que vendeu nos últimos 30 dias. */
    public static function mlListings(array $companies): array
    {
        $db=Database::connection();
        $rows=$db->query("SELECT l.company_id,l.item_id,l.variation_id,l.title,l.sku,l.price,l.available_quantity,l.status,l.listing_type,l.logistic_type,l.catalog_listing,l.permalink,l.thumbnail,l.promotion_json,l.product_id,l.units_per_sale,l.link_source,
            p.title product_name,p.sku product_sku,p.cost product_cost,p.extra_cost product_extra
            FROM ml_listings l LEFT JOIN hub_products p ON p.id=l.product_id WHERE ".self::inCompanies($companies,'l.company_id'))->fetchAll();
        $sold=[];
        foreach($db->query("SELECT items_json FROM ml_orders WHERE COALESCE(status,'')<>'cancelled' AND sold_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) AND ".self::inCompanies($companies,'company_id'))->fetchAll(PDO::FETCH_COLUMN) as $json){
            foreach(json_decode((string)$json,true)?:[] as $i){
                $k=$i['item_id'].'|'.($i['variation_id']??'');
                $sold[$k]['units']=($sold[$k]['units']??0)+(float)$i['qty'];$sold[$k]['revenue']=($sold[$k]['revenue']??0)+(float)$i['qty']*(float)$i['unit_price'];
                $sold[$k]['fee']=($sold[$k]['fee']??0)+(float)$i['qty']*(float)($i['sale_fee']??0);
            }
        }
        $parts=self::listingParts();$now=time();
        foreach($rows as &$r){
            $r['promo']=ListingPromotion::current($r['promotion_json'],$now);unset($r['promotion_json']);
            $k=$r['item_id'].'|'.$r['variation_id'];
            $r['company_id']=(int)$r['company_id'];$r['product_id']=$r['product_id']===null?null:(int)$r['product_id'];$r['units_per_sale']=(float)$r['units_per_sale'];
            $r['price']=$r['price']===null?null:(float)$r['price'];$r['product_cost']=$r['product_cost']===null?null:(float)$r['product_cost'];$r['product_extra']=$r['product_extra']===null?null:(float)$r['product_extra'];
            // Produtos do anúncio para a tela (mais de um = kit com produtos diferentes) e o custo de cada venda somando todos.
            $r['components']=array_map(static fn($p)=>['product_id'=>(int)$p['product_id'],'name'=>$p['name'],'sku'=>$p['sku'],'cost'=>$p['cost'],'purchase_cost'=>$p['purchase_cost'],'operational_cost'=>$p['operational_cost'],'units'=>$p['units'],'monofasico'=>(bool)($p['monofasico']??false),'icms'=>(bool)($p['icms']??true)],$parts[$k]??[]);
            $r['sale_cost']=self::saleCost($parts[$k]??[]);
            $r['sale_purchase_cost']=$r['components']?round(array_sum(array_map(static fn($p)=>$p['purchase_cost']*$p['units'],$r['components'])),2):null;
            $r['sale_operational_cost']=$r['components']?round(array_sum(array_map(static fn($p)=>$p['operational_cost']*$p['units'],$r['components'])),2):null;
            $r['sold_30d']=$sold[$k]['units']??0;$r['revenue_30d']=round($sold[$k]['revenue']??0,2);
            // Tarifa média cobrada nas vendas do anúncio (% do preço): a calculadora começa por ela.
            $r['fee_rate_30d']=$r['revenue_30d']>0?round($sold[$k]['fee']/$sold[$k]['revenue']*100,2):null;
        }
        unset($r);
        usort($rows,static fn($a,$b)=>[$b['revenue_30d'],$a['title']]<=>[$a['revenue_30d'],$b['title']]);
        $linked=count(array_filter($rows,static fn($r)=>$r['product_id']!==null));
        return ['items'=>$rows,'photos_missing'=>count(array_filter($rows,static fn($r)=>empty($r['thumbnail']))),'totals'=>['listings'=>count($rows),'linked'=>$linked,'unlinked'=>count($rows)-$linked,'without_cost'=>count(array_filter($rows,static fn($r)=>$r['sale_cost']===null)),
                'promo'=>count(array_filter($rows,static fn($r)=>$r['promo']!==null))],'promos_synced_at'=>self::syncedAt('ml_promos_synced_at',$companies),
            'listings_synced_at'=>self::syncedAt('ml_listings_synced_at',$companies),'ml_connected'=>self::anyConnected($companies)];
    }

    /** Repasses das vendas do ML no período (pela data da venda): o que já foi liberado e o que ainda vai liberar. */
    public static function mlReceivables(string $from, string $to, array $companies): array
    {
        self::flowRange('mercadolivre',$from,$to);
        $db=Database::connection();
        $stmt=$db->prepare("SELECT r.provider,r.company_id,r.payment_id,r.order_id,r.approved_at,r.expected_release_at,r.released_at,r.gross_amount,r.fees_amount,r.net_amount,r.release_status,r.raw_json,r.reconciliation_status,o.buyer,o.pack_id,o.items_json,o.sold_at,s.status shipment_status,s.estimated_delivery
            FROM marketplace_receivables r LEFT JOIN ml_orders o ON o.order_id=r.order_id LEFT JOIN ml_shipments s ON s.shipment_id=o.shipment_id
            WHERE r.provider IN ('mercadolivre','mercadopago_shipping') AND ".self::inCompanies($companies,'r.company_id')." AND COALESCE(o.sold_at,r.approved_at)>=? AND COALESCE(o.sold_at,r.approved_at)<DATE_ADD(?,INTERVAL 1 DAY)
            ORDER BY COALESCE(o.sold_at,r.approved_at) DESC LIMIT 5000");
        $stmt->execute([$from,$to]);
        $adjustments=MpAccountReports::adjustments($companies);
        $thumbs=self::thumbnails($companies);
        $items=[];$t=['released'=>0.0,'released_count'=>0,'pending'=>0.0,'pending_count'=>0,'cancelled_count'=>0,'gross'=>0.0,'fees'=>0.0,'deductions'=>0.0,'unconfirmed_count'=>0,'shipping_released'=>0.0,'shipping_pending'=>0.0,'shipping_count'=>0,'report_adjustment'=>0.0,'report_adjustment_count'=>0];
        foreach($stmt->fetchAll() as $r){
            $r=array_merge($r,$adjustments[$r['company_id'].':'.$r['payment_id']]??[]);
            $display=PaymentDisplay::amounts($r);
            $status=$display['status'];
            $net=$display['net'];
            $items[]=['company_id'=>(int)$r['company_id'],'payment_id'=>$r['payment_id'],'order_id'=>$r['order_id'],'ref'=>$r['pack_id']?:$r['order_id'],'sold_at'=>$r['sold_at']??$r['approved_at'],'buyer'=>$r['buyer'],
                'items'=>array_map(static fn($i)=>$i['title']??'',$orderItems=json_decode((string)$r['items_json'],true)?:[]),'thumbnail'=>$thumbs[(string)($orderItems[0]['item_id']??'')]??null,'gross'=>$display['gross'],'fees'=>(float)$r['fees_amount'],'deductions'=>$display['deductions'],'net'=>$net,'net_confirmed'=>$display['net_confirmed'],'api_net'=>$display['api_net'],'net_source'=>$display['net_source'],'report_adjustment'=>$display['report_adjustment'],'report_entry_id'=>$display['report_entry_id'],
                'release_at'=>$r['released_at']??$r['expected_release_at'],'status'=>$status,
                // Antes da entrega a data do Mercado Pago é provisória: a tela mostra a entrega prevista.
                'awaiting_delivery'=>$status==='pending'&&PaymentDisplay::awaitingDelivery($r),'delivery_eta'=>$r['estimated_delivery']];
            $last=array_key_last($items);
            $items[$last]['kind']=$r['provider']==='mercadopago_shipping'?'freight_credit':'sale';
            if($r['provider']==='mercadopago_shipping'){
                $items[$last]['items']=['Crédito de frete'];
                $items[$last]['buyer']='Mercado Pago';
                $items[$last]['ref']=$r['order_id']?:$r['payment_id'];
                $items[$last]['thumbnail']=null;
            }
            if($status==='cancelled'){$t['cancelled_count']++;continue;}
            $t['gross']+=$display['gross'];
            if(!$display['net_confirmed']){$t['unconfirmed_count']++;continue;}
            $t[$status]+=$net;$t[$status.'_count']++;$t['fees']+=(float)$r['fees_amount'];$t['deductions']+=$display['deductions'];
            if(abs((float)$display['report_adjustment'])>.005){$t['report_adjustment']+=$display['report_adjustment'];$t['report_adjustment_count']++;}
            if($r['provider']==='mercadopago_shipping'){$t['shipping_'.$status]+=$net;$t['shipping_count']++;}
        }
        // A liberar de todas as vendas (não só do período) e o que libera nos próximos 7 dias.
        $pendingRows=$db->query("SELECT r.provider,r.company_id,r.payment_id,r.gross_amount,r.net_amount,r.release_status,r.reconciliation_status,r.expected_release_at,r.raw_json,s.status shipment_status
            FROM marketplace_receivables r LEFT JOIN ml_orders o ON o.order_id=r.order_id LEFT JOIN ml_shipments s ON s.shipment_id=o.shipment_id
            WHERE r.provider IN ('mercadolivre','mercadopago_shipping') AND (r.reconciliation_status IN ('expected','divergent') OR r.release_status IS NULL OR r.release_status<>'released') AND ".self::inCompanies($companies,'r.company_id'))->fetchAll();
        foreach($pendingRows as &$pendingRow)$pendingRow=array_merge($pendingRow,$adjustments[$pendingRow['company_id'].':'.$pendingRow['payment_id']]??[]);unset($pendingRow);
        $today=new DateTimeImmutable('today',new DateTimeZone('America/Sao_Paulo'));
        $all=PaymentDisplay::pending($pendingRows,$today);
        $shipping=PaymentDisplay::pending(array_values(array_filter($pendingRows,static fn($r)=>$r['provider']==='mercadopago_shipping')),$today);
        $all['shipping_amount']=$shipping['amount'];$all['shipping_count']=$shipping['count'];
        foreach(['released','pending','gross','fees','deductions','shipping_released','shipping_pending','report_adjustment'] as $k)$t[$k]=round($t[$k],2);
        return ['from'=>$from,'to'=>$to,'items'=>$items,'totals'=>$t,
            'pending_all'=>$all,'bank_balance'=>MpBankReports::summary($companies),
            'ml_connected'=>self::anyConnected($companies),'ml_orders_synced_at'=>self::syncedAt('ml_orders_synced_at',$companies)];
    }

    /** Estoque no Full pelos anúncios Full do ML: unidades, custo parado em estoque e valor de venda previsto. */
    public static function fullInventory(array $companies): array
    {
        // shortcut: usa available_quantity do anúncio Full (estoque do Full) — trocar pela API de inventário do Full se precisar de "em processamento".
        $rows=Database::connection()->query("SELECT l.company_id,l.item_id,l.variation_id,l.title,l.sku,l.price,l.available_quantity,l.thumbnail,l.promotion_json,l.permalink,l.status,l.full_alert,p.title product_name
            FROM ml_listings l LEFT JOIN hub_products p ON p.id=l.product_id WHERE l.logistic_type='fulfillment' AND COALESCE(l.status,'')<>'closed' AND ".self::inCompanies($companies,'l.company_id')." ORDER BY l.available_quantity DESC,l.title")->fetchAll();
        $items=[];$t=['listings'=>0,'units'=>0,'stock_cost'=>0.0,'stock_purchase_cost'=>0.0,'stock_operational_cost'=>0.0,'sale_value'=>0.0,'without_cost'=>0];$parts=self::listingParts();
        foreach($rows as $r){
            $qty=max(0,(int)$r['available_quantity']);$price=$r['price']===null?null:(float)$r['price'];
            $unit=self::saleCost($parts[$r['item_id'].'|'.$r['variation_id']]??[]);
            $components=$parts[$r['item_id'].'|'.$r['variation_id']]??[];
            $purchase=$components?array_sum(array_map(static fn($p)=>$p['purchase_cost']*$p['units'],$components)):null;
            $operational=$components?array_sum(array_map(static fn($p)=>$p['operational_cost']*$p['units'],$components)):null;
            $items[]=['company_id'=>(int)$r['company_id'],'item_id'=>$r['item_id'],'variation_id'=>$r['variation_id'],'title'=>$r['title'],'sku'=>$r['sku'],'thumbnail'=>$r['thumbnail'],'permalink'=>$r['permalink'],'status'=>$r['status'],'promo'=>ListingPromotion::current($r['promotion_json'],time()),'product_name'=>$r['product_name'],
                'price'=>$price,'available'=>$qty,'alert'=>$r['full_alert']===null?null:(int)$r['full_alert'],'unit_cost'=>$unit===null?null:round($unit,2),'unit_purchase_cost'=>$purchase===null?null:round($purchase,2),'unit_operational_cost'=>$operational===null?null:round($operational,2),
                'stock_purchase_cost'=>$purchase===null?null:round($qty*$purchase,2),'stock_operational_cost'=>$operational===null?null:round($qty*$operational,2),'stock_cost'=>$unit===null?null:round($qty*$unit,2),'sale_value'=>$price===null?null:round($qty*$price,2)];
            $t['listings']++;$t['units']+=$qty;$t['stock_cost']+=$unit===null?0:$qty*$unit;$t['sale_value']+=$price===null?0:$qty*$price;if($unit===null)$t['without_cost']++;
            $t['stock_purchase_cost']+=$purchase===null?0:$qty*$purchase;$t['stock_operational_cost']+=$operational===null?0:$qty*$operational;
        }
        foreach(['stock_cost','stock_purchase_cost','stock_operational_cost','sale_value'] as $key)$t[$key]=round($t[$key],2);
        return ['items'=>$items,'totals'=>$t,'listings_synced_at'=>self::syncedAt('ml_listings_synced_at',$companies),'ml_connected'=>self::anyConnected($companies)];
    }

    /** DRE simplificado do mês: resultado das vendas do ML menos as despesas operacionais lançadas, das empresas escolhidas. */
    public static function dre(string $month, array $companies): array
    {
        if(!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$month)) throw new InvalidArgumentException('Mês inválido.');
        $from=$month.'-01';$to=date('Y-m-t',strtotime($from));
        $profit=self::profit($from,$to,$companies);
        $s=Database::connection()->prepare('SELECT id,company_id,spent_on,category,description,amount FROM operating_expenses WHERE spent_on BETWEEN ? AND ? AND '.self::inCompanies($companies,'company_id').' ORDER BY spent_on DESC,id DESC');$s->execute([$from,$to]);
        $expenses=array_map(static fn($r)=>['id'=>(int)$r['id'],'company_id'=>(int)$r['company_id'],'date'=>$r['spent_on'],'category'=>$r['category'],'description'=>$r['description'],'amount'=>(float)$r['amount']],$s->fetchAll());
        return ['month'=>$month,'ml_connected'=>$profit['ml_connected'],'missing_cost_products'=>(int)($profit['totals']['missing_cost_products']??0),
            'lines'=>Profit::dre($profit['totals'],$expenses),'expenses'=>$expenses];
    }

    public static function addExpense(int $company, string $date, string $category, string $description, float $amount): void
    {
        self::companyIds((string)$company);
        $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        if(!$d||$d->format('Y-m-d')!==$date) throw new InvalidArgumentException('Data inválida.');
        $category=trim($category);$description=trim($description);
        if($category===''||mb_strlen($category)>80) throw new InvalidArgumentException('Informe a categoria.');
        if(mb_strlen($description)>255) throw new InvalidArgumentException('Descrição muito longa.');
        if(!is_finite($amount)||$amount<=0||$amount>10000000) throw new InvalidArgumentException('Informe um valor maior que zero.');
        Database::connection()->prepare('INSERT INTO operating_expenses(company_id,spent_on,category,description,amount) VALUES(?,?,?,?,?)')->execute([$company,$date,$category,$description!==''?$description:null,round($amount,2)]);
    }

    /** Lucro das vendas do ML no período, das empresas escolhidas: cada empresa com os seus anúncios, produtos e alíquota de imposto. */
    public static function profit(string $from, string $to, array $companies): array
    {
        self::flowRange('all',$from,$to);
        $db=Database::connection();
        $stmt=$db->prepare('SELECT company_id,order_id,pack_id,shipment_id,status,sold_at,buyer,items_json,tags_json FROM ml_orders WHERE '.self::inCompanies($companies,'company_id').' AND sold_at>=? AND sold_at<DATE_ADD(?,INTERVAL 1 DAY)');
        $stmt->execute([$from,$to]);
        $orders=array_map(static fn($o)=>$o+['items'=>json_decode((string)$o['items_json'],true)?:[],'tags'=>json_decode((string)$o['tags_json'],true)?:[]],$stmt->fetchAll());
        $shipments=[];$ids=array_values(array_unique(array_filter(array_column($orders,'shipment_id'))));
        foreach(array_chunk($ids,500) as $chunk){
            $q=$db->prepare('SELECT shipment_id,logistic_type,seller_cost,buyer_cost FROM ml_shipments WHERE shipment_id IN ('.implode(',',array_fill(0,count($chunk),'?')).')');$q->execute($chunk);
            foreach($q->fetchAll() as $s)$shipments[(string)$s['shipment_id']]=['logistic_type'=>$s['logistic_type'],'seller_cost'=>$s['seller_cost']===null?null:(float)$s['seller_cost'],'buyer_cost'=>$s['buyer_cost']===null?null:(float)$s['buyer_cost']];
        }
        // Produtos do anúncio (um, ou vários num kit, custo + custo extra × unidades por venda); sem associação, o produto com o mesmo SKU da empresa (ou das duas).
        $bySku=[];
        foreach($db->query('SELECT id,company_id,sku,title,cost,extra_cost,monofasico,icms FROM hub_products')->fetchAll() as $p){
            $sku=mb_strtolower(trim((string)$p['sku']));
            if($sku!=='') foreach($companies as $c) if($p['company_id']===null||(int)$p['company_id']===$c)
                $bySku[$c][$sku]=['product_id'=>(string)$p['id'],'name'=>$p['title'],'sku'=>$p['sku'],'cost'=>(float)$p['cost']+(float)$p['extra_cost'],'purchase_cost'=>(float)$p['cost'],'operational_cost'=>(float)$p['extra_cost'],'monofasico'=>(bool)$p['monofasico'],'icms'=>(bool)$p['icms']];
        }
        $links=[];$parts=self::listingParts();
        foreach($db->query("SELECT company_id,item_id,variation_id FROM ml_listings WHERE (product_id IS NOT NULL OR link_source='manual') AND ".self::inCompanies($companies,'company_id'))->fetchAll() as $l){
            $k=$l['item_id'].'|'.$l['variation_id'];
            $links[(int)$l['company_id']][$k]=$parts[$k]??null;
        }
        $sales=[];$taxConfigured=true;$history=self::costHistory();
        foreach($companies as $c){
            $tax=self::taxSettings($c);$taxConfigured=$taxConfigured&&!in_array(null,$tax['tax_regime']==='real'?[$tax['pis_cofins'],$tax['icms']]:[$tax['tax_rate']],true);
            $real=$tax['tax_regime']==='real'?['pis_cofins'=>(float)$tax['pis_cofins'],'icms'=>(float)$tax['icms']]:null;
            $own=array_values(array_filter($orders,static fn($o)=>(int)$o['company_id']===$c));
            foreach(Profit::mlSales($own,$shipments,$links[$c]??[],$bySku[$c]??[],$history) as $sale)$sales[]=$sale+['company_id'=>$c,'tax_rate'=>(float)$tax['tax_rate'],'lucro_real'=>$real];
        }
        $result=Profit::compute($sales,0.0);
        $result['sales']=array_slice($result['sales'],0,3000);
        $thumbs=self::thumbnails($companies);
        foreach($result['sales'] as &$row)$row['thumbnail']=$thumbs[(string)($row['items'][0]['item_id']??'')]??null;
        unset($row);
        foreach($result['products'] as &$row)$row['thumbnail']=$thumbs[(string)($row['item_id']??'')]??null;
        unset($row);
        $tax=count($companies)===1?self::taxSettings($companies[0]):['tax_regime'=>null,'tax_rate'=>null,'pis_cofins'=>null,'icms'=>null];
        return ['from'=>$from,'to'=>$to,'companies'=>$companies,'tax_configured'=>$taxConfigured]+$tax+[
            'ml_connected'=>self::anyConnected($companies),'ml_orders_synced_at'=>self::syncedAt('ml_orders_synced_at',$companies)]+$result;
    }

    /** Apaga o produto; os anúncios associados ficam sem produto (e não voltam a associar sozinhos pelo SKU). Num kit, sai só ele; se era o principal, o kit é desfeito. */
    public static function deleteHubProduct(int $id): void
    {
        $db=Database::connection();$db->beginTransaction();
        try{
            $db->prepare('DELETE k FROM ml_listing_components k JOIN ml_listings l ON l.item_id=k.item_id AND l.variation_id=k.variation_id WHERE l.product_id=?')->execute([$id]);
            $db->prepare('DELETE FROM ml_listing_components WHERE product_id=?')->execute([$id]);
            $db->prepare("UPDATE ml_listings SET product_id=NULL,link_source='manual' WHERE product_id=?")->execute([$id]);
            $db->prepare('DELETE FROM hub_products WHERE id=?')->execute([$id]);
            $db->commit();
        }catch(Throwable $e){$db->rollBack();throw $e;}
    }

    public static function deleteExpense(int $id): void
    {
        Database::connection()->prepare('DELETE FROM operating_expenses WHERE id=?')->execute([$id]);
    }

    /** Número de aviso do estoque Full de um anúncio; null desliga. Mudou o número, pode avisar de novo. */
    public static function setFullAlert(string $itemId, string $variationId, ?int $alert, array $companies): void
    {
        if($alert!==null&&($alert<0||$alert>100000)) throw new InvalidArgumentException('Informe um número de 0 a 100000.');
        $s=Database::connection()->prepare("UPDATE ml_listings SET full_alert=?,full_alerted_at=NULL WHERE item_id=? AND variation_id=? AND logistic_type='fulfillment' AND ".self::inCompanies($companies,'company_id'));
        $s->execute([$alert,$itemId,$variationId]);
        if(!$s->rowCount()&&$alert!==null) throw new InvalidArgumentException('Anúncio Full não encontrado.');
    }

    /** Anúncios Full no número de aviso (ou abaixo) que ainda não avisaram. Antes, libera de novo os que subiram acima do número. */
    public static function fullAlertsDue(): array
    {
        $db=Database::connection();
        $db->exec('UPDATE ml_listings SET full_alerted_at=NULL WHERE full_alerted_at IS NOT NULL AND (full_alert IS NULL OR available_quantity>full_alert)');
        return $db->query("SELECT company_id,item_id,variation_id,title,sku,available_quantity,full_alert FROM ml_listings
            WHERE full_alert IS NOT NULL AND full_alerted_at IS NULL AND available_quantity<=full_alert AND logistic_type='fulfillment' AND COALESCE(status,'')<>'closed' ORDER BY company_id,title")->fetchAll();
    }

    public static function markFullAlert(string $itemId, string $variationId): void
    {
        Database::connection()->prepare('UPDATE ml_listings SET full_alerted_at=NOW() WHERE item_id=? AND variation_id=?')->execute([$itemId,$variationId]);
    }

    public static function setting(string $key): ?string
    {
        $stmt=Database::connection()->prepare('SELECT setting_value FROM settings WHERE setting_key=?');$stmt->execute([$key]);
        $value=$stmt->fetchColumn();return $value===false?null:(string)$value;
    }

    /** ICMS: débito da venda menos crédito da compra; demais regras gerenciais usam alíquotas da empresa. null = não informado. */
    public static function taxSettings(int $company): array
    {
        $num=static fn(string $k)=>($v=self::setting($k.':'.$company))===null?null:(float)$v;
        return ['tax_regime'=>self::setting('tax_regime:'.$company)==='real'?'real':'simples','tax_rate'=>$num('tax_rate'),'pis_cofins'=>$num('tax_pis_cofins'),'icms'=>$num('tax_icms')];
    }

    public static function setSetting(string $key, string $value): void
    {
        Database::connection()->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')->execute([$key,$value]);
    }

    /** Só um processo envia relatórios por vez; a trava cai sozinha no fim da conexão. */
    public static function lockReports(): bool
    {
        return (int)Database::connection()->query("SELECT GET_LOCK('tudoprapet_reports',0)")->fetchColumn()===1;
    }

    /** @return array<string,array{sent:bool,attempts:int}> por número */
    public static function reportSends(string $kind, string $refDate): array
    {
        $stmt=Database::connection()->prepare('SELECT phone,sent,attempts FROM report_sends WHERE kind=? AND ref_date=?');$stmt->execute([$kind,$refDate]);
        $sends=[];
        foreach($stmt->fetchAll() as $r)$sends[(string)$r['phone']]=['sent'=>(bool)$r['sent'],'attempts'=>(int)$r['attempts']];
        return $sends;
    }

    public static function recordReport(string $kind, string $refDate, string $phone, string $name, ?string $error): void
    {
        Database::connection()->prepare('INSERT INTO report_sends(kind,ref_date,phone,name,sent,error,tried_at) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE attempts=attempts+1,name=VALUES(name),sent=VALUES(sent),error=VALUES(error),tried_at=VALUES(tried_at)')
            ->execute([$kind,$refDate,$phone,$name,$error===null?1:0,$error,date('Y-m-d H:i:s')]);
    }

    public static function reportLog(): array
    {
        return array_map(static fn($r)=>['sent'=>(bool)$r['sent']]+$r,Database::connection()->query('SELECT kind,ref_date,phone,name,sent,error,tried_at FROM report_sends ORDER BY tried_at DESC LIMIT 10')->fetchAll());
    }

    public static function queueEvent(string $provider, string $eventKey, ?string $topic, array $payload): bool
    {
        $stmt = Database::connection()->prepare('INSERT IGNORE INTO webhook_events(provider,event_key,topic,payload_json) VALUES(?,?,?,?)');
        $stmt->execute([$provider, $eventKey, $topic, json_encode($payload, JSON_UNESCAPED_UNICODE)]);
        return $stmt->rowCount() > 0;
    }

    private const SOURCES=['all','omie','olist','mercadolivre'];

    /** @return array{0:DateTimeImmutable,1:DateTimeImmutable} */
    private static function flowRange(string $provider, string $from, string $to): array
    {
        if(!in_array($provider,['all','omie','mercadolivre','olist'],true)) throw new InvalidArgumentException('Origem inválida.');
        $start=DateTimeImmutable::createFromFormat('!Y-m-d',$from);
        $end=DateTimeImmutable::createFromFormat('!Y-m-d',$to);
        if(!$start||!$end||$start>$end||$end->diff($start)->days>366) throw new InvalidArgumentException('Período inválido. Use no máximo 366 dias.');
        return [$start,$end];
    }

    /** Marca da última sincronização concluída: o painel só recarrega quando ela muda. */
    public static function syncCursor(): string
    {
        return (string)(Database::connection()->query("SELECT COALESCE(MAX(finished_at),'') FROM sync_runs WHERE status='success'")->fetchColumn());
    }

}

final class SyncLog
{
    public static function run(string $provider, string $trigger, callable $callback): int
    {
        $db=Database::connection();
        $stmt=$db->prepare("INSERT INTO sync_runs(provider,trigger_type,status,started_at) VALUES(?,?,'running',NOW())");
        $stmt->execute([$provider,$trigger]); $id=(int)$db->lastInsertId();
        try {
            $count=(int)$callback();
            $db->prepare("UPDATE sync_runs SET status='success',records_processed=?,finished_at=NOW() WHERE id=?")->execute([$count,$id]);
            return $count;
        } catch (Throwable $e) {
            $db->prepare("UPDATE sync_runs SET status='failed',message=?,finished_at=NOW() WHERE id=?")->execute([substr($e->getMessage(),0,2000),$id]);
            throw $e;
        }
    }
}
