import { useState } from 'react'
import { Button } from '../ui/Button'
import { Icon } from '../ui/Icon'
import { messagesApi } from '../../lib/api'
import { fmtDateTime, nextAt, stockholmNow } from '../../lib/utils'
import type { ScheduledMessage, ThreadResponse } from '../../types'

const inp: React.CSSProperties = {
  boxSizing: 'border-box', padding: '8px 10px', fontSize: 13.5, fontFamily: 'inherit', color: 'var(--ink)',
  background: 'var(--surface)', border: '1.5px solid var(--line)', borderRadius: 10,
}
const link: React.CSSProperties = {
  background: 'none', border: 'none', padding: 0, fontSize: 12.5, fontWeight: 600, textDecoration: 'underline', cursor: 'pointer', color: 'var(--ink-soft)',
}

/**
 * "Schemalägg": skriv svaret nu och välj när det ska skickas (t.ex. kl. 08:00 efter ett nattligt svar).
 * Patienten ser och får ingenting förrän det skickas. Tiden är svensk tid.
 */
export function ScheduleBar({ orderId, text, onResult, onSent, flash, left, children }: {
  orderId: number
  text: string
  /** Det som står till vänster i raden (t.ex. "Stäng ärendet"). */
  left: React.ReactNode
  /** Skicka-knappen. Schemalägg-knappen läggs till vänster om den. */
  children: React.ReactNode
  /** Svaret från servern (tråd + väntande). */
  onResult: (res: ThreadResponse) => void
  /** Anropas när meddelandet är schemalagt, så att textrutan kan tömmas. */
  onSent: () => void
  flash: (m: string) => void
}) {
  const [open, setOpen] = useState(false)
  const [date, setDate] = useState('')
  const [time, setTime] = useState('08:00')
  const [busy, setBusy] = useState(false)

  const toggle = () => {
    if (!open) { const n = nextAt(8); setDate(n.date); setTime(n.time) }
    setOpen(o => !o)
  }
  const pick = (hour: number) => { const n = nextAt(hour); setDate(n.date); setTime(n.time) }
  const now = stockholmNow()
  const past = !!date && !!time && `${date} ${time}` <= `${now.date} ${now.time}`
  const submit = async () => {
    if (!text.trim() || !date || !time || past) return
    setBusy(true)
    try {
      const res = await messagesApi.schedule(orderId, text.trim(), `${date} ${time}`)
      onResult(res); onSent(); setOpen(false)
      flash(`Schemalagt till ${date} kl ${time}. Patienten ser det först då.`)
    } catch (e: any) {
      flash('Kunde inte schemalägga: ' + (e.message ?? 'okänt fel'))
    } finally { setBusy(false) }
  }

  return (
    <div style={{ marginTop: 10 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
        {left}
        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <Button variant="secondary" icon="clock" onClick={toggle} disabled={!text.trim() && !open} title="Skicka meddelandet vid en vald tid i stället för direkt">
            Schemalägg
          </Button>
          {children}
        </div>
      </div>
      {open && (
        <div style={{
          background: 'var(--surface-2)', borderRadius: 12, padding: '12px 14px', marginTop: 10,
          display: 'flex', flexDirection: 'column', gap: 10,
        }}>
          <div style={{ fontSize: 13, color: 'var(--ink-soft)' }}>Skicka meddelandet (svensk tid):</div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
            <input type="date" aria-label="Datum" value={date} min={now.date} onChange={e => setDate(e.target.value)} style={inp} />
            <input type="time" aria-label="Klockslag" value={time} step={300} onChange={e => setTime(e.target.value)} style={inp} />
            <button type="button" style={link} onClick={() => pick(8)}>kl 08:00</button>
            <button type="button" style={link} onClick={() => pick(9)}>kl 09:00</button>
            <button type="button" style={link} onClick={() => pick(10)}>kl 10:00</button>
          </div>
          {past && <div role="alert" style={{ fontSize: 12.5, color: 'var(--danger)' }}>Tiden har redan passerat.</div>}
          <div style={{ fontSize: 12, color: 'var(--ink-faint)', lineHeight: 1.5 }}>
            Patienten får ingen notis nu. Mejlnotisen går ut när meddelandet skickas, normalt inom ett par minuter efter tiden.
          </div>
          <div style={{ display: 'flex', gap: 10, alignItems: 'center' }}>
            <Button variant="primary" size="sm" onClick={submit} loading={busy} disabled={!text.trim() || !date || !time || past}>Schemalägg</Button>
            <button type="button" style={link} onClick={() => setOpen(false)}>Avbryt</button>
          </div>
        </div>
      )}
    </div>
  )
}

/** Meddelanden som väntar på sin tid. Syns bara för personalen. */
export function ScheduledList({ orderId, items, onResult, flash }: {
  orderId: number
  items: ScheduledMessage[]
  onResult: (res: ThreadResponse) => void
  flash: (m: string) => void
}) {
  const [busy, setBusy] = useState<string | null>(null)
  const [confirmNow, setConfirmNow] = useState<string | null>(null)   // "Skicka nu" kräver ett andra klick
  if (!items.length) return null
  const act = async (id: string, kind: 'cancel' | 'now') => {
    if (kind === 'now' && confirmNow !== id) { setConfirmNow(id); return }
    setConfirmNow(null)
    setBusy(id)
    try {
      const res = kind === 'cancel' ? await messagesApi.cancelScheduled(orderId, id) : await messagesApi.sendScheduledNow(orderId, id)
      onResult(res)
      flash(kind === 'cancel' ? 'Schemalagt meddelande ångrat' : 'Meddelandet skickades')
    } catch (e: any) {
      flash((e.message ?? 'Något gick fel'))
    } finally { setBusy(null) }
  }
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 8, marginBottom: 14 }}>
      {items.map(m => (
        <div key={m.id} style={{ border: '1.5px dashed var(--line)', borderRadius: 12, padding: '10px 13px', background: 'var(--surface-2)' }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 6, fontSize: 12, fontWeight: 700, color: 'var(--ink-soft)', marginBottom: 6 }}>
            <Icon name="clock" size={13} /> Schemalagt till {fmtDateTime(m.sendAt)}{m.by ? ` · av ${m.by}` : ''}
          </div>
          <div style={{ fontSize: 13.5, lineHeight: 1.5, whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{m.text}</div>
          {m.patientRepliedSince && (
            <div role="status" style={{ marginTop: 8, fontSize: 12.5, padding: '6px 10px', borderRadius: 8, background: 'var(--amber-bg)', color: 'var(--amber-fg)' }}>
              Patienten har skrivit sedan du schemalade det här. Kontrollera att svaret fortfarande passar.
            </div>
          )}
          <div style={{ display: 'flex', gap: 14, marginTop: 8 }}>
            <button type="button" style={link} disabled={busy === m.id} onClick={() => act(m.id, 'now')}>
              {confirmNow === m.id ? 'Bekräfta: skicka nu (patienten mejlas direkt)' : 'Skicka nu'}
            </button>
            <button type="button" style={link} disabled={busy === m.id} onClick={() => { setConfirmNow(null); act(m.id, 'cancel') }}>Ångra</button>
          </div>
        </div>
      ))}
    </div>
  )
}
