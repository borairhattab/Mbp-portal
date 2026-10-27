import { Menu } from './Menu'
import { Icon } from './Icon'
import { OrderEvent, EVENT_TYPE_LABELS } from '../../types'
import { fmtDateTime } from '../../lib/utils'

interface Props {
  events: OrderEvent[]
  count: number
  /** focus = 'messages' rullar ner till meddelandena när ordern öppnats (nytt patientmeddelande). */
  onOpenOrder: (orderId: number, focus?: string | null) => void
}

export function NotificationBell({ events, count, onOpenOrder }: Props) {
  return (
    <Menu
      align="right"
      width={320}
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
        Ny aktivitet
      </div>
      {events.length === 0 ? (
        <div style={{ padding: '16px 12px 12px', fontSize: 13, color: 'var(--ink-faint)', textAlign: 'center' }}>
          Inget nytt just nu
        </div>
      ) : (
        <div style={{ maxHeight: 360, overflowY: 'auto' }}>
          {events.map(ev => (
            <button
              key={ev.id}
              onClick={() => onOpenOrder(ev.orderId, ev.type === 'message_received' ? 'messages' : null)}
              style={{
                display: 'flex', gap: 10, width: '100%', textAlign: 'left', padding: '10px 12px',
                border: 'none', background: 'none', cursor: 'pointer', borderRadius: 8, fontFamily: 'inherit',
              }}
              onMouseEnter={e => ((e.currentTarget as HTMLElement).style.background = 'var(--surface-2)')}
              onMouseLeave={e => ((e.currentTarget as HTMLElement).style.background = 'none')}
            >
              <span style={{ width: 8, height: 8, borderRadius: 999, background: 'var(--teal)', flexShrink: 0, marginTop: 6 }} />
              <div>
                <div style={{ fontSize: 13, color: 'var(--ink)' }}>
                  <span style={{ fontFamily: 'var(--font-mono)', color: 'var(--teal-700)', fontWeight: 700 }}>#{ev.orderNumber}</span>
                  {' — '}{EVENT_TYPE_LABELS[ev.type]}
                </div>
                <div style={{ fontSize: 11.5, color: 'var(--ink-faint)', marginTop: 2 }}>
                  {ev.customerName} · {fmtDateTime(ev.createdAt)}
                </div>
              </div>
            </button>
          ))}
        </div>
      )}
    </Menu>
  )
}
