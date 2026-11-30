"""Guarded release of ICMS debit minus purchase credit, preserving the live UI."""
import base64
import hashlib
from pathlib import Path
import re
import subprocess
import sys

workspace=Path(__file__).resolve().parents[2]
root='/var/www/tudoprapet/current'
expected={
    'backend/app/Profit.php':'0e0d5352de6d924d495d0c81cf0cc5c3def7992f614c3f6f5e0484f4a56569eb',
    'backend/app/Repositories.php':'1d162982e8677b90114771afb89205ef3747f76b7a087a240f682a9253ff3e6f',
    'backend/tests/profit_test.php':'01a05cd4cd0f88fcc1fd061118c9a0666516c029dd67c182080a4e4a01eac80e',
    'backend/tests/icms_test.php':None,
    'dist/index.html':'859b549db29759252c47043fd1ba74328e43e16ee30cfd3cb4a444ea0928e48d',
}
index_bytes=subprocess.check_output(['ssh','-o','BatchMode=yes','vps','cat '+root+'/dist/index.html'])
if hashlib.sha256(index_bytes).hexdigest()!=expected['dist/index.html']:raise ValueError('Production HTML changed.')
index=index_bytes.decode('utf-8')
old_bundle=re.search(r'src="(/assets/index-[^"\s]+\.js)"',index).group(1)
js=subprocess.check_output(['ssh','-o','BatchMode=yes','vps','cat '+root+'/dist'+old_bundle]).decode('utf-8')
if not hashlib.sha256(js.encode()).hexdigest().startswith('5fa25d54b2a1'):raise ValueError('Production bundle changed.')
replacements=[
    ('Venda menos custo dos produtos, tarifas, frete do vendedor e imposto sobre o lucro positivo da venda. A base do imposto é o resultado antes de descontar o próprio imposto. Venda sem lucro tem imposto zero. Sem custo cadastrado, o resultado é uma estimativa incompleta.',
     'Venda menos custo dos produtos, tarifas, frete do vendedor e impostos. No ICMS, o débito da venda é compensado pelo crédito estimado sobre o custo de compra. Tarifas, frete do vendedor e custo extra não reduzem essa diferença. Sem custo cadastrado, lucro e impostos são estimativas incompletas.'),
    ('Regra gerencial do Hub: base = valor dos produtos vendidos menos custo dos produtos, tarifas e frete do vendedor, antes do imposto. Só o resultado positivo gera imposto; prejuízo tem imposto zero. As alíquotas da empresa e as marcações por produto são aplicadas sobre essa base. O lucro, a margem, a Curva ABC e o DRE descontam o valor calculado.',
     'ICMS estimado: valor vendido × alíquota de ICMS menos custo de compra cadastrado × unidades vendidas × a mesma alíquota. O custo extra, as tarifas e o frete do vendedor não entram nessa compensação. Exemplo: venda 150 × 18% = 27; compra 132 × 18% = 23,76; diferença = 3,24. Pressupõe que o custo informado corresponda à base com crédito aproveitável da nota de entrada. As demais alíquotas mantêm a regra gerencial sobre o lucro positivo da venda. Saldo negativo de ICMS representa crédito estimado, sem simular reembolso.'),
    ('Base do cálculo: lucro positivo da venda antes do imposto. Configure as alíquotas de cada empresa.',
     'ICMS: débito da venda − crédito estimado da compra. Configure as alíquotas de cada empresa.'),
    ('O custo da venda soma todos. A base do imposto é o lucro positivo da venda após custos, tarifas e frete do vendedor. Os componentes com resultado positivo dividem essa base conforme sua contribuição.',
     'O ICMS de cada componente compensa o débito sobre sua parte da venda com o crédito estimado sobre seu custo de compra × unidades. Custos extras e tarifas não entram no crédito.'),
    ('Num kit, os componentes com resultado positivo dividem a base do lucro da venda; perdas dos demais reduzem essa base.',
     'No ICMS, o débito da venda é compensado pelo crédito estimado da compra com a mesma alíquota. Num kit, o crédito acompanha o custo de compra e as unidades de cada componente, sem custo extra.'),
    ('`${c.tax_regime===null?`O imposto de cada empresa`:es(c.tax_rate)} sobre o lucro positivo da venda: valor dos produtos menos custo, tarifas e frete do vendedor, antes do imposto. Prejuízo tem imposto zero. O regime (Simples ou Lucro Real) e as alíquotas ficam em Configurações.`',
     'c.tax_regime===null?`Cada empresa usa sua configuração. No ICMS, débito da venda menos crédito estimado da compra; as demais alíquotas mantêm a regra gerencial sobre o lucro positivo. Consulte Configurações.`:`${es(c.tax_rate)} sobre o lucro positivo da venda: valor dos produtos menos custo, tarifas e frete do vendedor, antes do imposto. Prejuízo tem imposto zero nesta regra gerencial. A alíquota fica em Configurações.`'),
]
for before,after in replacements:
    if js.count(before)!=1:raise ValueError('Expected exactly one UI text: '+before)
    js=js.replace(before,after,1)
