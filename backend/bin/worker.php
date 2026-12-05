<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/bootstrap.php';

function processEvent(array $event): int {
    return match($event['provider']){
        // Aviso do ML ou "Sincronizar tudo": atualiza todas as empresas conectadas.
        'mercadolivre'=>array_sum(array_map(static fn($c)=>SyncLog::run('mercadolivre:'.$c,'webhook',fn()=>MercadoLivre::sync($c)),HubRepository::connectedCompanies())),
        default=>throw new RuntimeException('Provedor de fila desconhecido.')
    };
}

echo "Worker São Francisco Pet iniciado.\n";
$slot=0;
while(true){
    // Relatórios do WhatsApp na hora marcada, sem esperar a sincronização; falhou, tenta de novo em 10 minutos.
    if($slot!==intdiv(time(),600)){$slot=intdiv(time(),600);try{if($sent=Reports::run())echo "relatórios enviados: {$sent}\n";}catch(Throwable $e){error_log("relatórios: {$e->getMessage()}");}
        try{if($sent=Reports::fullAlerts())echo "avisos do Full enviados: {$sent}\n";}catch(Throwable $e){error_log("avisos do Full: {$e->getMessage()}");}}
    $db=Database::connection();$db->beginTransaction();
    $row=$db->query("SELECT * FROM webhook_events WHERE status IN ('queued','failed') AND available_at<=NOW() AND attempts<6 ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED")->fetch();
    if(!$row){$db->commit();sleep(2);continue;}
    $db->prepare("UPDATE webhook_events SET status='processing',attempts=attempts+1 WHERE id=?")->execute([$row['id']]);$db->commit();
    try{processEvent($row);$db->prepare("UPDATE webhook_events SET status='processed',processed_at=NOW(),last_error=NULL WHERE id=?")->execute([$row['id']]);}
    catch(Throwable $e){$wait=min(3600,30*(2**(int)$row['attempts']));$db->prepare("UPDATE webhook_events SET status='failed',available_at=DATE_ADD(NOW(),INTERVAL ? SECOND),last_error=? WHERE id=?")->execute([$wait,substr($e->getMessage(),0,2000),$row['id']]);error_log($e->__toString());}
}
