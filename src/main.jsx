import React, { useEffect, useLayoutEffect, useMemo, useRef, useState, useId } from 'react';
import { flushSync } from 'react-dom';
import { createRoot } from 'react-dom/client';
import gsap from 'gsap';
import {
  CalendarDays, Check, ChevronDown, ChevronLeft, ChevronRight, Clock3, Download, FileText, LayoutDashboard, Link2, Menu, Package, Plus, RefreshCw, Search, Settings, ShoppingBag, WalletCards, X, Zap, AlertCircle, TrendingUp, Info as InfoIcon, Percent, CircleCheck, Hourglass, CalendarClock, Boxes, Tag, CircleDollarSign, Calculator, Store, MessageCircle
} from 'lucide-react';
import './styles.css';
import './polish.css';
import FinancialChart from './FinancialChart';
import { profitTimeline } from './chart-data';
import { priceForMargin, saleProfit } from './calculator';
import { addDays, monthGrid, rangePresets, sortRange } from './calendar';
import { centeredPhoto } from './photo';
import { api, monthRange, currentMonth, parseMoney } from './api';

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const reduceMotion = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
const motion = seconds => reduceMotion ? 0 : seconds;

// Valor que "conta" até o número novo (GSAP). Sem animação para quem pediu movimento reduzido.
function CountUp({ value, format = v => BRL.format(v) }) {
  const ref = useRef(null); const counted = useRef(false);
  useLayoutEffect(() => {
    const el = ref.current; if (!el) return;
    const target = Number(value) || 0;
    if (counted.current || !target) {
      el.textContent = format(target);
      const pulse = gsap.fromTo(el, { opacity: .35 }, { opacity: 1, duration: motion(0.35), clearProps: 'opacity' });
      return () => pulse.kill();
    }
    counted.current = true; const state = { v: 0 };
    el.textContent = format(0);
    const tween = gsap.to(state, { v: target, duration: motion(0.9), ease: 'power2.out', onUpdate: () => { el.textContent = format(state.v); }, onComplete: () => { el.textContent = format(target); } });
    return () => { tween.kill(); el.textContent = format(target); };
  }, [value]);
  return <span className="count-up" ref={ref}>{format(Number(value) || 0)}</span>;
}

const shortDate = value => value ? new Intl.DateTimeFormat('pt-BR',{day:'2-digit',month:'short'}).format(new Date(`${String(value).slice(0,10)}T12:00:00`)).replace('.','') : 'Sem data';

const NAV = [
  { title: 'VENDAS', items: [['Dashboard', LayoutDashboard], ['Vendas', ShoppingBag], ['Curva ABC', TrendingUp]] },
  { title: 'FINANCEIRO', items: [['Recebimentos', WalletCards], ['DRE', FileText]] },
  { title: 'GERENCIAMENTO', items: [['Produtos', Package], ['Anúncios', Link2], ['Inventário Full', Zap], ['Calculadora', Calculator]] },
];

// Seções de Configurações, escolhidas no segundo menu lateral.
const SETTINGS = [
  ['Contas', Store, 'Cada empresa se conecta à sua própria conta do Mercado Livre (que traz também o Mercado Pago). Ao clicar em Conectar ML, o Mercado Livre pede para autorizar o Hub com a conta que estiver logada no navegador: entre com a conta da empresa certa antes de autorizar. A mesma conta não pode ser ligada às duas empresas. Depois de conectar, vendas, anúncios, fretes e repasses são atualizados sozinhos a cada 10 minutos.'],
  ['Impostos', Percent, 'ICMS estimado: valor vendido × alíquota de ICMS menos custo de compra cadastrado × unidades vendidas × a mesma alíquota. O custo operacional, as tarifas e o frete do vendedor não entram nessa compensação. Exemplo: venda 150 × 18% = 27; compra 132 × 18% = 23,76; diferença = 3,24. Pressupõe que o custo informado corresponda à base com crédito aproveitável da nota de entrada. As demais alíquotas mantêm a regra gerencial sobre o lucro positivo da venda. Saldo negativo de ICMS representa crédito estimado, sem simular reembolso.'],
  ['Relatórios', MessageCircle, 'O Hub manda as vendas pelo WhatsApp, usando a API oficial da Meta. A mensagem leva o resumo e um botão para o PDF com tudo que foi vendido; ele abre sem senha e vence em 30 dias. O envio sai no horário marcado. Se o Mercado Livre ainda não sincronizou no dia, espera até 2 horas para não mandar venda incompleta. Falhas são tentadas de novo a cada 10 minutos, até 5 vezes.'],
];

// Ícone ⓘ no canto: a explicação detalhada aparece ao passar o mouse, focar pelo teclado ou tocar. align="right" abre para a esquerda (cartões no canto direito).
function Info({ children, align = 'left' }) {
  const [open, setOpen] = useState(false); const ref = useRef(null); const tip = useRef(null);
  useEffect(() => {
    if (!open) return;
    const outside = e => { if (!ref.current?.contains(e.target)) setOpen(false); };
    const escape = e => { if (e.key === 'Escape') setOpen(false); };
    document.addEventListener('pointerdown', outside); document.addEventListener('keydown', escape);
    return () => { document.removeEventListener('pointerdown', outside); document.removeEventListener('keydown', escape); };
  }, [open]);
  // Puxa o balão de volta quando ele passaria da borda da tela.
  useLayoutEffect(() => {
    if (!open || !tip.current) return;
    const box = tip.current.getBoundingClientRect(); const edge = document.documentElement.clientWidth - 12;
    const shift = box.right > edge ? edge - box.right : Math.max(0, 12 - box.left);
    if (shift) Object.assign(tip.current.style, { marginLeft: `${shift}px`, marginRight: `${-shift}px` });
  }, [open]);
  // Com mouse quem abre e fecha é o ponteiro; o clique alterna só no toque e no teclado.
  const mouse = value => e => { if (e.pointerType === 'mouse') setOpen(value); };
  return <span className={`info ${align}`} ref={ref} onPointerEnter={mouse(true)} onPointerLeave={mouse(false)}>
    <button type="button" className="info-btn" aria-label="O que é isso?" aria-expanded={open} onClick={e => { if (e.nativeEvent.pointerType !== 'mouse') setOpen(o => !o); }} onFocus={e => { if (e.target.matches(':focus-visible')) setOpen(true); }} onBlur={() => setOpen(false)}><InfoIcon size={15} /></button>
    {open && <span role="tooltip" className="info-tip" ref={tip}>{children}</span>}
  </span>;
}

// Aviso no topo das telas; a ação, quando existe, é um link-button dentro do texto.
function Alert({ icon: Icon = AlertCircle, ok = false, children }) {
  return <div className={`source-alert${ok ? ' ok' : ''}`} role="status"><Icon size={16} /><span>{children}</span></div>;
}

// Ícone SVG numa caixinha arredondada com a cor do cartão; entra com um "pop" do GSAP ao abrir a tela.
function IconBox({ icon: Icon, tone, size = 18, className = '' }) {
  return <span className={`icon-box ${className}`} style={tone ? { '--tone': tone } : undefined} aria-hidden="true"><Icon size={size} /></span>;
}
const PageIcon = ({ name }) => <IconBox icon={NAV.flatMap(g => g.items).find(([label]) => label === name)?.[1] || Settings} className="title" size={20} />;

// Empresas quando não há API (modo demonstrativo).
const DEMO_COMPANIES = [{ id: 1, name: 'Pet Delivery', short: 'PD', color: '#f97316', connected: false }, { id: 2, name: 'TudoPraPet', short: 'TP', color: '#2fb371', connected: false }];

// Símbolo da empresa: as iniciais na cor dela.
function CompanySymbol({ company, size = 'md' }) {
  const [broken, setBroken] = useState(false);
  if (company.logo_url && !broken) return <img className={`company-symbol ${size} photo`} style={{ '--c': company.color }} src={company.logo_url} alt="" title={company.name} onError={() => setBroken(true)} />;
  return <span className={`company-symbol ${size}`} style={{ '--c': company.color }} title={company.name}>{company.short}</span>;
}

// Foto do anúncio do ML numa linha de tabela (sem foto: um ícone no lugar).
function Thumb({ src }) {
  const [brokenSrc, setBrokenSrc] = useState(null);
  const [centered, setCentered] = useState({});
  useEffect(() => {
    let alive = true;
    if (src) centeredPhoto(src).then(url => { if (alive) setCentered({ src, url }); });
    return () => { alive = false; };
  }, [src]);
  return src && brokenSrc !== src ? <img className="row-thumb" src={centered.src === src ? centered.url : src} alt="" loading="lazy" onError={() => setBrokenSrc(src)} /> : <span className="row-thumb empty" aria-hidden="true"><Package size={16} /></span>;
}

// Símbolos das empresas de uma linha (ids null = das duas).
function CompanyTag({ ids, companies }) {
  const list = ids == null ? companies : companies.filter(c => ids.includes(c.id));
  if (!list.length) return null;
  return <span className="company-tag" title={list.map(c => c.name).join(' e ')}>{list.map(c => <CompanySymbol key={c.id} company={c} size="sm" />)}</span>;
}

// Topo do menu: a empresa dos dados (uma das duas ou as duas juntas) com a seta para trocar. Fica salva neste navegador.
function CompanyPicker({ value, companies, onChange }) {
  const [open, setOpen] = useState(false); const ref = useRef(null); const menuRef = useRef(null);
  useEffect(() => {
    if (!open) return;
    const outside = e => { if (!ref.current?.contains(e.target)) setOpen(false); };
    const escape = e => { if (e.key === 'Escape') setOpen(false); };
    document.addEventListener('mousedown', outside); document.addEventListener('keydown', escape);
    return () => { document.removeEventListener('mousedown', outside); document.removeEventListener('keydown', escape); };
  }, [open]);
  useLayoutEffect(() => {
    if (!open || !menuRef.current || reduceMotion) return;
    const tl = gsap.timeline();
    tl.from(menuRef.current, { opacity: 0, y: -8, scale: .98, transformOrigin: '0% 0%', duration: .2, ease: 'power2.out' })
      .from(menuRef.current.children, { opacity: 0, x: -8, duration: .2, stagger: .04, ease: 'power2.out' }, '-=.08');
    return () => tl.kill();
  }, [open]);
  const options = [{ id: 'all', name: 'Todas as empresas' }, ...companies.map(c => ({ ...c, id: String(c.id) }))];
  const current = options.find(o => o.id === value) || options[0];
  const symbol = o => o.id === 'all' ? <span className="company-stack">{companies.map(c => <CompanySymbol key={c.id} company={c} size="sm" />)}</span> : <CompanySymbol company={o} />;
  return <div className="company-switch" ref={ref}>
    <button type="button" className="logo" aria-haspopup="listbox" aria-expanded={open} aria-label={`Trocar empresa: ${current.name}`} onClick={() => setOpen(o => !o)}>
      {current.id === 'all' ? <img className="logo-mark" src="/logo.svg" alt="" width="36" height="36" /> : <CompanySymbol company={current} size="lg" />}<div><strong>{current.name}</strong><span>Hub de vendas</span></div><ChevronDown size={17} className={open ? 'flip' : ''} />
    </button>
    {open && <div className="source-menu" ref={menuRef} role="listbox" aria-label="Empresa">{options.map(o => <button type="button" role="option" aria-selected={o.id === value} key={o.id} className={o.id === value ? 'active' : ''} onClick={() => { onChange(o.id); setOpen(false); }}>
      {symbol(o)}<div className="source-picker-text"><strong>{o.name}</strong><small>{o.id === 'all' ? 'As duas juntas' : o.connected ? 'Mercado Livre conectado' : 'Mercado Livre não conectado'}</small></div>{o.id === value && <Check size={16} />}
    </button>)}</div>}
  </div>;
}

function Logo() {
  return <div className="logo"><img className="logo-mark" src="/logo.svg" alt="" width="36" height="36"/><div><strong>Hub de vendas</strong><span>Mercado Livre</span></div></div>;
}

const userName = user => user ? capitalize(user.split('@')[0].split(/[._-]/)[0]) : 'Administrador';

function Sidebar({ page, setPage, open, setOpen, user, company, companies, onCompany }) {
  const name = userName(user); const rail = page === 'Configurações';
  const navRef = useRef(null); const markRef = useRef(null); const placed = useRef(false); const wasRail = useRef(false);
  useLayoutEffect(() => {
    const nav = navRef.current, mark = markRef.current; if (!nav || !mark) return;
    const active = nav.querySelector('button.active'); const expanding = wasRail.current && !rail; wasRail.current = rail;
    if (!active) { gsap.to(mark, { opacity: 0, duration: motion(.2), overwrite: true }); return; }
    // Saindo de Configurações, só mede depois que o menu terminou de abrir (as posições mudam durante a animação).
    gsap.to(mark, { y: () => active.offsetTop, height: () => active.offsetHeight, opacity: 1, duration: placed.current ? motion(.45) : 0, delay: expanding ? motion(.38) : 0, ease: 'power3.out', overwrite: true });
    placed.current = true;
  }, [page]);
  return <aside className={`sidebar ${open ? 'open' : ''}`}>
    <div className="side-head">{rail ? <Logo /> : <CompanyPicker value={company} companies={companies} onChange={c => { onCompany(c); setOpen(false); }} />}</div>
    <button className="mobile-close side-mobile-close" aria-label="Fechar menu" onClick={() => setOpen(false)}><X size={20}/></button>
    <nav ref={navRef}><span className="nav-mark" ref={markRef} aria-hidden="true" />
      {NAV.map((group, g) => <React.Fragment key={group.title}><p className={`nav-title${g ? ' space' : ''}`}>{group.title}</p>
        {group.items.map(([label, Icon]) => <button key={label} title={rail ? label : undefined} className={page === label ? 'active' : ''} onClick={() => {setPage(label); setOpen(false)}}><Icon size={19}/><span>{label}</span></button>)}
      </React.Fragment>)}
    </nav>
    <div className="side-bottom">
      <button title={rail ? 'Configurações' : undefined} className={rail ? 'active' : ''} onClick={()=>{setPage('Configurações'); setOpen(false)}}><Settings size={18}/><span>Configurações</span></button>
      <div className="user"><div>{name.charAt(0)}</div><span><strong>{name}</strong><small>{user || 'Administrador'}</small></span></div>
    </div>
  </aside>
}

// Segundo menu lateral (o principal encolhe para só ícones). Nas telas menores sobra só a linha de seções, no topo da página.
function SettingsNav({ open, tab, onTab, onBack, user }) {
  const [query, setQuery] = useState(''); const needle = normalizeText(query.trim());
  useEffect(() => { if (!open) setQuery(''); }, [open]);
  // A busca olha também a explicação da seção: "whatsapp" acha Relatórios e "icms" acha Impostos.
  const items = SETTINGS.filter(([label, , help]) => normalizeText(`${label} ${help}`).includes(needle));
  const name = userName(user);
  return <div className="settings-nav">
    <div className="settings-nav-head"><button type="button" aria-label="Voltar" onClick={onBack}><ChevronLeft size={20}/></button><strong>Configurações</strong></div>
    <label className="settings-nav-search"><Search size={17}/><input value={query} onChange={e => setQuery(e.target.value)} onKeyDown={e => { if (e.key === 'Enter' && items.length) { onTab(items[0][0]); setQuery(''); } }} placeholder="Pesquisar configurações" aria-label="Pesquisar configurações" /></label>
    <nav aria-label="Seções de Configurações">
      {items.map(([label, Icon]) => <button key={label} type="button" className={tab === label ? 'active' : ''} aria-current={tab === label ? 'page' : undefined} onClick={() => onTab(label)}><Icon size={18}/><span>{label}</span></button>)}
      {!items.length && <p role="status">Nada encontrado.</p>}
    </nav>
    <div className="settings-nav-user"><div aria-hidden="true">{name.charAt(0)}</div><span><strong>{name}</strong><small>{user || 'Administrador'}</small></span></div>
  </div>;
}

function Header({ onMenu, onSync, companyName, loadedAt }) {
  return <header>
    <button className="menu-btn" onClick={onMenu} aria-label="Abrir menu"><Menu size={21}/></button>
    <strong className="header-company">{companyName}</strong>
    <div className="header-actions">{loadedAt && <div className="updated"><Clock3 size={14}/><span>Atualizado às {loadedAt.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}</span></div>}<button className="sync-btn" onClick={onSync} aria-label="Sincronizar tudo"><RefreshCw size={16}/><span>Sincronizar tudo</span></button></div>
  </header>
}

const isoDate=d=>`${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`;
const parseIso=value=>new Date(`${value}T12:00:00`);

const normalizeText=value=>String(value||'').normalize('NFD').replace(/[̀-ͯ]/g,'').toLowerCase();



const capitalize=text=>text.charAt(0).toUpperCase()+text.slice(1);
const monthLong=ym=>capitalize(new Intl.DateTimeFormat('pt-BR',{month:'long',year:'numeric'}).format(parseIso(`${ym}-01`)));
const shiftMonth=(ym,delta)=>{const [y,m]=ym.split('-').map(Number);const d=new Date(y,m-1+delta,1);return `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}`};

// Busca dados da API e só entrega a resposta dos parâmetros atuais: nunca mostra dados de outra fonte ou período.
function useRemote(params, load, peek) {
  const key=JSON.stringify(params);
  const [state,setState]=useState(()=>({key,data:peek?.()||null,error:''}));
  const [version,setVersion]=useState(0);
  useEffect(()=>{
    let active=true;
    setState({key,data:peek?.()||null,error:''});
    load().then(data=>{if(active)setState({key,data,error:''})}).catch(e=>{if(active)setState(s=>({key,data:s.key===key?s.data:null,error:e.message}))});
    return()=>{active=false};
  },[key,version]);
  const mine=state.key===key;
  return {data:mine?state.data:null,error:mine?state.error:'',reload:()=>{api.expireCashFlow();setVersion(v=>v+1)}};
}

