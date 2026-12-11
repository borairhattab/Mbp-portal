import { useState } from 'react'
import { Card } from '../ui/Card'
import { FinanceSummary } from '../../types'
import { kr } from '../../lib/utils'
import { niceMax } from '../../lib/revenue'

const COLOR = { income: '#158A9A', purchase: '#C98A1B', ads: '#3F7CAC', expenses: '#7A5BB5', result: '#0F6E7B', loss: '#B3402A', other: '#9AA7A8' }
const CAT_COLORS = ['#7A5BB5', '#b5677a', '#9AA7A8', '#5B8DB5', '#D9D3C6']
const MONTH_SHORT = ['jan', 'feb', 'mar', 'apr', 'maj', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec']
const money = (cents: number) => kr(cents / 100)
const fmtK = (cents: number) => new Intl.NumberFormat('sv-SE', { maximumFractionDigits: 1 }).format(cents / 100000)
const tkrShort = (cents: number) => {
  const v = Math.round(cents / 100000) / 10   // tusen kronor, en decimal
  return `${v > 0 ? '+' : ''}${String(v).replace('.', ',')}`
}
const tip: React.CSSProperties = {
  position: 'absolute', bottom: '100%', left: '50%', transform: 'translateX(-50%)', marginBottom: 6,
  background: 'var(--ink)', color: '#fff', fontSize: 12.5, fontWeight: 600, lineHeight: 1.3, padding: '6px 10px',
  borderRadius: 8, whiteSpace: 'nowrap', pointerEvents: 'none', zIndex: 20, boxShadow: '0 4px 14px rgba(15,23,42,.25)',
}

interface Step { name: string; cents: number; color: string; kind: 'total' | 'cut' | 'result' }

/** Från intäkt till resultat: en stapel per avdrag. Visar belopp vid hover/tryck. */
function Waterfall({ s }: { s: FinanceSummary }) {
  const [active, setActive] = useState<number | null>(null)
  // Utgiftskategorier: de fyra största för sig, resten samlas.
  const cats = s.expensesByCategory
  const shown = cats.slice(0, 4)
  const rest = cats.slice(4).reduce((a, c) => a + c.cents, 0)
  const steps: Step[] = [{ name: 'Intäkter', cents: s.revenueCents, color: COLOR.income, kind: 'total' }]
  if (s.purchaseCents > 0) steps.push({ name: 'Inköp', cents: s.purchaseCents, color: COLOR.purchase, kind: 'cut' })
  if (s.adsCents > 0) steps.push({ name: 'Google Ads', cents: s.adsCents, color: COLOR.ads, kind: 'cut' })
  shown.forEach((c, i) => steps.push({ name: c.category, cents: c.cents, color: CAT_COLORS[i % CAT_COLORS.length], kind: 'cut' }))
  if (rest > 0) steps.push({ name: 'Övrigt', cents: rest, color: CAT_COLORS[4], kind: 'cut' })
  steps.push({ name: 'Resultat', cents: s.resultCents, color: s.resultCents >= 0 ? COLOR.result : COLOR.loss, kind: 'result' })

  const H = 240
  const hi = Math.max(s.revenueCents, 1)
  const lo = Math.min(0, s.resultCents)
  const y = (v: number) => ((v - lo) / (hi - lo)) * H
  let level = s.revenueCents
  const bars = steps.map(st => {
    if (st.kind === 'total') return { st, from: 0, to: st.cents }
    if (st.kind === 'result') return { st, from: 0, to: st.cents }
    const before = level; level -= st.cents
    return { st, from: level, to: before }
  })

  return (
    <div>
      <div style={{ display: 'flex', gap: 12, height: H + 24, alignItems: 'stretch', paddingTop: 24 }}>
        {bars.map((b, i) => {
          const a = Math.min(b.from, b.to), c = Math.max(b.from, b.to)
          const top = y(c), bottom = y(a)
          const label = b.st.kind === 'cut' ? `−${money(b.st.cents)}` : money(b.st.cents)
          const on = active === i
          return (
            <div key={i} style={{ flex: 1, minWidth: 0, position: 'relative' }}>
              <div
                role="img" aria-label={`${b.st.name} ${label}`}
                onMouseEnter={() => setActive(i)} onMouseLeave={() => setActive(null)}
                onClick={() => setActive(a2 => (a2 === i ? null : i))}
                style={{
                  position: 'absolute', left: '12%', right: '12%', bottom: bottom, height: Math.max(3, top - bottom),
                  background: b.st.color, borderRadius: 6, cursor: 'pointer', filter: on ? 'brightness(1.12)' : undefined,
                }}
              >
                {on && <div style={tip}>{b.st.name} {label}</div>}
              </div>
              <div style={{
                position: 'absolute', left: 0, right: 0, bottom: top + 6, textAlign: 'center', fontSize: 12, fontWeight: 700,
                color: 'var(--ink)', whiteSpace: 'nowrap', pointerEvents: 'none',
              }}>{b.st.kind === 'cut' ? '−' : ''}{fmtK(b.st.cents)}</div>
            </div>
          )
        })}
      </div>
      <div style={{ display: 'flex', gap: 12, marginTop: 8, borderTop: '1px solid var(--line)', paddingTop: 8 }}>
        {steps.map((st, i) => (
          <div key={i} style={{ flex: 1, minWidth: 0, textAlign: 'center', fontSize: 12, fontWeight: 600, color: 'var(--ink-soft)', lineHeight: 1.3 }}>{st.name}</div>
        ))}
      </div>
    </div>
  )
}

/** Resultat för perioden + resultatbrygga. */
export function ResultHero({ s, periodText }: { s: FinanceSummary; periodText: string }) {
  const neg = s.resultCents < 0
  return (
    <Card style={{ marginBottom: 24 }} padding="26px 28px">
      <div style={{ display: 'flex', flexWrap: 'wrap', gap: 28 }}>
        <div style={{ flex: '0 0 250px', display: 'flex', flexDirection: 'column', justifyContent: 'space-between', gap: 16 }}>
          <div>
            <div style={{ fontSize: 13, fontWeight: 600, color: 'var(--ink-soft)' }}>Resultat, {periodText}</div>
            <div style={{ fontSize: 42, fontWeight: 700, letterSpacing: '-.03em', lineHeight: 1.05, marginTop: 6, color: neg ? COLOR.loss : COLOR.result }}>
              {money(s.resultCents)}
            </div>
            {s.marginPct !== null && (
              <div style={{ marginTop: 10 }}>
                <span style={{
                  fontSize: 12.5, fontWeight: 700, borderRadius: 999, padding: '3px 10px',
                  color: neg ? COLOR.loss : '#1E7A4C', background: neg ? '#F8E6E1' : '#E3F1E7',
                }}>{String(s.marginPct).replace('.', ',')} % marginal</span>
              </div>
            )}
          </div>
          <div style={{ display: 'flex', flexDirection: 'column', gap: 8, fontSize: 13, color: 'var(--ink-soft)', lineHeight: 1.5 }}>
            <div>Intäkter <b style={{ color: 'var(--ink)' }}>{money(s.revenueCents)}</b></div>
            <div>Inköp <b style={{ color: 'var(--ink)' }}>{money(s.purchaseCents)}</b></div>
            {s.adsCents > 0 && <div>Google Ads <b style={{ color: 'var(--ink)' }}>{money(s.adsCents)}</b></div>}
            <div>Övriga utgifter <b style={{ color: 'var(--ink)' }}>{money(s.expensesCents)}</b></div>
          </div>
        </div>
        <div style={{ flex: '1 1 480px', minWidth: 0 }}>
          <h2 style={{ marginBottom: 4, color: 'var(--ink)' }}>Från intäkt till resultat</h2>
          <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginBottom: 6 }}>
            Varje stapel visar vad som dras av på vägen, i tusen kronor. Alla belopp exklusive moms.
          </div>
          <Waterfall s={s} />
        </div>
      </div>
    </Card>
  )
}

