import { useState } from 'react'
import { Card } from '../ui/Card'
import { Segment } from '../../types'
import { SEGMENTS } from '../../lib/brands'
import { kr } from '../../lib/utils'
import { BrandSales, MonthPoint, niceMax } from '../../lib/revenue'

const MONTH_SHORT = ['jan', 'feb', 'mar', 'apr', 'maj', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec']
const monthShort = (m: string) => MONTH_SHORT[Number(m.slice(5, 7)) - 1]
const money = (cents: number) => kr(cents / 100)   // hela kronor, t.ex. "118 800 kr"
/** Axeltext i tusen kronor: 12500 -> "12,5 tkr". */
const tkr = (kronor: number) => `${new Intl.NumberFormat('sv-SE', { maximumFractionDigits: 1 }).format(kronor / 1000)} tkr`

/** Egna färger per verksamhet för diagrammen (samma som i resten av portalen). */
const BRAND_COLOR: Record<Segment, string> = { minablodprover: '#158A9A', niptonline: '#b5677a', niptonline_no: '#c08a2e', provitalia: '#3f6fb5' }

/** Liten kurva över 12 månader. Sista punkten markeras. */
function Sparkline({ values, color }: { values: number[]; color: string }) {
  const W = 96, H = 34
  const mn = Math.min(...values), mx = Math.max(...values)
  const pts = values.map((v, i) => [
    values.length > 1 ? (i * (W - 8)) / (values.length - 1) + 2 : W / 2,
    H - 4 - ((v - mn) / (mx - mn || 1)) * (H - 8),
  ])
  const last = pts[pts.length - 1]
  return (
    <svg width={W} height={H} viewBox={`0 0 ${W} ${H}`} aria-hidden="true" style={{ flexShrink: 0 }}>
      <polyline points={pts.map(p => `${p[0].toFixed(1)},${p[1].toFixed(1)}`).join(' ')} fill="none"
        stroke={color} strokeWidth={2.4} strokeLinejoin="round" strokeLinecap="round" />
      {last && <circle cx={last[0]} cy={last[1]} r={3} fill={color} />}
    </svg>
  )
}

type CardData = {
  key: string; label: string; color: string; soft: string; softText: string
  cents: number; orders: number; spark: number[]
  resultCents?: number; resultNote?: string
  badge: string
}

/** Ett litet kort (samma utseende för varje verksamhet och för summan). */
function SummaryCard({ d, periodText, showResult }: { d: CardData; periodText: string; showResult: boolean }) {
  const avg = d.orders > 0 ? Math.round(d.cents / d.orders) : 0
  const hasRes = showResult && d.resultCents !== undefined
  return (
    <Card className={`brand-card brand-card-${d.key}`} padding="18px 20px" style={{ borderTop: `4px solid ${d.color}` }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8 }}>
        <b style={{ fontSize: 15, color: 'var(--ink)' }}>{d.label}</b>
        <span style={{
          fontSize: 12, fontWeight: 700, padding: '2px 9px', borderRadius: 999,
          background: d.soft, color: d.softText, whiteSpace: 'nowrap',
        }}>{d.badge}</span>
      </div>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-end', marginTop: 12, gap: 8 }}>
        <div>
          <div style={{ fontSize: 12.5, color: 'var(--ink-soft)', fontWeight: 600 }}>Intäkter, {periodText}</div>
          <div style={{ fontSize: 26, fontWeight: 700, letterSpacing: '-.02em', color: 'var(--ink)' }}>{money(d.cents)}</div>
        </div>
        <Sparkline values={d.spark} color={d.color} />
      </div>
      {hasRes && (
        <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8, marginTop: 12, paddingTop: 12, borderTop: '1px solid var(--line)', fontSize: 13 }}>
          <span style={{ color: 'var(--ink-soft)' }}>
            Resultat{d.resultNote && <span style={{ fontSize: 11.5, color: 'var(--ink-faint)' }}> ({d.resultNote})</span>}
          </span>
          <b style={{ color: (d.resultCents as number) < 0 ? '#B3402A' : '#1E7A4C', whiteSpace: 'nowrap' }}>
            {money(d.resultCents as number)}{d.cents > 0 ? ` · ${Math.round(((d.resultCents as number) / d.cents) * 100)} %` : ''}
          </b>
        </div>
      )}
      <div style={{
        display: 'flex', justifyContent: 'space-between', marginTop: hasRes ? 6 : 12, paddingTop: hasRes ? 0 : 12,
        borderTop: hasRes ? 'none' : '1px solid var(--line)', fontSize: 13,
      }}>
        <span style={{ color: 'var(--ink-soft)' }}>Beställningar</span>
        <b>{d.orders}</b>
      </div>
      <div style={{ display: 'flex', justifyContent: 'space-between', marginTop: 6, fontSize: 13 }}>
        <span style={{ color: 'var(--ink-soft)' }}>Snitt per beställning</span>
        <b>{d.orders > 0 ? money(avg) : '–'}</b>
      </div>
    </Card>
  )
}