// CSV separado por ";" e com BOM, para abrir direto no Excel com acentos.
function downloadCsv(filename, header, rows) {
  const cell=v=>`"${String(v??'').replace(/"/g,'""')}"`;
  const csv=[header,...rows].map(r=>r.map(cell).join(';')).join('\r\n');
  const url=URL.createObjectURL(new Blob(['﻿'+csv],{type:'text/csv;charset=utf-8'}));
  const link=document.createElement('a');link.href=url;link.download=filename;document.body.appendChild(link);link.click();link.remove();
  setTimeout(()=>URL.revokeObjectURL(url),1000);
}
const csvMoney=v=>Number(v||0).toFixed(2).replace('.',',');
const csvDate=v=>v?new Intl.DateTimeFormat('pt-BR').format(parseIso(String(v).slice(0,10))):'';

// Filtro de período compartilhado: "Por mês" (com setas) ou "Por período" (datas livres).
function usePeriod() {
  const now=new Date();
  const [mode,setMode]=useState('month');
  const [month,setMonth]=useState(currentMonth);
  const [from,setFrom]=useState(isoDate(new Date(now.getFullYear(),now.getMonth(),1)));
  const [to,setTo]=useState(isoDate(now));
  const range=useMemo(()=>mode==='custom'?{from,to}:monthRange(month),[mode,month,from,to]);
  const text=mode==='custom'?`de ${new Intl.DateTimeFormat('pt-BR').format(parseIso(from))} a ${new Intl.DateTimeFormat('pt-BR').format(parseIso(to))}`:`em ${new Intl.DateTimeFormat('pt-BR',{month:'long',year:'numeric'}).format(parseIso(`${month}-01`))}`;
  return {mode,setMode,month,setMonth,from,setFrom,to,setTo,range,text};
}

// Calendário próprio (o do navegador não aceita o visual do Hub). Setas do teclado andam pelos dias.
const WEEKDAYS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
function Calendar({ from, to, initial, onPick, onHover }) {
  const [month, setMonth] = useState(initial.slice(0, 7)); const [focus, setFocus] = useState(initial); const grid = useRef(null);
  const today = isoDate(new Date());
  const turn = delta => { const m = shiftMonth(month, delta); setMonth(m); setFocus(`${m}-01`); };
  const move = e => {
    const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
    if (!step) return;
    e.preventDefault();
    const day = addDays(focus, step);
    flushSync(() => { setFocus(day); setMonth(day.slice(0, 7)); });
    grid.current.querySelector(`[data-day="${day}"]`).focus(); onHover?.(day);
  };
  return <div className="calendar">
    <div className="calendar-head"><button type="button" onClick={() => turn(-1)} aria-label="Mês anterior"><ChevronLeft size={17} /></button><strong aria-live="polite">{monthLong(month)}</strong><button type="button" onClick={() => turn(1)} aria-label="Próximo mês"><ChevronRight size={17} /></button></div>
    <div className="calendar-grid" ref={grid} onKeyDown={move}>
      {WEEKDAYS.map(d => <span key={d} aria-hidden="true">{d}</span>)}
      {monthGrid(month).map(day => {
        const cls = [day.slice(0, 7) !== month && 'other', day === today && 'today', day >= from && day <= to && 'in', day === from && 'start', day === to && 'end'].filter(Boolean).join(' ');
        return <button type="button" key={day} data-day={day} className={cls} tabIndex={day === focus ? 0 : -1} aria-pressed={day === from || day === to} aria-current={day === today ? 'date' : undefined} aria-label={csvDate(day)} onClick={() => onPick(day)} onPointerEnter={() => onHover?.(day)}><i>{Number(day.slice(8))}</i></button>;
      })}
    </div>
  </div>;
}

// Botão de data que abre um balão na camada superior (popover): não é cortado por tabelas e fecha ao clicar fora ou com Esc.
function DatePopover({ text, label, disabled, className = '', children }) {
  const id = useId(); const ref = useRef(null); const [open, setOpen] = useState(false);
  return <><button type="button" className="date-field" popoverTarget={id} disabled={disabled} aria-label={label}><CalendarDays size={16} /><span>{text}</span><ChevronDown size={15} /></button>
    <div id={id} ref={ref} popover="auto" className={`date-popover ${className}`} onClick={e => e.preventDefault()} onBeforeToggle={e => setOpen(e.newState === 'open')} onToggle={e => { if (e.newState === 'open') ref.current.querySelector('[data-day][tabindex="0"]')?.focus(); }}>{open && children(() => ref.current.hidePopover())}</div></>;
}

function DateField({ value, onChange, label, disabled }) {
  return <DatePopover text={csvDate(value)} label={`${label}: ${csvDate(value)}`} disabled={disabled}>{close => <Calendar from={value} to={value} initial={value} onPick={day => { onChange(day); close(); }} />}</DatePopover>;
}

function RangeCalendar({ from, to, onChange }) {
  const [start, setStart] = useState(null); const [hover, setHover] = useState(null);
  const [a, b] = start ? sortRange(start, hover) : [from, to];
  return <>
    <div className="range-presets">{rangePresets(isoDate(new Date())).map(([label, f, t]) => <button type="button" key={label} className={!start && f === from && t === to ? 'active' : ''} onClick={() => onChange(f, t)}>{label}</button>)}</div>
    <div><Calendar from={a} to={b} initial={to} onHover={start ? setHover : undefined} onPick={day => start ? onChange(...sortRange(start, day)) : (setStart(day), setHover(day))} />
      <p className="range-hint" role="status">{start ? `De ${csvDate(start)}: escolha a data final` : 'Escolha a data inicial'}</p></div>
  </>;
}

function PeriodPicker({period}) {
  const {mode,setMode,month,setMonth,from,setFrom,to,setTo}=period;
  return <>
    <div className="flow-mode"><button className={mode==='month'?'active':''} onClick={()=>setMode('month')}>Por mês</button><button className={mode==='custom'?'active':''} onClick={()=>setMode('custom')}>Por período</button></div>
    {mode==='month'
      ?<div className="month-picker"><button onClick={()=>setMonth(shiftMonth(month,-1))} aria-label="Mês anterior"><ChevronLeft size={18}/></button><span><CalendarDays size={16}/>{monthLong(month)}</span><button onClick={()=>setMonth(shiftMonth(month,1))} aria-label="Próximo mês"><ChevronRight size={18}/></button></div>
      :<DatePopover className="range" text={from===to?csvDate(from):`${csvDate(from)} – ${csvDate(to)}`} label={`Período: de ${csvDate(from)} a ${csvDate(to)}`}>{close=><RangeCalendar from={from} to={to} onChange={(f,t)=>{setFrom(f);setTo(t);close()}}/>}</DatePopover>}
  </>;
}

const countLabel=(n,one,many)=>`${Number(n)} ${Number(n)===1?one:many}`;

const UNITS = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 3 });

const PCT = v => `${Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
const RATE = v => `${Number(v || 0).toLocaleString('pt-BR', { maximumFractionDigits: 2 })}%`; // alíquota de imposto: 9,25% não pode virar 9,3%
const signed = v => Number(v) < 0 ? 'negative' : 'positive';
const PROFIT_SORTS = {
  products: [['profit', 'Maior lucro'], ['revenue', 'Maior faturamento'], ['margin', 'Pior margem'], ['units', 'Mais vendidos']],
  sales: [['recent', 'Mais recentes'], ['profit', 'Maior lucro'], ['margin', 'Pior margem']],
};

const PROFIT_SERIES = [
  { key: 'revenue', label: 'Faturamento', color: '#8170ff' },
  { key: 'net', label: 'Líquido após taxas', color: '#009fe3' },
  { key: 'profit', label: 'Lucro', color: '#2cba83' },
  { key: 'ticket', label: 'Ticket médio', color: '#85cf77' },
];

function ProfitAnalytics({ data, range, section = 'all' }) {
  const [group, setGroup] = useState('day');
  // Os dias que ainda não chegaram ficam de fora: senão a linha despenca para zero no fim do mês corrente.
  const today = isoDate(new Date()); const until = range.from <= today && range.to > today ? today : range.to;
  const timeline = useMemo(() => profitTimeline(data?.sales || [], range.from, until, group), [data, range.from, until, group]);
  const t = data?.totals;
  const indicators = [
    { label: 'Faturamento', icon: ShoppingBag, value: t?.revenue, color: '#8170ff', note: t ? countLabel(t.orders, 'pedido', 'pedidos') : ' ', info: 'Soma do valor dos produtos vendidos no período (preço × quantidade). Não inclui o frete pago pelo comprador. Pedidos cancelados não entram.' },
    { label: 'Líquido após taxas', icon: WalletCards, value: t ? t.revenue - t.fee - t.shipping : 0, color: '#009fe3', info: 'Faturamento menos a tarifa de venda do Mercado Livre e a parte do frete paga pelo vendedor. É o que o Mercado Pago repassa das vendas.' },
    { label: 'Lucro', icon: CircleDollarSign, value: t?.profit, color: '#2cba83', info: 'Venda menos custo de compra, custo operacional, tarifas, frete do vendedor e impostos. No ICMS, o débito da venda é compensado pelo crédito estimado sobre o custo de compra. O custo operacional reduz o lucro e não gera crédito de ICMS. Sem custo cadastrado, lucro e impostos são estimativas incompletas.' },
    { label: 'Margem', icon: Percent, value: t?.margin, color: '#2cba83', percent: true, info: 'Lucro dividido pelo faturamento: quanto sobra de cada R$ 100 vendidos.' },
  ];
  return <>
    {section !== 'chart' && <section className="seller-indicators" aria-label="Resumo de rentabilidade">{indicators.map(indicator => <article key={indicator.label} style={{ '--indicator-color': indicator.color }}>
      <Info align="right">{indicator.info}</Info><IconBox icon={indicator.icon} tone={indicator.color} /><span>{indicator.label}</span><strong className={t && indicator.value < 0 ? 'is-negative' : ''}>{t ? <CountUp value={indicator.value} format={indicator.percent ? PCT : v => BRL.format(v)} /> : '—'}</strong>{indicator.note && <small>{indicator.note}</small>}
    </article>)}</section>}
    {section !== 'indicators' && data && <section className="panel seller-revenue">
      <div className="seller-chart-heading"><div><h2>Resumo de receitas<Info>Faturamento, líquido após taxas, lucro e ticket médio de cada dia (ou semana) do período. Passe o mouse em um ponto para ver os valores; clique nos nomes da legenda para esconder ou mostrar uma linha.</Info></h2></div><div className="flow-group" role="group" aria-label="Agrupamento das receitas"><button aria-pressed={group === 'day'} className={group === 'day' ? 'active' : ''} onClick={() => setGroup('day')}>Dia</button><button aria-pressed={group === 'week'} className={group === 'week' ? 'active' : ''} onClick={() => setGroup('week')}>Semana</button></div></div>
      <FinancialChart items={timeline.items} series={PROFIT_SERIES} title="Resumo de receitas: faturamento, líquido após taxas, lucro e ticket médio" detail={row => `${countLabel(row.orders, 'venda', 'vendas')} · ${countLabel(row.units, 'unidade vendida', 'unidades vendidas')}`} />
      {timeline.undated > 0 && <p className="seller-chart-notice">{countLabel(timeline.undated, 'pedido sem data não aparece', 'pedidos sem data não aparecem')} no gráfico.</p>}
      <div className="seller-chart-footer"><span><ShoppingBag size={15} />{countLabel(t.orders, 'pedido', 'pedidos')}</span><span>Ticket médio <b>{BRL.format(t.orders ? t.revenue / t.orders : 0)}</b></span></div>
    </section>}
  </>;
}

// Dashboard, Vendas e Curva ABC: as três telas leem o mesmo cálculo de lucro do período (/api/profit).
const PROFIT_PAGES = {
  dashboard: { title: 'Dashboard', help: 'Resumo das vendas do Mercado Livre no período escolhido: quanto foi vendido, quanto sobra depois das tarifas e do frete do ML, e o lucro depois do custo dos produtos e do imposto. Pedidos cancelados não entram. O imposto segue o regime e as alíquotas de cada empresa, em Configurações.' },
  sales: { title: 'Vendas', help: 'Cada venda do Mercado Livre no período, com o que sobrou depois do custo dos produtos, da tarifa de venda, do frete pago pelo vendedor e do imposto. Pedidos do mesmo carrinho viram uma venda só, porque dividem o mesmo frete. Pedidos cancelados não entram.' },
  abc: { title: 'Curva ABC', help: 'Os produtos ordenados pelo faturamento do período. Curva A são os que, somados do maior para o menor, fazem os primeiros 80% do faturamento; B, os próximos 15%; C, os últimos 5%. Mostra onde está o dinheiro e onde focar estoque e anúncio.' },
};
const ABC_INFO = { A: 'Produtos que, somados do maior para o menor faturamento, fazem os primeiros 80% do faturamento do período. São os que mais pesam no caixa.', B: 'Produtos que fazem os próximos 15% do faturamento do período (de 80% a 95%).', C: 'Produtos que fazem os últimos 5% do faturamento do período: vendem pouco em valor.' };

function AbcCards({ products }) {
  return <section className="abc-cards">{['A', 'B', 'C'].map(k => {
    const group = (products || []).filter(p => p.abc === k); const sum = f => group.reduce((a, p) => a + Number(p[f] || 0), 0);
    const revenue = sum('revenue'), profit = sum('profit');
    return <article key={k} className={`panel abc-card abc-${k}`}><h2>Curva {k}</h2><Info align="right">{ABC_INFO[k]}</Info>
      <dl><div><dt>Unidades vendidas</dt><dd>{products ? UNITS.format(sum('units')) : '—'}</dd></div><div><dt>Produtos diferentes</dt><dd>{products ? group.length : '—'}</dd></div>
        <div><dt>Faturamento</dt><dd>{products ? BRL.format(revenue) : '—'}</dd></div>
        <div><dt>Custo de compra</dt><dd>{products ? BRL.format(sum('purchase_cost')) : '—'}</dd></div>
        <div><dt>Custo operacional</dt><dd>{products ? BRL.format(sum('operational_cost')) : '—'}</dd></div>
        <div><dt>Lucro</dt><dd className={products ? signed(profit) : ''}>{products ? `${BRL.format(profit)} (${PCT(revenue ? profit / revenue * 100 : 0)})` : '—'}</dd></div></dl>
    </article>;
  })}</section>;
}

function CostHeaders({ unit = false }) {
  const suffix = unit ? '/UN.' : null;
  return <><th className="num" title="Custo de aquisição dos produtos">COMPRA{suffix}</th><th className="num" title="Custo operacional: reduz o lucro e não gera crédito de ICMS">OPERACIONAL{suffix}</th><th className="num" title="Compra + operacional, já incluídos no cálculo do lucro">CUSTO TOTAL{suffix}</th></>;
}

function CostCells({ purchase, operational, total }) {
  const amount = value => value == null ? '—' : BRL.format(value);
  return <><td className="num" data-label="Compra">{amount(purchase)}</td><td className="num cost-operational" data-label="Operacional">{amount(operational)}</td><td className="num" data-label="Custo total">{amount(total)}</td></>;
}

function SalesTable({ sales, companies, showTag, compact = false }) {
  const soldAt = value => {
    if (!value) return 'Sem data';
    let iso = String(value).replace(' ', 'T');
    if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(iso) && !/(Z|[+-]\d{2}:?\d{2})$/.test(iso)) iso += '-03:00';
    const date = new Date(iso);
    return Number.isFinite(date.getTime()) ? date.toLocaleString('pt-BR', { timeZone: 'America/Sao_Paulo', dateStyle: 'short', timeStyle: 'short' }) : 'Sem data';
  };
  return <table className="products-table profit-table sales-table">
    <thead><tr><th>DATA</th><th>PEDIDO</th><th className="num">FATURAMENTO</th><CostHeaders />{!compact && <><th className="num">TARIFA</th><th className="num">FRETE</th><th className="num">IMPOSTO</th></>}<th className="num">LUCRO</th><th className="num">MARGEM</th></tr></thead>
    <tbody>{sales.map(x => <tr key={`${x.company_id}|${x.id}`}>
      <td className="sale-date wide">{soldAt(x.sold_at)}</td>
      <td className="wide"><div className="thumb-cell"><Thumb src={x.thumbnail} /><div><strong>{showTag && <CompanyTag ids={[x.company_id]} companies={companies} />}{x.items[0] ? `${x.items[0].name}${x.items.length > 1 ? ` + ${countLabel(x.items.length - 1, 'item', 'itens')}` : ''}` : 'Pedido sem itens'}</strong><small>{x.customer}{x.order_ref ? ` · #${x.order_ref}` : ''}</small><span className="ml-tags"><MlTag>{x.channel}</MlTag>{(x.tags || []).map(tag => <MlTag key={tag}>{tag}</MlTag>)}{x.missing_cost > 0 && <span className="flag">sem custo</span>}{x.ml_pending && <span className="flag wait">frete pendente</span>}</span></div></div></td>
      <td className="num" data-label="Faturamento">{BRL.format(x.revenue)}</td>
      <CostCells purchase={x.purchase_cost ?? x.cost} operational={x.operational_cost ?? 0} total={x.cost} />
      {!compact && <><td className="num" data-label="Tarifa">{BRL.format(x.fee)}</td><td className="num" data-label="Frete">{BRL.format(x.shipping)}</td><td className="num" data-label="Imposto">{BRL.format(x.tax)}</td></>}
      <td className={`num ${signed(x.profit)}`} data-label="Lucro">{BRL.format(x.profit)}</td><td className={`num ${signed(x.margin)}`} data-label="Margem">{PCT(x.margin)}</td>
    </tr>)}</tbody>
  </table>;
}