const CH = 240

/** Intäkter mot kostnader per månad (staplad kostnad: inköp + övriga utgifter) och resultat per månad. */
export function FinanceMonthChart({ s }: { s: FinanceSummary }) {
  const [active, setActive] = useState<string | null>(null)
  const months = s.byMonth
  const top = niceMax(Math.max(...months.map(m => Math.max(m.revenueCents, m.purchaseCents + m.adsCents + m.expensesCents)), 0) / 100)
  const px = CH / top
  const ticks = [0.25, 0.5, 0.75, 1]
  const tkr = (kronor: number) => `${new Intl.NumberFormat('sv-SE', { maximumFractionDigits: 1 }).format(kronor / 1000)} tkr`

  const Seg = ({ id, label, cents, color, radius }: { id: string; label: string; cents: number; color: string; radius?: string }) => {
    const h = (cents / 100) * px
    if (h <= 0) return null
    return (
      <div
        role="img" aria-label={`${label} ${money(cents)}`}
        onMouseEnter={() => setActive(id)} onClick={() => setActive(a => (a === id ? null : id))}
        style={{ height: Math.max(2, h), background: color, cursor: 'pointer', borderRadius: radius, filter: active === id ? 'brightness(1.12)' : undefined, position: 'relative' }}
      >
        {active === id && <div style={tip}>{label} {money(cents)}</div>}
      </div>
    )
  }

  return (
    <Card style={{ marginBottom: 24 }}>
      <div style={{ display: 'flex', flexWrap: 'wrap', justifyContent: 'space-between', gap: 10, marginBottom: 6 }}>
        <h2 style={{ color: 'var(--ink)' }}>Intäkter och utgifter per månad</h2>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 14, fontSize: 12.5, color: 'var(--ink-soft)', fontWeight: 600 }}>
          {[['Intäkter', COLOR.income], ['Inköp', COLOR.purchase], ...(s.byMonth.some(m => m.adsCents > 0) ? [['Google Ads', COLOR.ads]] : []), ['Övriga utgifter', COLOR.expenses]].map(([l, c]) => (
            <span key={l} style={{ display: 'flex', alignItems: 'center', gap: 6 }}>
              <i style={{ width: 10, height: 10, borderRadius: 3, background: c, display: 'inline-block' }} />{l}
            </span>
          ))}
        </div>
      </div>
      <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginBottom: 14 }}>
        Senaste 12 månaderna, exklusive moms. Grön/röd rad = resultat per månad, i tusen kronor. Håll muspekaren över (eller tryck på) en stapel för beloppet.
      </div>
      <div style={{ display: 'flex', gap: 10 }}>
        <div style={{ position: 'relative', width: 52, height: CH, flexShrink: 0 }}>
          {ticks.map(t => (
            <span key={t} style={{ position: 'absolute', right: 0, bottom: t * CH - 7, fontSize: 11, color: 'var(--ink-faint)', fontWeight: 600 }}>{tkr(top * t)}</span>
          ))}
        </div>
        <div style={{ flex: 1, minWidth: 0 }}>
          <div style={{ position: 'relative', display: 'flex', alignItems: 'flex-end', gap: 6, height: CH, borderBottom: '1px solid var(--line)' }}
            onMouseLeave={() => setActive(null)}>
            {ticks.map(t => (
              <div key={t} style={{ position: 'absolute', left: 0, right: 0, bottom: t * CH, borderTop: '1px dashed var(--line)', pointerEvents: 'none' }} />
            ))}
            {months.map(m => (
              <div key={m.month} style={{ flex: 1, minWidth: 0, height: '100%', display: 'flex', alignItems: 'flex-end', justifyContent: 'center', gap: 3 }}>
                <div style={{ width: '42%', maxWidth: 22 }}>
                  <Seg id={m.month + ':rev'} label={`Intäkter ${MONTH_SHORT[Number(m.month.slice(5)) - 1]}`} cents={m.revenueCents} color={COLOR.income} radius="5px 5px 0 0" />
                </div>
                <div style={{ width: '42%', maxWidth: 22, display: 'flex', flexDirection: 'column-reverse' }}>
                  <Seg id={m.month + ':buy'} label="Inköp" cents={m.purchaseCents} color={COLOR.purchase} />
                  <Seg id={m.month + ':ads'} label="Google Ads" cents={m.adsCents} color={COLOR.ads} />
                  <Seg id={m.month + ':exp'} label="Övriga utgifter" cents={m.expensesCents} color={COLOR.expenses} radius="5px 5px 0 0" />
                </div>
              </div>
            ))}
          </div>
          <div style={{ display: 'flex', gap: 6, marginTop: 8 }}>
            {months.map((m, i) => (
              <div key={m.month} style={{ flex: 1, minWidth: 0, textAlign: 'center', fontSize: 11.5, color: 'var(--ink-faint)', fontWeight: 600, lineHeight: 1.25 }}>
                {MONTH_SHORT[Number(m.month.slice(5)) - 1]}
                {(i === 0 || m.month.endsWith('-01')) && <div style={{ fontSize: 10.5, opacity: .8 }}>{`’${m.month.slice(2, 4)}`}</div>}
              </div>
            ))}
          </div>
          <div style={{ display: 'flex', gap: 6, marginTop: 6 }}>
            {months.map(m => (
              <div key={m.month} style={{ flex: 1, minWidth: 0, textAlign: 'center', fontSize: 11.5, fontWeight: 700, color: m.resultCents < 0 ? COLOR.loss : '#1E7A4C' }}>
                {m.revenueCents === 0 && m.purchaseCents === 0 && m.expensesCents === 0 && m.adsCents === 0 ? '' : tkrShort(m.resultCents)}
              </div>
            ))}
          </div>
        </div>
      </div>
    </Card>
  )
}

