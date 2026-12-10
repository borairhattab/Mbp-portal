import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { Period, PeriodMode, SalesSummary, periodLabel } from '../../lib/period'
import { krCents, shiftMonth, monthLabel } from '../../lib/invoicing'

const MODES: { key: PeriodMode; label: string }[] = [
  { key: 'month', label: 'Månad' },
  { key: 'year', label: 'År' },
  { key: 'last30', label: 'Senaste 30 dagarna' },
  { key: 'all', label: 'Hela tiden' },
  { key: 'custom', label: 'Eget datumintervall' },
]

const inputStyle: React.CSSProperties = {
  padding: '8px 10px', border: '1.5px solid var(--line)', borderRadius: 10, fontSize: 13.5, fontFamily: 'inherit', background: 'var(--surface)', color: 'var(--ink)',
}

/** Val av period (månad, år, senaste 30 dagarna, hela tiden, eget intervall). Styr hela översikten. */
export function PeriodPicker({ period, onPeriod, today }: { period: Period; onPeriod: (p: Period) => void; today: string }) {
  const set = (patch: Partial<Period>) => onPeriod({ ...period, ...patch })
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
      <div style={{ display: 'flex', gap: 4, padding: 4, background: 'var(--surface-2)', borderRadius: 'var(--r-btn)', flexWrap: 'wrap', width: 'fit-content', maxWidth: '100%' }}>
        {MODES.map(m => {
          const on = period.mode === m.key
          return (
            <button key={m.key} type="button" onClick={() => set({ mode: m.key })} aria-pressed={on} style={{
              padding: '7px 13px', borderRadius: 'calc(var(--r-btn) - 3px)', border: 'none', cursor: 'pointer', fontFamily: 'inherit',
              background: on ? 'var(--surface)' : 'transparent', boxShadow: on ? '0 1px 3px rgba(15,23,42,.10)' : 'none',
              color: on ? 'var(--ink)' : 'var(--ink-faint)', fontSize: 13, fontWeight: 700,
            }}>{m.label}</button>
          )
        })}
      </div>
      {/* Val av period */}
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', minHeight: 38 }}>
        {period.mode === 'month' && (
          <>
            <Button variant="secondary" size="sm" icon="chevLeft" aria-label="Föregående månad" onClick={() => set({ month: shiftMonth(period.month, -1) })} />
            <div style={{ minWidth: 150, textAlign: 'center', fontSize: 16, fontWeight: 700, textTransform: 'capitalize' }}>{monthLabel(period.month)}</div>
            <Button variant="secondary" size="sm" icon="chevRight" aria-label="Nästa månad" onClick={() => set({ month: shiftMonth(period.month, 1) })} />
            {period.month !== today.slice(0, 7) && <Button variant="ghost" size="sm" onClick={() => set({ month: today.slice(0, 7) })}>Denna månad</Button>}
          </>
        )}
        {period.mode === 'year' && (
          <>
            <Button variant="secondary" size="sm" icon="chevLeft" aria-label="Föregående år" onClick={() => set({ year: period.year - 1 })} />
            <div style={{ minWidth: 80, textAlign: 'center', fontSize: 16, fontWeight: 700 }}>{period.year}</div>
            <Button variant="secondary" size="sm" icon="chevRight" aria-label="Nästa år" onClick={() => set({ year: period.year + 1 })} />
            {period.year !== Number(today.slice(0, 4)) && <Button variant="ghost" size="sm" onClick={() => set({ year: Number(today.slice(0, 4)) })}>Detta år</Button>}
          </>
        )}
        {period.mode === 'custom' && (
          <>
            <label style={{ fontSize: 13, color: 'var(--ink-soft)', fontWeight: 600 }}>Från</label>
            <input type="date" value={period.from} max={period.to || undefined} onChange={e => set({ from: e.target.value })} style={inputStyle} aria-label="Från datum" />
            <label style={{ fontSize: 13, color: 'var(--ink-soft)', fontWeight: 600 }}>Till</label>
            <input type="date" value={period.to} min={period.from || undefined} onChange={e => set({ to: e.target.value })} style={inputStyle} aria-label="Till datum" />
          </>
        )}
        {(period.mode === 'last30' || period.mode === 'all') && (
          <div style={{ fontSize: 14, color: 'var(--ink-soft)' }}>{period.mode === 'last30' ? 'De senaste 30 dagarna, inklusive idag.' : 'Alla beställningar sedan start.'}</div>
        )}
      </div>

    </div>
  )
}