function ProfitPage({ setPage, mode, company, companies, revision = 0 }) {
  const period = usePeriod(); const { range } = period;
  const res = useRemote(['profit', company, range.from, range.to, revision], () => api.profit(company, range.from, range.to), () => api.peekProfit(company, range.from, range.to));
  const showTag = company === 'all';
  const data = res.data; const t = data?.totals; const info = PROFIT_PAGES[mode];
  const dashboard = mode === 'dashboard'; const view = mode === 'sales' ? 'sales' : 'products';
  const [sort, setSort] = useState(dashboard ? 'revenue' : PROFIT_SORTS[view][0][0]);
  const [query, setQuery] = useState(''); const [onlyMissing, setOnlyMissing] = useState(false); const [limit, setLimit] = useState(dashboard ? 15 : 50); const [ship, setShip] = useState('all');
  useEffect(() => setLimit(dashboard ? 15 : 50), [sort, query, onlyMissing, ship, range.from, range.to]);
  const needle = normalizeText(query.trim());
  const byMetric = (a, b) => sort === 'margin' ? a.margin - b.margin : sort === 'recent' ? String(b.sold_at || '').localeCompare(String(a.sold_at || '')) : b[sort] - a[sort];
  const products = useMemo(() => (data?.products || []).filter(x => (!onlyMissing || x.missing_cost) && (!needle || normalizeText(`${x.name} ${x.code}`).includes(needle))).sort(byMetric), [data, needle, sort, onlyMissing]);
  const sales = useMemo(() => (data?.sales || []).filter(x => (ship === 'all' || x.channel === ship) && (!onlyMissing || x.missing_cost > 0) && (!needle || normalizeText(`${x.customer} ${x.order_ref} ${x.channel} ${x.items.map(i => i.name).join(' ')}`).includes(needle))).sort(byMetric), [data, needle, sort, onlyMissing, ship]);
  const list = view === 'products' ? products : sales;
  const recentSales = useMemo(() => [...(data?.sales || [])].sort((a, b) => String(b.sold_at || '').localeCompare(String(a.sold_at || ''))).slice(0, 10), [data]);
  const exportCsv = () => view === 'products'
    ? downloadCsv(`lucro-produtos-${range.from}-a-${range.to}.csv`, ['Curva', 'Código', 'Produto', 'Unidades', 'Pedidos', 'Faturamento', 'Custo de compra', 'Custo operacional', 'Custo total', 'Tarifa ML', 'Frete ML', 'Imposto', 'Lucro', 'Margem %', 'Lucro por unidade', 'Sem custo'],
        products.map(x => [x.abc, x.code, x.name, String(x.units).replace('.', ','), x.orders, csvMoney(x.revenue), csvMoney(x.purchase_cost), csvMoney(x.operational_cost), csvMoney(x.cost), csvMoney(x.fee), csvMoney(x.shipping), csvMoney(x.tax), csvMoney(x.profit), csvMoney(x.margin), csvMoney(x.unit_profit), x.missing_cost ? 'sim' : '']))
    : downloadCsv(`lucro-vendas-${range.from}-a-${range.to}.csv`, ['Data', 'Venda ML (pacote ou pedido)', 'Comprador', 'Envio', 'Itens', 'Faturamento', 'Frete pago pelo comprador', 'Custo de compra', 'Custo operacional', 'Custo total', 'Tarifa ML', 'Frete ML', 'Imposto', 'Lucro', 'Margem %'],
        sales.map(x => [csvDate(x.sold_at), x.order_ref, x.customer, x.channel, x.items.map(i => `${UNITS.format(i.qty)}x ${i.name}`).join(' | '), csvMoney(x.revenue), csvMoney(x.freight), csvMoney(x.purchase_cost), csvMoney(x.operational_cost), csvMoney(x.cost), csvMoney(x.fee), csvMoney(x.shipping), csvMoney(x.tax), csvMoney(x.profit), csvMoney(x.margin)]));
  const cards = t ? [
    ['Custo de compra', -(t.purchase_cost ?? t.cost), 'Custo de aquisição dos produtos associados aos anúncios, vezes as unidades vendidas. É a base de compra usada na estimativa do crédito de ICMS.'],
    ['Custo operacional', -(t.operational_cost ?? 0), 'Operacional por unidade × unidades vendidas. Já está descontado no lucro e não gera crédito de ICMS. Compra + operacional formam o custo total.'],
    ['Tarifas do ML', -t.fee, `Tarifa de venda que o Mercado Livre cobra em cada unidade (comissão + custo fixo), somada nas ${countLabel(t.orders, 'venda', 'vendas')} do período.`],
    ['Frete pago no ML', -t.shipping, 'Parte do frete que o Mercado Livre cobra do vendedor (frete grátis, Full, Flex). O frete pago pelo comprador não entra aqui.'],
    ['Impostos', -t.tax, data.tax_regime === 'real'
      ? `ICMS estimado: débito da venda ${BRL.format(t.icms_debit || 0)} − crédito da compra ${BRL.format(t.icms_credit || 0)} = saldo ${BRL.format(t.icms_balance || 0)}. Usa ${RATE(data.icms)} na venda e na compra, conforme a marcação de ICMS. O crédito usa apenas o custo de compra, sem custo operacional, tarifas ou frete do vendedor. PIS + COFINS (${RATE(data.pis_cofins)}) mantém a regra gerencial sobre o lucro positivo, conforme a marcação de monofásico.`
      : data.tax_regime === null ? 'Cada empresa usa sua configuração. No ICMS, débito da venda menos crédito estimado da compra; as demais alíquotas mantêm a regra gerencial sobre o lucro positivo. Consulte Configurações.'
      : `${RATE(data.tax_rate)} sobre o lucro positivo da venda: valor dos produtos menos custo, tarifas e frete do vendedor, antes do imposto. Prejuízo tem imposto zero nesta regra gerencial. A alíquota fica em Configurações.`],
  ] : [];
  return <>
    <section className="page-heading"><div><h1><PageIcon name={info.title}/>{info.title}<Info>{info.help}</Info></h1></div><button className="primary" onClick={() => setPage('Produtos')}><Package size={17} /> Produtos e custos</button></section>
    <div className="section-bar products-bar profit-bar">
      <div className="period-picker"><PeriodPicker period={period} />{!data && !res.error && <RefreshCw className="spin period-loading" size={16} />}</div>
    </div>
    {res.error && <div className="flow-inline-error bills-error"><AlertCircle size={15} />{res.error}</div>}
    {data && <div className="profit-alerts">
      {!data.ml_connected && <Alert>O Hub ainda não está conectado ao Mercado Livre: as vendas aparecem depois da conexão. <button className="link-button" onClick={() => setPage('Configurações')}>Conectar</button></Alert>}
      {data.ml_connected && !data.ml_orders_synced_at && <Alert icon={Clock3}>Mercado Livre conectado: as vendas chegam na próxima sincronização (a cada 10 minutos).</Alert>}
      {t.ml_pending > 0 && <Alert icon={Clock3}>{countLabel(t.ml_pending, 'venda ainda sem', 'vendas ainda sem')} o frete consultado: entra na próxima sincronização.</Alert>}
      {t.missing_cost_products > 0 && <Alert>{countLabel(t.missing_cost_products, 'produto vendido está', 'produtos vendidos estão')} sem custo: o anúncio não está associado a um produto com custo. O custo conta como zero; lucro e imposto são estimativas incompletas.{' '}
        {!dashboard && <button className="link-button" onClick={() => setOnlyMissing(v => !v)}>{onlyMissing ? 'Mostrar todos' : 'Ver quais'}</button>}{' '}<button className="link-button" onClick={() => setPage('Anúncios')}>Associar</button></Alert>}
      {!data.tax_configured && <Alert>{company === 'all' ? 'Falta o imposto de alguma empresa' : 'Falta o imposto desta empresa'}: informe o regime (Simples ou Lucro Real) e as alíquotas em Configurações para o lucro descontar os impostos. <button className="link-button" onClick={() => setPage('Configurações', 'Impostos')}>Configurar</button></Alert>}
    </div>}
    {dashboard && <ProfitAnalytics data={data} range={range} section="indicators" />}
    {mode === 'abc' ? <AbcCards products={data?.products} /> : <section className="summary-strip profit-costs">{(cards.length ? cards : [['Custo de compra'], ['Custo operacional'], ['Tarifas do ML'], ['Frete pago no ML'], ['Impostos']]).map(([label, value, hint]) =>
      <div key={label}><span>{label}{hint && <Info>{hint}</Info>}</span><strong>{t ? <CountUp value={value} /> : '—'}</strong></div>)}</section>}
    {dashboard && t && t.cancelled > 0 && <p className="profit-exclusions">{countLabel(t.cancelled, 'pedido cancelado excluído', 'pedidos cancelados excluídos')}</p>}
    {mode !== 'abc' && data?.channels?.length > 1 && <section className="channel-chips" aria-label="Resultado por tipo de envio">{data.channels.filter(c => ship === 'all' || c.channel === ship).map(c => <div key={c.channel}><strong>{c.channel}</strong><span>{BRL.format(c.revenue)} · {countLabel(c.orders, 'pedido', 'pedidos')}</span><b className={signed(c.profit)}>Lucro {BRL.format(c.profit)} · {PCT(c.margin)}</b></div>)}</section>}
    {dashboard && <section className="panel products-panel recent-sales" aria-label="Últimas vendas">
      <div className="panel-head tx-head"><div><h2>Últimas vendas<Info>As 10 vendas mais recentes do período selecionado, com compra, operacional e lucro já calculados.</Info></h2></div><button onClick={() => setPage('Vendas')}>Ver todas <ChevronRight size={15} /></button></div>
      {!data && !res.error ? <div className="day-loading"><RefreshCw className="spin" size={18} /> Carregando últimas vendas...</div>
        : recentSales.length ? <div className="table-wrap"><SalesTable sales={recentSales} companies={companies} showTag={showTag} compact /></div>
        : data && <div className="empty-row">Nenhuma venda neste período.</div>}
    </section>}
    {dashboard && <ProfitAnalytics data={data} range={range} section="chart" />}
    <section className="panel products-panel">
      {dashboard ? <div className="panel-head tx-head"><div><h2>Top 15 produtos<Info>Os 15 produtos que mais faturaram no período, com custo, tarifas, imposto e lucro de cada um. Para ver todos e mudar a ordem, abra a Curva ABC.</Info></h2></div><button onClick={() => setPage('Curva ABC')}>Ver todos <ChevronRight size={15} /></button></div>
      : <div className="day-toolbar">
        <div className="tabs">{PROFIT_SORTS[view].map(([id, label]) => <button key={id} className={sort === id ? 'active' : ''} onClick={() => setSort(id)}>{label}</button>)}</div>
        {view === 'sales' && <ShippingTabs value={ship} onChange={setShip} labels={(data?.sales || []).map(x => x.channel)} />}
        <label className="day-search"><Search size={16} /><input value={query} onChange={e => setQuery(e.target.value)} placeholder={view === 'products' ? 'Buscar produto ou código...' : 'Buscar cliente, pedido ou produto...'} /></label>
        <button className="export" onClick={exportCsv} disabled={!data}><Download size={15} /> Excel</button>
      </div>}
      {!data && !res.error ? <div className="day-loading"><RefreshCw className="spin" size={18} /> Calculando o lucro...</div>
      : <div className="table-wrap">{view === 'products'
        ? <table className="products-table profit-table">
          <thead><tr><th>#</th><th>PRODUTO</th><th className="num">UNID.</th><th className="num">FATURAMENTO</th><CostHeaders /><th className="num">TARIFA + FRETE</th><th className="num">IMPOSTO</th><th className="num">LUCRO</th><th className="num">MARGEM</th><th className="num">LUCRO<wbr />/UN.</th></tr></thead>
          <tbody>{products.slice(0, limit).map((x, i) => <tr key={`${x.code}|${x.name}`}>
            <td className="rank-cell"><span className="rank">{i + 1}</span></td>
            <td className="wide"><div className="thumb-cell"><Thumb src={x.thumbnail} /><div><strong>{showTag && <CompanyTag ids={x.companies} companies={companies} />}{x.name}</strong><small><span className={`abc ${x.abc}`} title="Curva ABC pelo faturamento">{x.abc}</span>{x.code ? `SKU ${x.code}` : 'Sem SKU'}{x.missing_cost && <span className="flag">sem custo</span>}</small></div></div></td>
            <td className="num" data-label="Unidades">{UNITS.format(x.units)}</td>
            <td className="num" data-label="Faturamento">{BRL.format(x.revenue)}</td>
            <CostCells purchase={x.purchase_cost ?? x.cost} operational={x.operational_cost ?? 0} total={x.cost} />
            <td className="num" data-label="Tarifa + frete">{BRL.format(x.fee + x.shipping)}</td>
            <td className="num" data-label="Imposto">{BRL.format(x.tax)}</td>
            <td className={`num ${signed(x.profit)}`} data-label="Lucro">{BRL.format(x.profit)}</td>
            <td className={`num ${signed(x.margin)}`} data-label="Margem">{PCT(x.margin)}</td>
            <td className="num" data-label="Lucro/un.">{BRL.format(x.unit_profit)}</td>
          </tr>)}</tbody></table>
        : <SalesTable sales={sales.slice(0, limit)} companies={companies} showTag={showTag} />}
        {data && list.length === 0 && <div className="empty-row">{needle || onlyMissing || ship !== 'all' ? 'Nada encontrado com esse filtro.' : 'Nenhuma venda neste período.'}</div>}
        {!dashboard && list.length > limit && <button className="days-toggle" onClick={() => setLimit(l => l + 50)}>Mostrar mais {Math.min(50, list.length - limit)} de {list.length - limit} <ChevronDown size={17} /></button>}
      </div>}
    </section>
  </>;
}

// Tags no padrão do painel do ML (Full, Premium, Catálogo...), com a cor do tipo.
const LISTING_TYPES = { gold_pro: 'Premium', gold_special: 'Clássico', free: 'Grátis' };
const SHIPPING_LABELS = { fulfillment: 'Full', self_service: 'Flex', xd_drop_off: 'Coleta / agência', drop_off: 'Coleta / agência', cross_docking: 'Coleta / agência' };
const LISTING_STATUS = { paused: 'pausado', closed: 'encerrado', inactive: 'inativo', under_review: 'em revisão' };
const ML_TAG_TONE = { Full: 'full', Flex: 'flex', Premium: 'premium', Catálogo: 'catalog', Reclamação: 'alert', 'Risco de fraude': 'alert', 'Cupom/desconto': 'coupon' };
function MlTag({ children }) { return <span className={`ml-tag ${ML_TAG_TONE[children] || ''}`}>{children}</span>; }

// Filtro pelo tipo de envio; só aparecem os tipos que existem na lista.
function ShippingTabs({ value, onChange, labels }) {
  const found = ['Full', 'Coleta / agência', 'Flex', 'Outro envio', 'Envio não informado'].filter(label => labels.includes(label));
  if (!found.length) return null;
  return <div className="tabs" role="group" aria-label="Tipo de envio">{[['all', 'Todos os envios'], ...found.map(label => [label, label])].map(([id, label]) => <button key={id} type="button" className={value === id ? 'active' : ''} aria-pressed={value === id} onClick={() => onChange(id)}>{label}</button>)}</div>;
}
const shippingOf = x => x.logistic_type ? SHIPPING_LABELS[x.logistic_type] || 'Outro envio' : 'Envio não informado';

// Promoção em andamento no ML: preço com desconto, campanha e prazo.
const PROMO_TYPES = { DEAL: 'Campanha', MARKETPLACE_CAMPAIGN: 'Campanha do ML', SELLER_CAMPAIGN: 'Campanha do vendedor', PRICE_DISCOUNT: 'Desconto individual', DOD: 'Oferta do dia', LIGHTNING: 'Oferta relâmpago', SMART_LIGHTNING: 'Oferta relâmpago', VOLUME: 'Desconto por quantidade', PRE_NEGOTIATED: 'Desconto pré-acordado', SMART: 'Campanha automática', PRICE_MATCHING: 'Preço competitivo', UNHEALTHY_STOCK: 'Liquidação Full', SELLER_COUPON_CAMPAIGN: 'Cupom', BANK: 'Campanha com banco' };
const promoName = c => c.name || PROMO_TYPES[c.type] || 'Promoção';
const promoEnds = at => !at ? '' : String(at).slice(0, 10) === isoDate(new Date()) ? ' · acaba hoje' : ` · até ${shortDate(at)}`;
function PromoTags({ promo }) {
  if (!promo) return null;
  return promo.campaigns.length
    ? promo.campaigns.map((c, i) => <span key={i} className="ml-tag promo" title={PROMO_TYPES[c.type] || 'Promoção'}><Tag size={11} />{promoName(c)}{promoEnds(c.ends_at)}</span>)
    : <span className="ml-tag promo"><Tag size={11} />Em promoção</span>;
}
// Nas listas, uma etiqueta só, do tamanho das outras: desconto e o prazo que vence primeiro. As campanhas ficam no título.
function PromoTag({ promo }) {
  if (!promo) return null;
  const ends = promo.campaigns.map(c => c.ends_at).filter(Boolean).sort()[0];
  const until = !ends ? '' : ends.slice(0, 10) === isoDate(new Date()) ? ' até hoje' : ` até ${ends.slice(8, 10)}/${ends.slice(5, 7)}`;
  const what = promo.price != null ? `−${Math.round(promo.discount)}%` : promo.campaigns[0] ? promoName(promo.campaigns[0]) : 'Promoção';
  return <span className="ml-tag promo" title={promo.campaigns.map(c => promoName(c) + promoEnds(c.ends_at)).join('\n') || 'Em promoção'}><Tag size={11} />{what}{until}</span>;
}
function ListingPrice({ listing }) {
  const promo = listing.promo;
  if (promo?.price == null) return listing.price !== null ? BRL.format(listing.price) : '—';
  return <><b className="promo-price">{BRL.format(promo.price)}</b><small><s>{BRL.format(promo.regular_price)}</s></small></>;
}

