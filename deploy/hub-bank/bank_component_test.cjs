const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync(process.argv[2],'utf8'),a=source.indexOf('function gs({setPage:'),b=source.indexOf('}function ',a)+1;
assert(a>=0&&b>a);const component=source.slice(a,b);
for(const amount of [null,0,123.45]){
  const context={Date,Intl,Number,String,
    _:{useState:v=>[v,()=>{}],useEffect(){},useMemo:f=>f()},
    W:{Fragment:'fragment',jsx:(type,props)=>({type,props}),jsxs:(type,props)=>({type,props})},
    Yo:()=>({range:{from:'2026-11-01',to:'2026-11-30'}}),
    Go:()=>({data:{items:[],ml_connected:true,totals:{released:100,pending:80,pending_count:1,released_count:1},pending_all:{amount:80,count:1,next_7_days:80},bank_balance:{amount,as_of:'2026-11-20T23:45:05Z',missing_accounts:amount===null?1:0,accounts:[]}}}),
    G:{},K:new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'}),ha:'release-icon',ya:'pending-icon',Ta:'total-icon',U:'calendar-icon',
    Ko(){},Vo:v=>String(v).toLowerCase(),Jo:v=>v||'',Do:v=>v||'',zo:()=> '2026-11-20',Zo:(v,s,p)=>`${v} ${v===1?s:p}`,qo:v=>String(v)
  };
  for(const match of component.matchAll(/\)\(([A-Za-z_$][\w$]*),\{/g))if(!(match[1] in context))context[match[1]]=match[1];
  vm.createContext(context);vm.runInContext(component,context);
  const tree=context.gs({setPage(){},company:'1',companies:[]}),nodes=[];
  function walk(n){if(!n||typeof n!=='object')return;if(Array.isArray(n)){n.forEach(walk);return;}nodes.push(n);walk(n.props?.children);}
  walk(tree);
  const indicators=nodes.find(n=>n.props?.className==='seller-indicators');
  const bank=indicators.props.children[0];
  assert.equal(bank.props.children[2].props.children,'Saldo líquido da conta');
  const rendered=bank.props.children[3].props.children;
  if(amount===null)assert.equal(rendered,'Não disponível');else assert.equal(rendered.props.value,amount);
  assert(JSON.stringify(tree).includes('Dívida em aberto no Mercado Livre: valor ainda não confirmado'));
}
console.log('Bank balance rendering preserves zero, unknown and confirmed amounts.');
