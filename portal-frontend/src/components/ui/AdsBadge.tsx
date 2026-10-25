interface Props { show?: boolean; small?: boolean }

/** Liten markering för ordrar som har ett Google Ads-klick-ID. Visas inte när det saknas. */
export function AdsBadge({ show, small }: Props) {
  if (!show) return null
  const size = small ? { fontSize: 11, padding: '2px 8px' } : { fontSize: 12.5, padding: '4px 11px' }
  return (
    <span
      title="Kom via en Google Ads-annons (klick-ID sparat). Saknas märket kan ordern ändå komma från en annons om besökaren inte godkänt marknadsföring."
      style={{
        display: 'inline-flex', alignItems: 'center', gap: 4, whiteSpace: 'nowrap',
        borderRadius: 'var(--r-chip)', fontWeight: 700,
        background: 'var(--amber-bg)', color: 'var(--amber-fg)',
        ...size,
      }}
    >
      Annons
    </span>
  )
}