/** Lönsamhet per paket: intäkt, inköp och marginal. Saknat inköpspris visas som varning (aldrig tyst 0). */
export function PackageProfit({ s, onGoEconomy }: { s: FinanceSummary; onGoEconomy?: () => void }) {
  const th: React.CSSProperties = { padding: '0 10px 10px', fontWeight: 600 }
  const td: React.CSSProperties = { padding: '11px 10px', fontVariantNumeric: 'tabular-nums' }
  return (
    <Card style={{ marginBottom: 24 }}>
      <h2 style={{ marginBottom: 12, color: 'var(--ink)' }}>Lönsamhet per paket</h2>
      {s.byPackage.length === 0 ? (
        <p style={{ fontSize: 14, color: 'var(--ink-soft)' }}>Inga beställningar i perioden.</p>
      ) : (
        <div style={{ overflowX: 'auto' }}>
          <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: 13.5, minWidth: 560 }}>
            <thead>
              <tr style={{ color: 'var(--ink-faint)', fontSize: 12, textAlign: 'right' }}>
                <th style={{ ...th, textAlign: 'left' }}>Paket</th><th style={th}>Sålda</th><th style={th}>Intäkt</th>
                <th style={th}>Inköp</th><th style={th}>Marginal</th><th style={th}>Marginal %</th>
              </tr>
            </thead>
            <tbody>
              {s.byPackage.map(p => (
                <tr key={p.key} style={{ borderTop: '1px solid var(--line)', textAlign: 'right' }}>
                  <td style={{ ...td, textAlign: 'left', fontWeight: 600 }}>{p.name}</td>
                  <td style={td}>{p.qty}</td>
                  <td style={td}>{money(p.revenueCents)}</td>
                  {p.marginCents === null ? (
                    <td colSpan={3} style={{ ...td, color: 'var(--ink-faint)' }}>
                      {p.costVaries ? (
                        <span style={{ fontSize: 12.5 }}>Inköpspriset varierar, ingen marginal</span>
                      ) : (
                        <button type="button" onClick={onGoEconomy} style={{
                          background: '#FBF0DC', color: '#99680F', border: 'none', borderRadius: 999, padding: '3px 11px',
                          fontSize: 12, fontWeight: 700, cursor: onGoEconomy ? 'pointer' : 'default', fontFamily: 'inherit',
                        }}>Saknar inköpspris</button>
                      )}
                    </td>
                  ) : (
                    <>
                      <td style={td}>{money(p.purchaseCents)}</td>
                      <td style={{ ...td, fontWeight: 700, color: p.marginCents < 0 ? COLOR.loss : '#1E7A4C' }}>{money(p.marginCents)}</td>
                      <td style={td}>{p.marginPct === null ? '–' : `${String(p.marginPct).replace('.', ',')} %`}</td>
                    </>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <p style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 12, lineHeight: 1.5 }}>
        Intäkt per paket är före rabatt och återbetalning, exklusive moms. Inköpspriserna ställer du in under Inställningar, Ekonomi. För Mina Blodprover och Provitalia räknas inget inköpspris (det varierar för mycket), så deras resultat är före inköp.
      </p>
    </Card>
  )
}

/** Varning när något saknar inköpspris (då är resultatet för högt) och info om uteslutna ordrar. */
export function FinanceNotices({ s, onGoEconomy }: { s: FinanceSummary; onGoEconomy?: () => void }) {
  if (s.missingCost.length === 0 && s.excludedOrders === 0) return null
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 8, marginBottom: 20 }}>
      {s.missingCost.length > 0 && (
        <div style={{ background: '#FBF0DC', color: '#7A520C', borderRadius: 12, padding: '10px 14px', fontSize: 13.5, lineHeight: 1.5 }}>
          <b>{s.missingCost.length === 1 ? '1 produkt saknar' : `${s.missingCost.length} produkter saknar`} inköpspris</b>
          {' '}({s.missingCost.slice(0, 4).map(m => `${m.name} ×${m.qty}`).join(', ')}{s.missingCost.length > 4 ? ', …' : ''}).
          Resultatet är för högt tills priserna är ifyllda.{' '}
          {onGoEconomy && <button type="button" onClick={onGoEconomy} style={{ background: 'none', border: 'none', padding: 0, color: '#7A520C', fontWeight: 700, textDecoration: 'underline', cursor: 'pointer', fontFamily: 'inherit', fontSize: 'inherit' }}>Fyll i</button>}
        </div>
      )}
      {s.excludedOrders > 0 && (
        <div style={{ fontSize: 12.5, color: 'var(--ink-faint)' }}>
          {s.excludedOrders} {s.excludedOrders === 1 ? 'order räknas' : 'ordrar räknas'} inte (testprodukt eller markerad som test).
        </div>
      )}
    </div>
  )
}