// Anúncios do ML associados aos produtos internos, de onde vem o custo. Associa sozinho pelo SKU; aqui dá para trocar, desfazer ou marcar kit.
function ListingsPage({ setPage, company, companies, onCalculate }) {
  const showTag = company === 'all';
  const [data, setData] = useState(null); const [error, setError] = useState('');
  const [filter, setFilter] = useState('all'); const [ship, setShip] = useState('all'); const [query, setQuery] = useState(''); const [editing, setEditing] = useState(null); const [limit, setLimit] = useState(50);
  const load = () => api.mlListings(company).then(d => { setData(d); setError(''); }).catch(e => setError(e.message));
  useEffect(() => { load(); }, []);
  useEffect(() => setLimit(50), [filter, ship, query]);
  const needle = normalizeText(query.trim());
  const items = useMemo(() => (data?.items || []).filter(x => (filter === 'all' || (filter === 'promo' ? x.promo : filter === 'unlinked' ? x.product_id === null : x.product_id !== null))
    && (ship === 'all' || shippingOf(x) === ship)
    && (!needle || normalizeText(`${x.title} ${x.item_id} ${x.sku} ${x.product_name}`).includes(needle))), [data, filter, ship, needle]);
  const synced = at => new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(at.replace(' ', 'T')));
  const t = data?.totals;
  return <>
    <section className="page-heading"><div><h1><PageIcon name="Anúncios"/>Anúncios<Info>Todos os anúncios (e variações) do Mercado Livre. Cada um precisa estar associado a um produto, que é de onde vem o custo usado no lucro. A associação é automática quando o SKU do anúncio é igual ao SKU do produto; quando não bater, use Associar ou Trocar. Em kits, informe quantas unidades do produto saem em cada venda (ex.: kit com 2 = 2). O ícone da calculadora abre a simulação de lucro com os dados do anúncio.</Info></h1></div><button className="primary" onClick={() => setPage('Produtos')}><Package size={17} /> Produtos</button></section>
    {error && <div className="flow-inline-error bills-error"><AlertCircle size={15} />{error}</div>}
    {data && !data.ml_connected && <Alert>O Hub ainda não está conectado ao Mercado Livre: os anúncios aparecem depois da conexão. <button className="link-button" onClick={() => setPage('Configurações')}>Conectar</button></Alert>}
    {data?.photos_missing > 0 && <Alert>{countLabel(data.photos_missing, 'anúncio ainda sem', 'anúncios ainda sem')} foto na conexão do Mercado Livre. Confira a permissão de leitura de Publicação e sincronização no aplicativo que fornece o acesso e sincronize novamente. Se continuar sem foto, confira os erros da sincronização.</Alert>}
    <section className="summary-strip">
      <div><span>Anúncios e variações</span><strong>{t ? t.listings : '—'}</strong><small>{data?.listings_synced_at ? `Lista atualizada em ${synced(data.listings_synced_at)}` : 'Os vendidos aparecem pelos pedidos'}</small></div>
      <div><span>Em promoção<Info>Anúncios e variações ativos com promoção em andamento no Mercado Livre: desconto no preço, campanha, oferta relâmpago, cupom ou desconto por quantidade. Promoções agendadas e convites ainda não aceitos não entram. Consultado a cada hora.</Info></span><strong>{data?.promos_synced_at ? t.promo : '—'}</strong><small>{!data ? ' ' : data.promos_synced_at ? `Consultado em ${synced(data.promos_synced_at)}` : 'Aguardando a primeira consulta'}</small></div>
      <div><span>Associados<Info>Anúncios ligados a um produto. É do produto que vem o custo usado no lucro.</Info></span><strong>{t ? t.linked : '—'}</strong></div>
      <div><span>Não associados<Info>Anúncios sem produto: nas vendas deles o custo conta como zero e o lucro aparece maior do que é. Use o filtro Não associados e clique em Associar.</Info></span><strong className={t?.unlinked ? 'negative' : ''}>{t ? t.unlinked : '—'}</strong></div>
    </section>
    <section className="panel products-panel">
      <div className="day-toolbar">
        <div className="tabs">{[['all', 'Todos'], ['promo', 'Em promoção'], ['unlinked', 'Não associados'], ['linked', 'Associados']].map(([id, label]) => <button key={id} className={filter === id ? 'active' : ''} onClick={() => setFilter(id)}>{label}</button>)}</div>
        <ShippingTabs value={ship} onChange={setShip} labels={(data?.items || []).map(shippingOf)} />
        <label className="day-search"><Search size={16} /><input value={query} onChange={e => setQuery(e.target.value)} placeholder="Buscar anúncio, MLB, SKU ou produto..." /></label>
      </div>
      {!data && !error ? <div className="day-loading"><RefreshCw className="spin" size={18} /> Carregando anúncios...</div>
      : <div className="table-wrap"><table className="products-table listings-table">
        <thead><tr><th>ANÚNCIO</th><th className="num">PREÇO</th><th className="num">ESTOQUE</th><th className="num">VENDAS 30 DIAS</th><th>PRODUTO</th><CostHeaders /><th><span className="sr-only">Ações</span></th></tr></thead>
        <tbody>{items.slice(0, limit).map(x => { const key = `${x.item_id}|${x.variation_id}`; return <React.Fragment key={key}><tr>
          <td className="wide"><div className="listing-cell"><Thumb key={x.thumbnail || x.item_id} src={x.thumbnail} /><div><strong>{showTag && <CompanyTag ids={[x.company_id]} companies={companies} />}{x.permalink ? <a href={x.permalink} target="_blank" rel="noopener">{x.title}</a> : x.title}</strong>
            <small>{x.item_id}{x.variation_id ? ` · variação ${x.variation_id}` : ''} · SKU {x.sku || '—'}</small>
            <span className="ml-tags">{x.logistic_type && <MlTag>{SHIPPING_LABELS[x.logistic_type] || 'Outro envio'}</MlTag>}{LISTING_TYPES[x.listing_type] && <MlTag>{LISTING_TYPES[x.listing_type]}</MlTag>}{Number(x.catalog_listing) === 1 && <MlTag>Catálogo</MlTag>}{x.status && x.status !== 'active' && <span className="flag wait">{LISTING_STATUS[x.status] || x.status}</span>}<PromoTag promo={x.promo} /></span></div></div></td>
          <td className="num" data-label="Preço"><ListingPrice listing={x} /></td>
          <td className="num" data-label="Estoque">{x.available_quantity == null ? '—' : <span className={Number(x.available_quantity) > 0 ? '' : 'negative'}>{UNITS.format(x.available_quantity)}</span>}</td>
          <td className="num" data-label="Vendas 30 dias">{UNITS.format(x.sold_30d)} un.<small>{BRL.format(x.revenue_30d)}</small></td>
          <td className="linked-product wide" data-label="Produto">{x.components.length > 1 ? <><strong title={x.components.map(c => c.name).join(' + ')}>Kit: {x.components.map(c => `${UNITS.format(c.units)}× ${c.name}`).join(' + ')}</strong><small>{x.components.length} produtos · {x.components.some(c => !(c.cost > 0)) ? <span className="flag">produto sem custo no kit</span> : 'custo de todos somado'}</small></>
            : x.product_name ? <><strong title={x.product_name}>{x.product_name}</strong><small>{x.units_per_sale !== 1 ? `${UNITS.format(x.units_per_sale)} un. por venda · ` : ''}SKU {x.product_sku || '—'} · {x.link_source === 'manual' ? 'escolhido na tela' : 'pelo SKU'}{!(x.product_cost > 0) && <>{' '}<span className="flag">sem custo</span></>}</small></> : <span className="flag">{x.link_source === 'manual' ? 'desassociado' : 'não associado'}</span>}</td>
          <CostCells purchase={x.sale_purchase_cost} operational={x.sale_operational_cost} total={x.sale_cost} />
          <td className="row-actions wide"><div><button className="secondary icon-only" onClick={() => onCalculate(x)} title="Calcular lucro" aria-label={`Calcular lucro de ${x.title}`}><Calculator size={16} /></button><button className="secondary" onClick={() => setEditing(editing === key ? null : key)}>{editing === key ? 'Fechar' : x.product_name ? 'Trocar' : 'Associar'}</button></div></td>
        </tr>{editing === key && <tr className="link-editor-row"><td colSpan={9}><AssociationEditor listing={x} onDone={() => { setEditing(null); load(); }} /></td></tr>}</React.Fragment>; })}</tbody>
      </table>
      {data && items.length === 0 && <div className="empty-row">{needle || filter !== 'all' || ship !== 'all' ? 'Nenhum anúncio com esse filtro.' : 'Nenhum anúncio ainda: eles chegam com a sincronização do Mercado Livre.'}</div>}
      {items.length > limit && <button className="days-toggle" onClick={() => setLimit(l => l + 50)}>Mostrar mais {Math.min(50, items.length - limit)} de {items.length - limit} <ChevronDown size={17} /></button>}
      </div>}
    </section>
  </>;
}

// Produtos de um anúncio (busca por nome ou SKU), cada um com as unidades que saem em cada venda.
// Um produto só, ou vários num kit com produtos diferentes (ex.: 1 antipulgas + 1 vermífugo).
function AssociationEditor({ listing, onDone }) {
  const [query, setQuery] = useState(listing.product_name || listing.sku || '');
  const [results, setResults] = useState([]); const [state, setState] = useState('');
  const [parts, setParts] = useState(() => listing.components.map(c => ({ id: c.product_id, title: c.name, units: String(c.units).replace('.', ',') })));
  const add = p => { setParts(list => list.some(x => x.id === p.id) ? list : [...list, { id: p.id, title: p.title, units: '1' }]); setState(''); };
  const setUnits = (id, units) => setParts(list => list.map(x => x.id === id ? { ...x, units } : x));
  useEffect(() => {
    const q = query.trim(); if (q.length < 2) { setResults([]); return; }
    let active = true; const timer = setTimeout(() => api.searchHubProducts(String(listing.company_id), q).then(d => { if (active) setResults(d.items); }).catch(e => { if (active) setState(e.message); }), 250);
    return () => { active = false; clearTimeout(timer); };
  }, [query]);
  const save = async list => {
    const sent = list.map(x => ({ product_id: x.id, units: parseMoney(x.units) }));
    if (sent.some(x => !(x.units > 0))) { setState('Informe as unidades por venda de cada produto.'); return; }
    setState('Salvando...');
    try { await api.associateListing(listing.item_id, listing.variation_id, sent); api.expireCashFlow(); onDone(); }
    catch (e) { setState(e.message); }
  };
  return <div className="link-editor">
    <label className="day-search"><Search size={16} /><input autoFocus value={query} onChange={e => setQuery(e.target.value)} placeholder="Buscar produto por nome ou SKU..." aria-label="Buscar produto" /></label>
    <div className="link-results">{results.map(p => <button key={p.id} className={parts.some(x => x.id === p.id) ? 'active' : ''} onClick={() => add(p)}><strong>{p.title}</strong><small>SKU {p.sku || '—'} · {p.cost > 0 ? `custo ${BRL.format(p.cost)}` : 'sem custo'}{p.extra_cost > 0 ? ` + ${BRL.format(p.extra_cost)} operacional/un.` : ''}</small></button>)}
      {query.trim().length >= 2 && !results.length && <small>Nenhum produto encontrado. Cadastre em Produtos.</small>}</div>
    <div className="kit-parts">
      <span>{parts.length > 1 ? `Kit com ${parts.length} produtos` : 'Produto'}<Info>Clique num produto da busca para colocar no anúncio. Num kit, informe cada produto e suas unidades por venda. O ICMS de cada componente compensa o débito sobre sua parte da venda com o crédito estimado sobre seu custo de compra × unidades. Custos operacionais e tarifas não entram no crédito.</Info></span>
      {!parts.length && <small>Nenhum produto escolhido.</small>}
      {parts.map(x => <div key={x.id} className="kit-part"><b>{x.title}</b>
        <label>Unidades por venda <input inputMode="decimal" value={x.units} onChange={e => setUnits(x.id, e.target.value)} aria-label={`Unidades de ${x.title} em cada venda do anúncio`} /></label>
        <button type="button" className="secondary" onClick={() => setParts(list => list.filter(y => y.id !== x.id))} aria-label={`Tirar ${x.title} do anúncio`}><X size={15} /></button></div>)}
    </div>
    <div className="link-actions">
      <button className="primary" disabled={!parts.length || state === 'Salvando...'} onClick={() => save(parts)}>Salvar associação</button>
      {listing.product_id && <button className="secondary" onClick={() => save([])}>Desassociar</button>}
      {state && <small>{state}</small>}
    </div>
  </div>;
}

// Produtos internos: custo de compra e custo operacional (embalagem, etiqueta...) por unidade.
function HubProductsPage({ company, companies }) {
  const [data, setData] = useState(null); const [error, setError] = useState('');
  const [query, setQuery] = useState(''); const [filter, setFilter] = useState('all'); const [limit, setLimit] = useState(50); const [editing, setEditing] = useState(null);
  const load = () => api.hubProducts(company).then(d => { setData(d.items); setError(''); }).catch(e => setError(e.message));
  useEffect(() => { load(); }, []);
  useEffect(() => setLimit(50), [query, filter]);
  const needle = normalizeText(query.trim());
  const items = useMemo(() => (data || []).filter(x => (filter === 'all' || (filter === 'missing' ? x.cost <= 0 : x.listings > 0)) && (!needle || normalizeText(`${x.title} ${x.sku}`).includes(needle))), [data, needle, filter]);
  const done = saved => { setEditing(null); if (saved) load(); };
  return <>
    <section className="page-heading"><div><h1><PageIcon name="Produtos"/>Produtos<Info>Custo de compra é o valor de aquisição por unidade, usado para estimar o crédito de ICMS. Custo operacional é o gasto adicional por unidade vendida, como embalagem e etiqueta: reduz o lucro e não gera crédito de ICMS. O lucro desconta os dois custos, multiplicados pelas unidades vendidas. O cadastro inicial veio dos custos da Olist; altere aqui quando o custo mudar.</Info></h1></div><button className="primary" onClick={() => setEditing('new')}><Plus size={17} /> Novo produto</button></section>
    {error && <div className="flow-inline-error bills-error"><AlertCircle size={15} />{error}</div>}
    <section className="summary-strip">
      <div><span>Produtos</span><strong>{data ? data.length : '—'}</strong></div>
      <div><span>Sem custo<Info>Produtos com custo zero. Se algum deles vender, o lucro aparece maior do que é. Clique em Editar e preencha o custo.</Info></span><strong className={data?.some(x => x.cost <= 0) ? 'negative' : ''}>{data ? data.filter(x => x.cost <= 0).length : '—'}</strong></div>
      <div><span>Com anúncio associado<Info>Produtos que já têm pelo menos um anúncio do Mercado Livre ligado a eles. A associação é feita na tela Anúncios.</Info></span><strong>{data ? data.filter(x => x.listings > 0).length : '—'}</strong></div>
    </section>
    <section className="panel products-panel">
      <div className="day-toolbar">
        <div className="tabs">{[['all', 'Todos'], ['missing', 'Sem custo'], ['linked', 'Com anúncio']].map(([id, label]) => <button key={id} className={filter === id ? 'active' : ''} onClick={() => setFilter(id)}>{label}</button>)}</div>
        <label className="day-search"><Search size={16} /><input value={query} onChange={e => setQuery(e.target.value)} placeholder="Buscar produto ou SKU..." /></label>
      </div>
      {editing === 'new' && <div className="product-form-new"><ProductForm onDone={done} company={company} companies={companies} /></div>}
      {!data && !error ? <div className="day-loading"><RefreshCw className="spin" size={18} /> Carregando produtos...</div>
      : <div className="table-wrap"><table className="products-table hub-products-table">
        <thead><tr><th>SKU</th><th>EMPRESA</th><th>PRODUTO</th><CostHeaders unit /><th className="num">ANÚNCIOS</th><th><span className="sr-only">Ações</span></th></tr></thead>
        <tbody>{items.slice(0, limit).map(x => editing === x.id
          ? <tr key={x.id} className="link-editor-row"><td colSpan={8}><ProductForm product={x} onDone={done} company={company} companies={companies} /></td></tr>
          : <tr key={x.id}><td data-label="SKU">{x.sku || '—'}</td><td data-label="Empresa"><CompanyTag ids={x.company_id === null ? null : [x.company_id]} companies={companies} /></td><td className="wide first"><strong>{x.title}</strong>{!(x.cost > 0) && <span className="flag">sem custo de compra</span>}</td><CostCells purchase={x.cost} operational={x.extra_cost} total={x.cost + x.extra_cost} /><td className="num" data-label="Anúncios">{x.listings}</td><td className="row-actions"><div><button className="secondary" onClick={() => setEditing(x.id)}>Editar</button></div></td></tr>)}</tbody>
      </table>
      {data && items.length === 0 && <div className="empty-row">{needle || filter !== 'all' ? 'Nenhum produto com esse filtro.' : 'Nenhum produto cadastrado.'}</div>}
      {items.length > limit && <button className="days-toggle" onClick={() => setLimit(l => l + 50)}>Mostrar mais {Math.min(50, items.length - limit)} de {items.length - limit} <ChevronDown size={17} /></button>}
      </div>}
    </section>
  </>;
}

