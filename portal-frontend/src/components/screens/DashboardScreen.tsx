import { useMemo, useState } from 'react'
import { Card } from '../ui/Card'
import { Icon } from '../ui/Icon'
import { StatusChip } from '../ui/StatusChip'
import { AdsBadge } from '../ui/AdsBadge'
import { Avatar } from '../ui/Avatar'
import { Order, Brand } from '../../types'
import { kr, fmtDate, fmtDateLong, parseTs, TZ } from '../../lib/utils'
import { Period, defaultPeriod, periodLabel, periodRange, salesSummary, stockholmDay } from '../../lib/period'
import { krCents } from '../../lib/invoicing'
import { PeriodSales } from './PeriodSales'
import { BRANDS, BRAND_META, brandOf, orderNo } from '../../lib/brands'

type DashBrand = 'all' | Brand

interface Props {
  orders: Order[]
  onOpen: (id: number) => void
  onGoOrders: (brand?: Brand) => void
  userName: string
}

/** Liten färgprick som visar vilket varumärke en order kommer från. */
function BrandDot({ order }: { order: Order }) {
  const meta = BRAND_META[brandOf(order)]
  return (
    <span
      title={meta.label}
      style={{
        display: 'inline-block', width: 8, height: 8, borderRadius: 999,
        background: meta.accent, flexShrink: 0,
      }}
    />
  )
}

function KpiCard({ label, value, sub, icon, bg, fg, dotColor }: {
  label: string; value: string | number; sub: string
  icon: React.ReactNode; bg: string; fg: string; dotColor?: string
}) {
  return (
    <Card style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
      <div style={{ display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between' }}>
        <div style={{
          width: 44, height: 44, borderRadius: 13,
          background: bg, color: fg,
          display: 'flex', alignItems: 'center', justifyContent: 'center',
          flexShrink: 0,
        }}>
          {icon}
        </div>
      </div>
      <div>
        <div style={{ fontSize: 32, fontWeight: 700, color: 'var(--ink)', letterSpacing: '-.02em', lineHeight: 1 }}>
          {value}
        </div>
        <div style={{ fontSize: 13.5, fontWeight: 600, color: 'var(--ink)', marginTop: 4 }}>{label}</div>
        <div style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 2 }}>{sub}</div>
      </div>
    </Card>
  )
}

function BarChart({ orders }: { orders: Order[] }) {
  const days = useMemo(() => {
    const result = []
    for (let i = 6; i >= 0; i--) {
      const d = new Date()
      d.setDate(d.getDate() - i)
      const dateStr = d.toLocaleDateString('sv-SE', { timeZone: TZ })  // ÅÅÅÅ-MM-DD, svensk dag
      const count = orders.filter(o => o.created.slice(0, 10) === dateStr).length
      result.push({ label: d.toLocaleDateString('sv-SE', { timeZone: TZ, weekday: 'short' }), count })
    }
    return result
  }, [orders])

  const max = Math.max(...days.map(d => d.count), 1)

  return (
    <Card>
      <h2 style={{ marginBottom: 20, color: 'var(--ink)' }}>Beställningar senaste 7 dagarna</h2>
      <div style={{ display: 'flex', alignItems: 'flex-end', gap: 8, height: 100 }}>
        {days.map((d, i) => (
          <div key={i} style={{ flex: 1, display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 6 }}>
            <div style={{
              width: '100%', background: 'var(--teal)',
              borderRadius: '6px 6px 0 0', opacity: d.count === 0 ? .2 : 1,
              height: `${(d.count / max) * 80}px`, minHeight: d.count > 0 ? 6 : 0,
              transition: 'height .3s ease',
            }} />
            <span style={{ fontSize: 11, color: 'var(--ink-faint)', textTransform: 'capitalize' }}>{d.label}</span>
          </div>
        ))}
      </div>
    </Card>
  )
}