const num = (n: number) => new Intl.NumberFormat('sv-SE').format(n)
const BRAND_NAME: Record<string, string> = { minablodprover: 'Mina Blodprover', niptonline: 'niptonline', provitalia: 'Provitalia' }

/** Google Ads: kostnad, klick, ordrar via annons, kostnad per order och intäkt per annonskrona, samt kampanjtabell. */
export function AdsCard({ s, onGoEconomy }: { s: FinanceSummary; onGoEconomy?: () => void }) {
  const a = s.ads
  const link = (text: string) => onGoEconomy
    ? <button type="button" onClick={onGoEconomy} style={{ background: 'none', border: 'none', padding: 0, color: 'var(--teal-700)', fontWeight: 700, textDecoration: 'underline', cursor: 'pointer', fontFamily: 'inherit', fontSize: 'inherit' }}>{text}</button>
    : <b>{text}</b>
  if (!a.configured && a.costCents === 0) {
    return (
      <Card style={{ marginBottom: 24 }}>
        <h2 style={{ marginBottom: 6, color: 'var(--ink)' }}>Google Ads</h2>
        <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6 }}>
          Annonskostnaden är inte kopplad än. När den är det räknas den av i resultatet och du ser kostnad per order och vad varje annonskrona ger tillbaka.{' '}
          {link('Koppla Google Ads')}
        </p>
      </Card>
    )
  }
  const stale = a.lastIngestAt ? (Date.now() - new Date(a.lastIngestAt.replace(' ', 'T')).getTime()) > 3 * 86400000 : true
  const kpi = (label: string, value: string, hint?: string) => (
    <div style={{ flex: '1 1 150px', minWidth: 140 }}>
      <div style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)' }}>{label}</div>
      <div style={{ fontSize: 24, fontWeight: 700, letterSpacing: '-.02em', marginTop: 4, color: 'var(--ink)' }}>{value}</div>
      {hint && <div style={{ fontSize: 11.5, color: 'var(--ink-faint)', marginTop: 2 }}>{hint}</div>}
    </div>
  )
  const th: React.CSSProperties = { padding: '0 10px 10px', fontWeight: 600 }
  const td: React.CSSProperties = { padding: '10px', fontVariantNumeric: 'tabular-nums' }
  return (
    <Card style={{ marginBottom: 24 }}>
      <h2 style={{ marginBottom: 4, color: 'var(--ink)' }}>Google Ads</h2>
      <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginBottom: 14 }}>
        Annonskostnad i perioden, exklusive moms. Ordrar via annons = köp där besökaren kom från en Google-annons.
      </div>
      {stale && (
        <div style={{ background: '#FBF0DC', color: '#7A520C', borderRadius: 12, padding: '10px 14px', fontSize: 13.5, lineHeight: 1.5, marginBottom: 14 }}>
          {a.lastIngestAt
            ? <>Annonsdata uppdaterades senast {a.lastIngestAt.slice(0, 16)}. Kontrollera att skriptet i Google Ads fortfarande körs varje natt. </>
            : <>Ingen annonsdata har kommit in än. Skriptet i Google Ads har inte körts. </>}
          {link('Visa instruktion')}
        </div>
      )}
      <div style={{ display: 'flex', flexWrap: 'wrap', gap: 20, marginBottom: 18 }}>
        {kpi('Annonskostnad', money(a.costCents), `${num(a.clicks)} klick · ${num(a.impressions)} visningar`)}
        {kpi('Ordrar via annons', num(a.adOrders), a.adOrders > 0 ? `${money(a.adRevenueCents)} i intäkt` : 'Inga köp med annonsklick i perioden')}
        {kpi('Kostnad per order', a.costPerOrderCents === null ? '–' : money(a.costPerOrderCents))}
        {kpi('Intäkt per annonskrona', a.roas === null ? '–' : `${String(a.roas).replace('.', ',')} kr`, a.roas === null ? undefined : 'intäkt via annons / kostnad')}
      </div>
      {a.campaigns.length > 0 && (
        <div style={{ overflowX: 'auto' }}>
          <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: 13.5, minWidth: 560 }}>
            <thead>
              <tr style={{ color: 'var(--ink-faint)', fontSize: 12, textAlign: 'right' }}>
                <th style={{ ...th, textAlign: 'left' }}>Kampanj</th><th style={{ ...th, textAlign: 'left' }}>Verksamhet</th>
                <th style={th}>Kostnad</th><th style={th}>Klick</th><th style={th}>Visningar</th><th style={th}>Konverteringar</th>
              </tr>
            </thead>
            <tbody>
              {a.campaigns.map(c => (
                <tr key={c.id} style={{ borderTop: '1px solid var(--line)', textAlign: 'right' }}>
                  <td style={{ ...td, textAlign: 'left', fontWeight: 600 }}>{c.name || `Kampanj ${c.id}`}</td>
                  <td style={{ ...td, textAlign: 'left', color: 'var(--ink-soft)' }}>{BRAND_NAME[c.brand] ?? c.brand}</td>
                  <td style={td}>{money(c.costCents)}</td><td style={td}>{num(c.clicks)}</td><td style={td}>{num(c.impressions)}</td>
                  <td style={td}>{String(c.conversions).replace('.', ',')}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <p style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 12, lineHeight: 1.5 }}>
        Kostnad per order och intäkt per annonskrona bygger på ordrar där annonsklicket sparades (gclid), så de gäller i första hand niptonline.
        niptonline startade 1 oktober 2026: annonskostnad före det räknas till Mina Blodprover.
        Läggs annonskostnaden även in som utgift under Inställningar, Ekonomi räknas den två gånger.
      </p>
    </Card>
  )
}