/**
 * Små kort: ett per markerad del (Mina Blodprover, niptonline.se, niptonline.no, Provitalia) med intäkt för vald period, andel, antal beställningar,
 * snitt och 12-månaderskurva. Är flera delar markerade kommer sist ett summakort som lägger ihop dem. Korten är lika breda oavsett hur många som visas.
 */
export function BrandCards({ sales, series, periodText, results, segments }: {
  sales: Record<Segment, BrandSales>
  /** Vilka kort som visas (de markerade delarna i filtret). */
  segments: Segment[]
  series: MonthPoint[]
  periodText: string
  /** Bara för ägare: resultat per verksamhet (intäkt minus inköp och egna utgifter). */
  results?: Partial<Record<Segment, { resultCents: number }>>
}) {
  const shown = SEGMENTS.filter(b => segments.includes(b.key))
  const total = shown.reduce((s, b) => s + sales[b.key].cents, 0)
  const cards: CardData[] = shown.map(b => {
    const res = results?.[b.key]
    return {
      key: b.key, label: b.label, color: BRAND_COLOR[b.key], soft: b.soft, softText: b.softText,
      cents: sales[b.key].cents, orders: sales[b.key].orders, spark: series.map(p => p.byBrand[b.key]),
      resultCents: res?.resultCents,
      resultNote: b.key === 'niptonline_no' ? 'före utgifter och annonser' : b.key !== 'niptonline' ? 'före inköp' : undefined,
      badge: shown.length > 1 ? `${total > 0 ? Math.round((sales[b.key].cents / total) * 100) : 0} % av intäkterna` : 'Intäkter',
    }
  })
  if (shown.length > 1) {
    const withRes = results && shown.every(b => results[b.key])
    cards.push({
      key: 'summa', label: 'Totalt', color: '#33454B', soft: '#E6ECEE', softText: '#33454B',
      cents: total, orders: shown.reduce((s, b) => s + sales[b.key].orders, 0),
      spark: series.map(p => shown.reduce((sum, b) => sum + p.byBrand[b.key], 0)),
      resultCents: withRes ? shown.reduce((s, b) => s + (results as NonNullable<typeof results>)[b.key]!.resultCents, 0) : undefined,
      resultNote: shown.some(b => b.key !== 'niptonline') ? 'delvis före utgifter' : undefined,
      badge: `${shown.length} verksamheter`,
    })
  }
  return (
    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(260px, 330px))', gap: 16, marginBottom: 24 }}>
      {cards.map(d => <SummaryCard key={d.key} d={d} periodText={periodText} showResult={!!results} />)}
    </div>
  )
}

const CHART_H = 240

/**
 * Intäkter per månad (exkl. moms), staplad per verksamhet. Hover (mus) eller tryck (pekskärm) på en stapel visar
 * verksamhet, månad och belopp i en ruta ovanför stapeln.
 */
