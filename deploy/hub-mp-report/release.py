import base64
from datetime import datetime,timezone
import hashlib
import json
import os
from pathlib import Path
import subprocess
import tempfile

def publish(payload):
    root=Path('/var/www/tudoprapet/current')
    files={name:base64.b64decode(value) for name,value in payload['files'].items()}
    for name,expected in payload['expected'].items():
        path=root/name
        if expected is None:
            if path.exists(): raise ValueError('Destination exists: '+name)
        elif hashlib.sha256(path.read_bytes()).hexdigest()!=expected: raise ValueError('Source changed: '+name)
    with tempfile.TemporaryDirectory(prefix='tpp-mp-reports-') as temporary:
        for name,data in files.items():
            path=Path(temporary)/name;path.parent.mkdir(parents=True,exist_ok=True);path.write_bytes(data)
            subprocess.run(['php','-l',str(path)],check=True)
        test=Path(temporary)/'backend/app/report_test.php';test.write_bytes(base64.b64decode(payload['test']))
        subprocess.run(['php',str(test)],check=True)
    backup=root.parent/'backups'/('mysql-mp-report-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
    backup.mkdir(mode=0o700,parents=True,exist_ok=False)
    for name in files:
        if (root/name).exists():
            target=backup/name;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes((root/name).read_bytes())

    # Additive tables only. No existing payment or accounting records are updated.
    schema=base64.b64decode(payload['schema']).decode()
    seed={
        'screenshot_sha256':payload['screenshot_sha256'],
        'schema':schema,
    }
    seed_data=base64.b64encode(json.dumps(seed).encode()).decode()
    php='''<?php
require '/var/www/tudoprapet/current/backend/bootstrap.php';
$data=json_decode(base64_decode('SEED_DATA'),true);
$db=Database::connection();
foreach(explode(';',$data['schema']) as $statement)if(trim($statement)!=='')$db->exec($statement);
$source=json_decode(file_get_contents('/var/www/tudoprapet/backups/mp-reconciliation-20261120/request.json'),true);
$report=$source['report'];
$utc=static fn($date)=>(new DateTimeImmutable($date))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
$q=$db->prepare("INSERT INTO mp_account_reports(company_id,provider_task_id,period_from_utc,period_to_utc,status,provider_status,provider_metadata) VALUES(1,?,?,?,'pending',?,?) ON DUPLICATE KEY UPDATE provider_metadata=VALUES(provider_metadata)");
$q->execute([$report['id'],$utc($report['begin_date']),$utc($report['end_date']),$report['status'],json_encode($report)]);
$q=$db->prepare("INSERT INTO mp_balance_observations(company_id,metric,amount,currency,observed_at,source_kind,source_label,source_sha256) VALUES(1,'available_for_anticipation','4892.62','BRL','2026-11-20 13:23:03','user_screenshot',?,?) ON DUPLICATE KEY UPDATE source_label=VALUES(source_label)");
$q->execute(['Captura Mercado Pago enviada pelo usuário; horário indicado no nome do arquivo.',$data['screenshot_sha256']]);
echo "MYSQL_REPORT_TABLES_AND_SOURCE_REGISTERED\\n";
'''.replace('SEED_DATA',seed_data)
    subprocess.run(['php'],input=php.encode(),check=True)

    def atomic(path,data):
        fd,temp=tempfile.mkstemp(prefix='.mp-report-',dir=path.parent)
        try:
            with os.fdopen(fd,'wb') as stream:stream.write(data)
            os.chmod(temp,0o644);os.replace(temp,path)
        finally:
            if os.path.exists(temp):os.unlink(temp)
    for name in ['backend/app/MpAccountReports.php','backend/app/Integrations.php','backend/public/index.php']:atomic(root/name,files[name])
    source=root/'deploy/hub-mp-report';source.mkdir(parents=True,exist_ok=True)
    for name,data in payload['sources'].items():atomic(source/name,base64.b64decode(data))
    (backup/'published.json').write_text(json.dumps({name:hashlib.sha256(data).hexdigest() for name,data in files.items()},indent=2))
    print(json.dumps({'state':'published','backup':str(backup)}))

if __name__=='__main__':
    here=Path(__file__).resolve().parent;workspace=here.parents[1];stage=workspace/'.local/hub-mp-report-staged'
    expected=json.loads((stage/'expected.json').read_text())
    screenshot=Path('C:/Users/André Junior/Downloads/Captura de tela 2026-11-20 132303.png')
    payload={'expected':expected,'files':{n:base64.b64encode((stage/n).read_bytes()).decode() for n in expected},
        'schema':base64.b64encode((here/'schema.sql').read_bytes()).decode(),'test':base64.b64encode((here/'report_test.php').read_bytes()).decode(),
        'screenshot_sha256':hashlib.sha256(screenshot.read_bytes()).hexdigest(),
        'sources':{p.name:base64.b64encode(p.read_bytes()).decode() for p in here.iterdir() if p.is_file()}}
    encoded=base64.b64encode(json.dumps(payload).encode()).decode()
    source=Path(__file__).read_text(encoding='utf-8').split("\nif __name__=='__main__':",1)[0]
    source=source.encode('ascii','backslashreplace').decode('ascii')
    output=workspace/'.local/hub-mp-report-release.py';output.write_text(source+f'\npublish(json.loads(base64.b64decode("{encoded}")))\n',encoding='ascii')
    print(str(output))