/** Omsättning (exkl. moms) och antal sålda produkter för vald period (och vald verksamhet i översikten). */
export function PeriodSales({ summary, today, period, hideProducts }: { summary: SalesSummary; today: string; period: Period; hideProducts?: boolean }) {
  const avg = summary.orders > 0 ? Math.round(summary.revenueCents / summary.orders) : 0

  return (
    <Card style={{ marginBottom: 28 }}>
      <h2 style={{ color: 'var(--ink)', marginBottom: 16 }}>Försäljning, {periodLabel(period, today)}</h2>

      {/* Nyckeltal */}
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 14, marginBottom: 20 }}>
        <Stat label="Omsättning (exkl. moms)" value={krCents(summary.revenueCents)} />
        <Stat label="Beställningar" value={String(summary.orders)} />
        <Stat label="Sålda produkter" value={String(summary.units)} />
        <Stat label="Snitt per beställning" value={summary.orders > 0 ? krCents(avg) : '–'} />
      </div>

      {/* Per produkt */}
      {hideProducts ? null : summary.byProduct.length === 0 ? (
        <p style={{ fontSize: 14, color: 'var(--ink-soft)' }}>Inga beställningar i {periodLabel(period, today)}.</p>
      ) : (
        <div style={{ overflowX: 'auto' }}>
          <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: 14 }}>
            <thead>
              <tr style={{ borderBottom: '1px solid var(--line)' }}>
                {['Produkt', 'Antal', 'Belopp'].map((h, i) => (
                  <th key={h} style={{ textAlign: i === 0 ? 'left' : 'right', padding: '10px 12px', fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)' }}>{h}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {summary.byProduct.map(p => (
                <tr key={p.name} style={{ borderBottom: '1px solid var(--line)' }}>
                  <td style={{ padding: '10px 12px', fontWeight: 600 }}>{p.name}</td>
                  <td style={{ padding: '10px 12px', textAlign: 'right', fontVariantNumeric: 'tabular-nums' }}>{p.quantity}</td>
                  <td style={{ padding: '10px 12px', textAlign: 'right', fontVariantNumeric: 'tabular-nums', whiteSpace: 'nowrap' }}>{krCents(p.cents)}</td>
                </tr>
              ))}
              {summary.otherCents !== 0 && (
                <tr style={{ borderBottom: '1px solid var(--line)', color: 'var(--ink-soft)' }}>
                  <td style={{ padding: '10px 12px' }}>Rabatter, frakt och delåterbetalningar</td>
                  <td />
                  <td style={{ padding: '10px 12px', textAlign: 'right', fontVariantNumeric: 'tabular-nums', whiteSpace: 'nowrap' }}>{krCents(summary.otherCents)}</td>
                </tr>
              )}
              <tr style={{ background: 'var(--bg)' }}>
                <td style={{ padding: '10px 12px' }}><b>Summa</b></td>
                <td style={{ padding: '10px 12px', textAlign: 'right', fontVariantNumeric: 'tabular-nums' }}><b>{summary.units}</b></td>
                <td style={{ padding: '10px 12px', textAlign: 'right', fontVariantNumeric: 'tabular-nums', whiteSpace: 'nowrap' }}><b>{krCents(summary.revenueCents)}</b></td>
              </tr>
            </tbody>
          </table>
        </div>
      )}
      <p style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 12, lineHeight: 1.5 }}>
        Beställningar räknas efter orderdatum (svensk tid). Återbetalda beställningar räknas inte, och delåterbetalningar dras av.
        Alla belopp är exklusive moms; belopp per produkt är före rabatt. Urvalet följer verksamhetsfiltret ovan.
      </p>
    </Card>
  )
}

function Stat({ label, value }: { label: string; value: string }) {
  return (
    <div style={{ background: 'var(--surface-2)', borderRadius: 14, padding: '14px 16px' }}>
      <div style={{ fontSize: 12.5, color: 'var(--ink-soft)', fontWeight: 600, marginBottom: 4 }}>{label}</div>
      <div style={{ fontSize: 22, fontWeight: 700, color: 'var(--ink)', letterSpacing: '-.01em' }}>{value}</div>
    </div>
  )
}