export function MonthChart({ series, segments }: { series: MonthPoint[]; segments: Segment[] }) {
  const [active, setActive] = useState<string | null>(null)   // `${månad}:${verksamhet}`
  const shown = SEGMENTS.filter(b => segments.includes(b.key))
  const colTotal = (p: MonthPoint) => shown.reduce((s, b) => s + p.byBrand[b.key], 0)
  const top = niceMax(Math.max(...series.map(colTotal), 0) / 100)   // i kronor
  const ticks = [0.25, 0.5, 0.75, 1]
  const pxPerKr = CHART_H / top

  return (
    <Card style={{ marginBottom: 24 }}>
      <div style={{ display: 'flex', flexWrap: 'wrap', justifyContent: 'space-between', gap: 10, marginBottom: 6 }}>
        <h2 style={{ color: 'var(--ink)' }}>Intäkter per månad</h2>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 14, fontSize: 12.5, color: 'var(--ink-soft)', fontWeight: 600 }}>
          {shown.map(b => (
            <span key={b.key} style={{ display: 'flex', alignItems: 'center', gap: 6 }}>
              <i style={{ width: 10, height: 10, borderRadius: 3, background: BRAND_COLOR[b.key], display: 'inline-block' }} />{b.label}
            </span>
          ))}
        </div>
      </div>
      <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginBottom: 14 }}>
        Senaste 12 månaderna, exklusive moms. Håll muspekaren över (eller tryck på) en stapel för beloppet.
      </div>

      <div style={{ display: 'flex', gap: 10 }}>
        {/* y-axel */}
        <div style={{ position: 'relative', width: 52, height: CHART_H, flexShrink: 0 }}>
          {ticks.map(t => (
            <span key={t} style={{
              position: 'absolute', right: 0, bottom: t * CHART_H - 7, fontSize: 11, color: 'var(--ink-faint)', fontWeight: 600,
            }}>{tkr(top * t)}</span>
          ))}
        </div>

        <div style={{ flex: 1, minWidth: 0 }}>
          <div
            style={{ position: 'relative', display: 'flex', alignItems: 'flex-end', gap: 6, height: CHART_H, borderBottom: '1px solid var(--line)' }}
            onMouseLeave={() => setActive(null)}
          >
            {ticks.map(t => (
              <div key={t} style={{ position: 'absolute', left: 0, right: 0, bottom: t * CHART_H, borderTop: '1px dashed var(--line)', pointerEvents: 'none' }} />
            ))}
            {series.map(p => {
              const tipSeg = shown.find(b => active === `${p.month}:${b.key}`)
              return (
                <div key={p.month} style={{ flex: 1, minWidth: 0, height: '100%', display: 'flex', alignItems: 'flex-end', justifyContent: 'center', position: 'relative' }}>
                  <div style={{ width: '70%', maxWidth: 44, display: 'flex', flexDirection: 'column-reverse', position: 'relative' }}>
                    {shown.map((b, i) => {
                      const cents = p.byBrand[b.key]
                      const h = (cents / 100) * pxPerKr
                      if (h <= 0) return null
                      const key = `${p.month}:${b.key}`
                      const isTop = shown.slice(i + 1).every(o => p.byBrand[o.key] <= 0)
                      return (
                        <div
                          key={b.key}
                          role="img"
                          aria-label={`${b.label} ${monthShort(p.month)}: ${money(cents)}`}
                          onMouseEnter={() => setActive(key)}
                          onClick={() => setActive(a => (a === key ? null : key))}
                          style={{
                            height: Math.max(2, h), background: BRAND_COLOR[b.key], cursor: 'pointer',
                            borderRadius: isTop ? '5px 5px 0 0' : 0,
                            filter: active === key ? 'brightness(1.12)' : undefined,
                            opacity: active && !active.startsWith(p.month) ? 0.55 : 1,
                            transition: 'opacity .12s, filter .12s',
                          }}
                        />
                      )
                    })}
                    {tipSeg && (
                      <div style={{
                        position: 'absolute', bottom: '100%', left: '50%', transform: 'translateX(-50%)', marginBottom: 6,
                        background: 'var(--ink)', color: '#fff', fontSize: 12.5, fontWeight: 600, lineHeight: 1.3,
                        padding: '6px 10px', borderRadius: 8, whiteSpace: 'nowrap', pointerEvents: 'none', zIndex: 20,
                        boxShadow: '0 4px 14px rgba(15,23,42,.25)',
                      }}>
                        {tipSeg.label} · {monthShort(p.month)} {p.month.slice(0, 4)}<br />
                        <span style={{ fontSize: 14 }}>{money(p.byBrand[tipSeg.key])}</span>
                        {shown.length > 1 && <span style={{ opacity: .7 }}> (totalt {money(colTotal(p))})</span>}
                      </div>
                    )}
                  </div>
                </div>
              )
            })}
          </div>
          <div style={{ display: 'flex', gap: 6, marginTop: 8 }}>
            {series.map((p, i) => (
              <div key={p.month} style={{ flex: 1, minWidth: 0, textAlign: 'center', fontSize: 11.5, color: 'var(--ink-faint)', fontWeight: 600, lineHeight: 1.25 }}>
                {monthShort(p.month)}
                {(i === 0 || p.month.endsWith('-01')) && <div style={{ fontSize: 10.5, opacity: .8 }}>{`’${p.month.slice(2, 4)}`}</div>}
              </div>
            ))}
          </div>
        </div>
      </div>
    </Card>
  )
}
