import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { clinicApi, fmtBooked, type HdStatus, type PatientRow } from './api'

export const HD_CHIP: Record<HdStatus | 'done', { label: string; bg: string; fg: string }> = {
  submitted: { label: 'Ifylld', bg: 'var(--green-bg)', fg: 'var(--green-fg)' },
  sent:      { label: 'Skickad', bg: 'var(--amber-bg)', fg: '#7A520B' },
  none:      { label: 'Saknas', bg: 'var(--amber-bg)', fg: '#7A520B' },
  done:      { label: 'Prov taget', bg: 'var(--teal-50)', fg: 'var(--teal-700)' },
}
const initials = (name: string) => name.split(/\s+/).map(w => w[0] ?? '').join('').slice(0, 2).toUpperCase()

export function PatientsScreen({ onOpen }: { onOpen: (id: number) => void }) {
  const [seg, setSeg] = useState<'wait' | 'done'>('wait')
  const [q, setQ] = useState('')
  const [dq, setDq] = useState('')
  useEffect(() => { const t = setTimeout(() => setDq(q.trim()), 300); return () => clearTimeout(t) }, [q])
  const { data, isLoading, error } = useQuery({ queryKey: ['patients', seg, dq], queryFn: () => clinicApi.patients(seg, dq), refetchInterval: 30000 })

  const rows: PatientRow[] = data?.patients ?? []
  return (
    <>
      <h1 className="kl-h1">Patienter</h1>
      <input className="kl-search" aria-label="Sök patient" placeholder="Sök namn, ordernr eller personnr" value={q} onChange={e => setQ(e.target.value)} />
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
        <button className={`kl-seg${seg === 'wait' ? ' on' : ''}`} onClick={() => setSeg('wait')}>Väntar ({data?.counts.wait ?? 0})</button>
        <button className={`kl-seg${seg === 'done' ? ' on' : ''}`} onClick={() => setSeg('done')}>Prov taget ({data?.counts.done ?? 0})</button>
      </div>
      <div className="kl-card" style={{ overflow: 'hidden' }}>
        <div className="kl-row kl-thead"><span>Patient</span><span>Bokad tid</span><span>Personnummer</span><span>Vecka</span><span>Hälsodekl.</span></div>
        {rows.map(p => {
          const chip = HD_CHIP[seg === 'done' ? 'done' : p.hd]
          return (
            <button key={p.id} className="kl-row" onClick={() => onOpen(p.id)}>
              <span style={{ minWidth: 0, display: 'flex', alignItems: 'center', gap: 10 }}>
                <span className="kl-ava" aria-hidden>{initials(p.name)}</span>
                <span style={{ minWidth: 0 }}>
                  <span style={{ display: 'block', fontWeight: 700 }}>{p.name}</span>
                  <span className="kl-sub mono">{p.bookedAt ? `${fmtBooked(p.bookedAt)} · ` : ''}{p.pnrMasked}{p.week ? ` · v. ${p.week}` : ''}</span>
                </span>
              </span>
              <span className="kl-col" style={{ fontSize: 13, fontWeight: p.bookedAt ? 650 : 400 }}>{p.bookedAt ? fmtBooked(p.bookedAt) : '–'}</span>
              <span className="kl-col mono" style={{ fontSize: 13 }}>{p.pnrMasked}</span>
              <span className="kl-col">{p.week ?? '–'}</span>
              <span><span className="kl-chip" style={{ background: chip.bg, color: chip.fg }}>{chip.label}</span></span>
            </button>
          )
        })}
        {!isLoading && !error && rows.length === 0 && <div className="kl-empty">{dq ? 'Ingen patient matchar sökningen.' : 'Inga patienter här.'}</div>}
        {isLoading && <div className="kl-empty">Laddar…</div>}
        {error && <div className="kl-empty" role="alert">Kunde inte hämta patienterna. {(error as Error).message}</div>}
      </div>
    </>
  )
}
