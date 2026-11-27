"""Prepare narrow, checksum-guarded fixes against the inspected VPS snapshot."""
from pathlib import Path
import hashlib
import json
import re

here = Path(__file__).resolve().parent
workspace = here.parents[1]
baseline = workspace / '.local/hub-photo-baseline'
stage = workspace / '.local/hub-data-staged'
stage.mkdir(parents=True, exist_ok=True)


def replace_once(text, before, after):
    if text.count(before) != 1:
        raise ValueError(f'Expected one occurrence, got {text.count(before)}: {before[:100]}')
    return text.replace(before, after, 1)


repo = (baseline / 'backend/app/Repositories.php').read_text(encoding='utf-8')
repo = replace_once(repo, "declare(strict_types=1);", "declare(strict_types=1);\nrequire_once __DIR__ . '/PaymentDisplay.php';")
repo = replace_once(repo, "r.net_amount,r.reconciliation_status,o.buyer", "r.net_amount,r.release_status,r.raw_json,r.reconciliation_status,o.buyer")
repo = replace_once(repo,
    "$t=['released'=>0.0,'released_count'=>0,'pending'=>0.0,'pending_count'=>0,'cancelled_count'=>0,'gross'=>0.0,'fees'=>0.0]",
    "$t=['released'=>0.0,'released_count'=>0,'pending'=>0.0,'pending_count'=>0,'cancelled_count'=>0,'gross'=>0.0,'fees'=>0.0,'deductions'=>0.0,'unconfirmed_count'=>0]")
repo = replace_once(repo,
    "$status=$r['reconciliation_status']==='cancelled'?'cancelled':(in_array($r['reconciliation_status'],['available','matched','reconciled'],true)?'released':'pending');\n            $net=(float)$r['net_amount'];",
    "$display=PaymentDisplay::amounts($r);\n            $status=$display['status'];\n            $net=$display['net'];")
repo = replace_once(repo,
    "'gross'=>(float)$r['gross_amount'],'fees'=>(float)$r['fees_amount'],'net'=>$net,",
    "'gross'=>$display['gross'],'fees'=>(float)$r['fees_amount'],'deductions'=>$display['deductions'],'net'=>$net,'net_confirmed'=>$display['net_confirmed'],")
repo = replace_once(repo,
    "$t[$status]+=$net;$t[$status.'_count']++;$t['gross']+=(float)$r['gross_amount'];$t['fees']+=(float)$r['fees_amount'];",
    "$t['gross']+=$display['gross'];\n            if(!$display['net_confirmed']){$t['unconfirmed_count']++;continue;}\n            $t[$status]+=$net;$t[$status.'_count']++;$t['fees']+=(float)$r['fees_amount'];$t['deductions']+=$display['deductions'];")
start = repo.index('        $all=$db->query("SELECT COALESCE(SUM(net_amount),0) total')
end = repo.index("        foreach(['released','pending','gross','fees']", start)
repo = repo[:start] + '''        $pendingRows=$db->query("SELECT gross_amount,net_amount,release_status,reconciliation_status,expected_release_at,raw_json
            FROM marketplace_receivables WHERE provider='mercadolivre' AND (reconciliation_status IN ('expected','divergent') OR release_status IS NULL OR release_status<>'released') AND ".self::inCompanies($companies,'company_id'))->fetchAll();
        $all=PaymentDisplay::pending($pendingRows,new DateTimeImmutable('today',new DateTimeZone('America/Sao_Paulo')));
''' + repo[end:]
repo = replace_once(repo, "foreach(['released','pending','gross','fees'] as $k)", "foreach(['released','pending','gross','fees','deductions'] as $k)")
repo = replace_once(repo,
    "'pending_all'=>['amount'=>round((float)$all['total'],2),'count'=>(int)$all['n'],'next_7_days'=>round((float)$all['week'],2),'next_at'=>$all['next_at']],",
    "'pending_all'=>$all,")
repo = replace_once(repo,
    "'totals'=>['listings'=>count($rows),'linked'=>$linked,'unlinked'=>count($rows)-$linked,'without_cost'=>count(array_filter($rows,static fn($r)=>$r['sale_cost']===null))],",
    "'photos_missing'=>count(array_filter($rows,static fn($r)=>empty($r['thumbnail']))),'totals'=>['listings'=>count($rows),'linked'=>$linked,'unlinked'=>count($rows)-$linked,'without_cost'=>count(array_filter($rows,static fn($r)=>$r['sale_cost']===null))],")

integrations = (baseline / 'backend/app/Integrations.php').read_text(encoding='utf-8')
integrations = replace_once(integrations, 'declare(strict_types=1);', "declare(strict_types=1);\nrequire_once __DIR__ . '/ListingPhoto.php';")
integrations = replace_once(integrations, "'thumbnail'=>$b['secure_thumbnail']??$b['thumbnail']??null", "'thumbnail'=>ListingPhoto::fromItem($b)")
integrations = replace_once(integrations,
    "HubRepository::upsertMlListing($base+['variation_id'=>(string)$v['id']",
    "HubRepository::upsertMlListing(array_replace($base,['thumbnail'=>ListingPhoto::fromItem($b,$v)])+['variation_id'=>(string)$v['id']")
integrations = replace_once(integrations, "AND thumbnail IS NULL ORDER BY", "AND (thumbnail IS NULL OR LENGTH(thumbnail)=0) ORDER BY")
integrations = replace_once(integrations,
    "'attributes'=>'id,price,status,available_quantity,listing_type_id,catalog_listing,permalink,secure_thumbnail,thumbnail,shipping,variations'",
    "'attributes'=>'id,price,status,available_quantity,listing_type_id,catalog_listing,permalink,secure_thumbnail,thumbnail,pictures,shipping,variations'")
