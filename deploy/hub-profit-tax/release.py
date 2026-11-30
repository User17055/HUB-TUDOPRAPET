"""Validate/publish profit-based tax; preserve the inspected production UI and CSS."""
import base64
import hashlib
import json
from pathlib import Path
import re
import subprocess
import sys

ROOT = '/var/www/tudoprapet/current'
workspace = Path(__file__).resolve().parents[2]


def remote_read(name):
    return subprocess.check_output(['ssh', '-o', 'BatchMode=yes', 'vps', 'cat ' + ROOT + '/' + name])


index_bytes = remote_read('dist/index.html')
if hashlib.sha256(index_bytes).hexdigest() != 'ad8a7927f96a767fd70a0579d5820afe42275e3348e761f9e7659ee1f877e40c':
    raise ValueError('Production HTML changed since inspection.')
index = index_bytes.decode('utf-8')
old_bundle = re.search(r'src="(/assets/index-[^"\s]+\.js)"', index).group(1)
bundle_bytes = remote_read('dist' + old_bundle)
bundle = bundle_bytes.decode('utf-8')

replacements = [
    ('Líquido menos o custo dos produtos (custo + custo extra do cadastro, vezes as unidades vendidas) e menos o imposto sobre a nota. Produto sem custo conta como custo zero.',
     'Venda menos custo dos produtos, tarifas, frete do vendedor e imposto sobre o lucro positivo da venda. A base do imposto é o resultado antes de descontar o próprio imposto. Venda sem lucro tem imposto zero. Sem custo cadastrado, o resultado é uma estimativa incompleta.'),
    ('Simples: uma alíquota fixa sobre o total da nota (produtos + frete pago pelo comprador). Lucro Real: PIS + COFINS (9,25% = PIS 1,65% + COFINS 7,6%, não cumulativo) e ICMS sobre cada produto, conforme as marcações de cada um logo abaixo. O lucro, a margem, a Curva ABC e o DRE descontam esse imposto.',
     'Regra gerencial do Hub: base = valor dos produtos vendidos menos custo dos produtos, tarifas e frete do vendedor, antes do imposto. Só o resultado positivo gera imposto; prejuízo tem imposto zero. As alíquotas da empresa e as marcações por produto são aplicadas sobre essa base. O lucro, a margem, a Curva ABC e o DRE descontam o valor calculado.'),
    (', sobre o valor de cada item + a parte dele no frete pago pelo comprador.',
     ', sobre o lucro positivo da venda após custos, tarifas e frete do vendedor, antes do imposto. Prejuízo tem imposto zero.'),
    ('sobre o total da nota (produtos + frete pago pelo comprador).',
     'sobre o lucro positivo da venda: valor dos produtos menos custo, tarifas e frete do vendedor, antes do imposto. Prejuízo tem imposto zero.'),
    ('Imposto sobre a nota', 'Imposto sobre o lucro'),
    ('O custo conta como zero.', 'O custo conta como zero; lucro e imposto são estimativas incompletas.'),
    ('O custo da venda soma todos; o valor da venda é dividido entre eles pelo custo de cada um, e cada produto paga o seu imposto.',
     'O custo da venda soma todos. A base do imposto é o lucro positivo da venda após custos, tarifas e frete do vendedor. Os componentes com resultado positivo dividem essa base conforme sua contribuição.'),
    ('Num kit, cada produto do anúncio paga o seu imposto sobre a parte dele no valor da venda.',
     'Num kit, os componentes com resultado positivo dividem a base do lucro da venda; perdas dos demais reduzem essa base.'),
    ('o custo dos produtos está menor do que o real.', 'lucro, imposto e resultado do mês são estimativas incompletas.'),
    ('Regime e alíquotas de cada empresa.', 'Base do cálculo: lucro positivo da venda antes do imposto. Configure as alíquotas de cada empresa.'),
]
for before, after in replacements:
    if bundle.count(before) != 1:
        raise ValueError(f'Expected one production text, found {bundle.count(before)}: {before}')
    bundle = bundle.replace(before, after, 1)
for forbidden in ['sobre a nota', 'sobre o total da nota', 'sobre o valor de cada item']:
    if forbidden in bundle:
        raise ValueError('Outdated tax explanation remains: ' + forbidden)
new_bundle = '/assets/index-profit-tax-' + hashlib.sha256(bundle.encode()).hexdigest()[:12] + '.js'
outputs = {'backend/app/Profit.php': (workspace / 'backend/app/Profit.php').read_bytes(),
           'backend/tests/profit_test.php': (workspace / 'backend/tests/profit_test.php').read_bytes(),
           'dist' + new_bundle: bundle.encode('utf-8'),
           'dist/index.html': index.replace(old_bundle, new_bundle, 1).encode('utf-8')}
