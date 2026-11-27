<?php
declare(strict_types=1);
// A TudoPraPet usa a mesma conta do ML que o robô do CONCILIA. O Hub copia o acesso que o robô mantém renovado
// (roda como root a cada 5 minutos, pelo timer tudoprapet-concilia-token) e nunca renova sozinho: sem refresh token.
require_once dirname(__DIR__).'/bootstrap.php';
$company=(int)Env::get('MELI_RESERVED_COMPANY_ID','0');$user=trim((string)Env::get('MELI_RESERVED_USER_ID',''));
if($company<1||$user===''){fwrite(STDERR,"MELI_RESERVED_COMPANY_ID e MELI_RESERVED_USER_ID não configurados.\n");exit(1);}
HubRepository::companyIds((string)$company);
$config=json_decode((string)@file_get_contents((string)Env::get('CONCILIA_CONFIG','/var/lib/concilia/config.json')),true);
$token=(string)($config['ml_token']??'');$seconds=(int)((float)($config['ml_expires_at']??0)-time());
if(!str_starts_with($token,'APP_USR-')||!str_ends_with($token,'-'.$user)){fwrite(STDERR,"O acesso do CONCILIA não é da conta {$user}: nada copiado.\n");exit(1);}
if($seconds<=60){echo "Acesso do CONCILIA vencendo: aguardando o robô renovar.\n";exit(0);}
TokenStore::save('mercadolivre:'.$company,$token,null,$seconds+120,$user);
echo 'Acesso copiado para a empresa '.$company.', vale por '.intdiv($seconds,60)." min.\n";
