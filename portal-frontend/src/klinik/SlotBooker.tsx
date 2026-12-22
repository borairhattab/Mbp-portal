import { useEffect, useRef, useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { clinicApi, fmtBooked, type PatientRow } from './api'
import { conflictMessage, conflictsFor, useBookedSlots } from './bookedSlots'

const pad = (n: number) => String(n).padStart(2, '0')
const todayLocal = () => { const d = new Date(); return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}` }

/**
 * Ruta för att boka en tid direkt från kalendern: man klickar på en ledig tid, väljer patient och sparar.
 * Datum och klockslag är förifyllda från klicket men går att ändra. Visar en varning (ingen spärr) om någon
 * annan redan har en tid vid samma klockslag.
 */
export function SlotBooker({ date: date0, time: time0, candidates, onClose }: {
  date: string; time: string
  /** Patienter som saknar tid eller vars tid har passerat. */
  candidates: PatientRow[]
  onClose: () => void
}) {
  const qc = useQueryClient()
  const [date, setDate] = useState(date0)
  const [time, setTime] = useState(time0)
  const [pick, setPick] = useState<number | null>(null)
  const [q, setQ] = useState('')
  const [err, setErr] = useState('')
  const box = useRef<HTMLDivElement>(null)
  const slots = useBookedSlots()
  const clash = conflictsFor(slots, date, time, pick ?? undefined)

  useEffect(() => {
    box.current?.focus()
    const f = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose() }
    document.addEventListener('keydown', f)
    return () => document.removeEventListener('keydown', f)
  }, [onClose])

  const save = useMutation({
    mutationFn: () => clinicApi.setBooking(pick as number, { date, time }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['patients'] }); void qc.invalidateQueries({ queryKey: ['patient', pick] }); onClose() },
    onError: (e: Error) => setErr(e.message),
  })

  const needle = q.trim().toLowerCase()
  const list = candidates.filter(c => !needle || c.name.toLowerCase().includes(needle) || c.orderNumber.toLowerCase().includes(needle))
  const chosen = candidates.find(c => c.id === pick)

  return (
    <div className="kl-modal-bg" onMouseDown={e => { if (e.target === e.currentTarget) onClose() }}>
      <div className="kl-modal" role="dialog" aria-modal="true" aria-label="Boka tid" tabIndex={-1} ref={box}>
        <h2>Boka tid</h2>
        <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
          <input type="date" className="kl-book-in" aria-label="Datum" min={todayLocal()} value={date} onChange={e => { setDate(e.target.value); setErr('') }} />
          <input type="time" className="kl-book-in" aria-label="Klockslag" min="06:00" max="21:59" step={300} value={time} onChange={e => { setTime(e.target.value); setErr('') }} />
        </div>
        {candidates.length === 0
          ? <div className="kl-empty" style={{ padding: '18px 0' }}>Alla patienter har redan en tid. Ändra en befintlig tid via patientens sida.</div>
          : (<>
            {candidates.length > 6 && <input className="kl-book-in" style={{ width: '100%', boxSizing: 'border-box' }} placeholder="Sök namn eller ordernummer" aria-label="Sök patient" value={q} onChange={e => setQ(e.target.value)} />}
            <div className="kl-modal-list" role="radiogroup" aria-label="Patient">
              {list.map(c => (
                <label key={c.id} className={`kl-modal-row${pick === c.id ? ' on' : ''}`}>
                  <input type="radio" name="slot-patient" checked={pick === c.id} onChange={() => { setPick(c.id); setErr('') }} />
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <b style={{ display: 'block' }}>{c.name}</b>
                    <span className="kl-sub" style={{ display: 'block' }}>{c.week ? `v. ${c.week}` : 'vecka saknas'}{c.bookedAt ? ` · tid har passerat (${fmtBooked(c.bookedAt)})` : ' · saknar tid'}</span>
                  </span>
                </label>
              ))}
              {list.length === 0 && <div className="kl-empty" style={{ padding: '14px 0' }}>Ingen träff.</div>}
            </div>
          </>)}
        {clash.length > 0 && <div style={{ fontSize: 13, color: '#7A520B' }} role="status">Obs: {conflictMessage(clash)} Du kan ändå boka om ni tar emot flera samtidigt.</div>}
        {err && <div className="kl-err" role="alert">{err}</div>}
        <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end', flexWrap: 'wrap' }}>
          <button className="kl-sec" onClick={onClose}>Avbryt</button>
          <button className="kl-pri" disabled={save.isPending || pick === null || !date || !time} onClick={() => save.mutate()}>
            {save.isPending ? 'Sparar…' : chosen ? `Boka ${chosen.name.split(' ')[0]}` : 'Boka tid'}
          </button>
        </div>
      </div>
    </div>
  )
}
