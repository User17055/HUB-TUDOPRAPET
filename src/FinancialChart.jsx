import React, { useEffect, useId, useState } from 'react';
import { chartScale } from './chart-data';

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const compact = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL', notation: 'compact', maximumFractionDigits: 1 });
const valueOf = (row, key) => Number.isFinite(Number(row[key])) ? Number(row[key]) : 0;

export default function FinancialChart({ items, series, title, onSelect, detail }) {
  const [hidden, setHidden] = useState([]);
  const [mode, setMode] = useState('area');
  const [hover, setHover] = useState(null);
  const id = useId().replace(/[^a-zA-Z0-9]/g, '');
  useEffect(() => setHover(null), [items]);
  const visible = series.filter(s => !hidden.includes(s.key));
  const { min, max, ticks } = chartScale(items.flatMap(row => visible.map(s => valueOf(row, s.key))));
  const width = Math.max(1000, items.length * 14), height = 320;
  const left = 86, right = 28, top = 24, bottom = 42;
  const plotW = width - left - right, plotH = height - top - bottom;
  const slot = plotW / Math.max(1, items.length);
  const x = i => left + slot * (i + .5);
  const y = value => top + (max - value) / (max - min) * plotH;
  const zero = y(0);
  const every = Math.max(1, Math.ceil(items.length / 12));
  const active = hover === null ? null : items[hover];
  const empty = !items.some(row => series.some(s => valueOf(row, s.key) !== 0));
  const toggle = key => setHidden(old => old.includes(key) ? old.filter(k => k !== key) : visible.length > 1 ? [...old, key] : old);
  const keyboard = (event, index) => {
    const next = { ArrowRight: Math.min(items.length - 1, index + 1), ArrowLeft: Math.max(0, index - 1), Home: 0, End: items.length - 1 }[event.key];
    if (next !== undefined) {
      event.preventDefault(); setHover(next);
      event.currentTarget.parentElement.querySelector(`[data-period="${next}"]`)?.focus();
    } else if (event.key === 'Escape') setHover(null);
    else if (onSelect && ['Enter', ' '].includes(event.key)) { event.preventDefault(); onSelect(index); }
  };
  return <div className="finance-chart">
    <div className="finance-chart-tools">
      <div className="finance-legend" aria-label="Séries do gráfico">{series.map(s => <button key={s.key} className={hidden.includes(s.key) ? 'is-hidden' : ''} aria-pressed={!hidden.includes(s.key)} onClick={() => toggle(s.key)}><i style={{ background: s.color }} />{s.label}</button>)}</div>
      <div className="finance-chart-mode" role="group" aria-label="Visualização do gráfico">{[['area', 'Áreas'], ['bars', 'Barras']].map(([key, label]) => <button key={key} onClick={() => setMode(key)} aria-pressed={mode === key}>{label}</button>)}</div>
    </div>
    <div className="finance-scroll" tabIndex={0} aria-label="Gráfico rolável. Use as setas nos períodos para consultar os valores.">
      <div className="finance-canvas" style={{ minWidth: Math.max(680, items.length * 9) }} onPointerLeave={() => setHover(null)}>
        <svg viewBox={`0 0 ${width} ${height}`} role="group" aria-label={title}>
          <defs>{series.map(s => <linearGradient key={s.key} id={`${id}-${s.key}`} x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stopColor={s.color} stopOpacity=".25" /><stop offset="100%" stopColor={s.color} stopOpacity=".035" /></linearGradient>)}</defs>
          {ticks.map(tick => <g key={tick}><line x1={left} x2={width - right} y1={y(tick)} y2={y(tick)} className={tick === 0 ? 'finance-zero' : 'finance-grid'} /><text x={left - 14} y={y(tick) + 4} textAnchor="end" className="finance-axis">{compact.format(tick)}</text></g>)}
          {mode === 'area' && visible.map(s => {
            const path = items.map((row, i) => `${i ? 'L' : 'M'}${x(i)},${y(valueOf(row, s.key))}`).join(' ');
            return <g key={s.key} className="finance-series">{items.length > 1 && <path d={`${path} L${x(items.length - 1)},${zero} L${x(0)},${zero} Z`} fill={`url(#${id}-${s.key})`} />}<path d={path} stroke={s.color} className="finance-line" />{items.length === 1 && <circle cx={x(0)} cy={y(valueOf(items[0], s.key))} r="4" fill={s.color} />}</g>;
          })}
          {mode === 'bars' && items.map((row, i) => <g key={row.day}>{visible.map((s, j) => {
            const barW = Math.min(22, slot * .72 / visible.length), val = valueOf(row, s.key);
            return <rect key={s.key} x={x(i) - visible.length * barW / 2 + j * barW} y={Math.min(zero, y(val))} width={Math.max(1, barW - 2)} height={Math.abs(zero - y(val))} rx="2" fill={s.color} opacity={hover === null || hover === i ? .9 : .35} />;
          })}</g>)}
          {active && <g pointerEvents="none"><line x1={x(hover)} x2={x(hover)} y1={top} y2={height - bottom} className="finance-crosshair" />{mode === 'area' && visible.map(s => <circle key={s.key} cx={x(hover)} cy={y(valueOf(active, s.key))} r="4.5" fill={s.color} stroke="white" strokeWidth="2" />)}</g>}
          {items.map((row, i) => <g key={row.day} data-period={i} role={onSelect ? 'button' : 'group'} tabIndex={i === (hover ?? 0) ? 0 : -1} aria-label={`${row.label}. ${visible.map(s => `${s.label}: ${BRL.format(valueOf(row, s.key))}`).join('. ')}${onSelect ? '. Abrir lançamentos' : ''}`} onFocus={() => setHover(i)} onBlur={() => setHover(null)} onPointerEnter={() => setHover(i)} onClick={() => { setHover(i); onSelect?.(i); }} onKeyDown={event => keyboard(event, i)} className="finance-period">
            <rect x={left + slot * i} y={top} width={slot} height={plotH} className="finance-hit" />
            {(i % every === 0 || (i === items.length - 1 && i % every > every / 2)) && <text x={x(i)} y={height - 14} textAnchor="middle" className="finance-axis">{row.shortLabel}</text>}
          </g>)}
        </svg>
        {empty && <div className="finance-empty">Nenhum movimento neste período.</div>}
        {active && <div className="finance-tooltip" style={{ left: `${Math.max(2, Math.min(98, x(hover) / width * 100))}%`, transform: hover > items.length / 2 ? 'translateX(calc(-100% - 12px))' : 'translateX(12px)' }}>
          <strong>{active.label}</strong>{visible.map(s => <div key={s.key}><i style={{ background: s.color }} /><span>{s.label}</span><b>{BRL.format(valueOf(active, s.key))}</b></div>)}
          {detail && <small>{detail(active)}</small>}{onSelect && <em>Clique ou pressione Enter para ver os lançamentos</em>}
        </div>}
      </div>
    </div>
    <p className="finance-chart-note">{onSelect ? 'Selecione um período para abrir os lançamentos.' : 'Passe o mouse ou use as setas para consultar cada período.'} <span>Clique na legenda para exibir ou ocultar uma série.</span></p>
  </div>;
}
