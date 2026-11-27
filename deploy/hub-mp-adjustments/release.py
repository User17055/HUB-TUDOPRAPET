import base64
from datetime import datetime,timezone
import hashlib,json,os,subprocess,tempfile
from pathlib import Path

def publish(payload):
    root=Path('/var/www/tudoprapet/current')
    files={n:base64.b64decode(v) for n,v in payload['files'].items()}
    for name,expected in payload['expected'].items():
        path=root/name
        if expected is None:
            if path.exists():raise ValueError('Destination already exists: '+name)
        elif hashlib.sha256(path.read_bytes()).hexdigest()!=expected:raise ValueError('Source changed: '+name)
    bundle=next(n for n in files if n.endswith('.js'))
    with tempfile.TemporaryDirectory(prefix='tpp-mp-adjustments-') as temporary:
        stage=Path(temporary)
        for name,data in files.items():
            path=stage/name;path.parent.mkdir(parents=True,exist_ok=True);path.write_bytes(data)
            if name.endswith('.php'):subprocess.run(['php','-l',str(path)],check=True)
            if name.endswith('.js'):subprocess.run(['node','--check','--input-type=module'],input=data,check=True)
        for name,data in payload['tests'].items():
            path=stage/'backend/app'/name;path.write_bytes(base64.b64decode(data))
            subprocess.run(['php',str(path)] if name.endswith('.php') else ['node',str(path),str(stage/bundle)],check=True)
    backup=root.parent/'backups'/('mp-freight-adjustments-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
    backup.mkdir(mode=0o700,parents=True,exist_ok=False)
    for name in files:
        if (root/name).exists():
            path=backup/name;path.parent.mkdir(parents=True,exist_ok=True);path.write_bytes((root/name).read_bytes())
    schema=base64.b64decode(payload['schema']).decode()
    schema_encoded=base64.b64encode(schema.encode()).decode()
    php="<?php require '/var/www/tudoprapet/current/backend/bootstrap.php';foreach(explode(';',base64_decode('"+schema_encoded+"')) as $s)if(trim($s)!=='')Database::connection()->exec($s);echo 'MYSQL_ADJUSTMENT_TABLE_READY'.PHP_EOL;"
    subprocess.run(['php'],input=php.encode(),check=True)
    def atomic(path,data):
        fd,temp=tempfile.mkstemp(prefix='.mp-adjust-',dir=path.parent)
        try:
            with os.fdopen(fd,'wb') as stream:stream.write(data)
            os.chmod(temp,0o644);os.replace(temp,path)
        finally:
            if os.path.exists(temp):os.unlink(temp)
    for name in ['backend/app/MpAccountReports.php','backend/app/PaymentDisplay.php','backend/app/Repositories.php',bundle,'dist/index.html']:atomic(root/name,files[name])
    source=root/'deploy/hub-mp-adjustments';source.mkdir(parents=True,exist_ok=True)
    for name,data in payload['sources'].items():atomic(source/name,base64.b64decode(data))
    atomic(root/'deploy/hub-data/PaymentDisplay.php',files['backend/app/PaymentDisplay.php'])
    atomic(root/'deploy/hub-mp-report/MpAccountReports.php',files['backend/app/MpAccountReports.php'])
    atomic(root/'deploy/hub-mp-report/schema.sql',schema.encode())
    (backup/'published.json').write_text(json.dumps({n:hashlib.sha256(v).hexdigest() for n,v in files.items()},indent=2))
    # Index verified report differences atomically. Original payment rows stay intact.
    php='''<?php
require '/var/www/tudoprapet/current/backend/bootstrap.php';
$db=Database::connection();$db->beginTransaction();
try{
 $count=MpAccountReports::indexAdjustments(1);MpAccountReports::rebuildSummary(1);
 $expected=['189218299979'=>25.82,'189214606423'=>25.82,'189148544392'=>23.91];
 $map=MpAccountReports::adjustments([1]);
 foreach($map as $key=>$adjustment)if(!array_key_exists((string)$adjustment['payment_id'],$expected))throw new RuntimeException('Unexpected adjustment needs review.');
 foreach($expected as $id=>$net){
  $q=$db->prepare("SELECT * FROM marketplace_receivables WHERE company_id=1 AND payment_id=? AND provider='mercadolivre'");$q->execute([$id]);$r=$q->fetch();
  if(!$r)throw new RuntimeException('Missing verified payment.');
  $r=array_merge($r,$map['1:'.$id]??[]);$view=PaymentDisplay::amounts($r);
  if(abs($view['net']-$net)>.005)throw new RuntimeException('Verified payment does not match its official report.');
 }
 $db->commit();
}catch(Throwable $e){$db->rollBack();throw $e;}
$report=HubRepository::mlReceivables(date('Y-m-01'),date('Y-m-t'),[1]);
echo json_encode(['state'=>'adjustments-applied','at'=>date(DATE_ATOM),'indexed'=>$count,'pending'=>$report['pending_all'],'period_adjustment'=>$report['totals']['report_adjustment']],JSON_UNESCAPED_SLASHES).PHP_EOL;
'''
    subprocess.run(['php'],input=php.encode(),check=True)
    print(json.dumps({'state':'published','backup':str(backup),'bundle':bundle}))

if __name__=='__main__':
    here=Path(__file__).resolve().parent;workspace=here.parents[1];stage=workspace/'.local/hub-mp-adjustment-staged'
    expected=json.loads((stage/'expected.json').read_text())
    tests={
        'payment_display_test.php':workspace/'deploy/hub-data/payment_display_test.php',
        'report_test.php':workspace/'deploy/hub-mp-report/report_test.php',
        'receivables_test.cjs':workspace/'deploy/hub-freight/receivables_test.cjs',
    }
    source_files={p.name:p for p in here.iterdir() if p.is_file()}
    source_files.update({'PaymentDisplay.php':workspace/'deploy/hub-data/PaymentDisplay.php','MpAccountReports.php':workspace/'deploy/hub-mp-report/MpAccountReports.php',**tests})
    payload={'expected':expected,'files':{n:base64.b64encode((stage/n).read_bytes()).decode() for n in expected},
        'tests':{n:base64.b64encode(p.read_bytes()).decode() for n,p in tests.items()},
        'schema':base64.b64encode((workspace/'deploy/hub-mp-report/schema.sql').read_bytes()).decode(),
        'sources':{n:base64.b64encode(p.read_bytes()).decode() for n,p in source_files.items()}}
    encoded=base64.b64encode(json.dumps(payload).encode()).decode()
    source=Path(__file__).read_text(encoding='utf-8').split("\nif __name__=='__main__':",1)[0]
    output=workspace/'.local/hub-mp-adjustments-release.py';output.write_text(source+f'\npublish(json.loads(base64.b64decode("{encoded}")))\n',encoding='ascii')
    print(str(output))
