from pathlib import Path
import hashlib
import json
import re

here = Path(__file__).resolve().parent
workspace = here.parents[1]
base = workspace / '.local/hub-freight-baseline'
stage = workspace / '.local/hub-freight-staged'
stage.mkdir(parents=True, exist_ok=True)


def once(text, old, new):
    if text.count(old) != 1:
        raise ValueError(f'Expected one match ({text.count(old)}): {old[:100]}')
    return text.replace(old, new, 1)


repo = (base / 'backend/app/Repositories.php').read_text(encoding='utf-8')
start = repo.index('    public static function mlReceivables(')
end = repo.index('    /** Estoque no Full', start)
block = repo[start:end]
block = once(block, 'SELECT r.company_id,r.payment_id', 'SELECT r.provider,r.company_id,r.payment_id')
block = once(block, "r.provider='mercadolivre'", "r.provider IN ('mercadolivre','mercadopago_shipping')")
block = once(block, "WHERE provider='mercadolivre'", "WHERE provider IN ('mercadolivre','mercadopago_shipping')")
block = once(block, "SELECT gross_amount,net_amount,release_status", "SELECT provider,gross_amount,net_amount,release_status")
block = once(block, "'deductions'=>0.0,'unconfirmed_count'=>0", "'deductions'=>0.0,'unconfirmed_count'=>0,'shipping_released'=>0.0,'shipping_pending'=>0.0,'shipping_count'=>0")
block = once(block, "            if($status==='cancelled')", """            $last=array_key_last($items);
            $items[$last]['kind']=$r['provider']==='mercadopago_shipping'?'freight_credit':'sale';
            if($r['provider']==='mercadopago_shipping'){
                $items[$last]['items']=['Crédito de frete'];
                $items[$last]['buyer']='Mercado Pago';
                $items[$last]['ref']=$r['order_id']?:$r['payment_id'];
                $items[$last]['thumbnail']=null;
            }
            if($status==='cancelled')""")
block = once(block, "$t['deductions']+=$display['deductions'];", "$t['deductions']+=$display['deductions'];\n            if($r['provider']==='mercadopago_shipping'){$t['shipping_'.$status]+=$net;$t['shipping_count']++;}")
block = once(block,
    "$all=PaymentDisplay::pending($pendingRows,new DateTimeImmutable('today',new DateTimeZone('America/Sao_Paulo')));",
    "$today=new DateTimeImmutable('today',new DateTimeZone('America/Sao_Paulo'));\n        $all=PaymentDisplay::pending($pendingRows,$today);\n        $shipping=PaymentDisplay::pending(array_values(array_filter($pendingRows,static fn($r)=>$r['provider']==='mercadopago_shipping')),$today);\n        $all['shipping_amount']=$shipping['amount'];$all['shipping_count']=$shipping['count'];")
block = once(block, "['released','pending','gross','fees','deductions']", "['released','pending','gross','fees','deductions','shipping_released','shipping_pending']")
repo = repo[:start] + block + repo[end:]

integration = (base / 'backend/app/Integrations.php').read_text(encoding='utf-8')
integration = once(integration, "require_once __DIR__ . '/ListingPhoto.php';", "require_once __DIR__ . '/ListingPhoto.php';\nrequire_once __DIR__ . '/MercadoPagoShipping.php';")
integration = once(integration, "        return $count;\n    }\n\n    /** Anúncios ativos", "        try{$count+=MercadoPagoShipping::sync(self::$company,$headers,$seller);}catch(Throwable $e){error_log('Créditos de frete do MP: '.$e->getMessage());}\n        return $count;\n    }\n\n    /** Anúncios ativos")

index = (base / 'dist/index.html').read_text(encoding='utf-8')
old_bundle = re.search(r'src="(/assets/index-[^\"]+\.js)"', index).group(1)
js = (base / 'dist' / old_bundle.lstrip('/')).read_text(encoding='utf-8')
start = js.index('function gs({setPage:')
end = js.index('}function ', start) + 1
b = js[start:end]
b = once(b, '[m,h]=(0,_.useState)(50);', '[m,h]=(0,_.useState)(50),[hubKind,hubSetKind]=(0,_.useState)(`all`);')
b = once(b, '[u,f,a.from,a.to]', '[u,f,a.from,a.to,hubKind]')
b = once(b, '&&(u===`all`||e.status===u)&&', '&&(u===`all`||e.status===u)&&(hubKind===`all`||(e.kind||`sale`)===hubKind)&&')
b = once(b, '[s,u,g]', '[s,u,g,hubKind]')
b = once(b, '`recebimentos-ml-', '`recebimentos-mercado-pago-')
b = once(b, '[`Data da venda`,`Venda ML`', '[`Tipo`,`Data da operação`,`Referência`')
b = once(b, 'v.map(e=>[Jo(e.sold_at)', 'v.map(e=>[e.kind===`freight_credit`?`Crédito de frete`:`Venda`,Jo(e.sold_at)')
b = once(b, '`Vendas já liberadas`', '`Recebimentos já liberados`')
b = once(b, '`Total a liberar`', '`A liberar no relatório`')
b = b.replace('`venda`,`vendas`', '`operação`,`operações`')
b = once(b,
    '`Histórico líquido das vendas do período já liberadas pelo Mercado Pago. Não representa o saldo atual da conta, que também muda com saques, pagamentos e transferências.`',
    '`Histórico líquido das vendas e créditos de frete do período já liberados. Não representa o saldo atual da conta, que também muda com saques, pagamentos e transferências.`')
