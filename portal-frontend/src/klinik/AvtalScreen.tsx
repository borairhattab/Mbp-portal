import { useEffect, useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { clinicApi, type Agreement } from './api'
import { AgreementText } from '../lib/AgreementText'

/** Länken från SMS/mejl (?avtal=<id>) loggas högst en gång per sidladdning. */
let linkLogged = false
const linkId = () => Number(new URLSearchParams(window.location.search).get('avtal')) || 0

const when = (s: string | null) => (s ? s.slice(0, 16).replace('T', ' ') : '')

/** Avtal mellan Galenius Health AB och kliniken. Den utsedda personen läser avtalet och signerar med en SMS-kod. */
export function AvtalScreen() {
  const qc = useQueryClient()
  const { data, isLoading, error } = useQuery({ queryKey: ['agreements'], queryFn: clinicApi.agreements, refetchInterval: 60000 })
  const list = data?.agreements ?? []
  useEffect(() => {
    const id = linkId()
    if (!linkLogged && id && list.some(a => a.id === id)) { linkLogged = true; void clinicApi.agreementEvent(id, 'link_opened') }
  }, [data])
  return (
    <>
      <h1 className="kl-h1">Avtal</h1>
      <div className="kl-info">Här finns avtalen mellan Galenius Health AB och er klinik. Ett avtal som väntar på din signatur signerar du med en SMS-kod till din mobil.</div>
      {isLoading && <div className="kl-empty">Laddar…</div>}
      {error && <div className="kl-empty" role="alert">Kunde inte hämta avtalen. {(error as Error).message}</div>}
      {!isLoading && !error && list.length === 0 && <div className="kl-card kl-empty">Inga avtal just nu.</div>}
      {list.map(a => <AgreementCard key={a.id} a={a} onChanged={() => qc.invalidateQueries({ queryKey: ['agreements'] })} />)}
    </>
  )
}

function AgreementCard({ a, onChanged }: { a: Agreement; onChanged: () => void }) {
  const pending = a.status === 'sent'
  const [open, setOpen] = useState(pending && a.canSign)
  const [accept, setAccept] = useState(false)
  const [step, setStep] = useState<'start' | 'code'>('start')
  const [code, setCode] = useState('')
  const [mobile, setMobile] = useState('')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  const [done, setDone] = useState('')
  const endRef = useRef<HTMLDivElement>(null)

  // Loggning: texten visas (varje gång den fälls ut, högst en gång per 5 min räknas på servern) och läses till slutet (slutmarkören syns).
  useEffect(() => { if (open) void clinicApi.agreementEvent(a.id, 'viewed') }, [open, a.id])
  useEffect(() => {
    const el = endRef.current
    if (!open || !el) return
    if (typeof IntersectionObserver === 'undefined') return
    const io = new IntersectionObserver(es => { if (es.some(e => e.isIntersecting)) { void clinicApi.agreementEvent(a.id, 'read_to_end'); io.disconnect() } }, { threshold: 1 })
    io.observe(el)
    return () => io.disconnect()
  }, [open, a.id])

  const sendCode = async () => {
    setErr(''); setBusy(true)
    try { const r = await clinicApi.agreementCode(a.id); setMobile(r.mobileMasked); setStep('code'); setCode('') } catch (e) { setErr((e as Error).message) } finally { setBusy(false) }
  }
  const sign = async (e: React.FormEvent) => {
    e.preventDefault(); setErr(''); setBusy(true)
    try { const r = await clinicApi.agreementSign(a.id, code, accept); setDone(r.mailedTo > 0 ? 'Avtalet är signerat. En kopia har skickats på mejl.' : 'Avtalet är signerat.'); onChanged() } catch (e2) { setErr((e2 as Error).message) } finally { setBusy(false) }
  }
  const print = () => {
    setOpen(true)
    void clinicApi.agreementEvent(a.id, 'printed')
    setTimeout(() => {
      const el = document.getElementById(`avtal-${a.id}`)
      el?.classList.add('kl-printing')
      window.print()
      setTimeout(() => el?.classList.remove('kl-printing'), 500)
    }, 80)
  }

  return (
    <section className="kl-card" id={`avtal-${a.id}`} aria-label={a.title}>
      <div className="kl-pad">
        <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, alignItems: 'flex-start', flexWrap: 'wrap' }}>
          <div style={{ minWidth: 0 }}>
            <h2 style={{ fontSize: 17 }}>{a.title}</h2>
            <div className="kl-sub" style={{ display: 'block' }}>
              Mellan {a.company} och {a.counterpartyName || 'kliniken'} · skickat {when(a.sentAt)}
            </div>
          </div>
          <span className="kl-chip" style={a.status === 'signed' ? { background: 'var(--green-bg)', color: '#155C39' } : { background: 'var(--amber-bg)', color: '#7A520B' }}>
            {a.status === 'signed' ? 'Signerat' : a.canSign ? 'Väntar på din signatur' : `Väntar på ${a.signerName}`}
          </span>
        </div>

        <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }} className="kl-noprint">
          <button className="kl-sec" onClick={() => setOpen(!open)} aria-expanded={open}>{open ? 'Dölj avtalstexten' : 'Läs avtalet'}</button>
          {a.status === 'signed' && <button className="kl-sec" onClick={print}>Skriv ut / spara som PDF</button>}
        </div>

        {open && <div style={{ borderTop: '1px solid var(--line)', paddingTop: 14 }}><AgreementText body={a.body} /><div ref={endRef} aria-hidden style={{ height: 1 }} /></div>}

        {a.status === 'signed' && (
          <div style={{ borderTop: '1px solid var(--line)', paddingTop: 12, fontSize: 13.5, display: 'flex', flexDirection: 'column', gap: 6 }}>
            <b>Elektroniska signaturer</b>
            <div><span style={{ color: 'var(--ink-soft)' }}>För {a.company}:</span> {a.sentBy}, {when(a.sentAt)}</div>
            <div><span style={{ color: 'var(--ink-soft)' }}>För {a.counterpartyName || 'kliniken'}:</span> {a.signerName}, {when(a.signedAt)}, bekräftat med SMS-kod till {a.signedMobile}</div>
            <div className="mono" style={{ fontSize: 11.5, color: 'var(--ink-soft)', wordBreak: 'break-all' }}>Fingeravtryck (SHA-256): {a.hash}</div>
          </div>
        )}

        {pending && a.canSign && !done && (
          <form className="kl-form kl-noprint" onSubmit={sign} style={{ borderTop: '1px solid var(--line)', paddingTop: 14, maxWidth: 520 }}>
            <b style={{ fontSize: 15 }}>Signera avtalet</b>
            <label className="kl-check" style={{ fontWeight: 400 }}>
              <input type="checkbox" checked={accept} onChange={e => setAccept(e.target.checked)} />
              <span>Jag har läst avtalet och godkänner det. Jag signerar det elektroniskt för {a.counterpartyName || 'kliniken'} som {a.signerName}.</span>
            </label>
            {step === 'start' ? (
              <button className="kl-pri" type="button" disabled={!accept || busy} onClick={sendCode}>{busy ? 'Skickar…' : 'Skicka SMS-kod till min mobil'}</button>
            ) : (<>
              <div style={{ fontSize: 14 }}>En kod har skickats till {mobile}. Den gäller i 10 minuter.</div>
              <label>Sexsiffrig kod<input inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code} onChange={e => setCode(e.target.value.replace(/\D/g, ''))} /></label>
              <button className="kl-pri" type="submit" disabled={!accept || code.length !== 6 || busy}>{busy ? 'Signerar…' : 'Signera avtalet'}</button>
              <button className="kl-link" type="button" onClick={sendCode} disabled={busy}>Skicka en ny kod</button>
            </>)}
            {err && <div className="kl-err" role="alert">{err}</div>}
          </form>
        )}
        {done && <div className="kl-msg" role="status">{done}</div>}
        {pending && !a.canSign && <div className="kl-sub" style={{ display: 'block' }}>Avtalet ska signeras av {a.signerName}.</div>}
      </div>
    </section>
  )
}
