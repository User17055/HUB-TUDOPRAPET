from pathlib import Path
import hashlib,json,re

here=Path(__file__).resolve().parent;workspace=here.parents[1]
base=workspace/'.local/hub-mp-adjustment-baseline';stage=workspace/'.local/hub-mp-adjustment-staged'
stage.mkdir(parents=True,exist_ok=True)
def once(text,old,new):
    if text.count(old)!=1:raise ValueError(f'Expected one match ({text.count(old)}): '+old[:120])
    return text.replace(old,new,1)

repo=(base/'backend/app/Repositories.php').read_text(encoding='utf-8')
start=repo.index('    public static function mlReceivables(');end=repo.index('    /** Estoque no Full',start)
b=repo[start:end]
b=once(b,'        $thumbs=self::thumbnails($companies);','        $adjustments=MpAccountReports::adjustments($companies);\n        $thumbs=self::thumbnails($companies);')
b=once(b,"'shipping_count'=>0]","'shipping_count'=>0,'report_adjustment'=>0.0,'report_adjustment_count'=>0]")
b=once(b,'        foreach($stmt->fetchAll() as $r){','        foreach($stmt->fetchAll() as $r){\n            $r=array_merge($r,$adjustments[$r[\'company_id\'].\':\'.$r[\'payment_id\']]??[]);')
b=once(b,"'net_confirmed'=>$display['net_confirmed'],","'net_confirmed'=>$display['net_confirmed'],'api_net'=>$display['api_net'],'net_source'=>$display['net_source'],'report_adjustment'=>$display['report_adjustment'],'report_entry_id'=>$display['report_entry_id'],")
b=once(b,"$t['deductions']+=$display['deductions'];","$t['deductions']+=$display['deductions'];\n            if(abs((float)$display['report_adjustment'])>.005){$t['report_adjustment']+=$display['report_adjustment'];$t['report_adjustment_count']++;}")
b=once(b,'SELECT provider,gross_amount,net_amount,release_status','SELECT provider,company_id,payment_id,gross_amount,net_amount,release_status')
b=once(b,"        $today=new DateTimeImmutable('today'","        foreach($pendingRows as &$pendingRow)$pendingRow=array_merge($pendingRow,$adjustments[$pendingRow['company_id'].':'.$pendingRow['payment_id']]??[]);unset($pendingRow);\n        $today=new DateTimeImmutable('today'")
b=once(b,"'shipping_released','shipping_pending']","'shipping_released','shipping_pending','report_adjustment']")
repo=repo[:start]+b+repo[end:]

index=(base/'dist/index.html').read_text(encoding='utf-8')
old=re.search(r'src="(/assets/index-[^\"]+\.js)"',index).group(1)
original=workspace/'.local/hub-freight-staged/dist'/old.lstrip('/')
bundle_base=base/'dist'/old.lstrip('/');bundle_base.parent.mkdir(parents=True,exist_ok=True);bundle_base.write_bytes(original.read_bytes())
js=original.read_text(encoding='utf-8');start=js.index('function gs({setPage:');end=js.index('}function ',start)+1
b=js[start:end]
cell='(0,W.jsx)(`b`,{children:e.net===null?`A confirmar`:K.format(e.net)})'
after='''(0,W.jsxs)(W.Fragment,{children:[(0,W.jsx)(`b`,{children:e.net===null?`A confirmar`:K.format(e.net)}),e.net_source===`official_report`&&(0,W.jsxs)(`small`,{children:[`Ajuste do relatório: `,K.format(e.report_adjustment)]})]})'''
b=once(b,cell,after)
needle='c?.shipping_count>0&&'
notice='''c?.report_adjustment_count>0&&(0,W.jsx)(`div`,{className:`source-alert`,role:`status`,children:`${c.report_adjustment_count} recebimento(s) atualizados pelo relatório oficial do Mercado Pago: ${K.format(c.report_adjustment)} em ajustes confirmados. Confira o detalhamento nas linhas abaixo.`}),'''
b=once(b,needle,notice+needle)
js=js[:start]+b+js[end:]
bundle='/assets/index-mp-adjusted-'+hashlib.sha256(js.encode()).hexdigest()[:12]+'.js'
index=once(index,old,bundle)
files={'backend/app/Repositories.php':repo,'backend/app/PaymentDisplay.php':(workspace/'deploy/hub-data/PaymentDisplay.php').read_text(encoding='utf-8'),
    'backend/app/MpAccountReports.php':(workspace/'deploy/hub-mp-report/MpAccountReports.php').read_text(encoding='utf-8'),
    'dist/index.html':index,'dist'+bundle:js}
expected={}
for name,content in files.items():
    path=stage/name;path.parent.mkdir(parents=True,exist_ok=True);path.write_text(content,encoding='utf-8',newline='')
    origin=base/name;expected[name]=hashlib.sha256(origin.read_bytes()).hexdigest() if origin.exists() else None
(stage/'expected.json').write_text(json.dumps(expected,indent=2))
print(json.dumps({'bundle':bundle,'files':list(files)}))
