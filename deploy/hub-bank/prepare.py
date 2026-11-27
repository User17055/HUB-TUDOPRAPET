from pathlib import Path
import hashlib, json, re

here=Path(__file__).resolve().parent
workspace=here.parents[1]
base=workspace/'.local/hub-bank-baseline'
stage=workspace/'.local/hub-bank-staged'
stage.mkdir(parents=True,exist_ok=True)

def once(s,old,new):
    if s.count(old)!=1:raise ValueError(f'Expected one match ({s.count(old)}): {old[:100]}')
    return s.replace(old,new,1)

integration=(base/'backend/app/Integrations.php').read_text(encoding='utf-8')
integration=once(integration,"require_once __DIR__ . '/MpAccountReports.php';","require_once __DIR__ . '/MpAccountReports.php';\nrequire_once __DIR__ . '/MpBankReports.php';")
needle="        try{$count+=MpAccountReports::syncPending(self::$company,$headers,$seller);}catch(Throwable $e){error_log('Relatório oficial do MP: '.$e->getMessage());}"
integration=once(integration,needle,needle+"\n        try{$count+=MpBankReports::sync(self::$company,$headers,$seller);}catch(Throwable $e){error_log('Extrato da conta MP: '.$e->getMessage());}")
repo=(base/'backend/app/Repositories.php').read_text(encoding='utf-8')
a=repo.index('    public static function mlReceivables(');b=repo.index('    /** Estoque no Full',a)
section=once(repo[a:b],"'pending_all'=>$all,","'pending_all'=>$all,'bank_balance'=>MpBankReports::summary($companies),")
repo=repo[:a]+section+repo[b:]

index=(base/'dist/index.html').read_text(encoding='utf-8')
old=re.search(r'src="(/assets/index-[^"]+\.js)"',index).group(1)
js=(base/'dist'/old.lstrip('/')).read_text(encoding='utf-8')
a=js.index('function gs({setPage:');b=js.index('}function ',a)+1
component=js[a:b]
component=once(component,'s=o.data,c=s?.totals,l=s?.pending_all,','s=o.data,c=s?.totals,l=s?.pending_all,hubBank=s?.bank_balance,')
start=component.index('x=[[`Recebimentos já liberados`')
end=component.index('],[`A liberar`',start)
first='''x=[[`Saldo líquido da conta`,hubBank?.amount,`#2cba83`,hubBank?.as_of?`Extrato solicitado em ${new Date(hubBank.as_of).toLocaleString(`pt-BR`,{timeZone:`America/Sao_Paulo`,dateStyle:`short`,timeStyle:`short`})}${hubBank.stale?` · Desatualizado`:``}`:`Aguardando extrato oficial`,`Saldo disponível na conta Mercado Pago após as movimentações registradas no extrato, incluindo saques, débitos e compensações. Valores ainda a liberar e dívidas futuras ficam separados. Este é um retrato do extrato, atualizado periodicamente.`,ha'''
component=component[:start]+first+component[end:]
component=once(component,'s?(0,W.jsx)(Eo,{value:t||0}):`—`','s?(t==null?`Não disponível`:(0,W.jsx)(Eo,{value:t})):`—`')
component=once(component,'Recebimentos já liberados é um histórico, não o saldo atual da conta.','O saldo líquido da conta vem do extrato oficial, com a data da consulta. O histórico de recebimentos liberados aparece separado.')
needle='c?.report_adjustment_count>0&&'
panel='''hubBank&&(0,W.jsxs)(`section`,{className:`panel`,style:{padding:`20px`,marginBottom:`20px`},"aria-label":`Saldo e movimentações da conta`,children:[(0,W.jsx)(`h2`,{style:{fontSize:`16px`,margin:`0 0 8px`},children:`Saldo e movimentações da conta`}),hubBank.missing_accounts>0&&(0,W.jsx)(`p`,{className:`source-alert`,role:`status`,children:hubBank.accounts?.length?`Falta confirmar o saldo de uma ou mais contas selecionadas. Selecione uma empresa para consultar seu extrato individual.`:`O saldo será exibido quando o extrato oficial completo estiver disponível.`}),(0,W.jsx)(`p`,{style:{fontSize:`13px`,color:`var(--muted,#737680)`,margin:`8px 0 16px`},children:`Dívida em aberto no Mercado Livre: valor ainda não confirmado. Ela pode comprometer liberações futuras. Débitos já registrados no extrato já estão incluídos no saldo acima.`}),(hubBank.accounts||[]).map(hubAccount=>(0,W.jsxs)(`div`,{style:{marginTop:`16px`},children:[(0,W.jsxs)(`p`,{children:[(0,W.jsx)(`b`,{children:(n||[]).find(hubCompany=>String(hubCompany.id)===String(hubAccount.company_id))?.name||`Conta Mercado Pago`}),` · Extrato solicitado em `,new Date(hubAccount.as_of).toLocaleString(`pt-BR`,{timeZone:`America/Sao_Paulo`,dateStyle:`short`,timeStyle:`short`}),hubAccount.stale?` · Desatualizado`:``]}),(0,W.jsx)(`p`,{style:{fontSize:`12px`,color:`var(--muted,#737680)`},children:`Movimentações desde ${new Date(hubAccount.period_from).toLocaleDateString(`pt-BR`,{timeZone:`America/Sao_Paulo`})}. Reservas e estornos podem se compensar: o efeito no saldo é a diferença entre entradas e saídas.`}),(0,W.jsx)(`div`,{style:{overflowX:`auto`},children:(0,W.jsxs)(`table`,{style:{width:`100%`,fontSize:`13px`},children:[(0,W.jsx)(`thead`,{children:(0,W.jsx)(`tr`,{children:[`Movimentação`,`Entradas`,`Saídas`,`Efeito no saldo`].map(hubLabel=>(0,W.jsx)(`th`,{style:{textAlign:`left`,padding:`10px 8px`},children:hubLabel},hubLabel))})}),(0,W.jsx)(`tbody`,{children:(hubAccount.groups||[]).map(hubGroup=>(0,W.jsx)(`tr`,{children:[hubGroup.label,K.format(Number(hubGroup.credit)),K.format(Number(hubGroup.debit)),K.format(Number(hubGroup.net))].map((hubCell,hubColumn)=>(0,W.jsx)(`td`,{style:{padding:`10px 8px`},children:hubCell},hubColumn))},hubGroup.description))})]})})]},hubAccount.company_id)),(0,W.jsxs)(`p`,{style:{fontSize:`13px`,margin:`16px 0 0`},children:[`Histórico de recebimentos já liberados no período: `,(0,W.jsx)(`b`,{children:K.format(c?.released||0)}),`. Esse histórico não é o saldo disponível.`]})]}),'''
component=once(component,needle,panel+needle)
js=js[:a]+component+js[b:]
bundle='/assets/index-bank-'+hashlib.sha256(js.encode()).hexdigest()[:12]+'.js'
index=once(index,old,bundle)
files={'backend/app/Integrations.php':integration,'backend/app/Repositories.php':repo,
       'backend/app/MpBankReports.php':(here/'MpBankReports.php').read_text(encoding='utf-8'),
       'dist/index.html':index,'dist'+bundle:js}
expected={}
for name,content in files.items():
    path=stage/name;path.parent.mkdir(parents=True,exist_ok=True);path.write_text(content,encoding='utf-8',newline='')
    source=base/name;expected[name]=hashlib.sha256(source.read_bytes()).hexdigest() if source.exists() else None
(stage/'expected.json').write_text(json.dumps(expected,indent=2))
print(json.dumps({'bundle':bundle,'files':list(files)}))
