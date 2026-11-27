from pathlib import Path
import hashlib
import json

here=Path(__file__).resolve().parent
workspace=here.parents[1]
base=workspace/'.local/hub-mp-report-baseline'
stage=workspace/'.local/hub-mp-report-staged'
stage.mkdir(parents=True,exist_ok=True)

def once(text,old,new):
    if text.count(old)!=1: raise ValueError('Expected one match: '+old[:100])
    return text.replace(old,new,1)

integration=(base/'backend/app/Integrations.php').read_text(encoding='utf-8')
integration=once(integration,"require_once __DIR__ . '/MercadoPagoShipping.php';","require_once __DIR__ . '/MercadoPagoShipping.php';\nrequire_once __DIR__ . '/MpAccountReports.php';")
needle="        try{$count+=MercadoPagoShipping::sync(self::$company,$headers,$seller);}catch(Throwable $e){error_log('Créditos de frete do MP: '.$e->getMessage());}"
integration=once(integration,needle,needle+"\n        try{$count+=MpAccountReports::syncPending(self::$company,$headers,$seller);}catch(Throwable $e){error_log('Relatório oficial do MP: '.$e->getMessage());}")
api=(base/'backend/public/index.php').read_text(encoding='utf-8')
needle="        if($path==='/ml/listings'&&$method==='GET') Http::json(HubRepository::mlListings($companies));"
api=once(api,needle,needle+"\n        if($path==='/mp/reconciliation'&&$method==='GET') Http::json(MpAccountReports::summary($companies));")
files={'backend/app/Integrations.php':integration,'backend/public/index.php':api,'backend/app/MpAccountReports.php':(here/'MpAccountReports.php').read_text(encoding='utf-8')}
expected={}
for name,content in files.items():
    target=stage/name;target.parent.mkdir(parents=True,exist_ok=True);target.write_text(content,encoding='utf-8',newline='')
    original=base/name;expected[name]=hashlib.sha256(original.read_bytes()).hexdigest() if original.exists() else None
(stage/'expected.json').write_text(json.dumps(expected,indent=2))
print(json.dumps({'files':list(files)}))
