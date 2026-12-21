import { useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Icon } from '../ui/Icon'
import { Order, Brand } from '../../types'
import { fmtDateLong } from '../../lib/utils'
import { Period, defaultPeriod, periodLabel, periodRange, salesSummary, stockholmDay } from '../../lib/period'
import { PeriodPicker, PeriodSales } from './PeriodSales'
import { BrandCards, MonthChart } from './DashboardCharts'
import { AdsCard, FinanceMonthChart, FinanceNotices, PackageProfit, ResultHero } from './FinanceSection'
import { financeApi } from '../../lib/api'
import { BRANDS, brandOf, isNoOrder } from '../../lib/brands'
import { brandSales, chartEndMonth, monthlySeries } from '../../lib/revenue'

/** 'niptonline' = svenska ordrar (niptonline.se), 'niptonline_no' = norska ordrar (niptonline.no). */
type DashBrand = 'all' | Brand | 'niptonline_no'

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

  // Varumärkesfilter – nollställs till niptonline varje gång Översikt öppnas.
  const [brand, setBrand] = useState<DashBrand>('niptonline')
  const brandCounts = useMemo(() => ({
    all:            orders.length,
    minablodprover: orders.filter(o => brandOf(o) === 'minablodprover').length,
    niptonline:     orders.filter(o => brandOf(o) === 'niptonline' && !isNoOrder(o)).length,
    niptonline_no:  orders.filter(isNoOrder).length,
    provitalia:     orders.filter(o => brandOf(o) === 'provitalia').length,
  }), [orders])
  const scoped = useMemo(
    () => brand === 'all' ? orders
      : brand === 'niptonline_no' ? orders.filter(isNoOrder)
      : brand === 'niptonline' ? orders.filter(o => brandOf(o) === 'niptonline' && !isNoOrder(o))
      : orders.filter(o => brandOf(o) === brand),
    [orders, brand],
  )

  // Försäljning för vald period (standard: innevarande månad). Räknar på svensk kalenderdag, exklusive moms.
  const today = stockholmDay(now)
  const [period, setPeriod] = useState<Period>(() => defaultPeriod(stockholmDay(new Date())))
  const range = useMemo(() => periodRange(period, today), [period, today])
  const summary = useMemo(() => salesSummary(scoped, range), [scoped, range])

  // Verksamhetskorten visar alltid alla tre verksamheterna; månadsdiagrammet följer verksamhetsfiltret.
  const sales = useMemo(() => brandSales(orders, range), [orders, range])
  const endMonth = chartEndMonth(range, today)
  const series = useMemo(() => monthlySeries(orders, endMonth, 12), [orders, endMonth])

  // Ekonomi (ägare): servern räknar intäkt, inköp, utgifter och resultat. Följer period och verksamhetsfilter.
  const fin = useQuery({
    queryKey: ['finance-summary', range.from, range.to, brand, endMonth],
    queryFn: () => financeApi.summary({ from: range.from, to: range.to, brand: brand === 'niptonline_no' ? 'niptonline' : brand, endMonth }),
    enabled: !!isOwner && brand !== 'niptonline_no',
    staleTime: 30_000,
    refetchInterval: 120_000,
  })
  const finance = isOwner && brand !== 'niptonline_no' ? fin.data : undefined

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
          onClick={() => brand === 'niptonline_no' ? onGoOrders('niptonline', 'NO') : onGoOrders(brand === 'all' ? undefined : brand, 'SE')}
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

      {/* Varumärkesfilter – styr hela översikten */}
      <div style={{
        display: 'flex', gap: 4, marginBottom: 22, padding: 4,
        background: 'var(--surface-2)', borderRadius: 'var(--r-btn)', width: 'fit-content', maxWidth: '100%',
        flexWrap: 'wrap',
      }}>
        {([{ key: 'all', label: 'Alla', accent: 'var(--ink-faint)' }, ...BRANDS.flatMap(b => b.key === 'niptonline'
          ? [{ ...b, label: '🇸🇪 niptonline.se' }, { ...b, key: 'niptonline_no', label: '🇳🇴 niptonline.no' }]
          : [b])] as { key: DashBrand; label: string; accent: string }[]).map(b => {
          const on = b.key === brand
          return (
            <button
              key={b.key}
              onClick={() => setBrand(b.key)}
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
                {brandCounts[b.key]}
              </span>
            </button>
          )
        })}
      </div>

      {/* Period: styr kort, diagram och försäljningstabell */}
      <div style={{ marginBottom: 22 }}>
        <PeriodPicker period={period} onPeriod={setPeriod} today={today} />
      </div>

      {brand === 'niptonline_no' && isOwner && (
        <div style={{ background: 'var(--surface-2)', color: 'var(--ink-soft)', borderRadius: 12, padding: '10px 14px', fontSize: 13.5, marginBottom: 20 }}>
          Ekonomi och resultat för norska ordrar visas när kassan på niptonline.no finns (beloppen är i NOK). Kortet och listan nedan räknar norska ordrar från ordrarna själva.
        </div>
      )}
      {isOwner && fin.isError && (
        <div style={{ background: '#F8E6E1', color: '#8A2E1D', borderRadius: 12, padding: '10px 14px', fontSize: 13.5, marginBottom: 20 }}>
          Kunde inte hämta ekonomin just nu. Intäkterna nedan visas ändå.
        </div>
      )}
      {finance && <FinanceNotices s={finance} onGoEconomy={onGoEconomy} />}

      {/* Intäkter per verksamhet (exkl. moms), för ägare även resultat */}
      <BrandCards sales={sales} series={series} periodText={periodLabel(period, today)} results={finance?.byBrand} />

      {finance && <ResultHero s={finance} periodText={periodLabel(period, today)} />}

      {/* Per månad: ägare ser intäkt mot kostnad och resultat, övriga intäkter per verksamhet */}
      {finance ? <FinanceMonthChart s={finance} /> : <MonthChart series={series} brand={brand === 'niptonline_no' ? 'niptonline' : brand} />}

      {finance && <AdsCard s={finance} onGoEconomy={onGoEconomy} />}
      {finance && <PackageProfit s={finance} onGoEconomy={onGoEconomy} />}

      <PeriodSales period={period} summary={summary} today={today} hideProducts={!!finance} />
    </div>
  )
}
