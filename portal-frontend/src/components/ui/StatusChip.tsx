import { STATUSES, OrderStatus, Brand } from '../../types'
import { statusLabel, niptProgressStage, NIPT_STAGE, PROVITALIA_STAGE } from '../../lib/brands'

interface Props {
  status: OrderStatus
  small?: boolean
  /** NIPT-ärendet avslutat – visa "Avslutad" oavsett orderstatus. */
  closed?: boolean
  brand?: Brand
  /** Niptonline-order: visa processteg i stället för "Provkit skickat" när kit skickats. */
  progress?: { hdStatus?: string; samplingStatus?: string; niptResultDeliveredAt?: string | null }
  /** Provitalia-order: ärendets steg (ersätter WooCommerce-status). */
  provStage?: string
}

export function StatusChip({ status, small, closed, brand, progress, provStage }: Props) {
  const prov = brand === 'provitalia' && provStage ? PROVITALIA_STAGE[provStage] : null
  // Niptonline efter "Provkit skickat": text OCH färg följer var patienten är i processen
  const stage = !closed && brand === 'niptonline' && status === 'fardighbehandlad' && progress ? NIPT_STAGE[niptProgressStage(progress)] : null
  const s = prov
    ? { label: prov.label, bg: prov.bg, fg: prov.fg, dot: prov.fg }
    : closed
    ? { label: 'Avslutad', bg: 'var(--slate-bg)', fg: 'var(--slate-fg)', dot: 'var(--slate-fg)' }
    : stage
      ? { label: stage.label, bg: stage.bg, fg: stage.fg, dot: stage.fg }
      : STATUSES[status] && { ...STATUSES[status], label: statusLabel(status, brand, STATUSES[status].label) }
  if (!s) return null
  const size = small ? { fontSize: 11, padding: '2px 8px', gap: 4 } : { fontSize: 12.5, padding: '4px 11px', gap: 5 }
  return (
    <span style={{
      display: 'inline-flex', alignItems: 'center',
      borderRadius: 'var(--r-chip)',
      fontWeight: 600, whiteSpace: 'nowrap',
      background: s.bg, color: s.fg,
      ...size,
    }}>
      <span style={{ width: 6, height: 6, borderRadius: '50%', background: s.dot, flexShrink: 0 }} />
      {s.label}
    </span>
  )
}
