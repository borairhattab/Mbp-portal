import { useEffect, useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { clinicApi, fmtBooked } from './api'
import { conflictMessage, conflictsFor, useBookedSlots } from './bookedSlots'

const pad = (n: number) => String(n).padStart(2, '0')
const todayLocal = () => { const d = new Date(); return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}` }

/** Sätt, ändra eller ta bort bokad tid för en patient. Används på patientsidan och under "Saknar bokad tid" i Tidbok. */
export function BookingEditor({ id, current, onDone }: { id: number; current: string | null; onDone?: () => void }) {
  const qc = useQueryClient()
  const [date, setDate] = useState((current ?? '').slice(0, 10))
  const [time, setTime] = useState((current ?? '').slice(11, 16))
  const [err, setErr] = useState('')
  useEffect(() => { setDate((current ?? '').slice(0, 10)); setTime((current ?? '').slice(11, 16)) }, [current])
  const saved = () => { setErr(''); void qc.invalidateQueries({ queryKey: ['patients'] }); void qc.invalidateQueries({ queryKey: ['patient', id] }); onDone?.() }
  const save = useMutation({ mutationFn: () => clinicApi.setBooking(id, { date, time }), onSuccess: saved, onError: (e: Error) => setErr(e.message) })
  const clear = useMutation({ mutationFn: () => clinicApi.setBooking(id, { clear: true }), onSuccess: saved, onError: (e: Error) => setErr(e.message) })
  const busy = save.isPending || clear.isPending
  const notMonday = date !== '' && new Date(date + 'T12:00:00Z').getUTCDay() !== 1
  const clash = conflictsFor(useBookedSlots(), date, time, id)
  return (
    <div className="kl-book">
      {current && <div style={{ fontSize: 14 }}>Bokad: <strong>{fmtBooked(current)}</strong></div>}
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center' }}>
        <input type="date" className="kl-book-in" aria-label="Datum" min={todayLocal()} value={date} onChange={e => { setDate(e.target.value); setErr('') }} />
        <input type="time" className="kl-book-in" aria-label="Klockslag" min="06:00" max="21:59" step={300} value={time} onChange={e => { setTime(e.target.value); setErr('') }} />
        <button className="kl-pri" disabled={busy || !date || !time || `${date} ${time}` === current} onClick={() => save.mutate()}>{save.isPending ? 'Sparar…' : current ? 'Ändra tid' : 'Spara tid'}</button>
        {current && <button className="kl-sec" disabled={busy} onClick={() => { if (window.confirm('Ta bort den bokade tiden?')) clear.mutate() }}>Ta bort tid</button>}
        {onDone && <button className="kl-link" onClick={onDone}>Stäng</button>}
      </div>
      {notMonday && <div style={{ fontSize: 12.5, color: '#7A520B' }}>Obs: {date} är inte en måndag. Provtagning sker normalt bara på måndagar.</div>}
      {clash.length > 0 && <div style={{ fontSize: 12.5, color: '#7A520B' }} role="status">Obs: {conflictMessage(clash)} Du kan ändå spara om ni tar emot flera samtidigt.</div>}
      {err && <div className="kl-err" role="alert">{err}</div>}
    </div>
  )
}
