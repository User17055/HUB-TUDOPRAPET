<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/bootstrap.php';
// Só Mercado Livre, uma conta por empresa. Normal: php bin/sync.php (todas as conectadas).
// Carga de meses anteriores: php bin/sync.php mercadolivre-historico 120 [empresa]. Anúncios na hora: php bin/sync.php mercadolivre-anuncios [empresa].
$command=$argv[1]??'all';
$companies=HubRepository::connectedCompanies();
if(in_array($command,['mercadolivre-historico','mercadolivre-anuncios'],true)){
    $only=$argv[$command==='mercadolivre-historico'?3:2]??null;
    if($only!==null)$companies=array_values(array_intersect($companies,HubRepository::companyIds($only)));
    $ok=true;
    foreach($companies as $c){
        $run=$command==='mercadolivre-historico'?fn()=>MercadoLivre::sync($c,max(1,min(365,(int)($argv[2]??120)))):fn()=>MercadoLivre::syncListings($c,null,null,true)+MercadoLivre::syncPromotions($c,null,true)+HubRepository::autoAssociateListings();
        try{$count=SyncLog::run('mercadolivre:'.$c,'manual',$run);echo "{$command} empresa {$c}: {$count} registros\n";}catch(Throwable $e){$ok=false;fwrite(STDERR,"{$command} empresa {$c}: {$e->getMessage()}\n");}
    }
    if(!$companies)echo "Nenhuma empresa conectada ao Mercado Livre.\n";
    exit($ok?0:1);
}
if($command!=='all'&&$command!=='mercadolivre'){fwrite(STDERR,"Sincronização desconhecida: {$command}\n");exit(1);}
if(!$companies){echo "Nenhuma empresa conectada ao Mercado Livre.\n";exit(0);}
foreach($companies as $c){
    try{$count=SyncLog::run('mercadolivre:'.$c,'scheduled',fn()=>MercadoLivre::sync($c));echo "mercadolivre empresa {$c}: {$count} registros\n";}catch(Throwable $e){fwrite(STDERR,"mercadolivre empresa {$c}: {$e->getMessage()}\n");}
}
if($command==='all')try{if($sent=Reports::run())echo "relatórios enviados: {$sent}\n";}catch(Throwable $e){fwrite(STDERR,"relatórios: {$e->getMessage()}\n");}
