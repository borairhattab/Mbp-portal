import { useState } from 'react'
import { eventsApi } from '../../lib/api'
import { Menu } from './Menu'
import { Icon } from './Icon'
import { Brand, OrderEvent, EVENT_TYPE_LABELS } from '../../types'
import { BRAND_META, orderLabel } from '../../lib/brands'
import { fmtDateTime } from '../../lib/utils'

interface Props {
  events: OrderEvent[]
  count: number
  /** Olästa per verksamhet (exakt, från servern). Saknas den räknas de från listan. */
  brandCounts?: Record<Brand, number>
  /** focus = 'messages' rullar ner till meddelandena när ordern öppnats (nytt patientmeddelande). */
  onOpenOrder: (orderId: number, focus?: string | null) => void
  /** Bocka av eller gör en enskild aktivitet oläst. */
  onToggleSeen: (ev: OrderEvent) => void
}

/** Flikarnas ordning. niptonline först: det är där klockan används mest. Kortnamn så att tre flikar ryms. */
const TABS: { key: Brand; short: string }[] = [
  { key: 'niptonline', short: 'niptonline' },
  { key: 'minablodprover', short: 'MBP' },
  { key: 'provitalia', short: 'Provitalia' },
]

const countsFromEvents = (events: OrderEvent[]): Record<Brand, number> => {
  const c: Record<Brand, number> = { minablodprover: 0, niptonline: 0, provitalia: 0 }
  for (const e of events) if (!e.seen && e.brand) c[e.brand]++
  return c
}

