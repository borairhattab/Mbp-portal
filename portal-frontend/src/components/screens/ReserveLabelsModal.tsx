import { useEffect, useState } from 'react'
import { Button } from '../ui/Button'
import { Modal } from '../ui/Modal'
import { shipmentsApi } from '../../lib/api'
import { openReturnSheets } from '../../lib/postnordLabels'

/**
 * Reservetiketter: flera returetiketter i ett svep, Galenius Health AB som avsändare och Life Genomics som mottagare
 * (fakturerad Life Genomics). Till en kartong med provkit som skickas till kliniken. Varje etikett är unik (eget försändelsenummer).
 * En etikett gäller i 2 månader hos PostNord och debiteras bara när den används.
 */

type Step = 'form' | 'confirm' | 'working' | 'done'
const MAX = 20
const newId = (): string => (typeof crypto !== 'undefined' && 'randomUUID' in crypto ? crypto.randomUUID() : `r${Date.now()}${Math.random().toString(36).slice(2, 10)}`)
const lab: React.CSSProperties = { fontSize: 13, fontWeight: 600, marginBottom: 5, display: 'block' }
const inp: React.CSSProperties = { height: 42, padding: '0 12px', width: '100%', fontSize: 15 }

export function ReserveLabelsModal({ open, onClose, flash, onCreated }: {
  open: boolean; onClose: () => void; flash: (m: string) => void; onCreated: () => void
}) {
  const [step, setStep] = useState<Step>('form')
  const [count, setCount] = useState('10')
  const [note, setNote] = useState('')
  const [done, setDone] = useState(0)
  const [ids, setIds] = useState<number[]>([])
  const [error, setError] = useState<string | null>(null)
  const [printing, setPrinting] = useState(false)
  const n = Math.max(0, Math.min(MAX, parseInt(count, 10) || 0))

  useEffect(() => { if (open) { setStep('form'); setCount('10'); setNote(''); setDone(0); setIds([]); setError(null) } }, [open])

  const create = async () => {
    setStep('working'); setError(null); setDone(0); setIds([])
    const made: number[] = []
    try {
      for (let i = 0; i < n; i++) {
        const r = await shipmentsApi.bookReserve(note.trim(), newId())
        const row = r.rows.find(x => x.dir === 'in') ?? r.rows[0]
        if (row) made.push(row.id)
        setDone(i + 1); setIds([...made])
      }
    } catch (e: any) {
      setError(`${e?.message ?? 'Något gick fel'} – ${made.length} av ${n} etiketter hann skapas. De ligger kvar i Paket på väg.`)
    }
    setIds(made); onCreated(); setStep('done')
    if (made.length) { try { setPrinting(true); await openReturnSheets(made, 'open') } catch (e: any) { flash(e?.message ?? 'Etiketterna skapades men kunde inte öppnas för utskrift') } finally { setPrinting(false) } }
  }
  const reprint = async (mode: 'open' | 'download') => {
    setPrinting(true)
    try { await openReturnSheets(ids, mode) } catch (e: any) { flash(e?.message ?? 'Kunde inte hämta etiketterna') } finally { setPrinting(false) }
  }

  const footer = step === 'form' ? (
    <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end' }}>
      <Button variant="secondary" onClick={onClose}>Avbryt</Button>
      <Button variant="primary" disabled={n < 1} onClick={() => setStep('confirm')}>Fortsätt</Button>
    </div>
  ) : step === 'confirm' ? (
    <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end' }}>
      <Button variant="secondary" onClick={() => setStep('form')}>Tillbaka</Button>
      <Button variant="primary" icon="package" onClick={create}>Skapa {n} etiketter</Button>
    </div>
  ) : step === 'working' ? null : (
    <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end', flexWrap: 'wrap' }}>
      {ids.length > 0 && <Button variant="secondary" icon="download" loading={printing} onClick={() => reprint('download')}>Ladda ner PDF</Button>}
      {ids.length > 0 && <Button variant="secondary" icon="printer" loading={printing} onClick={() => reprint('open')}>Skriv ut igen</Button>}
      <Button variant="primary" onClick={onClose}>Klar</Button>
    </div>
  )

  return (
    <Modal open={open} onClose={() => step !== 'working' && onClose()} title="Skapa reservetiketter" footer={footer ?? undefined}>
      <div style={{ fontSize: 14, lineHeight: 1.6, color: 'var(--ink-soft)' }}>
        {step === 'form' && (
          <>
            <p style={{ margin: '0 0 14px' }}>
              Flera returetiketter i ett svep, till en kartong med provkit som skickas till kliniken. Varje etikett får ett eget försändelsenummer, så ingen är en kopia.
              Avsändare är Galenius Health AB och mottagare Life Genomics AB.
            </p>
            <label style={lab} htmlFor="rl-count">Antal etiketter (1–{MAX})</label>
            <input id="rl-count" className="input" inputMode="numeric" style={{ ...inp, maxWidth: 140 }} value={count} onChange={e => setCount(e.target.value.replace(/\D/g, '').slice(0, 2))} />
            <label style={{ ...lab, marginTop: 14 }} htmlFor="rl-note">Anteckning (valfritt, syns i listan)</label>
            <input id="rl-note" className="input" style={inp} value={note} maxLength={120} placeholder="t.ex. Kartong 1 till Strömstad" onChange={e => setNote(e.target.value)} />
          </>
        )}
        {step === 'confirm' && (
          <ul style={{ margin: 0, paddingLeft: 20 }}>
            <li><strong style={{ color: 'var(--ink)' }}>{n} returetiketter</strong> (PostNord Return) från Galenius Health AB till Life Genomics AB.</li>
            <li>Fakturerade Life Genomics. En oanvänd etikett debiteras inte. Varje etikett gäller i 2 månader från i dag.</li>
            <li>Etiketterna öppnas som utskriftsark (två per A4). Varje etikett finns också i Paket på väg under In till labbet, märkt Reserv.</li>
            <li>Ingen patientuppgift skickas till PostNord.</li>
          </ul>
        )}
        {step === 'working' && <div role="status" style={{ fontWeight: 600 }}>Skapar etikett {Math.min(done + 1, n)} av {n}… Stäng inte fönstret.</div>}
        {step === 'done' && (
          <>
            <div style={{ fontWeight: 650, color: 'var(--ink)', marginBottom: 6 }}>{ids.length} av {n} etiketter skapade.</div>
            {error && <div style={{ padding: '8px 12px', borderRadius: 10, background: 'var(--danger-bg, #fde8e8)', color: 'var(--danger)', fontWeight: 600, marginBottom: 8 }}>{error}</div>}
            <div>Utskriftsarket har öppnats i en ny flik. Skriv ut med skala 100 % (ingen "anpassa till sida"). Du hittar etiketterna under Paket på väg, In till labbet.</div>
          </>
        )}
      </div>
    </Modal>
  )
}