integrations = replace_once(integrations,
    "$pic=str_replace('http://','https://',(string)($b['secure_thumbnail']??$b['thumbnail']??''));",
    "$pic=ListingPhoto::fromItem($b);")
integrations = replace_once(integrations, "$update->execute([$pic!==''?$pic:null,", "$update->execute([$pic,")
integrations = replace_once(integrations,
    "$stock=$db->prepare('UPDATE ml_listings SET price=COALESCE(?,price)",
    "$stock=$db->prepare('UPDATE ml_listings SET thumbnail=COALESCE(?,thumbnail),price=COALESCE(?,price)")
integrations = replace_once(integrations, "$stock->execute([$b['price']??null,", "$stock->execute([ListingPhoto::fromItem($b),$b['price']??null,")
integrations = replace_once(integrations, "$stock->execute([$v['price']??null,", "$stock->execute([ListingPhoto::fromItem($b,$v),$v['price']??null,")

index = (baseline / 'dist/index.html').read_text(encoding='utf-8')
old_js_path = re.search(r'src="(/assets/index-[^\"]+\.js)"', index).group(1)
js = (baseline / 'dist' / old_js_path.lstrip('/')).read_text(encoding='utf-8')


def component(text, signature, transform):
    start = text.index(signature)
    end = text.index('}function ', start) + 1
    return text[:start] + transform(text[start:end]) + text[end:]


def receipts(block):
    block = replace_once(block, '`Tarifas`', '`Deduções totais`')
    block = replace_once(block, 'qo(e.fees)', 'e.deductions==null?``:qo(e.deductions)')
    block = replace_once(block, 'qo(e.net)', 'e.net===null?``:qo(e.net)')
    block = replace_once(block, '`Já liberado`', '`Vendas já liberadas`')
    block = replace_once(block,
        '`Valor líquido das vendas do período que o Mercado Pago já liberou: o dinheiro já está disponível na conta.`',
        '`Histórico líquido das vendas do período já liberadas pelo Mercado Pago. Não representa o saldo atual da conta, que também muda com saques, pagamentos e transferências.`')
    block = replace_once(block,
        '`O dinheiro de cada venda do Mercado Livre no Mercado Pago. Liberado é o que já está disponível na conta; a liberar ainda está retido, com a data prevista de liberação (em vermelho quando a data já passou). Os valores são líquidos, depois das tarifas. O período filtra pela data da venda.`',
        '`Recebimentos das vendas do Mercado Livre. O período filtra pela data da venda. Vendas já liberadas é um total histórico, não o saldo disponível da conta. O líquido vem do Mercado Pago; deduções totais são a diferença entre bruto e líquido, incluindo tarifas e frete. Valores sem líquido confirmado ficam fora dos totais.`')
    block = replace_once(block, 'children:`TARIFAS`', 'children:`DEDUÇÕES`')
    block = replace_once(block, 'children:K.format(-e.fees)', 'children:e.deductions==null?`A confirmar`:K.format(-e.deductions)')
    block = replace_once(block, 'children:K.format(e.net)', 'children:e.net===null?`A confirmar`:K.format(e.net)')
    needle = '(0,W.jsx)(`section`,{className:`seller-indicators`,"aria-label":`Resumo dos recebimentos`'
    notice = '''(s?.totals?.unconfirmed_count>0||s?.pending_all?.unconfirmed_count>0)&&(0,W.jsx)(`div`,{className:`source-alert`,role:`status`,children:`Há recebimentos sem líquido confirmado pelo Mercado Pago. Eles aparecem como “A confirmar” e não entram nos totais.`}),'''
    block = replace_once(block, needle, notice + needle)
    return block


def listings(block):
    before = 'e.thumbnail?(0,W.jsx)(`img`,{src:e.thumbnail,alt:``,loading:`lazy`,onError:e=>{e.currentTarget.style.visibility=`hidden`}}):(0,W.jsx)(`span`,{className:`listing-thumb`})'
    block = replace_once(block, before, '(0,W.jsx)(Po,{src:e.thumbnail},e.thumbnail||e.item_id)')
    needle = '(0,W.jsxs)(`section`,{className:`summary-strip`'
    notice = '''i?.photos_missing>0&&(0,W.jsx)(`div`,{className:`source-alert`,role:`status`,children:`${i.photos_missing} anúncio(s) ainda sem foto na conexão do Mercado Livre. Confira a permissão de leitura de Publicação e sincronização no aplicativo da integração.`}),'''
    return replace_once(block, needle, notice + needle)


js = component(js, 'function gs({setPage:', receipts)
js = component(js, 'function fs({setPage:', listings)
new_js_path = '/assets/index-photos-payments-' + hashlib.sha256(js.encode()).hexdigest()[:12] + '.js'
index = replace_once(index, old_js_path, new_js_path)
outputs = {'backend/app/Repositories.php': repo, 'backend/app/Integrations.php': integrations,
    'dist/index.html': index, 'dist' + new_js_path: js}
for name in ['PaymentDisplay.php', 'ListingPhoto.php']:
    outputs['backend/app/' + name] = (here / name).read_text(encoding='utf-8')
expected = {}
for path, content in outputs.items():
    destination = stage / path
    destination.parent.mkdir(parents=True, exist_ok=True)
    destination.write_text(content, encoding='utf-8', newline='')
    original = baseline / path
    expected[path] = hashlib.sha256(original.read_bytes()).hexdigest() if original.exists() else None
(stage / 'expected.json').write_text(json.dumps(expected, indent=2))
print(json.dumps({'files': list(outputs), 'bundle': new_js_path, 'stage': str(stage)}))