baseline_profit = remote_read('backend/app/Profit.php')
if hashlib.sha256(baseline_profit).hexdigest() != '0974c04efdd7f139402440955f172ddd8e0045d69e117676e09d87d3fa006a4d':
    raise ValueError('Production tax calculation changed since inspection.')
expected = {'backend/app/Profit.php': hashlib.sha256(baseline_profit).hexdigest(),
            'backend/tests/profit_test.php': hashlib.sha256(remote_read('backend/tests/profit_test.php')).hexdigest(),
            'dist/index.html': hashlib.sha256(index_bytes).hexdigest()}
payload = {'files': {name: base64.b64encode(data).decode() for name, data in outputs.items()},
           'expected': expected, 'publish': '--publish' in sys.argv}

remote = 'payload=' + repr(payload) + '\n' + r'''
import base64, hashlib, json, os, shutil, subprocess, tempfile
from pathlib import Path
from datetime import datetime, timezone
root=Path('/var/www/tudoprapet/current')
files={name:base64.b64decode(data) for name,data in payload['files'].items()}
def verify():
    for name,digest in payload['expected'].items():
        if hashlib.sha256((root/name).read_bytes()).hexdigest()!=digest:
            raise RuntimeError('Inspected file changed: '+name)
verify()
with tempfile.TemporaryDirectory(prefix='hub-profit-tax-') as tmp:
    stage=Path(tmp)
    for name,data in files.items():
        dest=stage/name;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(data)
        if name.endswith('.php'):subprocess.run(['php','-l',str(dest)],check=True)
        if name.endswith('.js'):subprocess.run(['node','--check','--input-type=module'],input=data,check=True)
    subprocess.run(['php',str(stage/'backend/tests/profit_test.php'),str(stage/'backend/app/Profit.php')],check=True)
    probe=r"""<?php
require $argv[1];
$root='/var/www/tudoprapet/current';
foreach(['Env','Database','Crypto','Http','Repositories'] as $class)require_once $root.'/backend/app/'.$class.'.php';
foreach([$root.'/.env',dirname($root).'/.env','/etc/tudoprapet-hub.env'] as $candidate)if(is_file($candidate)){Env::load($candidate);break;}
date_default_timezone_set('America/Sao_Paulo');
foreach([[1],[2],[1,2]] as $companies){
    $result=HubRepository::profit('2026-11-01','2026-11-30',$companies);
    foreach($result['sales'] as $row){
        $before=$row['revenue']-$row['cost']-$row['fee']-$row['shipping'];
        if(abs($before-$row['profit_before_tax'])>0.03||abs(max(0,$before)-$row['tax_base'])>0.03||abs($row['profit_before_tax']-$row['tax']-$row['profit'])>0.03)throw new RuntimeException('Profit equation mismatch.');
        if($row['profit_before_tax']<0&&$row['tax']!=0)throw new RuntimeException('Loss has tax.');
    }
    echo json_encode(['companies'=>$companies,'orders_checked'=>count($result['sales']),'state'=>'profit_base_validated']).PHP_EOL;
}
"""
    probe_file=stage/'probe.php';probe_file.write_text(probe)
    subprocess.run(['php',str(probe_file),str(stage/'backend/app/Profit.php')],check=True)
    if not payload['publish']:
        print(json.dumps({'state':'validated','files':list(files)}))
    else:
        verify()
        backup=root.parent/'backups'/('profit-tax-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
        backup.mkdir(mode=0o700,parents=True,exist_ok=False)
        for name in files:
            if (root/name).exists():
                dest=backup/name;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/name,dest)
        published=[]
        def atomic(dest,data):
            stat=dest.stat() if dest.exists() else (root/'dist/index.html').stat()
            fd,temp=tempfile.mkstemp(prefix='.profit-tax-',dir=dest.parent)
            try:
                with os.fdopen(fd,'wb') as out:out.write(data);out.flush();os.fsync(out.fileno())
                os.chmod(temp,stat.st_mode & 0o777);os.chown(temp,stat.st_uid,stat.st_gid);os.replace(temp,dest)
            finally:
                if os.path.exists(temp):os.unlink(temp)
        try:
            for name in files:atomic(root/name,files[name]);published.append(name)
        except BaseException:
            for name in reversed(published):
                if (backup/name).exists():atomic(root/name,(backup/name).read_bytes())
            raise
        print(json.dumps({'state':'published','backup':str(backup),'files':list(files)}))
        subprocess.run(['php',str(root/'backend/tests/profit_test.php')],check=True)
'''
result = subprocess.run(['ssh', '-o', 'BatchMode=yes', '-o', 'ConnectTimeout=15', 'vps', 'python3 -'], input=remote.encode(), capture_output=True)
print(result.stdout.decode(errors='replace'))
print(result.stderr.decode(errors='replace'))
raise SystemExit(result.returncode)
