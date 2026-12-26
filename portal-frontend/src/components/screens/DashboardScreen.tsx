import { useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Icon } from '../ui/Icon'
import { Order, Brand, Segment } from '../../types'
import { fmtDateLong } from '../../lib/utils'
import { Period, defaultPeriod, periodLabel, periodRange, salesSummary, stockholmDay } from '../../lib/period'
import { PeriodPicker, PeriodSales } from './PeriodSales'
import { BrandCards, MonthChart } from './DashboardCharts'
import { AdsCard, FinanceMonthChart, FinanceNotices, PackageProfit, ResultHero } from './FinanceSection'
import { financeApi } from '../../lib/api'
import { SEGMENTS, segmentOf } from '../../lib/brands'
import { brandSales, chartEndMonth, monthlySeries } from '../../lib/revenue'

interface Props {
  orders: Order[]
  onOpen?: (id: number) => void
  onGoOrders: (brand?: Brand, market?: 'SE' | 'NO') => void
  userName?: string
  /** Bara ägare ser ekonomin (resultat, inköp, utgifter). Servern kontrollerar det också. */
  isOwner?: boolean
  onGoEconomy?: () => void
}

export function DashboardScreen({ orders: allOrders, onGoOrders, isOwner, onGoEconomy }: Props) {
  // Avbrutna/misslyckade beställningsförsök är inga riktiga ordrar – de räknas inte på översikten.
  const orders = useMemo(() => allOrders.filter(o => o.status !== 'avbruten'), [allOrders])
  const now = new Date()
  const hour = now.getHours()
  const greeting = hour < 12 ? 'God morgon' : hour < 17 ? 'God dag' : 'God kväll'

  // Urval av delar (flerval) – nollställs till svenska niptonline varje gång Översikt öppnas. 'niptonline' = svenska ordrar
  // (niptonline.se), 'niptonline_no' = norska ordrar (niptonline.no). Tomt urval eller alla fyra = alla.
  const [picked, setPicked] = useState<Segment[]>(['niptonline'])
  const [adding, setAdding] = useState(false)   // fäller ut de ej markerade flikarna
  const allPicked = picked.length === 0 || picked.length === SEGMENTS.length
  const chosen: Segment[] = allPicked ? SEGMENTS.map(s => s.key) : picked
  const toggle = (k: Segment) => setPicked(cur => {
    const base = cur.length === SEGMENTS.length ? [] : cur
    return base.includes(k) ? base.filter(x => x !== k) : [...base, k]
  })
  const segCounts = useMemo(() => {
    const c: Record<Segment, number> = { minablodprover: 0, niptonline: 0, niptonline_no: 0, provitalia: 0 }
    for (const o of orders) c[segmentOf(o)]++
    return c
  }, [orders])
  const scoped = useMemo(() => allPicked ? orders : orders.filter(o => picked.includes(segmentOf(o))), [orders, picked, allPicked])
  const single: Segment | null = !allPicked && picked.length === 1 ? picked[0] : null
  const brandParam = allPicked ? 'all' : picked.join(',')

  // Försäljning för vald period (standard: innevarande månad). Räknar på svensk kalenderdag, exklusive moms.
  const today = stockholmDay(now)
  const [period, setPeriod] = useState<Period>(() => defaultPeriod(stockholmDay(new Date())))
  const range = useMemo(() => periodRange(period, today), [period, today])
  const summary = useMemo(() => salesSummary(scoped, range), [scoped, range])

  // Korten och månadsdiagrammet följer de markerade verksamheterna.
  const sales = useMemo(() => brandSales(orders, range), [orders, range])
  const endMonth = chartEndMonth(range, today)
  const series = useMemo(() => monthlySeries(orders, endMonth, 12), [orders, endMonth])

  // Ekonomi (ägare): servern räknar intäkt, inköp, utgifter och resultat. Följer period och verksamhetsfilter.
  const fin = useQuery({
    queryKey: ['finance-summary', range.from, range.to, brandParam, endMonth],
    queryFn: () => financeApi.summary({ from: range.from, to: range.to, brand: brandParam, endMonth }),
    enabled: !!isOwner,
    staleTime: 30_000,
    refetchInterval: 120_000,
  })
  const finance = isOwner ? fin.data : undefined

  return (
    <div style={{ animation: 'fadeUp .35s ease' }}>
      {/* Hälsning */}
      <div style={{
        display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between',
        marginBottom: 28, flexWrap: 'wrap', gap: 12,
      }}>
        <div>
          <div style={{ fontSize: 13, color: 'var(--ink-faint)', fontWeight: 500, marginBottom: 4 }}>
            {fmtDateLong(now.toISOString())}
          </div>
          <h1>{greeting} 👋</h1>
        </div>
        <button
          onClick={() => single === 'niptonline_no' ? onGoOrders('niptonline', 'NO') : single ? onGoOrders(single as Brand, 'SE') : onGoOrders(undefined, 'SE')}
          style={{
            background: 'var(--surface)', border: '1.5px solid var(--line)',
            borderRadius: 'var(--r-btn)', padding: '10px 18px',
            fontSize: 13.5, fontWeight: 600, color: 'var(--ink-soft)',
            cursor: 'pointer', display: 'flex', alignItems: 'center', gap: 7,
          }}
        >
          Alla beställningar <Icon name="chevRight" size={15} />
        </button>
      </div>

      {/* Verksamhetsfilter – styr hela översikten. Flera kan markeras och räknas då ihop. */}
      <div style={{
        display: 'flex', gap: 4, marginBottom: 22, padding: 4,
        background: 'var(--surface-2)', borderRadius: 'var(--r-btn)', width: 'fit-content', maxWidth: '100%',
        flexWrap: 'wrap',
      }}>
        {([{ key: 'all', label: 'Alla', accent: 'var(--ink-faint)' }, ...SEGMENTS] as { key: 'all' | Segment; label: string; accent: string }[])
          // Vid urval visas bara de markerade flikarna. "Lägg till" fäller ut de andra (och Alla).
          .filter(b => allPicked || (b.key === 'all' ? adding : picked.includes(b.key) || adding))
          .map(b => {
          const on = b.key === 'all' ? allPicked : !allPicked && picked.includes(b.key)
          return (
            <button
              key={b.key}
              aria-pressed={on}
              onClick={() => {
                if (b.key === 'all') setPicked([])
                else toggle(b.key)
                setAdding(false)
              }}
              style={{
                display: 'flex', alignItems: 'center', gap: 9,
                padding: '9px 16px', borderRadius: 'calc(var(--r-btn) - 3px)', border: 'none',
                background: on ? 'var(--surface)' : 'transparent',
                boxShadow: on ? '0 1px 3px rgba(15,23,42,.10)' : 'none',
                color: on ? 'var(--ink)' : 'var(--ink-faint)',
                fontSize: 13.5, fontWeight: 700, cursor: 'pointer', transition: 'all .12s',
              }}
            >
              <span style={{ width: 8, height: 8, borderRadius: 999, background: b.accent, flexShrink: 0 }} />
              {b.label}
              <span style={{
                fontSize: 11, fontWeight: 700, padding: '1px 7px', borderRadius: 999,
                background: on ? 'var(--surface-2)' : 'var(--surface)',
                color: 'var(--ink-faint)',
              }}>
                {b.key === 'all' ? orders.length : segCounts[b.key]}
              </span>
            </button>
          )
        })}
        {!allPicked && (
          <button
            onClick={() => setAdding(a => !a)}
            aria-expanded={adding}
            style={{
              padding: '9px 14px', borderRadius: 'calc(var(--r-btn) - 3px)', border: '1.5px dashed var(--line)',
              background: 'transparent', color: 'var(--ink-faint)', fontSize: 13.5, fontWeight: 700, cursor: 'pointer',
            }}
          >
            {adding ? 'Dölj övriga' : '+ Lägg till'}
          </button>
        )}
      </div>

      {/* Period: styr kort, diagram och försäljningstabell */}
      <div style={{ marginBottom: 22 }}>
        <PeriodPicker period={period} onPeriod={setPeriod} today={today} />
      </div>

      {!allPicked && picked.length > 1 && (
        <div style={{ fontSize: 13, color: 'var(--ink-soft)', marginBottom: 14 }}>
          Räknar ihop: {SEGMENTS.filter(s => picked.includes(s.key)).map(s => s.label.replace(/^\S+ (?=niptonline)/, '')).join(' + ')}. Klicka på en markerad flik för att ta bort den, eller på + Lägg till för fler (och Alla).
        </div>
      )}
      {chosen.includes('niptonline_no') && (
        <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginBottom: 14 }}>
          Norska ordrar är räknade om från NOK till kronor med Stripes kurs (en order utan hämtad kurs räknas inte med förrän den finns).
        </div>
      )}
      {isOwner && fin.isError && (
        <div style={{ background: '#F8E6E1', color: '#8A2E1D', borderRadius: 12, padding: '10px 14px', fontSize: 13.5, marginBottom: 20 }}>
          Kunde inte hämta ekonomin just nu. Intäkterna nedan visas ändå.
        </div>
      )}
      {finance && <FinanceNotices s={finance} onGoEconomy={onGoEconomy} />}

      {/* Intäkter per markerad verksamhet (exkl. moms), för ägare även resultat. Andelen räknas bland de visade korten. */}
      <BrandCards segments={chosen} sales={sales} series={series} periodText={periodLabel(period, today)} results={finance?.byBrand} />

      {finance && <ResultHero s={finance} periodText={periodLabel(period, today)} />}

      {/* Per månad: ägare ser intäkt mot kostnad och resultat, övriga intäkter per verksamhet */}
      {finance ? <FinanceMonthChart s={finance} /> : <MonthChart series={series} segments={chosen} />}

      {finance && <AdsCard s={finance} onGoEconomy={onGoEconomy} />}
      {finance && <PackageProfit s={finance} onGoEconomy={onGoEconomy} />}

      <PeriodSales period={period} summary={summary} today={today} hideProducts={!!finance} />
    </div>
  )
}