export function NotificationBell({ events, count, brandCounts, onOpenOrder, onToggleSeen }: Props) {
  // Personalen väljer själv flik. Tills dess öppnas första fliken som har olästa (niptonline först).
  const [picked, setPicked] = useState<Brand | null>(null)
  // "Visa fler": äldre aktiviteter som hämtats på begäran, per verksamhet (egen sida för varje flik).
  const [more, setMore] = useState<OrderEvent[]>([])
  const [paging, setPaging] = useState<Record<string, { next: number; hasMore: boolean }>>({})
  const [loadingMore, setLoadingMore] = useState(false)
  const [moreError, setMoreError] = useState(false)

  const tabbed = events.some(e => e.brand)            // äldre serversvar saknar brand: då visas en enda lista som förut
  const counts = brandCounts ?? countsFromEvents(events)
  const auto = TABS.find(t => counts[t.key] > 0)?.key ?? 'niptonline'
  const tab: Brand = picked ?? auto
  // Listan från klockans anrop + äldre som hämtats med "Visa fler" (utan dubbletter, nyast först).
  const baseIds = new Set(events.map(e => e.id))
  const merged = [...events, ...more.filter(e => !baseIds.has(e.id))]
    .sort((a, b) => b.createdAt.localeCompare(a.createdAt) || b.id - a.id)
  const shown = tabbed ? merged.filter(e => (e.brand ?? 'minablodprover') === tab) : merged
  const pageKey = tabbed ? tab : 'all'
  const page = paging[pageKey]
  const canShowMore = !page || page.hasMore

  const showMore = async () => {
    if (loadingMore) return
    setLoadingMore(true); setMoreError(false)
    try {
      const r = await eventsApi.history({ offset: page?.next ?? 0, limit: 20, brand: tabbed ? tab : undefined })
      setMore(prev => {
        const have = new Set(prev.map(e => e.id))
        return [...prev, ...r.events.filter(e => !have.has(e.id))]
      })
      setPaging(prev => ({ ...prev, [pageKey]: { next: r.next, hasMore: r.hasMore } }))
    } catch {
      setMoreError(true)
    } finally {
      setLoadingMore(false)
    }
  }

  // Läst/oläst på en rad: samma uppdatering visas direkt även för äldre rader som hämtats med "Visa fler".
  const toggle = (ev: OrderEvent) => {
    setMore(prev => prev.map(e => e.id === ev.id ? { ...e, seen: !ev.seen } : e))
    onToggleSeen(ev)
  }

  return (
    <Menu
      align="right"
      width={typeof window !== 'undefined' ? Math.min(340, window.innerWidth - 16) : 340}
      trigger={
        <button style={{
          width: 38, height: 38, borderRadius: 11, background: 'var(--surface)',
          border: '1.5px solid var(--line)', display: 'flex', alignItems: 'center', justifyContent: 'center',
          cursor: 'pointer', color: 'var(--ink-soft)', position: 'relative',
        }}>
          <Icon name="bell" size={18} />
          {count > 0 && (
            <span style={{
              position: 'absolute', top: -4, right: -4, minWidth: 17, height: 17, padding: '0 4px',
              borderRadius: 999, background: 'var(--danger)', color: '#fff', fontSize: 10, fontWeight: 700,
              display: 'flex', alignItems: 'center', justifyContent: 'center', border: '2px solid var(--surface)',
            }}>
              {count > 9 ? '9+' : count}
            </span>
          )}
        </button>
      }
    >
      <div style={{ padding: '8px 10px 4px', fontSize: 11.5, fontWeight: 700, color: 'var(--ink-faint)', textTransform: 'uppercase', letterSpacing: '.04em' }}>
        Senaste aktivitet
      </div>

      {tabbed && (
        <div role="tablist" aria-label="Verksamhet" style={{ display: 'flex', gap: 4, padding: '4px 6px 8px', borderBottom: '1px solid var(--line)', marginBottom: 4 }}>
          {TABS.map(t => {
            const active = t.key === tab
            const n = counts[t.key]
            const meta = BRAND_META[t.key]
            return (
              <button
                key={t.key}
                role="tab"
                aria-selected={active}
                title={meta.label}
                // Menyn stänger sig vid klick inuti den. Fliken ska bara byta vy.
                onClick={e => { e.stopPropagation(); setPicked(t.key) }}
                style={{
                  flex: 1, minWidth: 0, display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 6,
                  padding: '7px 6px', borderRadius: 8, cursor: 'pointer', fontFamily: 'inherit', fontSize: 12.5, fontWeight: 600,
                  border: `1.5px solid ${active ? meta.accent : 'var(--line)'}`,
                  background: active ? meta.soft : 'var(--surface)',
                  color: active ? meta.softText : 'var(--ink-soft)',
                }}
              >
                <span style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{t.short}</span>
                {n > 0 && (
                  <span
                    aria-label={`${n} olästa`}
                    style={{
                      minWidth: 17, height: 17, padding: '0 4px', borderRadius: 999, flexShrink: 0,
                      background: 'var(--danger)', color: '#fff', fontSize: 10, fontWeight: 700,
                      display: 'flex', alignItems: 'center', justifyContent: 'center',
                    }}
                  >
                    {n > 9 ? '9+' : n}
                  </span>
                )}
              </button>
            )
          })}
        </div>
      )}

      {shown.length === 0 ? (
        <div style={{ padding: '16px 12px 12px', fontSize: 13, color: 'var(--ink-faint)', textAlign: 'center' }}>
          {tabbed ? `Ingen aktivitet i ${BRAND_META[tab].label}` : 'Ingen aktivitet än'}
        </div>
      ) : (
        <div
          style={{ maxHeight: 360, overflowY: 'auto' }}
          // Klick på rullningslisten eller mellan raderna ska inte stänga menyn (klick på en rad gör det via raden).
          onClick={e => { if (e.target === e.currentTarget) e.stopPropagation() }}
        >
          {shown.map(ev => (
            <div
              key={ev.id}
              style={{ display: 'flex', alignItems: 'stretch', borderRadius: 8, opacity: ev.seen ? 0.62 : 1 }}
              onMouseEnter={e => ((e.currentTarget as HTMLElement).style.background = 'var(--surface-2)')}
              onMouseLeave={e => ((e.currentTarget as HTMLElement).style.background = 'none')}
            >
              <button
                onClick={() => onOpenOrder(ev.orderId, ev.type === 'message_received' || ev.type === 'message_unread' ? 'messages' : null)}
                style={{
                  display: 'flex', gap: 10, flex: 1, minWidth: 0, textAlign: 'left', padding: '10px 6px 10px 12px',
                  border: 'none', background: 'none', cursor: 'pointer', borderRadius: 8, fontFamily: 'inherit',
                }}
              >
                <span aria-hidden="true" style={{
                  width: 8, height: 8, borderRadius: 999, flexShrink: 0, marginTop: 6,
                  background: ev.seen ? 'transparent' : 'var(--teal)',
                  border: ev.seen ? '1.5px solid var(--ink-faint)' : 'none', boxSizing: 'border-box',
                }} />
                <div style={{ minWidth: 0 }}>
                  <div style={{ fontSize: 13, color: 'var(--ink)' }}>
                    <span style={{ fontFamily: 'var(--font-mono)', color: 'var(--teal-700)', fontWeight: 700 }}>{orderLabel(ev.orderNumber, ev.brand, ev.market)}</span>
                    {' — '}{EVENT_TYPE_LABELS[ev.type]}
                  </div>
                  <div style={{ fontSize: 11.5, color: 'var(--ink-faint)', marginTop: 2 }}>
                    {ev.customerName} · {fmtDateTime(ev.createdAt)}{ev.seen ? ' · läst' : ''}
                  </div>
                </div>
              </button>
              <button
                onClick={e => { e.stopPropagation(); toggle(ev) }}
                title={ev.seen ? 'Markera som oläst' : 'Markera som läst'}
                aria-label={ev.seen ? `Markera aktivitet på order ${orderLabel(ev.orderNumber, ev.brand, ev.market)} som oläst` : `Markera aktivitet på order ${orderLabel(ev.orderNumber, ev.brand, ev.market)} som läst`}
                style={{
                  flexShrink: 0, alignSelf: 'center', margin: '0 8px 0 2px', padding: '5px 8px', border: '1px solid var(--line)',
                  borderRadius: 7, background: 'var(--surface)', cursor: 'pointer', fontFamily: 'inherit', fontSize: 11.5, fontWeight: 600,
                  color: 'var(--ink-soft)', whiteSpace: 'nowrap',
                }}
              >
                {ev.seen ? 'Oläst' : 'Läst'}
              </button>
            </div>
          ))}
        </div>
      )}

      {(canShowMore || moreError || (page && !page.hasMore && more.length > 0)) && (
        <div style={{ padding: '6px 8px 4px', borderTop: '1px solid var(--line)', marginTop: 4 }}>
          {canShowMore ? (
            <button
              onClick={e => { e.stopPropagation(); void showMore() }}
              disabled={loadingMore}
              style={{
                width: '100%', padding: '8px 10px', borderRadius: 8, border: '1.5px solid var(--line)', background: 'var(--surface)',
                cursor: loadingMore ? 'default' : 'pointer', fontFamily: 'inherit', fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)',
              }}
            >
              {loadingMore ? 'Hämtar …' : 'Visa fler'}
            </button>
          ) : (
            <div style={{ textAlign: 'center', fontSize: 11.5, color: 'var(--ink-faint)', padding: '4px 0' }}>Inga äldre aktiviteter</div>
          )}
          {moreError && <div style={{ textAlign: 'center', fontSize: 11.5, color: 'var(--danger)', paddingTop: 4 }}>Kunde inte hämta fler. Försök igen.</div>}
        </div>
      )}
    </Menu>
  )
}
