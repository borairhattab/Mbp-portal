import { useMemo } from 'react'
import { Modal } from '../ui/Modal'
import { Button } from '../ui/Button'
import { Icon } from '../ui/Icon'
import { Order } from '../../types'
import { BRAND_META, brandOf, orderNo } from '../../lib/brands'
import { fmtDateTime } from '../../lib/utils'

/** Hur många patienter listan visar som mest. */
const MAX_ROWS = 100

/** "5 min sedan", "3 tim sedan", "igår", "4 dagar sedan". Tidpunkterna sparas i svensk lokal tid (utan zon). */
function agoLabel(iso: string): string {
  const d = new Date(iso.replace(' ', 'T'))
  if (isNaN(d.getTime())) return ''
  const mins = Math.floor((Date.now() - d.getTime()) / 60000)
  if (mins < 1) return 'just nu'
  if (mins < 60) return `${mins} min sedan`
  if (mins < 60 * 24) return `${Math.floor(mins / 60)} tim sedan`
  const days = Math.floor(mins / 60 / 24)
  return days === 1 ? 'igår' : `${days} dagar sedan`
}

interface Props {
  open: boolean
  onClose: () => void
  orders: Order[]
  /** Öppnar ordern (stänger listan först). */
  onOpen: (id: number) => void
  onRefresh?: () => void
}

/**
 * "Senast inloggad": patienterna som senast var inne på sin portal (processlänken), nyast först.
 * Tidpunkten sätts av servern när patientens sida hämtar status (rest/nipt-process.php), som mest var tionde minut
 * per patient. Gäller alla varumärken, så ordrar utan besök syns inte här.
 */
export function LastSeenModal({ open, onClose, orders, onOpen, onRefresh }: Props) {
  const rows = useMemo(() => {
    const seen = orders.filter(o => !!o.niptLastSeenAt)
    seen.sort((a, b) => (b.niptLastSeenAt! < a.niptLastSeenAt! ? -1 : b.niptLastSeenAt! > a.niptLastSeenAt! ? 1 : 0))
    return { total: seen.length, list: seen.slice(0, MAX_ROWS) }
  }, [orders])

  return (
    <Modal open={open} onClose={onClose} title="Senast inloggade patienter" wide
      footer={<>
        {onRefresh && <Button variant="secondary" onClick={onRefresh}>Uppdatera</Button>}
        <Button variant="primary" onClick={onClose}>Stäng</Button>
      </>}
    >
      {rows.list.length === 0 ? (
        <p style={{ fontSize: 14, color: 'var(--ink-soft)', margin: 0 }}>
          Ingen patient har varit inne på sin portal än sedan mätningen startade (28 okt 2026).
        </p>
      ) : (
        <>
          <p style={{ fontSize: 13, color: 'var(--ink-faint)', margin: '0 0 12px' }}>
            Patienter som öppnat sin portallänk, senast inne först.
            {rows.total > MAX_ROWS ? ` Visar de ${MAX_ROWS} senaste av ${rows.total}.` : ` ${rows.total} st.`}
          </p>
          <div role="list" style={{ display: 'flex', flexDirection: 'column' }}>
            {rows.list.map(o => {
              const meta = BRAND_META[brandOf(o)]
              const name = o.customer.name || '—'
              return (
                <button
                  key={o.id}
                  role="listitem"
                  onClick={() => { onClose(); onOpen(o.id) }}
                  style={{
                    display: 'flex', alignItems: 'center', gap: 12, textAlign: 'left',
                    padding: '11px 4px', background: 'none', border: 'none', borderTop: '1px solid var(--line)',
                    cursor: 'pointer', font: 'inherit', color: 'var(--ink)', width: '100%',
                  }}
                >
                  <span style={{ width: 8, height: 8, borderRadius: 999, background: meta.accent, flexShrink: 0 }} title={meta.label} />
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <span style={{ display: 'block', fontSize: 14, fontWeight: 600, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{name}</span>
                    <span style={{ display: 'block', fontSize: 12.5, color: 'var(--ink-faint)' }}>Order {orderNo(o)} · {meta.label}</span>
                  </span>
                  <span style={{ textAlign: 'right', flexShrink: 0 }}>
                    <span style={{ display: 'block', fontSize: 13.5, fontWeight: 600, fontVariantNumeric: 'tabular-nums' }}>{fmtDateTime(o.niptLastSeenAt!)}</span>
                    <span style={{ display: 'block', fontSize: 12.5, color: 'var(--ink-faint)' }}>{agoLabel(o.niptLastSeenAt!)}</span>
                  </span>
                  <Icon name="chevRight" size={14} />
                </button>
              )
            })}
          </div>
        </>
      )}
    </Modal>
  )
}