export function DashboardScreen({ orders: allOrders, onOpen, onGoOrders, userName }: Props) {
  // Avbrutna/misslyckade beställningsförsök är inga riktiga ordrar – de räknas inte på översikten.
  const orders = useMemo(() => allOrders.filter(o => o.status !== 'avbruten'), [allOrders])
  const now = new Date()
  const hour = now.getHours()
  const greeting = hour < 12 ? 'God morgon' : hour < 17 ? 'God dag' : 'God kväll'

  // Varumärkesfilter – nollställs till "Alla" varje gång Översikt öppnas.
  const [brand, setBrand] = useState<DashBrand>('all')
  const brandCounts = useMemo(() => ({
    all:            orders.length,
    minablodprover: orders.filter(o => brandOf(o) === 'minablodprover').length,
    niptonline:     orders.filter(o => brandOf(o) === 'niptonline').length,
    provitalia:     orders.filter(o => brandOf(o) === 'provitalia').length,
  }), [orders])
  const scoped = useMemo(
    () => (brand === 'all' ? orders : orders.filter(o => brandOf(o) === brand)),
    [orders, brand],
  )

  const behandlas       = scoped.filter(o => o.status === 'behandlas' && !(o.provitalia && o.provitalia.stage !== 'ny')) // Provitalia: ny tills "Remisser skickade"
  const fardiga         = scoped.filter(o => o.status === 'fardighbehandlad')
  const journalOrders   = scoped.filter(o => o.giddir)
  // Försäljning för vald period (standard: innevarande månad). Räknar på svensk kalenderdag.
  const today = stockholmDay(now)
  const [period, setPeriod] = useState<Period>(() => defaultPeriod(stockholmDay(new Date())))
  const summary = useMemo(() => salesSummary(scoped, periodRange(period, today)), [scoped, period, today])

  const senaste = [...scoped].sort((a, b) => parseTs(b.created).getTime() - parseTs(a.created).getTime()).slice(0, 6)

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
          onClick={() => onGoOrders(brand === 'all' ? undefined : brand)}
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
        {([{ key: 'all', label: 'Alla', accent: 'var(--ink-faint)' }, ...BRANDS] as { key: DashBrand; label: string; accent: string }[]).map(b => {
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

      {/* KPI-kort */}
      <div style={{
        display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))',
        gap: 16, marginBottom: 28,
      }}>
        <KpiCard
          label="Nya beställningar" value={behandlas.length}
          sub="Väntar på hantering"
          icon={<Icon name="cart" size={22} />}
          bg="var(--amber-bg)" fg="var(--amber-fg)"
        />
        <KpiCard
          label={brand === 'niptonline' ? 'Provkit skickat' : 'Färdigbehandlad'} value={fardiga.length}
          sub={brand === 'niptonline' ? 'Provkit skickat till kund' : 'Remiss skickad till kund'}
          icon={<Icon name="mail" size={22} />}
          bg="var(--teal-50)" fg="var(--teal-700)"
        />
        <KpiCard
          label="Flyttade till journal" value={journalOrders.length}
          sub="Klara i Giddir"
          icon={<Icon name="journal" size={22} />}
          bg="var(--green-bg)" fg="var(--green-fg)"
        />
        <KpiCard
          label={`Omsättning, ${periodLabel(period, today)}`}
          value={krCents(summary.revenueCents)}
          sub={`${summary.orders} ${summary.orders === 1 ? 'beställning' : 'beställningar'} · ${summary.units} ${summary.units === 1 ? 'produkt' : 'produkter'}`}
          icon={<Icon name="trend" size={22} />}
          bg="rgba(27,43,46,.07)" fg="var(--ink)"
        />
      </div>

      <PeriodSales period={period} onPeriod={setPeriod} summary={summary} today={today} />

      <div style={{
        display: 'grid',
        gridTemplateColumns: 'clamp(280px, 62%, 1fr) 1fr',
        gap: 20, marginBottom: 28,
      }}>
        <BarChart orders={scoped} />

        {/* Att hantera */}
        <Card>
          <h2 style={{ marginBottom: 16, color: 'var(--ink)' }}>
            Att hantera
            {behandlas.length > 0 && (
              <span style={{
                marginLeft: 8, fontSize: 12, fontWeight: 700,
                padding: '2px 8px', borderRadius: 999,
                background: 'var(--amber-bg)', color: 'var(--amber-fg)',
              }}>
                {behandlas.length}
              </span>
            )}
          </h2>
          {behandlas.length === 0 ? (
            <div style={{ textAlign: 'center', padding: '24px 0', color: 'var(--ink-faint)', fontSize: 13.5 }}>
              <Icon name="checkCircle" size={28} style={{ display: 'block', margin: '0 auto 8px', opacity: .4 }} />
              Inga väntande beställningar
            </div>
          ) : (
            <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
              {behandlas.slice(0, 5).map(o => (
                <button
                  key={o.id}
                  onClick={() => onOpen(o.id)}
                  style={{
                    display: 'flex', alignItems: 'center', gap: 10,
                    padding: '10px 12px', borderRadius: 11,
                    background: 'var(--surface-2)', border: 'none', cursor: 'pointer',
                    textAlign: 'left', transition: 'background .12s',
                    width: '100%',
                  }}
                  onMouseEnter={e => (e.currentTarget.style.background = 'var(--teal-50)')}
                  onMouseLeave={e => (e.currentTarget.style.background = 'var(--surface-2)')}
                >
                  <Avatar name={o.customer.name} size={30} />
                  <div style={{ flex: 1, minWidth: 0 }}>
                    <div style={{ fontSize: 13, fontWeight: 600, color: 'var(--ink)', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                      {o.customer.name}
                    </div>
                    <div style={{ fontSize: 11.5, color: 'var(--ink-faint)', display: 'flex', alignItems: 'center', gap: 6 }}>
                      {brand === 'all' && <BrandDot order={o} />}{orderNo(o)} · {fmtDate(o.created)}
                    </div>
                  </div>
                  <Icon name="chevRight" size={14} style={{ color: 'var(--ink-faint)', flexShrink: 0 }} />
                </button>
              ))}
              {behandlas.length > 5 && (
                <button onClick={() => onGoOrders(brand === 'all' ? undefined : brand)} style={{
                  background: 'none', border: 'none', cursor: 'pointer',
                  fontSize: 13, color: 'var(--teal-700)', fontWeight: 600, padding: '6px 12px',
                }}>
                  +{behandlas.length - 5} till →
                </button>
              )}
            </div>
          )}
        </Card>
      </div>

      {/* Senaste beställningarna */}
      <Card>
        <h2 style={{ marginBottom: 18 }}>Senaste beställningarna</h2>
        <div style={{ overflowX: 'auto' }}>
          <table style={{ width: '100%', borderCollapse: 'collapse' }}>
            <thead>
              <tr>
                {['Order', 'Kund', 'Produkt', 'Datum', 'Belopp', 'Status'].map(h => (
                  <th key={h} style={{
                    textAlign: 'left', padding: '0 12px 12px', fontSize: 12,
                    fontWeight: 600, color: 'var(--ink-faint)', borderBottom: '1px solid var(--line)',
                  }}>{h}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {senaste.map(o => (
                <tr
                  key={o.id}
                  onClick={() => onOpen(o.id)}
                  style={{ cursor: 'pointer', transition: 'background .1s' }}
                  onMouseEnter={e => (e.currentTarget.style.background = 'var(--surface-2)')}
                  onMouseLeave={e => (e.currentTarget.style.background = 'transparent')}
                >
                  <td style={{ padding: '13px 12px', fontFamily: 'var(--font-mono)', fontSize: 13, color: 'var(--teal-700)', borderBottom: '1px solid var(--line)' }}>
                    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7 }}>
                      {brand === 'all' && <BrandDot order={o} />}{orderNo(o)}
                    </span>
                  </td>
                  <td style={{ padding: '13px 12px', fontSize: 13.5, borderBottom: '1px solid var(--line)' }}>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 9 }}>
                      <Avatar name={o.customer.name} size={28} />
                      <span style={{ fontWeight: 600 }}>{o.customer.name}</span>
                    </div>
                  </td>
                  <td style={{ padding: '13px 12px', fontSize: 13, color: 'var(--ink-soft)', borderBottom: '1px solid var(--line)', maxWidth: 200 }}>
                    <div style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                      {o.items[0]?.name ?? '—'}
                    </div>
                  </td>
                  <td style={{ padding: '13px 12px', fontSize: 13, color: 'var(--ink-faint)', borderBottom: '1px solid var(--line)', whiteSpace: 'nowrap' }}>
                    {fmtDate(o.created)}
                  </td>
                  <td style={{ padding: '13px 12px', fontSize: 13.5, fontWeight: 600, borderBottom: '1px solid var(--line)', whiteSpace: 'nowrap' }}>
                    {kr(o.total)}
                  </td>
                  <td style={{ padding: '13px 12px', borderBottom: '1px solid var(--line)' }}>
                    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6 }}><AdsBadge show={!!o.fromAds} small /><StatusChip status={o.status} small closed={!!o.niptClosedAt} brand={brandOf(o)} progress={o} /></span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          {senaste.length === 0 && (
            <div style={{ textAlign: 'center', padding: '32px 0', color: 'var(--ink-faint)', fontSize: 13.5 }}>
              Inga beställningar än.
            </div>
          )}
        </div>
      </Card>
    </div>
  )
}
