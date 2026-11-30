"""Stage, check and publish the shared cost breakdown and Dashboard changes."""
import base64
import hashlib
import json
from pathlib import Path
import subprocess
import sys

workspace=Path(__file__).resolve().parents[2]
names=['backend/app/Repositories.php','backend/app/Profit.php','backend/tests/profit_test.php','backend/tests/icms_test.php','tests/dashboard_browser.py']
names += [p.relative_to(workspace).as_posix() for p in (workspace/'dist').rglob('*') if p.is_file()]
files={name:base64.b64encode((workspace/name).read_bytes()).decode() for name in names}
digest=hashlib.sha256(json.dumps(files,sort_keys=True).encode()).hexdigest()
payload={'files':files,'digest':digest,'publish':'--publish' in sys.argv,'expected':{
    'backend/app/Profit.php':'77adadc3cc1eae01210f725e52e516e39a18718fbf037f2e3cb6005003388f4f',
    'backend/app/Repositories.php':'ce7c18f6bc8543bdc63bc1c8ac984a8f998ada7efb4e61d211619bba3b5eecd4',
    'dist/index.html':'da0b8ea55555463c5066ec0c5d59294444449ad1ca5c5f6b661ddab26933ca8d'}}
remote='payload='+repr(payload)+'\n'+r'''
import base64,hashlib,json,os,shutil,subprocess,tempfile
from pathlib import Path
from datetime import datetime,timezone
root=Path('/var/www/tudoprapet/current')
stage=root.parent/'.staging'/('costs-dashboard-'+payload['digest'][:12])
stage.mkdir(parents=True,exist_ok=True,mode=0o700)
files={n:base64.b64decode(b) for n,b in payload['files'].items()}
def verify():
    for name,digest in payload['expected'].items():
        if hashlib.sha256((root/name).read_bytes()).hexdigest()!=digest:raise RuntimeError('Inspected source changed: '+name)
verify()
for name,data in files.items():
    dest=stage/name;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(data)
marker=stage/'validated.json'
if not marker.exists() or json.loads(marker.read_text()).get('digest')!=payload['digest']:
    for name in files:
        if name.endswith('.php'):subprocess.run(['php','-l',str(stage/name)],check=True)
    for name in ['profit_test.php','icms_test.php']:
        subprocess.run(['php',str(stage/'backend/tests'/name),str(stage/'backend/app/Profit.php')],check=True)
    shutil.copy2(root/'backend/app/PaymentDisplay.php',stage/'backend/app/PaymentDisplay.php')
    probe=r"""<?php
require $argv[1].'/backend/app/Profit.php';
$root='/var/www/tudoprapet/current';
foreach(['Env','Database','Crypto','Http'] as $class)require_once $root.'/backend/app/'.$class.'.php';
require $argv[1].'/backend/app/Repositories.php';
foreach([$root.'/.env',dirname($root).'/.env','/etc/tudoprapet-hub.env'] as $p)if(is_file($p)){Env::load($p);break;}
date_default_timezone_set('America/Sao_Paulo');
foreach([[1],[2],[1,2]] as $companies){
    $r=HubRepository::profit('2026-11-01','2026-11-30',$companies);
    foreach(array_merge($r['sales'],$r['products'],[$r['totals']]) as $x){
        if(abs($x['purchase_cost']+$x['operational_cost']-$x['cost'])>0.03)throw new RuntimeException('Cost breakdown mismatch.');
        if($x['operational_cost'] < -0.005)throw new RuntimeException('Negative operational cost.');
        if(abs($x['revenue']-$x['cost']-$x['fee']-$x['shipping']-$x['tax']-$x['profit'])>0.04)throw new RuntimeException('Profit equation mismatch.');
    }
    $list=HubRepository::mlListings($companies);
    foreach($list['items'] as $x)if($x['sale_cost']!==null&&abs($x['sale_purchase_cost']+$x['sale_operational_cost']-$x['sale_cost'])>0.03)throw new RuntimeException('Listing costs mismatch.');
    $full=HubRepository::fullInventory($companies);
    foreach($full['items'] as $x)if($x['unit_cost']!==null&&abs($x['unit_purchase_cost']+$x['unit_operational_cost']-$x['unit_cost'])>0.03)throw new RuntimeException('Full costs mismatch.');
    $dre=HubRepository::dre('2026-11',$companies)['lines'];
    if(abs($dre['purchase_cost']+$dre['operational_cost']-$dre['cost'])>0.03)throw new RuntimeException('DRE costs mismatch.');
    echo json_encode(['companies'=>$companies,'orders_checked'=>count($r['sales']),'listings_checked'=>count($list['items']),'full_listings_checked'=>count($full['items']),'state'=>'cost_breakdown_validated']).PHP_EOL;
}
"""
    (stage/'probe.php').write_text(probe)
    subprocess.run(['php',str(stage/'probe.php'),str(stage)],check=True)
    env=os.environ.copy();env['PLAYWRIGHT_BROWSERS_PATH']='/opt/concilia/browsers';env['PYTHONDONTWRITEBYTECODE']='1'
    subprocess.run(['/opt/concilia/.venv/bin/python',str(stage/'tests/dashboard_browser.py'),str(stage/'dist'),str(stage/'qa')],check=True,env=env)
    marker.write_text(json.dumps({'digest':payload['digest']}))
if payload['publish']:
    verify()
    backup=root.parent/'backups'/('costs-dashboard-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
    backup.mkdir(mode=0o700,parents=True,exist_ok=False)
    publish=[n for n in files if n.startswith('backend/') or n=='dist/index.html' or (n.startswith('dist/assets/index-') and n.endswith(('.js','.css')))]
    publish=[n for n in publish if n!='dist/index.html']+['dist/index.html']
    for name in publish:
        if (root/name).exists():
            dest=backup/name;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/name,dest)
    def atomic(dest,data):
        stat=dest.stat() if dest.exists() else (root/'dist/index.html').stat()
        dest.parent.mkdir(parents=True,exist_ok=True)
        fd,tmp=tempfile.mkstemp(prefix='.costs-dashboard-',dir=dest.parent)
        try:
            with os.fdopen(fd,'wb') as out:out.write(data);out.flush();os.fsync(out.fileno())
            os.chmod(tmp,stat.st_mode&0o777);os.chown(tmp,stat.st_uid,stat.st_gid);os.replace(tmp,dest)
        finally:
            if os.path.exists(tmp):os.unlink(tmp)
    done=[]
    try:
        for name in publish:atomic(root/name,files[name]);done.append(name)
    except BaseException:
        for name in reversed(done):
            if (backup/name).exists():atomic(root/name,(backup/name).read_bytes())
        raise
    print(json.dumps({'state':'published','stage':str(stage),'backup':str(backup),'files':publish}))
else:print(json.dumps({'state':'validated','stage':str(stage)}))
'''
r=subprocess.run(['ssh','-o','BatchMode=yes','-o','ConnectTimeout=15','vps','python3 -'],input=remote.encode(),capture_output=True)
print(r.stdout.decode(errors='replace'));print(r.stderr.decode(errors='replace'));raise SystemExit(r.returncode)
