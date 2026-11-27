import base64,hashlib,json,os,subprocess,tempfile
from datetime import datetime,timezone
from pathlib import Path

def release(payload,publish=False):
    root=Path('/var/www/tudoprapet/current')
    files={n:base64.b64decode(v) for n,v in payload['files'].items()}
    for name,expected in payload['expected'].items():
        path=root/name
        if expected is None:
            if path.exists():raise ValueError('Destination exists: '+name)
        elif hashlib.sha256(path.read_bytes()).hexdigest()!=expected:raise ValueError('Source changed: '+name)
    bundle=next(n for n in files if n.endswith('.js'))
    with tempfile.TemporaryDirectory(prefix='tpp-bank-') as d:
        stage=Path(d)
        for name,data in files.items():
            p=stage/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(data)
            if name.endswith('.php'):subprocess.run(['php','-l',str(p)],check=True)
            if name.endswith('.js'):subprocess.run(['node','--check','--input-type=module'],input=data,check=True)
        (stage/'backend/app/MpAccountReports.php').write_bytes((root/'backend/app/MpAccountReports.php').read_bytes())
        for name,data in payload['tests'].items():
            p=stage/'backend/app'/name;p.write_bytes(base64.b64decode(data))
            subprocess.run(['php',str(p)] if name.endswith('.php') else ['node',str(p),str(stage/bundle)],check=True)
        php="<?php require '"+str(stage/'backend/app/MpAccountReports.php')+"';require '"+str(stage/'backend/app/MpBankReports.php')+"';$s=MpBankReports::parse(file_get_contents('/var/www/tudoprapet/backups/mp-bank-balance-20261120/report.csv'),true)['summary'];if(!$s['confirmed'])throw new RuntimeException('Real report balance does not reconcile.');echo json_encode(['official_bank_summary'=>$s]).PHP_EOL;"
        subprocess.run(['php'],input=php.encode(),check=True)
    if not publish:return
    backup=root.parent/'backups'/('bank-balance-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
    backup.mkdir(mode=0o700,parents=True,exist_ok=False)
    for name in files:
        if (root/name).exists():
            p=backup/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes((root/name).read_bytes())
    schema=base64.b64decode(payload['schema']).decode()
    php="<?php require '/var/www/tudoprapet/current/backend/bootstrap.php';foreach(explode(';',base64_decode('"+base64.b64encode(schema.encode()).decode()+"')) as $s)if(trim($s)!=='')Database::connection()->exec($s);"
    subprocess.run(['php'],input=php.encode(),check=True)
    def atomic(path,data):
        fd,temp=tempfile.mkstemp(prefix='.bank-',dir=path.parent)
        try:
            with os.fdopen(fd,'wb') as f:f.write(data)
            os.chmod(temp,0o644);os.replace(temp,path)
        finally:
            if os.path.exists(temp):os.unlink(temp)
    atomic(root/'backend/app/MpBankReports.php',files['backend/app/MpBankReports.php'])
    # Import verified evidence before enabling the UI or enrolling its account for periodic refresh.
    php='''<?php
require '/var/www/tudoprapet/current/backend/bootstrap.php';
require_once '/var/www/tudoprapet/current/backend/app/MpBankReports.php';
$r=json_decode(file_get_contents('/var/www/tudoprapet/backups/mp-bank-balance-20261120/request.json'),true);
$token=TokenStore::get('mercadolivre:1');
if((string)($r['user_id']??'')!==(string)$token['external_user_id']||($r['currency_id']??'')!=='BRL'||!empty($r['is_test']))throw new RuntimeException('Source owner/currency mismatch.');
$utc=static fn($v)=>(new DateTimeImmutable($v))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
$db=Database::connection();$q=$db->prepare("INSERT INTO mp_bank_reports(company_id,provider_task_id,request_key,period_from_utc,period_to_utc,requested_at_utc,status,withdrawals_included,provider_metadata,source_file) VALUES(1,?,?,?,?,?,'pending',1,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)");
$file='reserve-videira-release-manual-2026-11-20-204647.csv';
$q->execute([$r['id'],'initial-'.$r['id'],$utc($r['begin_date']),$utc($r['end_date']),$utc($r['generation_date']),json_encode($r),$file]);
$id=(int)$db->lastInsertId();MpBankReports::import($id,file_get_contents('/var/www/tudoprapet/backups/mp-bank-balance-20261120/report.csv'));
echo json_encode(['imported_bank_report'=>$id,'balance'=>MpBankReports::summary([1])]).PHP_EOL;
'''
    subprocess.run(['php'],input=php.encode(),check=True)
    for name in ['backend/app/Integrations.php','backend/app/Repositories.php',bundle,'dist/index.html']:atomic(root/name,files[name])
    sources=root/'deploy/hub-bank';sources.mkdir(parents=True,exist_ok=True)
    for name,data in payload['sources'].items():atomic(sources/name,base64.b64decode(data))
    (backup/'published.json').write_text(json.dumps({n:hashlib.sha256(v).hexdigest() for n,v in files.items()},indent=2))
    print(json.dumps({'state':'published','backup':str(backup),'bundle':bundle}))

if __name__=='__main__':
    import sys
    here=Path(__file__).resolve().parent;workspace=here.parents[1];stage=workspace/'.local/hub-bank-staged'
    expected=json.loads((stage/'expected.json').read_text())
    tests={p.name:p for p in [here/'bank_report_test.php',here/'bank_component_test.cjs',workspace/'deploy/hub-freight/receivables_test.cjs']}
    payload={'expected':expected,'files':{n:base64.b64encode((stage/n).read_bytes()).decode() for n in expected},
        'tests':{n:base64.b64encode(p.read_bytes()).decode() for n,p in tests.items()},
        'schema':base64.b64encode((here/'schema.sql').read_bytes()).decode(),
        'sources':{p.name:base64.b64encode(p.read_bytes()).decode() for p in here.iterdir() if p.is_file()}}
    code=Path(__file__).read_text(encoding='utf-8').split("\nif __name__=='__main__':",1)[0]
    code=code.encode('ascii','backslashreplace').decode('ascii')
    data=base64.b64encode(json.dumps(payload).encode()).decode()
    output=workspace/'.local/hub-bank-release.py'
    output.write_text(code+'\nrelease(json.loads(base64.b64decode('+repr(data)+')),publish='+str('--publish' in sys.argv)+')\n',encoding='ascii')
    print(output)