pattern=r'`Lucro Real: \$\{es\(c\.pis_cofins\)\}.*?Configurações\.`'
hint='`ICMS estimado: débito da venda ${K.format(l.icms_debit||0)} − crédito da compra ${K.format(l.icms_credit||0)} = saldo ${K.format(l.icms_balance||0)}. Usa ${es(c.icms)} na venda e na compra, conforme a marcação de ICMS. O crédito usa o custo de compra cadastrado, sem custo extra, tarifas ou frete do vendedor. PIS + COFINS (${es(c.pis_cofins)}) mantém a regra gerencial sobre o lucro positivo, conforme a marcação de monofásico.`'
js,count=re.subn(pattern,lambda _:hint,js)
if count!=1:raise ValueError('Could not locate the ICMS summary template.')
bundle='/assets/index-icms-credit-'+hashlib.sha256(js.encode()).hexdigest()[:12]+'.js'
outputs={name:(workspace/name).read_bytes() for name in ['backend/app/Repositories.php','backend/app/Profit.php','backend/tests/profit_test.php','backend/tests/icms_test.php']}
outputs['dist'+bundle]=js.encode('utf-8')
outputs['dist/index.html']=index.replace(old_bundle,bundle,1).encode('utf-8')
payload={'expected':expected,'files':{n:base64.b64encode(b).decode() for n,b in outputs.items()},'publish':'--publish' in sys.argv}
remote='payload='+repr(payload)+'\n'+r'''
import base64,hashlib,json,os,shutil,subprocess,tempfile
from pathlib import Path
from datetime import datetime,timezone
root=Path('/var/www/tudoprapet/current')
files={n:base64.b64decode(b) for n,b in payload['files'].items()}
def verify():
    for name,digest in payload['expected'].items():
        dest=root/name
        if digest is None:
            if dest.exists() and dest.read_bytes()!=files[name]:raise RuntimeError('New destination already exists: '+name)
        elif not dest.exists() or hashlib.sha256(dest.read_bytes()).hexdigest()!=digest:raise RuntimeError('Source changed: '+name)
verify()
with tempfile.TemporaryDirectory(prefix='hub-icms-') as tmp:
    stage=Path(tmp)
    for name,data in files.items():
        dest=stage/name;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(data)
        if name.endswith('.php'):subprocess.run(['php','-l',str(dest)],check=True)
        if name.endswith('.js'):subprocess.run(['node','--check','--input-type=module'],input=data,check=True)
    for name in ['profit_test.php','icms_test.php']:
        subprocess.run(['php',str(stage/'backend/tests'/name),str(stage/'backend/app/Profit.php')],check=True)
    shutil.copy2(root/'backend/app/PaymentDisplay.php',stage/'backend/app/PaymentDisplay.php')
    probe=r"""<?php
require $argv[1].'/backend/app/Profit.php';
$root='/var/www/tudoprapet/current';
foreach(['Env','Database','Crypto','Http'] as $c)require_once $root.'/backend/app/'.$c.'.php';
require $argv[1].'/backend/app/Repositories.php';
foreach([$root.'/.env',dirname($root).'/.env','/etc/tudoprapet-hub.env'] as $p)if(is_file($p)){Env::load($p);break;}
date_default_timezone_set('America/Sao_Paulo');
foreach([[1],[2],[1,2]] as $companies){
    $r=HubRepository::profit('2026-11-01','2026-11-30',$companies);
    foreach($r['sales'] as $s){
        if(abs($s['icms_debit']-$s['icms_credit']-$s['icms_balance'])>0.02)throw new RuntimeException('ICMS balance mismatch.');
        if(abs($s['revenue']-$s['cost']-$s['fee']-$s['shipping']-$s['tax']-$s['profit'])>0.03)throw new RuntimeException('Profit equation mismatch.');
    }
    echo json_encode(['companies'=>$companies,'orders_checked'=>count($r['sales']),'state'=>'icms_validated']).PHP_EOL;
}
"""
    (stage/'probe.php').write_text(probe)
    subprocess.run(['php',str(stage/'probe.php'),str(stage)],check=True)
    if payload['publish']:
        verify()
        backup=root.parent/'backups'/('icms-credit-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
        backup.mkdir(mode=0o700,parents=True,exist_ok=False)
        for name in files:
            if (root/name).exists():
                dest=backup/name;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/name,dest)
        def atomic(dest,data):
            stat=dest.stat() if dest.exists() else (root/'backend/tests/profit_test.php').stat()
            fd,temp=tempfile.mkstemp(prefix='.icms-credit-',dir=dest.parent)
            try:
                with os.fdopen(fd,'wb') as out:out.write(data);out.flush();os.fsync(out.fileno())
                os.chmod(temp,stat.st_mode&0o777);os.chown(temp,stat.st_uid,stat.st_gid);os.replace(temp,dest)
            finally:
                if os.path.exists(temp):os.unlink(temp)
        published=[]
        try:
            for name in files:atomic(root/name,files[name]);published.append(name)
        except BaseException:
            for name in reversed(published):
                if (backup/name).exists():atomic(root/name,(backup/name).read_bytes())
            raise
        print(json.dumps({'state':'published','backup':str(backup),'files':list(files)}))
    else:print(json.dumps({'state':'validated','files':list(files)}))
'''
r=subprocess.run(['ssh','-o','BatchMode=yes','-o','ConnectTimeout=15','vps','python3 -'],input=remote.encode(),capture_output=True)
print(r.stdout.decode(errors='replace'));print(r.stderr.decode(errors='replace'));raise SystemExit(r.returncode)