b = once(b,
    '`Valor líquido das vendas do período que ainda está retido no Mercado Pago, esperando a data de liberação.`',
    '`Valor líquido das vendas e créditos de frete do período aguardando liberação pelo Mercado Pago.`')
b = once(b,
    '`Tudo o que ainda vai ser liberado, de vendas de qualquer data, não só do período escolhido.`',
    '`Soma das vendas e créditos de frete importados que ainda aguardam liberação, de qualquer data. Outros ajustes da conta podem fazer o a receber do Mercado Pago diferir deste relatório.`')
b = once(b,
    '`Recebimentos das vendas do Mercado Livre. O período filtra pela data da venda. Vendas já liberadas é um total histórico, não o saldo disponível da conta. O líquido vem do Mercado Pago; deduções totais são a diferença entre bruto e líquido, incluindo tarifas e frete. Valores sem líquido confirmado ficam fora dos totais.`',
    '`Vendas e créditos de frete recebidos do Mercado Pago. O período usa a data da venda ou da aprovação do crédito. Recebimentos já liberados é um histórico, não o saldo atual da conta. Use o filtro Créditos de frete para separar essas operações. Valores sem líquido confirmado ficam fora dos totais.`')
b = once(b, 'children:`VENDA`', 'children:`OPERAÇÃO`')
b = once(b, 'placeholder:`Buscar comprador, venda ou produto...`', 'placeholder:`Buscar venda, crédito de frete ou referência...`')
b = once(b, '`Nenhuma venda com pagamento neste período.`', '`Nenhuma operação neste período.`')
kind_filter = '''(0,W.jsx)(`div`,{className:`tabs`,role:`group`,"aria-label":`Tipo de recebimento`,children:[[`all`,`Todos os tipos`],[`sale`,`Vendas`],[`freight_credit`,`Créditos de frete`]].map(([kind,label])=>(0,W.jsx)(`button`,{type:`button`,className:hubKind===kind?`active`:``,"aria-pressed":hubKind===kind,onClick:()=>hubSetKind(kind),children:label},kind))}),'''
b = once(b, '(0,W.jsxs)(`label`,{className:`day-search`', kind_filter + '(0,W.jsxs)(`label`,{className:`day-search`')
summary = '''c?.shipping_count>0&&(0,W.jsx)(`div`,{className:`channel-chips`,children:(0,W.jsxs)(`div`,{children:[(0,W.jsx)(`strong`,{children:`Créditos de frete no período`}),(0,W.jsx)(`span`,{children:Zo(c.shipping_count,`crédito`,`créditos`)}),(0,W.jsxs)(`b`,{children:[K.format(c.shipping_pending||0),` a liberar · `,K.format(c.shipping_released||0),` já liberados`]})]})}),'''
b = once(b, '(0,W.jsxs)(`section`,{className:`panel products-panel`', summary + '(0,W.jsxs)(`section`,{className:`panel products-panel`')
js = js[:start] + b + js[end:]
bundle = '/assets/index-freight-' + hashlib.sha256(js.encode()).hexdigest()[:12] + '.js'
index = once(index, old_bundle, bundle)
files = {'backend/app/Repositories.php': repo, 'backend/app/Integrations.php': integration,
    'backend/app/MercadoPagoShipping.php': (here / 'MercadoPagoShipping.php').read_text(encoding='utf-8'),
    'dist/index.html': index, 'dist' + bundle: js}
expected = {}
for name, content in files.items():
    target = stage / name
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_text(content, encoding='utf-8', newline='')
    original = base / name
    expected[name] = hashlib.sha256(original.read_bytes()).hexdigest() if original.exists() else None
(stage / 'expected.json').write_text(json.dumps(expected, indent=2))
print(json.dumps({'bundle': bundle, 'files': list(files)}))
