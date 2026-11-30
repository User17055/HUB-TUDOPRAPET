"""Publish operational-cost labels without changing stored values or tax calculations."""
import base64
import hashlib
import re
import subprocess
import sys

root='/var/www/tudoprapet/current'
index_bytes=subprocess.check_output(['ssh','-o','BatchMode=yes','vps','cat '+root+'/dist/index.html'])
expected='be293f1c46ac153bd59d525577f15ce2e15de0ad78ca580be2984fcaa9527af3'
if hashlib.sha256(index_bytes).hexdigest()!=expected:raise ValueError('Production HTML changed.')
index=index_bytes.decode('utf-8')
old=re.search(r'src="(/assets/index-[^"\s]+\.js)"',index).group(1)
js=subprocess.check_output(['ssh','-o','BatchMode=yes','vps','cat '+root+'/dist'+old]).decode('utf-8')
if not hashlib.sha256(js.encode()).hexdigest().startswith('1623001f323f'):raise ValueError('Production bundle changed.')

def once(before,after):
    global js
    if js.count(before)!=1:raise ValueError(f'Expected one text, got {js.count(before)}: {before}')
    js=js.replace(before,after,1)

once('Cadastro de produtos do Hub. Custo é quanto custa uma unidade do produto; custo extra é o que vai junto em cada unidade vendida, como embalagem e etiqueta. Os anúncios do Mercado Livre são associados a estes produtos, e o lucro usa custo + custo extra. O cadastro inicial veio dos custos da Olist; altere aqui quando o custo mudar.',
     'Custo de compra é o valor de aquisição por unidade, usado para estimar o crédito de ICMS. Custo operacional é o gasto adicional por unidade vendida, como embalagem e etiqueta: reduz o lucro e não gera crédito de ICMS. O lucro desconta os dois custos, multiplicados pelas unidades vendidas. O cadastro inicial veio dos custos da Olist; altere aqui quando o custo mudar.')
once('Venda menos custo dos produtos, tarifas, frete do vendedor e impostos. No ICMS, o débito da venda é compensado pelo crédito estimado sobre o custo de compra. Tarifas, frete do vendedor e custo extra não reduzem essa diferença. Sem custo cadastrado, lucro e impostos são estimativas incompletas.',
     'Venda menos custo de compra, custo operacional, tarifas, frete do vendedor e impostos. No ICMS, o débito da venda é compensado pelo crédito estimado sobre o custo de compra. O custo operacional reduz o lucro e não gera crédito de ICMS. Sem custo cadastrado, lucro e impostos são estimativas incompletas.')
once('Custo + custo extra dos produtos associados aos anúncios, vezes as unidades vendidas. Anúncio sem produto ou produto sem custo conta como zero.',
     'Custo de compra + custo operacional por unidade, vezes as unidades vendidas. O operacional reduz o lucro e não gera crédito de ICMS. Anúncio sem produto ou produto sem custo conta como zero.')
once('Custo extra (R$)','Custo operacional (R$/un.)')
once('Custo (R$)','Custo de compra (R$/un.)')
once('CUSTO EXTRA','CUSTO OPERACIONAL/UN.')
once('children:`CUSTO`}),(0,W.jsx)(`th`,{children:`CUSTO OPERACIONAL/UN.`}',
     'children:`CUSTO DE COMPRA`}),(0,W.jsx)(`th`,{children:`CUSTO OPERACIONAL/UN.`}')
once('CUSTO/VENDA','CUSTO TOTAL/VENDA')
once('(0,W.jsxs)(`label`,{children:[`Custo operacional (R$/un.)`,',
     '(0,W.jsxs)(`label`,{title:`Reduz o lucro e não gera crédito de ICMS.`,children:[`Custo operacional (R$/un.)`,')
if js.count(' extra`')!=2:raise ValueError('Expected two operational-cost suffixes.')
js=js.replace(' extra`',' operacional/un.`')
if js.count('`Custo dos produtos`')!=2:raise ValueError('Expected two total-cost labels.')
js=js.replace('`Custo dos produtos`','`Custo total`')
js=js.replace('custo extra','custo operacional').replace('Custos extras','Custos operacionais')
for forbidden in ['Custo extra (R$)','CUSTO EXTRA',' extra`']:
    if forbidden in js:raise ValueError('Outdated label: '+forbidden)
bundle='/assets/index-operational-cost-'+hashlib.sha256(js.encode()).hexdigest()[:12]+'.js'
payload={'expected':expected,'publish':'--publish' in sys.argv,'files':{
    'dist'+bundle:base64.b64encode(js.encode()).decode(),
    'dist/index.html':base64.b64encode(index.replace(old,bundle,1).encode()).decode()}}
remote='payload='+repr(payload)+'\n'+r'''
import base64,hashlib,json,os,shutil,subprocess,tempfile
from pathlib import Path
from datetime import datetime,timezone
root=Path('/var/www/tudoprapet/current')
index=root/'dist/index.html'
files={n:base64.b64decode(b) for n,b in payload['files'].items()}
def verify():
    if hashlib.sha256(index.read_bytes()).hexdigest()!=payload['expected']:raise RuntimeError('Production HTML changed.')
verify()
for name,data in files.items():
    if name.endswith('.js'):subprocess.run(['node','--check','--input-type=module'],input=data,check=True)
if not payload['publish']:print(json.dumps({'state':'validated','files':list(files)}))
else:
    verify()
    backup=root.parent/'backups'/('operational-cost-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
    backup.mkdir(mode=0o700,parents=True,exist_ok=False)
    shutil.copy2(index,backup/'index.html')
    for name,data in files.items():
        dest=root/name
        if name.endswith('.js') and dest.exists() and dest.read_bytes()!=data:raise RuntimeError('Asset already exists with different content.')
        stat=index.stat();fd,tmp=tempfile.mkstemp(prefix='.operational-cost-',dir=dest.parent)
        try:
            with os.fdopen(fd,'wb') as out:out.write(data);out.flush();os.fsync(out.fileno())
            os.chmod(tmp,stat.st_mode&0o777);os.chown(tmp,stat.st_uid,stat.st_gid);os.replace(tmp,dest)
        finally:
            if os.path.exists(tmp):os.unlink(tmp)
    print(json.dumps({'state':'published','backup':str(backup),'files':list(files)}))
'''
r=subprocess.run(['ssh','-o','BatchMode=yes','vps','python3 -'],input=remote.encode(),capture_output=True)
print(r.stdout.decode(errors='replace'));print(r.stderr.decode(errors='replace'));raise SystemExit(r.returncode)
