import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Modal } from '../ui/Modal'
import { Button } from '../ui/Button'
import { Icon } from '../ui/Icon'
import { telephonyApi } from '../../lib/api'
import { fmtDateTime } from '../../lib/utils'
import { TelephonyItem, TelephonyStatus } from '../../types'

export interface TelTarget {
  orderId: number
  orderNumber: string
  name: string
  phone: string
  /** niptonline-ordrar får mallen "Nytt meddelande från din läkare" (fylls i med förnamn + kortlänk). */
  niptonline?: boolean
}

const TEMPLATES: { label: string; text: string }[] = [
  { label: 'Vi försöker nå dig', text: 'Hej! Det är NIPTonline. Vi har försökt nå dig angående din beställning. Vi ringer igen, eller skriv till oss via din patientsida. /NIPTonline' },
  { label: 'Påminn om hälsodeklaration', text: 'Hej! Vi saknar fortfarande din hälsodeklaration. Länken finns i mejlet från NIPTonline. Hör av dig om du behöver hjälp. /NIPTonline' },
  { label: 'Påminn om provtagning', text: 'Hej! Kom ihåg att boka och registrera tid för din provtagning via länken i mejlet från NIPTonline. Hör av dig om du har frågor. /NIPTonline' },
]

const msgLimit = 640
function smsParts(text: string): number {
  if (!text) return 0
  const unicode = /[^\n\r !-~åäöÅÄÖéÉüÜ£§¿€]/.test(text)
  const single = unicode ? 70 : 160
  const multi = unicode ? 67 : 153
  return text.length <= single ? 1 : Math.ceil(text.length / multi)
}

const textareaStyle: React.CSSProperties = {
  width: '100%', boxSizing: 'border-box', border: '1.5px solid var(--line)', borderRadius: 10,
  padding: '10px 12px', fontSize: 13.5, fontFamily: 'inherit', resize: 'vertical',
}

/* ---------- SMS ---------- */
export function SmsModal({ open, onClose, target, flash }: {
  open: boolean; onClose: () => void; target: TelTarget; flash: (m: string) => void
}) {
  const qc = useQueryClient()
  const [text, setText] = useState('')
  const [sending, setSending] = useState(false)
  const [tplBusy, setTplBusy] = useState(false)
  const { data: status } = useQuery<TelephonyStatus>({ queryKey: ['telephonyStatus'], queryFn: telephonyApi.status, enabled: open })

  const { data } = useQuery({
    queryKey: ['telephonyLog', target.orderId],
    queryFn: () => telephonyApi.log({ order_id: target.orderId }),
    enabled: open,
    refetchInterval: open ? 15_000 : false,
  })
  const items: TelephonyItem[] = (data?.items ?? []).filter(i => i.kind === 'sms')

  // Öppnad tråd = svaren är lästa.
  useEffect(() => {
    if (!open) return
    telephonyApi.markRead({ order_id: target.orderId })
      .then(() => qc.invalidateQueries({ queryKey: ['telephonyStatus'] }))
      .catch(() => {})
  }, [open, target.orderId, items.length, qc])

  useEffect(() => { if (!open) setText('') }, [open])

  const send = async () => {
    if (!text.trim() || sending) return
    setSending(true)
    try {
      await telephonyApi.sms({ order_id: target.orderId, message: text.trim() })
      setText('')
      flash('SMS skickat')
      qc.invalidateQueries({ queryKey: ['telephonyLog', target.orderId] })
      qc.invalidateQueries({ queryKey: ['telephonyLog'] })
    } catch (e: any) { flash(e.message) }
    setSending(false)
  }

  // Hämtas först vid klick: texten innehåller patientens kortlänk (skapas första gången). Fyller bara i rutan, personalen skickar själv.
  const fillDoctorTemplate = async (kind?: 'sampling') => {
    if (tplBusy) return
    setTplBusy(true)
    try {
      const r = await telephonyApi.doctorSmsTemplate(target.orderId, kind)
      setText(r.text)
    } catch (e: any) { flash(e.message ?? 'Kunde inte hämta mallen') }
    setTplBusy(false)
  }

  const parts = smsParts(text)

  return (
    <Modal open={open} onClose={onClose} title={`SMS till ${target.name || 'patient'} · ${target.orderNumber}`} maxWidth={540}>
      <p style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginBottom: 12 }}>
        Skickas med avsändarnamnet {status?.smsSender ?? 'NiptOnline'} till {target.phone || 'patientens nummer'}. Patienten kan inte svara på SMS:et –
        hänvisa till patientsidan eller telefon. Skriv aldrig provsvar eller känsliga hälsouppgifter i ett SMS.
      </p>

      {items.length > 0 && (
        <div style={{
          maxHeight: 240, overflowY: 'auto', display: 'flex', flexDirection: 'column', gap: 8,
          padding: 10, marginBottom: 12, background: 'var(--surface-2)', borderRadius: 12,
        }}>
          {items.map(m => (
            <div key={m.id} style={{ alignSelf: m.direction === 'out' ? 'flex-end' : 'flex-start', maxWidth: '85%' }}>
              <div style={{
                padding: '8px 12px', borderRadius: 12, fontSize: 13.5, whiteSpace: 'pre-wrap', wordBreak: 'break-word',
                background: m.direction === 'out' ? 'var(--teal-50)' : 'var(--surface)',
                border: '1px solid ' + (m.direction === 'out' ? 'var(--teal-100)' : 'var(--line)'),
                color: 'var(--ink)',
              }}>{m.text ?? '(kunde inte läsas)'}</div>
              <div style={{ fontSize: 11, color: 'var(--ink-faint)', marginTop: 2, textAlign: m.direction === 'out' ? 'right' : 'left' }}>
                {m.direction === 'out' ? (m.userName || 'Personal') : 'Patient'} · {fmtDateTime(m.createdAt)}
                {m.direction === 'out' && m.status === 'delivered' && ' · levererat'}
                {m.direction === 'out' && m.status === 'failed' && ' · misslyckades'}
              </div>
            </div>
          ))}
        </div>
      )}

      <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 8 }}>
        {TEMPLATES.map(t => (
          <button key={t.label} onClick={() => setText(t.text)} style={{
            fontSize: 12, padding: '4px 10px', borderRadius: 999, border: '1px solid var(--line)',
            background: 'var(--surface)', color: 'var(--ink-soft)', cursor: 'pointer', fontFamily: 'inherit',
          }}>{t.label}</button>
        ))}
        {target.niptonline && (
          <button onClick={() => fillDoctorTemplate()} disabled={tplBusy} style={{
            fontSize: 12, padding: '4px 10px', borderRadius: 999, border: '1px solid var(--line)',
            background: 'var(--surface)', color: 'var(--ink-soft)', cursor: tplBusy ? 'wait' : 'pointer', fontFamily: 'inherit',
          }}>{tplBusy ? 'Hämtar…' : 'Nytt meddelande från läkare'}</button>
        )}
        {target.niptonline && (
          <button onClick={() => fillDoctorTemplate('sampling')} disabled={tplBusy} style={{
            fontSize: 12, padding: '4px 10px', borderRadius: 999, border: '1px solid var(--line)',
            background: 'var(--surface)', color: 'var(--ink-soft)', cursor: tplBusy ? 'wait' : 'pointer', fontFamily: 'inherit',
          }}>{tplBusy ? 'Hämtar…' : 'Rapportera provtagning'}</button>
        )}
      </div>
      <textarea value={text} onChange={e => setText(e.target.value.slice(0, msgLimit))} rows={4}
        placeholder="Skriv ditt SMS…" style={textareaStyle} />
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginTop: 10, gap: 10 }}>
        <span style={{ fontSize: 12, color: 'var(--ink-faint)' }}>{text.length}/{msgLimit} tecken · {parts} SMS</span>
        <div style={{ display: 'flex', gap: 8 }}>
          <Button onClick={onClose}>Stäng</Button>
          <Button variant="primary" icon="send" loading={sending} disabled={!text.trim() || sending} onClick={send}>Skicka</Button>
        </div>
      </div>
    </Modal>
  )
}

