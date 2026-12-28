import { useQuery } from '@tanstack/react-query'
import { clinicApi, fmtWhen } from './api'

export function KitsScreen() {
  const { data, isLoading, error } = useQuery({ queryKey: ['kits'], queryFn: clinicApi.kits })
  return (
    <>
      <h1 className="kl-h1">Provkit</h1>
      <div style={{ color: 'var(--ink-soft)' }}>{data ? `${data.inStock} kit i lager hos er.` : ''}</div>
      <div className="kl-card" style={{ overflow: 'hidden' }}>
        {(data?.kits ?? []).map(k => (
          <div key={k.kitId} style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, padding: '14px 18px', borderBottom: '1px solid var(--line)' }}>
            <span><span className="mono" style={{ display: 'block', fontWeight: 700 }}>{k.kitId}</span>
              <span style={{ fontSize: 12.5, color: 'var(--ink-soft)' }}>{k.status === 'used' ? `${k.patient ?? 'Använt'}${k.usedAt ? ' · ' + fmtWhen(k.usedAt) : ''}` : k.reservedFor ? `Sparat i förväg för ${k.reservedFor}` : 'Inte använt'}</span></span>
            <span className="kl-chip" style={k.status === 'used' ? { background: 'var(--slate-bg)', color: '#4A5A5C' } : { background: 'var(--teal-50)', color: 'var(--teal-700)' }}>{k.status === 'used' ? 'Använt' : k.reservedOrderId ? 'Reserverat' : 'I lager'}</span>
          </div>
        ))}
        {isLoading && <div className="kl-empty">Laddar…</div>}
        {error && <div className="kl-empty" role="alert">Kunde inte hämta kiten. {(error as Error).message}</div>}
        {data && data.kits.length === 0 && <div className="kl-empty">Inga provkit är tilldelade kliniken ännu.</div>}
      </div>
    </>
  )
}