function ProductForm({ product, onDone, company, companies }) {
  const money = v => v ? Number(v).toFixed(2).replace('.', ',') : '';
  const [form, setForm] = useState({ sku: product?.sku || '', title: product?.title || '', cost: money(product?.cost), extra: money(product?.extra_cost),
    owner: product ? (product.company_id === null ? '' : String(product.company_id)) : (company === 'all' ? '' : company),
    from: new Date().toLocaleDateString('sv-SE', { timeZone: 'America/Sao_Paulo' }), fixPast: false });
  const [state, setState] = useState(''); const [confirm, setConfirm] = useState(false);
  const set = k => e => { setForm(f => ({ ...f, [k]: e.target.value })); setState(''); };
  const save = async e => {
    e.preventDefault();
    const cost = parseMoney(form.cost) ?? 0, extra = parseMoney(form.extra) ?? 0;
    // O imposto do produto é marcado em Configurações: aqui só é repassado, para salvar o custo não apagar as marcações.
    if (!(cost >= 0) || !(extra >= 0)) { setState('Custo inválido'); return; }
    setState('Salvando...');
    try { await api.saveHubProduct({ id: product?.id ?? null, company_id: form.owner === '' ? null : Number(form.owner), sku: form.sku, title: form.title, cost, extra_cost: extra, monofasico: !!product?.monofasico, icms: product ? product.icms : true, cost_from: form.from, fix_past: form.fixPast }); api.expireCashFlow(); onDone(true); }
    catch (err) { setState(err.message); }
  };
  const remove = async () => {
    if (!confirm) { setConfirm(true); return; }
    setState('Excluindo...');
    try { await api.deleteHubProduct(product.id); api.expireCashFlow(); onDone(true); } catch (err) { setState(err.message); }
  };
  return <form className="product-form" onSubmit={save}>
    <label>Empresa<select value={form.owner} onChange={set('owner')}><option value="">As duas</option>{companies.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</select></label>
    <label>SKU<input value={form.sku} onChange={set('sku')} maxLength={150} /></label>
    <label className="grow">Produto<input value={form.title} onChange={set('title')} required maxLength={255} autoFocus /></label>
    <label>Custo de compra (R$/un.)<input inputMode="decimal" value={form.cost} onChange={set('cost')} placeholder="0,00" /></label>
    <label title="Reduz o lucro e não gera crédito de ICMS.">Custo operacional (R$/un.)<input inputMode="decimal" value={form.extra} onChange={set('extra')} placeholder="0,00" /></label>
    {product && <>
      <label title="As vendas antes dessa data continuam com o custo antigo.">Custo vale a partir de<DateField label="Custo vale a partir de" value={form.from} onChange={v => set('from')({ target: { value: v } })} disabled={form.fixPast} /></label>
      <label className="tax-check" title="Use quando o custo estava errado: todas as vendas passam a usar o custo novo."><input type="checkbox" checked={form.fixPast} onChange={e => { setForm(f => ({ ...f, fixPast: e.target.checked })); setState(''); }} />Corrigir também as vendas anteriores</label>
      {product.cost_history?.length > 1 && <small className="cost-history">Histórico do custo: {product.cost_history.map(h => `${h.from === '2000-01-01' ? 'antes' : `desde ${new Date(`${h.from}T12:00`).toLocaleDateString('pt-BR')}`} ${BRL.format(h.purchase_cost)}${h.operational_cost ? ` + ${BRL.format(h.operational_cost)} operacional` : ''}`).join(' · ')}</small>}
    </>}
    <div className="link-actions">
      <button className="primary" disabled={state === 'Salvando...'}>Salvar</button><button type="button" className="secondary" onClick={() => onDone(false)}>Cancelar</button>
      {product && <button type="button" className="secondary danger" onClick={remove}>{confirm ? `Confirmar exclusão${product.listings ? ` (${countLabel(product.listings, 'anúncio fica', 'anúncios ficam')} sem produto)` : ''}` : 'Excluir'}</button>}
      {state && <small>{state}</small>}
    </div>
  </form>;
}

// Repasses das vendas do ML: o que o Mercado Pago já liberou e o que ainda vai liberar, com a data prevista.
function ReceivablesPage({ setPage, company, companies, revision = 0 }) {
  const showTag = company === 'all';
  const period = usePeriod(); const { range } = period;
  const res = useRemote(['receivables', company, range.from, range.to, revision], () => api.receivables(company, range.from, range.to), () => api.peekReceivables(company, range.from, range.to));
  const costResponse = useRemote(['receipt-costs', company, range.from, range.to, revision], () => api.profit(company, range.from, range.to), () => api.peekProfit(company, range.from, range.to));
  const costsBySale = useMemo(() => new Map((costResponse.data?.sales || []).map(x => [`${x.company_id}|${x.order_ref}`, x])), [costResponse.data]);
  const costFor = receipt => receipt.kind === 'freight_credit' ? null : costsBySale.get(`${receipt.company_id}|${receipt.ref}`);
  const data = res.data; const t = data?.totals; const all = data?.pending_all; const bank = data?.bank_balance;
  const [tab, setTab] = useState('all'); const [query, setQuery] = useState(''); const [limit, setLimit] = useState(50); const [kind, setKind] = useState('all');
  useEffect(() => setLimit(50), [tab, query, range.from, range.to, kind]);
  const needle = normalizeText(query.trim());
  const items = useMemo(() => (data?.items || []).filter(x => x.status !== 'cancelled' && (tab === 'all' || x.status === tab) && (kind === 'all' || (x.kind || 'sale') === kind) && (!needle || normalizeText(`${x.buyer} ${x.ref} ${x.items.join(' ')}`).includes(needle))), [data, tab, needle, kind]);
  const exportCsv = () => downloadCsv(`recebimentos-mercado-pago-${range.from}-a-${range.to}.csv`, ['Tipo', 'Data da operação', 'Referência', 'Comprador', 'Itens', 'Bruto', 'Deduções totais', 'Líquido', 'Compra da venda', 'Operacional da venda', 'Custo total da venda', 'Liberação', 'Situação'],
    items.map(x => { const costs = costFor(x); return [x.kind === 'freight_credit' ? 'Crédito de frete' : 'Venda', csvDate(x.sold_at), x.ref, x.buyer || '', x.items.join(' | '), csvMoney(x.gross), x.deductions == null ? '' : csvMoney(x.deductions), x.net === null ? '' : csvMoney(x.net), costs ? csvMoney(costs.purchase_cost) : '', costs ? csvMoney(costs.operational_cost) : '', costs ? csvMoney(costs.cost) : '', x.awaiting_delivery ? '' : csvDate(x.release_at), x.status === 'released' ? 'Liberado' : x.awaiting_delivery ? 'Aguardando entrega' : 'A liberar']; }));
  const today = isoDate(new Date());
  const spDateTime = iso => new Date(iso).toLocaleString('pt-BR', { timeZone: 'America/Sao_Paulo', dateStyle: 'short', timeStyle: 'short' });
  const indicators = [
    ['Saldo líquido da conta', bank?.amount, '#2cba83', bank?.as_of ? `Extrato solicitado em ${spDateTime(bank.as_of)}${bank.stale ? ' · Desatualizado' : ''}` : 'Aguardando extrato oficial', 'Saldo disponível na conta Mercado Pago após as movimentações registradas no extrato, incluindo saques, débitos e compensações. Valores ainda a liberar e dívidas futuras ficam separados. Este é um retrato do extrato, atualizado periodicamente.', CircleCheck],
    ['A liberar', t?.pending, '#e0a100', t ? countLabel(t.pending_count, 'operação', 'operações') : ' ', 'Valor líquido das vendas e créditos de frete do período aguardando liberação pelo Mercado Pago.', Clock3],
    ['A liberar no relatório', all?.amount, '#009fe3', all ? countLabel(all.count, 'operação', 'operações') + (all.awaiting_delivery_count ? ` · ${all.awaiting_delivery_count} aguardando entrega` : '') : ' ', 'Soma das vendas e créditos de frete importados que ainda aguardam liberação, de qualquer data. Outros ajustes da conta podem fazer o a receber do Mercado Pago diferir deste relatório.', Hourglass],
    ['Libera em 7 dias', all?.next_7_days, '#8170ff', all?.next_at ? `Próxima em ${shortDate(all.next_at)}` : 'Nada agendado', 'Quanto do total a liberar tem liberação prevista para os próximos 7 dias. Vendas ainda não entregues ficam de fora: o Mercado Pago só marca a data de liberação depois da entrega.', CalendarClock],
  ];
  return <>
    <section className="page-heading"><div><h1><PageIcon name="Recebimentos"/>Recebimentos<Info>Vendas e créditos de frete recebidos do Mercado Pago. O período usa a data da venda ou da aprovação do crédito. O saldo líquido da conta vem do extrato oficial, com a data da consulta. O histórico de recebimentos liberados aparece separado. Use o filtro Créditos de frete para separar essas operações. Valores sem líquido confirmado ficam fora dos totais.</Info></h1></div></section>
    <div className="section-bar products-bar"><div className="period-picker"><PeriodPicker period={period} />{!data && !res.error && <RefreshCw className="spin period-loading" size={16} />}</div></div>
    {res.error && <div className="flow-inline-error bills-error"><AlertCircle size={15} />{res.error}</div>}
    {costResponse.error && <Alert>Não foi possível carregar os custos das vendas: {costResponse.error}</Alert>}
    {data && !data.ml_connected && <Alert>O Hub ainda não está conectado ao Mercado Livre: os recebimentos aparecem depois da conexão. <button className="link-button" onClick={() => setPage('Configurações')}>Conectar</button></Alert>}
    {(t?.unconfirmed_count > 0 || all?.unconfirmed_count > 0) && <Alert>Há recebimentos sem líquido confirmado pelo Mercado Pago. Eles aparecem como “A confirmar” e não entram nos totais.</Alert>}
    <section className="seller-indicators" aria-label="Resumo dos recebimentos">{indicators.map(([label, value, color, note, help, icon]) => <article key={label} style={{ '--indicator-color': color }}>
      <Info align="right">{help}</Info><IconBox icon={icon} tone={color} /><span>{label}</span><strong>{data ? (value == null ? 'Não disponível' : <CountUp value={value} />) : '—'}</strong><small>{note}</small></article>)}</section>
    {bank && <section className="panel bank-panel" aria-label="Saldo e movimentações da conta">
      <h2>Saldo e movimentações da conta</h2>
      {bank.missing_accounts > 0 && <Alert>{bank.accounts?.length ? 'Falta confirmar o saldo de uma ou mais contas selecionadas. Selecione uma empresa para consultar seu extrato individual.' : 'O saldo será exibido quando o extrato oficial completo estiver disponível.'}</Alert>}
      <p className="bank-note">Dívida em aberto no Mercado Livre: valor ainda não confirmado. Ela pode comprometer liberações futuras. Débitos já registrados no extrato já estão incluídos no saldo acima.</p>
      {(bank.accounts || []).map(account => <div key={account.company_id} className="bank-account">
        <p><b>{(companies || []).find(c => String(c.id) === String(account.company_id))?.name || 'Conta Mercado Pago'}</b> · Extrato solicitado em {spDateTime(account.as_of)}{account.stale ? ' · Desatualizado' : ''}</p>
        <p className="bank-note">Movimentações desde {new Date(account.period_from).toLocaleDateString('pt-BR', { timeZone: 'America/Sao_Paulo' })}. Reservas e estornos podem se compensar: o efeito no saldo é a diferença entre entradas e saídas.</p>
        <div className="table-wrap"><table className="products-table bank-table">
          <thead><tr><th>MOVIMENTAÇÃO</th><th className="num">ENTRADAS</th><th className="num">SAÍDAS</th><th className="num">EFEITO NO SALDO</th></tr></thead>
          <tbody>{(account.groups || []).map(group => <tr key={group.description}><td className="wide"><strong>{group.label}</strong></td><td className="num" data-label="Entradas">{BRL.format(Number(group.credit))}</td><td className="num" data-label="Saídas">{BRL.format(Number(group.debit))}</td><td className={`num ${signed(group.net)}`} data-label="Efeito no saldo">{BRL.format(Number(group.net))}</td></tr>)}</tbody>
        </table></div>
      </div>)}
      <p className="bank-history">Histórico de recebimentos já liberados no período: <b>{BRL.format(t?.released || 0)}</b>. Esse histórico não é o saldo disponível.</p>
    </section>}
    {t?.report_adjustment_count > 0 && <Alert>{countLabel(t.report_adjustment_count, 'recebimento atualizado', 'recebimentos atualizados')} pelo relatório oficial do Mercado Pago: {BRL.format(t.report_adjustment)} em ajustes confirmados. Confira o detalhamento nas linhas abaixo.</Alert>}
    {t?.shipping_count > 0 && <div className="channel-chips"><div><strong>Créditos de frete no período</strong><span>{countLabel(t.shipping_count, 'crédito', 'créditos')}</span><b>{BRL.format(t.shipping_pending || 0)} a liberar · {BRL.format(t.shipping_released || 0)} já liberados</b></div></div>}
    <section className="panel products-panel">
      <div className="day-toolbar">
        <div className="tabs">{[['all', 'Todas'], ['pending', 'A liberar'], ['released', 'Liberadas']].map(([id, label]) => <button key={id} className={tab === id ? 'active' : ''} onClick={() => setTab(id)}>{label}</button>)}</div>
        <div className="tabs" role="group" aria-label="Tipo de recebimento">{[['all', 'Todos os tipos'], ['sale', 'Vendas'], ['freight_credit', 'Créditos de frete']].map(([id, label]) => <button key={id} type="button" className={kind === id ? 'active' : ''} aria-pressed={kind === id} onClick={() => setKind(id)}>{label}</button>)}</div>
        <label className="day-search"><Search size={16} /><input value={query} onChange={e => setQuery(e.target.value)} placeholder="Buscar venda, crédito de frete ou referência..." /></label>
        <button className="export" onClick={exportCsv} disabled={!data}><Download size={15} /> Excel</button>
      </div>
      {!data && !res.error ? <div className="day-loading"><RefreshCw className="spin" size={18} /> Buscando recebimentos...</div>
      : <div className="table-wrap"><table className="products-table receivables-table">
        <caption className="cost-caption">Compra e operacional são custos da venda inteira. O líquido continua sendo o repasse oficial; pagamentos parciais podem repetir os custos da mesma venda.</caption>
        <thead><tr><th>OPERAÇÃO</th><th className="num">BRUTO</th><th className="num">DEDUÇÕES</th><th className="num">LÍQUIDO</th><CostHeaders /><th>LIBERAÇÃO</th></tr></thead>
        <tbody>{items.slice(0, limit).map(x => <tr key={x.payment_id}>
          <td className="wide"><div className="thumb-cell"><Thumb src={x.thumbnail} /><div><strong>{showTag && <CompanyTag ids={[x.company_id]} companies={companies} />}{x.items[0] ? `${x.items[0]}${x.items.length > 1 ? ` + ${countLabel(x.items.length - 1, 'item', 'itens')}` : ''}` : `Venda #${x.ref}`}</strong><small>{shortDate(x.sold_at)} · {x.buyer || 'Comprador'} · #{x.ref}</small></div></div></td>
          <td className="num" data-label="Bruto">{BRL.format(x.gross)}</td>
          <td className="num" data-label="Deduções">{x.deductions == null ? 'A confirmar' : BRL.format(-x.deductions)}</td>
          <td className="num" data-label="Líquido"><b>{x.net === null ? 'A confirmar' : BRL.format(x.net)}</b>{x.net_source === 'official_report' && <small>Ajuste do relatório: {BRL.format(x.report_adjustment)}</small>}</td>
          <CostCells purchase={costFor(x)?.purchase_cost} operational={costFor(x)?.operational_cost} total={costFor(x)?.cost} />
          <td className="release-cell" data-label="Liberação">{x.status === 'released' ? <span className="status">Liberado{x.release_at ? ` em ${shortDate(x.release_at)}` : ''}</span>
            : x.awaiting_delivery ? <span className="status a-conciliar" title={`O Mercado Pago só marca a data de liberação depois da entrega${x.release_at ? `. Data provisória dele: ${shortDate(x.release_at)}` : ''}.`}>Aguardando entrega{x.delivery_eta ? ` · prevista ${shortDate(x.delivery_eta)}` : ''}</span>
            : <span className={`status ${x.release_at && String(x.release_at).slice(0, 10) < today ? 'vencido' : 'a-conciliar'}`}>{x.release_at ? `Libera em ${shortDate(x.release_at)}` : 'Sem data prevista'}</span>}</td>
        </tr>)}</tbody></table>
        {data && items.length === 0 && <div className="empty-row">{needle || tab !== 'all' ? 'Nada encontrado com esse filtro.' : 'Nenhuma operação neste período.'}</div>}
        {items.length > limit && <button className="days-toggle" onClick={() => setLimit(l => l + 50)}>Mostrar mais {Math.min(50, items.length - limit)} de {items.length - limit} <ChevronDown size={17} /></button>}
      </div>}
    </section>
  </>;
}

// Número de aviso do estoque Full: salva ao sair do campo (ou Enter); vazio desliga. O worker manda o WhatsApp quando o estoque chega nele.
function FullAlertInput({ item, company, onSaved, onError }) {
  const [value, setValue] = useState(item.alert ?? ''); const [invalid, setInvalid] = useState(false);
  const save = async () => {
    const text = String(value).trim();
    if (text === String(item.alert ?? '')) return;
    if (text !== '' && !/^\d+$/.test(text)) { setInvalid(true); onError('O aviso do Full deve ser um número inteiro de unidades.'); return; }
    const alert = text === '' ? null : Number(text);
    try { await api.setFullAlert(company, item.item_id, item.variation_id, alert); onSaved(alert); onError(''); }
    catch (e) { setInvalid(true); onError(e.message); }
  };
  return <input className="full-alert" inputMode="numeric" value={value} placeholder="—" aria-invalid={invalid} aria-label={`Avisar no WhatsApp quando o estoque Full de ${item.title} chegar a`}
    onChange={e => { setValue(e.target.value); setInvalid(false); }} onBlur={save} onKeyDown={e => { if (e.key === 'Enter') e.currentTarget.blur(); }} />;
}

// Estoque no Full: unidades nos anúncios Full, o custo parado no estoque e quanto vale vendendo pelo preço atual.
function FullPage({ setPage, company, companies }) {
  const showTag = company === 'all';
  const [data, setData] = useState(null); const [error, setError] = useState(''); const [query, setQuery] = useState(''); const [limit, setLimit] = useState(50);
  useEffect(() => { api.fullInventory(company).then(setData).catch(e => setError(e.message)); }, []);
  useEffect(() => setLimit(50), [query]);
  const needle = normalizeText(query.trim());
  const items = useMemo(() => (data?.items || []).filter(x => !needle || normalizeText(`${x.title} ${x.sku} ${x.item_id} ${x.product_name}`).includes(needle)), [data, needle]);
  const t = data?.totals;
  const setAlert = (item, alert) => setData(d => ({ ...d, items: d.items.map(x => x.item_id === item.item_id && x.variation_id === item.variation_id ? { ...x, alert } : x) }));
  const indicators = [
    ['Unidades disponíveis', t?.units, '#8170ff', t ? countLabel(t.listings, 'anúncio Full', 'anúncios Full') : ' ', 'Soma das unidades disponíveis para venda nos anúncios Full.', v => UNITS.format(Math.round(v)), Boxes],
    ['Compra em estoque', t?.stock_purchase_cost, '#e0a100', null, 'Custo de aquisição dos produtos associados × unidades disponíveis no Full.', undefined, CircleDollarSign],
    ['Operacional previsto', t?.stock_operational_cost, '#2cba83', null, 'Operacional por unidade × unidades disponíveis. É o custo previsto para vender esse estoque e não gera crédito de ICMS.', undefined, CircleDollarSign],
    ['Custo total previsto', t?.stock_cost, '#e0a100', null, 'Compra + operacional previsto para as unidades disponíveis no Full. Anúncio sem produto ou sem custo não entra.', undefined, CircleDollarSign],
    ['Valor previsto de venda', t?.sale_value, '#009fe3', null, 'Unidades disponíveis × preço atual de cada anúncio Full. Não desconta tarifas nem frete.', undefined, Tag],
    ['Anúncios sem custo', t?.without_cost, '#d15353', null, 'Anúncios Full sem produto associado ou com produto sem custo. Associe na tela Anúncios para o custo em estoque ficar certo.', v => UNITS.format(Math.round(v)), AlertCircle],
  ];
  return <>
    <section className="page-heading"><div><h1><PageIcon name="Inventário Full"/>Inventário Full<Info>Estoque que está nos centros de distribuição do Mercado Livre (Full), pelos anúncios Full. Custo em estoque = unidades disponíveis × custo do produto associado; valor de venda = unidades disponíveis × preço atual do anúncio. Anúncio Full sem produto associado aparece sem custo. Em "Avisar com", digite um número de unidades: quando o estoque do anúncio chegar nele, o Hub manda um WhatsApp para os números dos relatórios.</Info></h1></div><button className="primary" onClick={() => setPage('Anúncios')}><Link2 size={17} /> Anúncios</button></section>
    {error && <div className="flow-inline-error bills-error"><AlertCircle size={15} />{error}</div>}
    {data && !data.ml_connected && <Alert>O Hub ainda não está conectado ao Mercado Livre: o estoque do Full aparece depois da conexão. <button className="link-button" onClick={() => setPage('Configurações')}>Conectar</button></Alert>}
    <section className="seller-indicators full-indicators" aria-label="Resumo do Full">{indicators.map(([label, value, color, note, help, format, icon]) => <article key={label} style={{ '--indicator-color': color }}>
      <Info align="right">{help}</Info><IconBox icon={icon} tone={color} /><span>{label}</span><strong>{data ? <CountUp value={value || 0} format={format} /> : '—'}</strong>{note && <small>{note}</small>}</article>)}</section>
    <section className="panel products-panel">
      <div className="day-toolbar"><label className="day-search"><Search size={16} /><input value={query} onChange={e => setQuery(e.target.value)} placeholder="Buscar anúncio, SKU ou produto..." /></label></div>
      {!data && !error ? <div className="day-loading"><RefreshCw className="spin" size={18} /> Carregando o Full...</div>
      : <div className="table-wrap"><table className="products-table full-table">
        <thead><tr><th>ANÚNCIO</th><th className="num">PREÇO</th><th className="num">DISPONÍVEIS</th><th className="num" title="Manda um WhatsApp para os números dos relatórios quando o estoque chegar neste número. Vazio = sem aviso.">AVISAR COM</th><CostHeaders unit /><th className="num">COMPRA EM ESTOQUE</th><th className="num">OPERACIONAL PREVISTO</th><th className="num">TOTAL PREVISTO</th><th className="num">VALOR DE VENDA</th></tr></thead>
        <tbody>{items.slice(0, limit).map(x => <tr key={`${x.item_id}|${x.variation_id}`}>
          <td className="wide"><div className="listing-cell"><Thumb src={x.thumbnail} /><div><strong>{showTag && <CompanyTag ids={[x.company_id]} companies={companies} />}{x.permalink ? <a href={x.permalink} target="_blank" rel="noopener">{x.title}</a> : x.title}</strong><small>{x.item_id} · SKU {x.sku || '—'}{x.status && x.status !== 'active' ? ` · ${LISTING_STATUS[x.status] || x.status}` : ''}</small>{x.promo && <span className="ml-tags"><PromoTag promo={x.promo} /></span>}</div></div></td>
          <td className="num" data-label="Preço">{x.price !== null ? BRL.format(x.price) : '—'}</td>
          <td className="num" data-label="Disponíveis"><b className={x.available && !(x.alert !== null && x.available <= x.alert) ? '' : 'negative'}>{UNITS.format(x.available)}</b></td>
          <td className="num" data-label="Avisar com"><FullAlertInput item={x} company={company} onSaved={alert => setAlert(x, alert)} onError={setError} /></td>
          <CostCells purchase={x.unit_purchase_cost} operational={x.unit_operational_cost} total={x.unit_cost} />
          <td className="num" data-label="Compra em estoque">{x.stock_purchase_cost != null ? BRL.format(x.stock_purchase_cost) : '—'}</td>
          <td className="num cost-operational" data-label="Operacional previsto">{x.stock_operational_cost != null ? BRL.format(x.stock_operational_cost) : '—'}</td>
          <td className="num" data-label="Total previsto">{x.stock_cost !== null ? BRL.format(x.stock_cost) : '—'}</td>
          <td className="num" data-label="Valor de venda">{x.sale_value !== null ? BRL.format(x.sale_value) : '—'}</td>
        </tr>)}</tbody></table>
        {data && items.length === 0 && <div className="empty-row">{needle ? 'Nenhum anúncio com esse filtro.' : 'Nenhum anúncio Full ainda: eles chegam com a sincronização dos anúncios do ML.'}</div>}
        {items.length > limit && <button className="days-toggle" onClick={() => setLimit(l => l + 50)}>Mostrar mais {Math.min(50, items.length - limit)} de {items.length - limit} <ChevronDown size={17} /></button>}
      </div>}
    </section>
  </>;
}

// DRE simplificado do mês: vendas do ML menos tarifas, frete, impostos, custo dos produtos e as despesas lançadas aqui.
const EXPENSE_CATEGORIES = ['Aluguel', 'Salários', 'Embalagens', 'Contador', 'Marketing', 'Software', 'Energia e internet', 'Taxas bancárias', 'Outros'];

function DrePage({ setPage, company, companies }) {
  const [month, setMonth] = useState(currentMonth());
  const [data, setData] = useState(null); const [error, setError] = useState('');
  const load = () => api.dre(company, month).then(d => { setData(d); setError(''); }).catch(e => setError(e.message));
  useEffect(() => { setData(null); load(); }, [month]);
  const l = data?.lines;
  const rows = l ? [
    ['Faturamento', l.revenue, 'total'],
    ['(−) Tarifas do ML', -l.fee], ['(−) Frete pago no ML', -l.shipping], ['(−) Impostos', -l.tax],
    ['(=) Receita líquida', l.net_revenue, 'subtotal'],
    ['(−) Custo de compra', -(l.purchase_cost ?? l.cost)],
    ['(−) Custo operacional das vendas', -(l.operational_cost ?? 0)],
    ['(=) Lucro bruto', l.gross_profit, 'subtotal'],
    ...l.expenses.map(x => [`(−) ${x.category}`, -x.amount]),
    ['(=) Resultado do mês', l.result, 'total'],
  ] : [];
  return <>
    <section className="page-heading"><div><h1><PageIcon name="DRE"/>DRE simplificado<Info>Demonstrativo do resultado do mês. Faturamento das vendas do Mercado Livre, menos tarifas, frete pago pelo vendedor e impostos (receita líquida), menos o custo dos produtos (lucro bruto), menos as despesas operacionais lançadas ao lado (resultado do mês).</Info></h1></div></section>
    <div className="section-bar products-bar"><div className="month-picker"><button onClick={() => setMonth(m => shiftMonth(m, -1))} aria-label="Mês anterior"><ChevronLeft size={17} /></button><span><CalendarDays size={16} />{monthLong(month)}</span><button onClick={() => setMonth(m => shiftMonth(m, 1))} aria-label="Próximo mês" disabled={month >= currentMonth()}><ChevronRight size={17} /></button></div></div>
    {error && <div className="flow-inline-error bills-error"><AlertCircle size={15} />{error}</div>}
    {data && (!data.ml_connected || data.missing_cost_products > 0) && <div className="profit-alerts">
      {!data.ml_connected && <Alert>O Hub ainda não está conectado ao Mercado Livre: as vendas entram no DRE depois da conexão. <button className="link-button" onClick={() => setPage('Configurações')}>Conectar</button></Alert>}
      {data.missing_cost_products > 0 && <Alert>{countLabel(data.missing_cost_products, 'produto vendido está', 'produtos vendidos estão')} sem custo: lucro, imposto e resultado do mês são estimativas incompletas. <button className="link-button" onClick={() => setPage('Anúncios')}>Associar</button></Alert>}
    </div>}
    <section className="dre-grid">
      <article className="panel dre-panel"><h2>Resultado de {monthLong(month)}</h2>
        {!data && !error ? <div className="day-loading"><RefreshCw className="spin" size={18} /> Calculando...</div>
        : l && <table className="dre-table"><tbody>{rows.map(([label, value, kind]) => <tr key={label} className={kind || ''}><td>{label}</td><td className={`num ${kind ? signed(value) : ''}`}>{BRL.format(value)}</td></tr>)}
          <tr className="margin"><td>Margem sobre o faturamento</td><td className={`num ${signed(l.margin)}`}>{PCT(l.margin)}</td></tr></tbody></table>}
      </article>
      <article className="panel dre-panel"><h2>Outras despesas operacionais<Info>Gastos que ainda não estão no operacional por unidade: aluguel, salários, contador, marketing, sistemas... Não lance novamente o custo operacional já cadastrado nos produtos. Cada despesa entra no resultado do mês da data informada.</Info></h2>
        <ExpenseForm month={month} onSaved={load} company={company} companies={companies} />
        <ul className="expense-list">{(data?.expenses || []).map(x => <ExpenseRow key={x.id} expense={x} onDeleted={load} onError={setError} companies={company === 'all' ? companies : null} />)}</ul>
        {data && !data.expenses.length && <div className="empty-row">Nenhuma despesa lançada neste mês.</div>}
      </article>
    </section>
  </>;
}

function ExpenseRow({ expense, onDeleted, onError, companies }) {
  const [confirm, setConfirm] = useState(false);
  const remove = () => confirm ? api.deleteExpense(expense.id).then(onDeleted).catch(e => onError(e.message)) : setConfirm(true);
  return <li><div><strong>{companies && <CompanyTag ids={[expense.company_id]} companies={companies} />}{expense.category}</strong><small>{shortDate(expense.date)}{expense.description ? ` · ${expense.description}` : ''}</small></div><b>{BRL.format(expense.amount)}</b>
    <button className={`row-remove${confirm ? ' confirm' : ''}`} onClick={remove} onBlur={() => setConfirm(false)} aria-label={`Excluir despesa ${expense.category}`}>{confirm ? 'Excluir?' : <X size={15} />}</button></li>;
}

// Categoria livre com sugestões: digite ou escolha da lista.
function CategoryInput({ value, onChange }) {
  const id = useId(); const list = useRef(null); const [open, setOpen] = useState(false); const [active, setActive] = useState(-1);
  const found = EXPENSE_CATEGORIES.includes(value) ? EXPENSE_CATEGORIES : EXPENSE_CATEGORIES.filter(c => normalizeText(c).includes(normalizeText(value.trim())));
  const shown = open && found.length > 0;
  useLayoutEffect(() => { if (shown) list.current.showPopover?.(); else list.current.hidePopover?.(); }, [shown]);
  const pick = c => { onChange(c); setOpen(false); setActive(-1); };
  const key = e => {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); setOpen(true); setActive(i => e.key === 'ArrowDown' ? (i + 1) % found.length : (Math.max(i, 0) + found.length - 1) % found.length); }
    else if (e.key === 'Enter' && shown && found[active]) { e.preventDefault(); pick(found[active]); }
    else if (e.key === 'Escape') setOpen(false);
  };
  return <><input className="category-input" role="combobox" aria-label="Categoria" aria-autocomplete="list" aria-expanded={shown} aria-controls={id} aria-activedescendant={shown && found[active] ? `${id}-${active}` : undefined} autoComplete="off" value={value} required maxLength={80}
    onChange={e => { onChange(e.target.value); setOpen(true); setActive(-1); }} onClick={() => setOpen(true)} onBlur={() => setOpen(false)} onKeyDown={key} />
    <div id={id} ref={list} popover="manual" role="listbox" aria-label="Categorias sugeridas" className="suggest-popover">{found.map((c, i) => <div key={c} id={`${id}-${i}`} role="option" aria-selected={c === value} className={i === active ? 'active' : ''} onPointerDown={e => e.preventDefault()} onClick={e => { e.preventDefault(); pick(c); }}>{c}{c === value && <Check size={15} />}</div>)}</div></>;
}