/* ---------- Ring upp ---------- */
export function CallModal({ open, onClose, target, flash }: {
  open: boolean; onClose: () => void; target: TelTarget; flash: (m: string) => void
}) {
  const qc = useQueryClient()
  const { data: status } = useQuery<TelephonyStatus>({ queryKey: ['telephonyStatus'], queryFn: telephonyApi.status, enabled: open })
  const [mobile, setMobile] = useState('')
  const [busy, setBusy] = useState(false)

  const callbackTo = status?.callbackTo ?? null

  const start = async () => {
    setBusy(true)
    try {
      if (!callbackTo) {
        await telephonyApi.myMobile(mobile)
        await qc.invalidateQueries({ queryKey: ['telephonyStatus'] })
      }
      const r = await telephonyApi.call({ order_id: target.orderId })
      flash(`Din mobil (${r.ringing}) ringer nu – svara så kopplas patienten`)
      qc.invalidateQueries({ queryKey: ['telephonyLog'] })
      onClose()
    } catch (e: any) { flash(e.message) }
    setBusy(false)
  }

  return (
    <Modal open={open} onClose={onClose} title={`Ring upp ${target.name || 'patient'} · ${target.orderNumber}`} maxWidth={480}
      footer={<>
        <Button onClick={onClose}>Avbryt</Button>
        <Button variant="primary" icon="phoneCall" loading={busy} disabled={busy || (!callbackTo && !mobile.trim())} onClick={start}>Ring upp</Button>
      </>}>
      <p style={{ fontSize: 13.5, color: 'var(--ink)', lineHeight: 1.55, marginBottom: 12 }}>
        Så här går det till: <strong>din mobil ringer först</strong>. När du svarar kopplas samtalet till patienten
        ({target.phone || 'okänt nummer'}), och patienten ser <strong>{status?.number ?? 'niptonlines nummer'}</strong> – inte ditt eget.
      </p>
      {callbackTo ? (
        <p style={{ fontSize: 13, color: 'var(--ink-soft)' }}>Ringer till din mobil: <strong>{callbackTo}</strong> (ändras under Telefoni).</p>
      ) : (
        <div>
          <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)' }}>Ditt mobilnummer</label>
          <input value={mobile} onChange={e => setMobile(e.target.value)} placeholder="070-123 45 67"
            style={{ width: '100%', height: 42, padding: '0 12px', marginTop: 4 }} />
          <p style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 6 }}>Sparas under Telefoni så att du slipper ange det igen.</p>
        </div>
      )}
      <p style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 12, display: 'flex', gap: 6, alignItems: 'center' }}>
        <Icon name="info" size={14} /> Samtalet kostar minutavgift för båda samtalsbenen.
      </p>
    </Modal>
  )
}