function ExpenseForm({ month, onSaved, company, companies }) {
  const defaultDate = month === currentMonth() ? isoDate(new Date()) : `${month}-01`;
  const [form, setForm] = useState({ date: defaultDate, category: '', description: '', amount: '', owner: company === 'all' ? '' : company }); const [state, setState] = useState('');
  useEffect(() => setForm(f => ({ ...f, date: defaultDate })), [month]);
  const set = k => e => { setForm(f => ({ ...f, [k]: e.target.value })); setState(''); };
  const save = async e => {
    e.preventDefault();
    const amount = parseMoney(form.amount);
    if (!(amount > 0)) { setState('Informe um valor maior que zero'); return; }
    if (!form.owner) { setState('Escolha a empresa da despesa'); return; }
    setState('Salvando...');
    try { await api.addExpense(form.owner, { date: form.date, category: form.category, description: form.description, amount }); setForm(f => ({ ...f, description: '', amount: '' })); setState(''); onSaved(); }
    catch (err) { setState(err.message); }
  };
  return <form className="expense-form" onSubmit={save}>
    {company === 'all' && <label>Empresa<select value={form.owner} onChange={set('owner')} required><option value="">Escolha...</option>{companies.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</select></label>}
    <label>Data<DateField label="Data" value={form.date} onChange={v => set('date')({ target: { value: v } })} /></label>
    <label>Categoria<CategoryInput value={form.category} onChange={v => set('category')({ target: { value: v } })} /></label>
    <label className="grow">Descrição<input value={form.description} onChange={set('description')} maxLength={255} /></label>
    <label>Valor (R$)<input inputMode="decimal" value={form.amount} onChange={set('amount')} placeholder="0,00" required /></label>
    <button className="primary" disabled={state === 'Salvando...'}><Plus size={16} /> Lançar</button>
    {state && <small>{state}</small>}
  </form>;
}



// ICMS estimado por débito menos crédito; demais alíquotas mantêm a regra gerencial sobre o lucro positivo.
const NO_TAX = { tax_regime: 'simples', tax_rate: null, pis_cofins: null, icms: null };
function TaxForm({ company, tax, onSaved, onRegime }) {
  const shown = v => v === null ? '' : String(v).replace('.', ',');
  const [regime, setRegime] = useState(tax.tax_regime);
  // PIS 1,65% + COFINS 7,6% (não cumulativo) já vem sugerido no Lucro Real.
  const [rates, setRates] = useState({ tax_rate: shown(tax.tax_rate), pis_cofins: tax.pis_cofins === null ? '9,25' : shown(tax.pis_cofins), icms: shown(tax.icms) });
  const [state, setState] = useState('');
  const save = async e => {
    e.preventDefault(); setState('Salvando...');
    const fields = regime === 'real' ? ['pis_cofins', 'icms'] : ['tax_rate'];
    try { onSaved(company.id, await api.saveTaxRate(String(company.id), { tax_regime: regime, ...Object.fromEntries(fields.map(k => [k, parseMoney(rates[k])])) })); api.expireCashFlow(); setState('Salvo'); }
    catch (err) { setState(err.message); }
  };
  const rateInput = (k, label) => <label key={k}>{label} <span><input inputMode="decimal" value={rates[k]} onChange={e => { setRates(r => ({ ...r, [k]: e.target.value })); setState(''); }} aria-label={`${label} da ${company.name}, em porcentagem`} />%</span></label>;
  return <form className="tax-form" onSubmit={save}>
    <label>Regime<select value={regime} onChange={e => { setRegime(e.target.value); onRegime(e.target.value); setState(''); }} aria-label={`Regime de imposto da ${company.name}`}><option value="simples">Simples (alíquota fixa)</option><option value="real">Lucro Real</option></select></label>
    {regime === 'real' ? <>{rateInput('pis_cofins', 'PIS + COFINS')}{rateInput('icms', 'ICMS')}</> : rateInput('tax_rate', 'Imposto sobre o lucro')}
    <button className="secondary" disabled={state === 'Salvando...'}>Salvar</button>{state && <small>{state}</small>}
  </form>;
}

// Imposto de cada produto da empresa (os dela e os "das duas") no Lucro Real: monofásico (a revenda não paga PIS/COFINS) e se paga ICMS (sem = ICMS ST ou isento).
function ProductTaxList({ companies, companyId }) {
  const [items, setItems] = useState(null); const [error, setError] = useState(''); const [query, setQuery] = useState(''); const [limit, setLimit] = useState(50);
  useEffect(() => { api.hubProducts(String(companyId)).then(d => setItems(d.items)).catch(e => setError(e.message)); }, []);
  useEffect(() => setLimit(50), [query]);
  const needle = normalizeText(query.trim());
  const list = (items || []).filter(p => !needle || normalizeText(`${p.title} ${p.sku}`).includes(needle));
  const toggle = async (p, field) => {
    const next = { ...p, [field]: !p[field] }; setError('');
    setItems(all => all.map(x => x.id === p.id ? next : x));
    try { await api.saveHubProduct({ id: p.id, company_id: p.company_id, sku: p.sku || '', title: p.title, cost: p.cost, extra_cost: p.extra_cost, monofasico: next.monofasico, icms: next.icms }); api.expireCashFlow(); }
    catch (e) { setItems(all => all.map(x => x.id === p.id ? p : x)); setError(`${p.title}: ${e.message}`); }
  };
  return <div className="tax-products">
      <div className="day-toolbar"><label className="day-search"><Search size={16} /><input value={query} onChange={e => setQuery(e.target.value)} placeholder="Buscar produto ou SKU..." /></label></div>
      {error && <div className="flow-inline-error bills-error"><AlertCircle size={15} />{error}</div>}
      {!items && !error ? <div className="day-loading"><RefreshCw className="spin" size={18} /> Carregando produtos...</div>
      : <div className="table-wrap"><table className="products-table hub-products-table">
        <thead><tr><th>SKU</th><th>EMPRESA</th><th>PRODUTO</th><th>MONOFÁSICO</th><th>PAGA ICMS</th></tr></thead>
        <tbody>{list.slice(0, limit).map(p => <tr key={p.id}><td data-label="SKU">{p.sku || '—'}</td><td data-label="Empresa"><CompanyTag ids={p.company_id === null ? null : [p.company_id]} companies={companies} /></td><td className="wide first"><strong>{p.title}</strong></td>
          <td data-label="Monofásico"><label className="tax-check"><input type="checkbox" checked={p.monofasico} onChange={() => toggle(p, 'monofasico')} aria-label={`${p.title}: monofásico, não paga PIS/COFINS`} />{p.monofasico ? 'Sim, sem PIS/COFINS' : 'Não'}</label></td>
          <td data-label="Paga ICMS"><label className="tax-check"><input type="checkbox" checked={p.icms} onChange={() => toggle(p, 'icms')} aria-label={`${p.title}: paga ICMS na venda`} />{p.icms ? 'Sim' : 'Não (ST ou isento)'}</label></td></tr>)}</tbody>
      </table>
      {items && list.length === 0 && <div className="empty-row">{needle ? 'Nenhum produto com essa busca.' : 'Nenhum produto cadastrado para esta empresa. Cadastre em Produtos.'}</div>}
      {list.length > limit && <button className="days-toggle" onClick={() => setLimit(l => l + 50)}>Mostrar mais {Math.min(50, list.length - limit)} de {list.length - limit} <ChevronDown size={17} /></button>}
      </div>}
  </div>;
}

// Resumo do imposto no card da empresa.
const taxSummary = t => t.tax_regime === 'real'
  ? (t.pis_cofins === null || t.icms === null ? 'Lucro Real · falta alíquota' : `Lucro Real · PIS + COFINS ${RATE(t.pis_cofins)} · ICMS ${RATE(t.icms)} com débito − crédito`)
  : (t.tax_rate === null ? 'Imposto não configurado' : `Simples · ${RATE(t.tax_rate)} sobre o lucro positivo`);

const REPORT_KINDS = [['daily', 'Relatório diário', 'Todo dia, com tudo que foi vendido no dia anterior', 'Diário'], ['weekly', 'Fechamento da semana', 'Toda segunda, com a semana anterior (segunda a domingo)', 'Semanal']];
const REPORT_TIMES = Array.from({ length: 14 }, (_, i) => `${String(6 + Math.floor(i / 2)).padStart(2, '0')}:${i % 2 ? '30' : '00'}`);
const TEMPLATE_STATUS = { APPROVED: 'aprovado', PENDING: 'em análise na Meta', REJECTED: 'recusado pela Meta', PAUSED: 'pausado pela Meta', DISABLED: 'desativado pela Meta' };
// Número do Brasil como as pessoas leem; de outro país, com o + na frente.
const showPhone = p => /^55\d{10,11}$/.test(p) ? p.replace(/^55(\d\d)(\d{4,5})(\d{4})$/, '($1) $2-$3') : /^\d{8,}$/.test(p) ? `+${p}` : p;

// Relatórios pelo WhatsApp: o que enviar, para quem, a conexão com a Meta e a prévia com os dados de verdade.
function ReportsPanel() {
  const [data, setData] = useState(null); const [form, setForm] = useState(null); const [error, setError] = useState('');
  const [busy, setBusy] = useState(''); const [notice, setNotice] = useState(null); const [templates, setTemplates] = useState(null); const [shown, setShown] = useState('daily');
  const fill = d => { setData(d); setForm({ daily: d.daily, weekly: d.weekly, time: d.time, numbers: d.numbers.map(n => ({ name: n.name, phone: showPhone(n.phone) })), phone_number_id: d.phone_number_id, waba_id: d.waba_id, token: '' }); };
  useEffect(() => { api.reports().then(fill).catch(e => setError(e.message)); }, []);
  // O botão clicado pode estar longe do aviso.
  const alerts = useRef(null);
  useEffect(() => { alerts.current?.scrollIntoView({ block: 'center' }); }, [error, notice]);
  const set = (key, value) => { setForm(f => ({ ...f, [key]: value })); setNotice(null); };
  const setNumber = (i, key, value) => set('numbers', form.numbers.map((n, x) => x === i ? { ...n, [key]: value } : n));
  const run = async (what, task) => { setBusy(what); setError(''); setNotice(null); try { await task(); } catch (e) { setError(e.message); } setBusy(''); };
  const save = e => { e.preventDefault(); run('save', async () => { fill(await api.saveReports({ ...form, numbers: form.numbers.filter(n => n.name.trim() || n.phone.trim()) })); setNotice([{ ok: true, text: 'Relatórios salvos.' }]); }); };
  const check = () => run('templates', async () => setTemplates((await api.reportTemplates()).status));
  const send = kind => run(kind, async () => setNotice((await api.sendReport(kind)).results.map(r => ({ ok: !r.error, text: `${r.name || showPhone(r.phone)}: ${r.error || 'enviado'}` }))));
  const ready = !!data && data.has_token && !!data.phone_number_id && data.numbers.length > 0;
  const connected = !!data && data.has_token && !!data.phone_number_id && !!data.waba_id;
  const on = data ? REPORT_KINDS.filter(([kind]) => data[kind]) : [];
  const approved = templates && REPORT_KINDS.every(([kind]) => templates[kind] === 'APPROVED');
  const [title, text] = !on.length ? ['Envio desligado', 'Ligue pelo menos um relatório e salve.']
    : !ready ? ['Falta configurar o envio', 'Complete os passos abaixo para o envio começar.']
      : templates && !approved ? ['Esperando a aprovação da Meta', 'O envio funciona quando os modelos forem aprovados.']
        : ['Envio automático ligado', `${on.map(([, name]) => name).join(' e ')} às ${data.time}.`];
  const count = data?.numbers.length || 0; const people = count === 1 ? '1 número' : `${count} números`;
  return <section className="reports">
    {(error || notice) && <div className="profit-alerts" ref={alerts}>{error && <Alert>{error}</Alert>}{notice?.map(n => <Alert key={n.text} icon={n.ok ? Check : AlertCircle} ok={n.ok}>{n.text}</Alert>)}</div>}
    {!form ? !error && <div className="day-loading"><RefreshCw className="spin" size={18} /> Carregando relatórios...</div> : <>
      <div className="panel report-card report-status">
        <div className="report-title"><IconBox icon={MessageCircle} size={20} /><div><h2>{title}</h2><p>{text}</p></div></div>
        <ul>{[['Quem recebe', count > 0, count ? people : 'Nenhum número salvo'], ['WhatsApp', connected, connected ? 'Conectado' : 'Falta conectar'], ['Modelos na Meta', approved, templates ? [...REPORT_KINDS, ['full', , , 'Aviso do Full']].map(([kind, , , short]) => `${short}: ${TEMPLATE_STATUS[templates[kind]] || templates[kind]}`).join(' · ') : 'Ainda não conferidos']].map(([label, ok, detail]) => <li key={label} className={ok ? 'ok' : ''}>{ok ? <CircleCheck size={18} /> : <Hourglass size={18} />}<span><strong>{label}</strong><small>{detail}</small></span></li>)}</ul>
        <button type="button" className="secondary" disabled={!!busy || !data.has_token || !data.waba_id} onClick={check}>{busy === 'templates' ? 'Consultando a Meta...' : 'Criar ou verificar modelos'}</button>
      </div>
      <div className="report-grid">
        <form className="reports-form" onSubmit={save}>
          <div className="panel report-card" role="group" aria-labelledby="report-what"><h2 id="report-what">O que enviar</h2>
            {REPORT_KINDS.map(([kind, name, help]) => <label className="tax-check report-kind" key={kind}><span><strong>{name}</strong><small>{help}</small></span><input type="checkbox" role="switch" checked={form[kind]} onChange={e => set(kind, e.target.checked)} /></label>)}
            <div className="product-form report-kind"><span><strong>Horário</strong><small>Vale para os dois relatórios</small></span><select aria-label="Horário" value={form.time} onChange={e => set('time', e.target.value)}>{REPORT_TIMES.map(t => <option key={t}>{t}</option>)}</select></div>
          </div>
          <div className="panel report-card" role="group" aria-labelledby="report-who"><h2 id="report-who">Quem recebe</h2>
            {!form.numbers.length && <p className="tax-note">Adicione os números que vão receber os relatórios.</p>}
            {form.numbers.map((n, i) => <div className="product-form report-number" key={i}>
              <label className="grow">Nome na mensagem<input value={n.name} maxLength={60} onChange={e => setNumber(i, 'name', e.target.value)} placeholder="Ex.: Marco" /></label>
              <label className="grow">WhatsApp com DDD<input type="tel" inputMode="tel" value={n.phone} onChange={e => setNumber(i, 'phone', e.target.value)} placeholder="(11) 90000-0000" /></label>
              <button type="button" className="secondary icon-only" aria-label={`Remover ${n.name || n.phone || 'número'}`} onClick={() => set('numbers', form.numbers.filter((_, x) => x !== i))}><X size={16} /></button>
            </div>)}
            {form.numbers.length < 10 && <button type="button" className="secondary" onClick={() => set('numbers', [...form.numbers, { name: '', phone: '' }])}><Plus size={16} /> Adicionar número</button>}
          </div>
          <details className="panel report-card" open={!connected}><summary><h2>Conexão com o WhatsApp</h2><small>{connected ? 'Conectado' : 'Falta conectar'}</small><ChevronDown size={18} /></summary>
            <div className="report-connection">
              <p className="tax-note">Os dados ficam no painel da Meta, em WhatsApp &gt; Configuração da API.<Info>No painel da Meta (developers.facebook.com), abra o app e entre em WhatsApp &gt; Configuração da API: lá estão o Phone Number ID e o ID da conta do WhatsApp Business. O token deve ser permanente, de um usuário do sistema, com as permissões whatsapp_business_messaging e whatsapp_business_management. Ele fica criptografado no servidor e não aparece mais na tela.</Info></p>
              <div className="product-form">
                <label className="grow">Phone Number ID<input inputMode="numeric" value={form.phone_number_id} onChange={e => set('phone_number_id', e.target.value)} autoComplete="off" /></label>
                <label className="grow">ID da conta do WhatsApp (WABA)<input inputMode="numeric" value={form.waba_id} onChange={e => set('waba_id', e.target.value)} autoComplete="off" /></label>
                <label className="grow">Token permanente<input type="password" value={form.token} onChange={e => set('token', e.target.value)} placeholder={data.has_token ? 'Salvo. Preencha só para trocar' : ''} autoComplete="new-password" /></label>
              </div>
            </div>
          </details>
          <div className="link-actions"><button className="primary" disabled={!!busy}>{busy === 'save' ? 'Salvando...' : 'Salvar relatórios'}</button></div>
        </form>
        <div className="panel report-card report-preview">
          <div className="report-preview-head"><h2>Prévia</h2><div className="tabs" role="group" aria-label="Relatório da prévia">{REPORT_KINDS.map(([kind, , , short]) => <button key={kind} type="button" className={shown === kind ? 'active' : ''} aria-pressed={shown === kind} onClick={() => setShown(kind)}>{short}</button>)}</div></div>
          <div className="report-chat"><div><p>{data.previews[shown].split(/\*([^*\n]+)\*/).map((part, i) => i % 2 ? <strong key={i}>{part}</strong> : part)}</p><a href={data.pdfs[shown]} target="_blank" rel="noreferrer">Abrir relatório</a></div></div>
          <div className="link-actions"><button type="button" className="secondary" disabled={!!busy || !ready} onClick={() => send(shown)}>{busy === shown ? 'Enviando...' : count ? `Enviar agora para ${people}` : 'Enviar agora'}</button></div>
        </div>
      </div>
      {data.log.length > 0 && <div className="panel report-card"><h2>Últimos envios automáticos</h2><ul className="report-log">{data.log.map(l => <li key={`${l.kind}${l.ref_date}${l.phone}`}><span><strong>{l.name || showPhone(l.phone)}</strong><small>{REPORT_KINDS.find(([kind]) => kind === l.kind)?.[1]}</small></span><span className={l.sent ? 'ok' : 'negative'}>{l.sent ? <><Check size={15} /> Enviado</> : l.error}</span><time>{l.tried_at.slice(8, 10)}/{l.tried_at.slice(5, 7)} às {l.tried_at.slice(11, 16)}</time></li>)}</ul></div>}
    </>}
  </section>;
}

function SettingsPage({ tab, live, showToast, reload }) {
  const companies = live?.integrations?.companies || DEMO_COMPANIES;
  const [error, setError] = useState('');
  const [savedTax, setSavedTax] = useState({}); const [taxCompanyId, setTaxCompanyId] = useState(null); const [draftRegime, setDraftRegime] = useState({});
  const taxOf = c => savedTax[c.id] || c.tax || NO_TAX;
  // O passo 2 segue o regime escolhido no formulário, mesmo antes de salvar.
  const regimeOf = c => draftRegime[c.id] ?? taxOf(c).tax_regime;
  const taxCompany = companies.find(c => c.id === taxCompanyId);
  const params = new URLSearchParams(window.location.search);
  const returned = params.get('integration') === 'mercadolivre';
  const connect = async c => { if (!live) { showToast(); return; } setError(''); try { await api.startMeli(c.id); } catch (err) { setError(err.message); } };
  return <><section className="page-heading"><div><h1><PageIcon name="Configurações"/>{tab}<Info>{SETTINGS.find(([label]) => label === tab)[2]}</Info></h1></div></section>
    {tab === 'Contas' && <>{(returned || error || (live && !live.integrations?.configured)) && <div className="profit-alerts">
      {returned && params.get('connected') && <Alert icon={Check} ok>Mercado Livre conectado. As vendas chegam na próxima sincronização (a cada 10 minutos).</Alert>}
      {returned && params.get('error') && <Alert>{params.get('error')}</Alert>}
      {error && <Alert>{error}</Alert>}
      {live && !live.integrations?.configured && <Alert>O app do Mercado Livre ainda não foi configurado no servidor: falta o Client ID e a chave secreta do app.</Alert>}
    </div>}
    <section className="integration-cards">{companies.map(c => <article className="panel integration-card" key={c.id}><CompanySymbol company={c} size="lg" /><div className="grow"><h2>{c.name}</h2><p>Mercado Livre e Mercado Pago</p><span className={c.connected ? 'connected' : 'disconnected'}><i></i>{c.via_concilia ? (c.connected ? 'Conectada pela conexão do robô do CONCILIA' : 'Aguardando a conexão do robô do CONCILIA') : c.connected ? `Conectado${c.ml_user_id ? ` · conta ${c.ml_user_id}` : ''}` : 'Não conectado'}</span></div>
      {c.via_concilia ? <Info align="right">Esta empresa usa a mesma conta do Mercado Livre que o robô do CONCILIA. O Hub aproveita o acesso que o robô mantém renovado (copiado a cada 5 minutos) e nunca renova sozinho, para não derrubar o robô. Por isso não há botão de conectar aqui.</Info>
        : <button className={c.connected ? 'secondary' : 'primary'} disabled={!!live && !live.integrations?.configured} onClick={() => connect(c)}>{c.connected ? 'Reconectar' : 'Conectar ML'}</button>}</article>)}</section></>}
    {tab === 'Impostos' && <section className="panel tax-settings"><div className="panel-head"><div><p>ICMS: débito da venda − crédito estimado da compra. Clique na empresa para escolher as alíquotas e as marcações dos produtos.</p></div></div>
      <div className="tax-companies">{companies.map(c => <button key={c.id} type="button" className={`tax-company-card${taxCompanyId === c.id ? ' active' : ''}`} aria-expanded={taxCompanyId === c.id} onClick={() => setTaxCompanyId(id => id === c.id ? null : c.id)}>
        <CompanySymbol company={c} /><span className="tax-company-text"><strong>{c.name}</strong><small>{taxSummary(taxOf(c))}</small></span><ChevronDown size={18} /></button>)}</div>
      {taxCompany && <div className="tax-detail" key={`${taxCompany.id}-${taxCompany.tax ? 'live' : 'demo'}`}>
        <h3>1. Imposto geral da {taxCompany.name}</h3>
        <TaxForm company={taxCompany} tax={taxOf(taxCompany)} onSaved={(id, tax) => { setSavedTax(t => ({ ...t, [id]: tax })); reload().catch(() => {}); }} onRegime={r => setDraftRegime(d => ({ ...d, [taxCompany.id]: r }))} />
        <h3>2. Imposto de cada produto<Info>No cálculo do Hub, monofásico desativa PIS/COFINS. Paga ICMS ativa a estimativa de débito na venda menos crédito na compra, usando a mesma alíquota e o custo de compra sem custo operacional. Num kit, o crédito acompanha as unidades de cada componente. Produto "das duas" empresas usa as mesmas marcações nas duas.</Info></h3>
        {regimeOf(taxCompany) === 'real'
          ? <><p className="tax-note">Marque e a mudança já vale para o lucro{taxOf(taxCompany).tax_regime !== 'real' ? ' (depois de salvar o Lucro Real acima)' : ''}.</p><ProductTaxList companies={companies} companyId={taxCompany.id} /></>
          : <p className="tax-note">No cálculo gerencial do Hub, a alíquota fixa é aplicada sobre o lucro positivo da venda antes do imposto. Para marcar monofásico e ICMS por produto, escolha Lucro Real acima.</p>}
      </div>}
    </section>}
    {tab === 'Relatórios' && (live ? <ReportsPanel /> : <Alert>Os relatórios aparecem com a API conectada.</Alert>)}</>;
}

// Simulação de uma venda: lucro, margem e preço mínimo, com o imposto da empresa. Da tela Anúncios já chega preenchida.
function CalculatorPage({ listing, onClear, setPage, company, companies }) {
  const text = v => v == null ? '' : String(Math.round(v * 100) / 100).replace('.', ',');
  const [owner, setOwner] = useState(String(listing?.company_id ?? (company === 'all' ? companies[0]?.id : company)));
  const [form, setForm] = useState({ price: text(listing?.promo?.price ?? listing?.price), purchase: text(listing?.sale_purchase_cost), operational: text(listing?.sale_operational_cost), feeRate: text(listing?.fee_rate_30d), feeFixed: '', shipping: '', margin: '20' });
  const parts = listing?.components || [];
  const [monofasico, setMonofasico] = useState(parts.length > 0 && parts.every(p => p.monofasico));
  const [icms, setIcms] = useState(!parts.length || parts.some(p => p.icms));
  // Tarifa e frete do ML para o preço digitado (mudam com a faixa de preço): preenchem os campos, que continuam editáveis.
  const [ml, setMl] = useState(null);
  useEffect(() => {
    const price = parseMoney(form.price);
    if (!listing || !(price > 0)) return;
    let stale = false;
    const timer = setTimeout(() => api.mlFees(listing.item_id, price).then(f => {
      if (stale) return;
      setMl({ ...f, price });
      setForm(old => ({ ...old, feeRate: text(f.fee_rate), feeFixed: text(f.fee_fixed), shipping: f.shipping == null ? old.shipping : text(f.shipping) }));
    }).catch(e => { if (!stale) setMl({ error: e.message }); }), 500);
    return () => { stale = true; clearTimeout(timer); };
  }, [listing, form.price]);
  const tax = companies.find(c => String(c.id) === owner)?.tax || NO_TAX; const real = tax.tax_regime === 'real';
  const values = Object.fromEntries(Object.entries(form).map(([k, v]) => [k, parseMoney(v) ?? 0]));
  const invalid = Object.values(values).some(v => !(v >= 0));
  const input = { ...values, tax, monofasico, icms };
  const r = !invalid && values.price > 0 ? saleProfit(input) : null;
  const ready = !invalid && values.purchase > 0;
  const field = (k, label, hint) => <label key={k}>{label}<input inputMode="decimal" value={form[k]} onChange={e => setForm(f => ({ ...f, [k]: e.target.value }))} placeholder="0,00" aria-invalid={!(values[k] >= 0)} />{hint && <small>{hint}</small>}</label>;
  const rows = r ? [['Preço de venda', values.price, 'total'], ['(−) Tarifa do ML', -r.fee], ['(−) Frete do vendedor', -values.shipping], ['(−) Impostos', -r.taxes], ['(−) Custo de compra', -values.purchase], ['(−) Custo operacional', -values.operational], ['(=) Lucro por venda', r.profit, 'total']] : [];
  const target = margin => { const price = priceForMargin(input, margin); return price === null ? 'Não alcança' : <button type="button" className="link-button" title="Usar este preço" onClick={() => setForm(f => ({ ...f, price: text(price) }))}>{BRL.format(price)}</button>; };
  const fromMl = ml?.price != null ? `Do ML para ${BRL.format(ml.price)}` : null;
  return <>
    <section className="page-heading"><div><h1><PageIcon name="Calculadora"/>Calculadora<Info>Simula uma venda no Mercado Livre: quanto sobra e qual preço dá a margem que você quer. Com um anúncio escolhido, a tarifa e o frete grátis vêm do próprio ML para o preço digitado (categoria e tipo do anúncio). O imposto segue o regime e as alíquotas da empresa em Configurações, com a mesma regra usada nas vendas. Nada aqui altera o anúncio.</Info></h1></div><button className="primary" onClick={() => setPage('Anúncios')}><Link2 size={17} /> Escolher anúncio</button></section>
    {listing && <div className="panel calc-listing"><Thumb src={listing.thumbnail} /><div><strong>{listing.title}</strong><small>{listing.item_id} · SKU {listing.sku || '—'}</small><span className="ml-tags"><PromoTags promo={listing.promo} /></span></div><button className="secondary" onClick={onClear}>Limpar</button></div>}
    {(real ? tax.icms === null || tax.pis_cofins === null : tax.tax_rate === null) && <Alert>Falta a alíquota desta empresa: o lucro abaixo ainda não desconta todos os impostos. <button className="link-button" onClick={() => setPage('Configurações', 'Impostos')}>Configurar</button></Alert>}
    {listing && !parts.length && <Alert>Este anúncio não está associado a um produto: informe os custos à mão.</Alert>}
    <section className="dre-grid">
      <article className="panel dre-panel"><h2>Dados da venda</h2>
        <form className="product-form calc-form" onSubmit={e => e.preventDefault()}>
          <label>Empresa<select value={owner} onChange={e => setOwner(e.target.value)}>{companies.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</select><small>{taxSummary(tax)}</small></label>
          {field('price', 'Preço de venda (R$)', listing?.promo?.price != null ? `Preço sem promoção: ${BRL.format(listing.promo.regular_price)}` : null)}
          {field('purchase', 'Custo de compra (R$)')}{field('operational', 'Custo operacional (R$)')}
          {field('feeRate', 'Tarifa do ML (%)', fromMl ? `${fromMl} (${LISTING_TYPES[ml.listing_type] || ml.listing_type})` : listing?.fee_rate_30d != null ? 'Média das vendas dos últimos 30 dias' : listing ? null : 'Escolha um anúncio para trazer a tarifa do ML')}{field('feeFixed', 'Tarifa fixa do ML (R$)', fromMl)}
          {field('shipping', 'Frete pago pelo vendedor (R$)', ml?.shipping != null && fromMl ? `Frete grátis do ML para ${BRL.format(ml.price)}` : null)}{field('margin', 'Margem desejada (%)')}
          {real && <label className="tax-check"><input type="checkbox" checked={icms} onChange={e => setIcms(e.target.checked)} />Paga ICMS</label>}
          {real && <label className="tax-check"><input type="checkbox" checked={monofasico} onChange={e => setMonofasico(e.target.checked)} />Monofásico (sem PIS/COFINS)</label>}
        </form>
        {invalid && <div className="flow-inline-error"><AlertCircle size={15} />Há um valor inválido: use números como 12,50.</div>}
        {ml?.error && <div className="flow-inline-error"><AlertCircle size={15} />Não deu para buscar as tarifas no ML agora ({ml.error}). Os campos ficam com o último valor.</div>}
      </article>
      <article className="panel dre-panel" aria-live="polite"><h2>Resultado</h2>
        {r ? <><div className="calc-result"><div><span>Lucro por venda</span><strong className={signed(r.profit)}>{BRL.format(r.profit)}</strong></div><div><span>Margem</span><strong className={signed(r.margin)}>{PCT(r.margin)}</strong></div></div>
          <table className="dre-table"><tbody>{rows.map(([label, value, kind]) => <tr key={label} className={kind || ''}><td>{label}</td><td className={`num ${kind && label.startsWith('(=)') ? signed(value) : ''}`}>{BRL.format(value || 0)}</td></tr>)}</tbody></table></>
          : <div className="empty-row">Informe o preço de venda para ver o lucro.</div>}
        {ready && <dl className="calc-targets"><div><dt>Preço para não ter prejuízo</dt><dd>{target(0)}</dd></div><div><dt>Preço para {PCT(values.margin)} de margem</dt><dd>{target(values.margin)}</dd></div></dl>}
        {ready && listing && <p className="tax-note">Calculado com a tarifa e o frete do preço atual. O ML muda o frete por faixa de preço: clique no preço para conferir.</p>}
      </article>
    </section>
  </>;
}

function Login({ onLogin, onDemo, offline }) {
  const [email,setEmail]=useState(''); const [password,setPassword]=useState(''); const [error,setError]=useState(''); const [busy,setBusy]=useState(false);
  const submit=async e=>{e.preventDefault();setBusy(true);setError('');try{await onLogin(email,password)}catch(err){setError(err.message)}finally{setBusy(false)}};
  return <div className="login-page"><div className="login-card"><Logo/><div className="login-copy"><h1>Entre no seu Hub</h1></div>{offline?<div className="offline-box"><AlertCircle size={18}/><span>A API PHP ainda não está disponível neste endereço.</span></div>:<form onSubmit={submit}><label>E-mail<input type="email" value={email} onChange={e=>setEmail(e.target.value)} required autoComplete="username"/></label><label>Senha<input type="password" value={password} onChange={e=>setPassword(e.target.value)} required autoComplete="current-password"/></label>{error&&<div className="form-error">{error}</div>}<button className="primary" disabled={busy}>{busy?'Entrando...':'Entrar no Hub'}</button></form>}{offline&&<button className="demo-btn" onClick={onDemo}>Abrir dados demonstrativos</button>}</div></div>
}

function App() {
  const [page, setPageName] = useState('Dashboard'); const [tab, setTab] = useState(SETTINGS[0][0]);
  const [backTo, setBackTo] = useState('Dashboard'); const inSettings = page === 'Configurações';
  const setPage = (name, section = SETTINGS[0][0]) => { if (!inSettings) setBackTo(page); setPageName(name); setTab(section); };
  const [connectionNotice] = useState(() => {
    const params = new URLSearchParams(window.location.search);
    return params.get('integration') === 'mercadolivre' ? { connected: params.has('connected'), error: params.get('error') } : null;
  });
  useEffect(() => {
    if (!connectionNotice) return;
    const url = new URL(window.location.href);
    for (const key of ['integration', 'connected', 'error']) url.searchParams.delete(key);
    window.history.replaceState(window.history.state, '', url);
  }, []);
  const mainRef=useRef(null);
  const [sidebar, setSidebar] = useState(false);
  const [toast, setToast] = useState(false);
  const [auth,setAuth]=useState(null);
  const [user,setUser]=useState(null);
  const [offline,setOffline]=useState(false);
  const [live,setLiveData]=useState(null);
  const [loadedAt,setLoadedAt]=useState(null);
  const setLive=data=>{setLiveData(data);setLoadedAt(new Date())};
  const [calcListing,setCalcListing]=useState(null);
  const [dataRevision,setDataRevision]=useState(0);
  const [savedCompany,setCompany]=useState(()=>{try{return localStorage.getItem('hub-company')||'all'}catch{return 'all'}});
  const companies=live?.integrations?.companies||DEMO_COMPANIES;
  const company=savedCompany==='all'||companies.some(c=>String(c.id)===savedCompany)?savedCompany:'all';
  useEffect(()=>{try{localStorage.setItem('hub-company',company)}catch{}},[company]);
  const showToast=()=>{setToast(true); setTimeout(()=>setToast(false),2600)};
  const loadLive=async()=>{const data=await api.load();setLive(data);return data};
  // Busca o lucro do mês em paralelo com o restante do painel: o Dashboard abre mais rápido.
  const prefetch=()=>{const {from,to}=monthRange(currentMonth());api.profit(company,from,to).catch(()=>{})};
  useEffect(()=>{api.status().then(async s=>{if(s.authenticated){setAuth(true);setUser(s.email||null);prefetch();await loadLive()}else setAuth(false)}).catch(()=>{setOffline(true);setAuth(false)})},[]);
  useEffect(()=>{
    if(!auth||!live)return;
    // Consulta leve a cada 20s (pausada com a aba em segundo plano). Só recarrega o painel quando uma sincronização termina.
    let closed=false,busy=false,last=null;
    const tick=async()=>{
      if(closed||busy||document.visibilityState==='hidden')return;
      busy=true;
      try{
        const {cursor}=await api.syncCursor();
        if(last!==null&&cursor!==last){api.expireCashFlow();const data=await api.load();if(!closed){setLive(data);setDataRevision(v=>v+1)}}
        last=cursor;
      }catch{}finally{busy=false}
    };
    tick();const timer=setInterval(tick,20000);
    const onVisible=()=>{if(document.visibilityState==='visible')tick()};
    document.addEventListener('visibilitychange',onVisible);
    return()=>{closed=true;clearInterval(timer);document.removeEventListener('visibilitychange',onVisible)};
  },[auth,Boolean(live)]);
  // Entrada suave das seções ao trocar de página.
  useLayoutEffect(()=>{
    const root=mainRef.current;if(!root||reduceMotion)return;
    const ctx=gsap.context(()=>{
      const sections=root.querySelectorAll(':scope > div > section');
      if(sections.length)gsap.from(sections,{opacity:0,y:18,duration:.5,ease:'power2.out',stagger:.06,clearProps:'opacity,transform'});
      const boxes=root.querySelectorAll('.icon-box');
      if(boxes.length)gsap.from(boxes,{opacity:0,scale:.55,rotate:-8,duration:.55,ease:'back.out(2.2)',stagger:.05,delay:.12,clearProps:'opacity,transform'});
    },root);
    return()=>ctx.revert();
  },[page,tab,company,Boolean(live)]);
  const login=async(email,password)=>{await api.login(email,password);setPage('Dashboard');setAuth(true);setUser(email.trim().toLowerCase());prefetch();await loadLive()};
  const sync=async()=>{if(!live){showToast();return}await api.sync();showToast();setTimeout(()=>loadLive().catch(()=>{}),2500)};
  if(auth===null)return <div className="boot"><RefreshCw className="spin"/> Carregando Hub...</div>;
  if(!auth)return <Login onLogin={login} onDemo={()=>{setOffline(false);setAuth(true)}} offline={offline}/>;
  const scope={company,companies,revision:dataRevision};
  const pages={
    'Dashboard':()=><ProfitPage key="dashboard" mode="dashboard" setPage={setPage} {...scope}/>,
    'Vendas':()=><ProfitPage key="sales" mode="sales" setPage={setPage} {...scope}/>,
    'Curva ABC':()=><ProfitPage key="abc" mode="abc" setPage={setPage} {...scope}/>,
    'Recebimentos':()=><ReceivablesPage setPage={setPage} {...scope}/>,
    'DRE':()=><DrePage setPage={setPage} {...scope}/>,
    'Produtos':()=><HubProductsPage {...scope}/>,
    'Anúncios':()=><ListingsPage setPage={setPage} onCalculate={x=>{setCalcListing(x);setPage('Calculadora');window.scrollTo(0,0)}} {...scope}/>,
    'Inventário Full':()=><FullPage setPage={setPage} {...scope}/>,
    'Calculadora':()=><CalculatorPage key={calcListing?`${calcListing.item_id}|${calcListing.variation_id}`:'livre'} listing={calcListing} onClear={()=>setCalcListing(null)} setPage={setPage} {...scope}/>,
    'Configurações':()=><SettingsPage tab={tab} live={live} showToast={showToast} reload={loadLive}/>,
  };
  const content=(pages[page]||pages.Dashboard)();
  return <div className={`app${inSettings?' in-settings':''}`}><Sidebar page={page} setPage={setPage} open={sidebar} setOpen={setSidebar} user={user} company={company} companies={companies} onCompany={c=>{setCompany(c);setCalcListing(null)}}/>{sidebar&&<div className="scrim" onClick={()=>setSidebar(false)}/>}<div className="main"><Header onMenu={()=>setSidebar(true)} onSync={sync} companyName={companies.find(c=>String(c.id)===company)?.name||'Todas as empresas'} loadedAt={loadedAt}/><SettingsNav open={inSettings} tab={tab} onTab={t=>{setTab(t);window.scrollTo(0,0)}} onBack={()=>setPage(backTo)} user={user}/><main ref={mainRef}><div key={company}>{connectionNotice?.error && <Alert>{connectionNotice.error}</Alert>}{connectionNotice?.connected && <Alert icon={Check} ok>Mercado Livre conectado. As vendas são atualizadas na sincronização.</Alert>}{content}</div></main></div>{toast&&<div className="toast"><Check size={17}/> Ação enviada para sincronização</div>}</div>;
}

createRoot(document.getElementById('root')).render(<App/>);
