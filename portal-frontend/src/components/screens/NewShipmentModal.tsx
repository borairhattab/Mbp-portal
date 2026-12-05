import { useEffect, useState } from 'react'
import { Button } from '../ui/Button'
import { Modal } from '../ui/Modal'
import { shipmentsApi, ordersApi, ManualShipmentInput, ManualShipmentResult } from '../../lib/api'
import { openShipmentLabels } from '../../lib/postnordLabels'

/**
 * Ny fraktsedel utan order: kit + retur, eller bara retur (utskriven etikett eller QR-kod som PostNord
 * skickar till kunden som SMS och e-post). Kan valfritt kopplas till en order.
 */

type Step = 'form' | 'confirm' | 'done'

const newId = (): string => (typeof crypto !== 'undefined' && 'randomUUID' in crypto ? crypto.randomUUID() : `r${Date.now()}${Math.random().toString(36).slice(2, 10)}`)

const EMPTY = { name: '', address1: '', address2: '', postcode: '', city: '', phone: '', email: '', note: '', orderNumber: '' }

const lab: React.CSSProperties = { fontSize: 13, fontWeight: 600, marginBottom: 5, display: 'block' }
const inp: React.CSSProperties = { height: 42, padding: '0 12px', width: '100%', fontSize: 15 }
const hint: React.CSSProperties = { fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 4, lineHeight: 1.45 }

function Seg<T extends string>({ value, onChange, options }: { value: T; onChange: (v: T) => void; options: { v: T; label: string; sub?: string }[] }) {
  return (
    <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }} role="radiogroup">
      {options.map(o => (
        <button
          key={o.v} type="button" role="radio" aria-checked={value === o.v} onClick={() => onChange(o.v)}
          style={{
            flex: '1 1 200px', textAlign: 'left', padding: '10px 12px', borderRadius: 12, cursor: 'pointer', fontFamily: 'inherit', minHeight: 48,
            border: '1.5px solid ' + (value === o.v ? 'var(--teal)' : 'var(--line)'), background: value === o.v ? 'var(--teal-50)' : 'var(--surface)',
            color: value === o.v ? 'var(--teal-700)' : 'var(--ink)',
          }}
        >
          <div style={{ fontWeight: 700, fontSize: 14 }}>{o.label}</div>
          {o.sub && <div style={{ fontSize: 12.5, fontWeight: 400, color: 'var(--ink-soft)', marginTop: 2 }}>{o.sub}</div>}
        </button>
      ))}
    </div>
  )
}

export function NewShipmentModal({ open, onClose, flash, onCreated }: {
  open: boolean; onClose: () => void; flash: (m: string) => void; onCreated: (dir: 'out' | 'in' | null) => void
}) {
  const [step, setStep] = useState<Step>('form')
  const [mode, setMode] = useState<'pair' | 'return'>('pair')
  const [delivery, setDelivery] = useState<'qr' | 'label'>('qr')
  const [f, setF] = useState(EMPTY)
  const [requestId, setRequestId] = useState(newId)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [result, setResult] = useState<ManualShipmentResult | null>(null)
  const [impNo, setImpNo] = useState('')
  const [impBusy, setImpBusy] = useState(false)
  const [impMsg, setImpMsg] = useState<{ ok: boolean; text: string } | null>(null)

  useEffect(() => {
    if (open) { setStep('form'); setF(EMPTY); setMode('pair'); setDelivery('qr'); setError(null); setResult(null); setRequestId(newId()); setImpNo(''); setImpMsg(null) }
  }, [open])

  const set = (p: Partial<typeof EMPTY>) => setF(v => ({ ...v, ...p }))
  const qr = mode === 'return' && delivery === 'qr'

  const problems = (): string | null => {
    if (!f.name.trim()) return 'Namn saknas.'
    if (!f.address1.trim()) return 'Gatuadress saknas.'
    if (!/^\d{5}$/.test(f.postcode.replace(/\s+/g, ''))) return 'Postnumret ska vara fem siffror.'
    if (!f.city.trim()) return 'Postort saknas.'
    if (f.email.trim() && !/^\S+@\S+\.\S+$/.test(f.email.trim())) return 'E-postadressen ser inte giltig ut.'
    if (qr && (!f.phone.trim() || !f.email.trim())) return 'För QR-kod behövs både mobilnummer och e-post, eftersom PostNord skickar koden som SMS och e-post.'
    return null
  }

  /** Hämtar leveransuppgifterna från en order och fyller i formuläret. Ordern kopplas också (ordernumret kan tas bort). */
  const importFromOrder = async () => {
    const no = impNo.trim()
    if (!no) return
    setImpBusy(true); setImpMsg(null)
    try {
      const o = await ordersApi.get(Number(no))
      const t = o.customer?.shipTo
      if (!t || !t.name?.trim() || !t.address1?.trim()) {
        setImpMsg({ ok: false, text: `Order #${no} saknar adressuppgifter (de kan vara raderade eller överförda).` })
        return
      }
      set({ name: t.name, address1: t.address1, address2: t.address2 ?? '', postcode: t.postcode, city: t.city, phone: t.phone ?? '', email: t.email ?? '', orderNumber: String(o.number ?? no) })
      setError(null)
      setImpMsg({ ok: true, text: `Hämtade uppgifterna från order #${o.number ?? no} (${t.name}). Kontrollera dem och ta bort ordernumret längst ned om fraktsedeln inte ska kopplas.` })
    } catch (e: any) {
      setImpMsg({ ok: false, text: e?.status === 404 ? `Order #${no} hittades inte.` : (e?.message ?? 'Kunde inte hämta ordern.') })
    } finally { setImpBusy(false) }
  }

  const toConfirm = () => { const p = problems(); setError(p); if (!p) setStep('confirm') }

  const book = async () => {
    setBusy(true); setError(null)
    const body: ManualShipmentInput = { mode, delivery: mode === 'return' ? delivery : undefined, ...f, requestId }
    try {
      const res = await shipmentsApi.book(body)
      setResult(res); setStep('done'); onCreated(res.mode === 'pair' ? 'out' : 'in')
      if (res.delivery === 'label' && res.rows[0]) { try { await openShipmentLabels(res.rows[0].id, 'open') } catch { /* knappen på resultatsidan finns kvar */ } }
    } catch (e: any) {
      setError(e.message ?? 'Kunde inte skapa fraktsedeln')
      setStep('form')
      onCreated(null)   // kan ha hunnit skapa en del hos PostNord: läs om listan
    } finally { setBusy(false) }
  }

  const title = step === 'done' ? 'Fraktsedel skapad' : step === 'confirm' ? 'Bekräfta fraktsedel' : 'Ny fraktsedel'

  const footer = step === 'form' ? (
    <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end' }}>
      <Button variant="secondary" onClick={onClose}>Avbryt</Button>
      <Button variant="primary" onClick={toConfirm}>Fortsätt</Button>
    </div>
  ) : step === 'confirm' ? (
    <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end' }}>
      <Button variant="secondary" onClick={() => setStep('form')} disabled={busy}>Tillbaka</Button>
      <Button variant="primary" icon="package" loading={busy} onClick={book}>Skapa fraktsedel</Button>
    </div>
  ) : (
    <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end', flexWrap: 'wrap' }}>
      <Button variant="secondary" onClick={() => { setStep('form'); setF(EMPTY); setResult(null); setRequestId(newId()) }}>Skapa en till</Button>
      <Button variant="primary" onClick={onClose}>Klar</Button>
    </div>
  )

  return (
    <Modal open={open} onClose={() => !busy && onClose()} title={title} maxWidth={580} footer={footer}>
      {step === 'form' && (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
          <div>
            <span style={lab}>Vad ska skapas?</span>
            <Seg value={mode} onChange={setMode} options={[
              { v: 'pair', label: 'Kit + retur', sub: 'Utgående till kunden och returetikett till Life Genomics' },
              { v: 'return', label: 'Bara retur', sub: 'Bara sedeln tillbaka till Life Genomics' },
            ]} />
          </div>
          {mode === 'return' && (
            <div>
              <span style={lab}>Hur får kunden returen?</span>
              <Seg value={delivery} onChange={setDelivery} options={[
                { v: 'qr', label: 'QR-kod till kunden', sub: 'PostNord skickar koden som SMS och e-post. Kunden visar den hos ombud.' },
                { v: 'label', label: 'Utskriven etikett', sub: 'Du skriver ut och skickar själv' },
              ]} />
            </div>
          )}

          <div style={{ padding: '12px', borderRadius: 12, background: 'var(--surface-2)' }}>
            <label style={lab} htmlFor="ns-imp">Importera adressuppgifter från order</label>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
              <input id="ns-imp" style={{ ...inp, width: 150 }} inputMode="numeric" placeholder="Ordernummer" value={impNo} autoComplete="off"
                     onChange={e => setImpNo(e.target.value.replace(/\D/g, ''))} onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); importFromOrder() } }} />
              <Button variant="secondary" icon="download" loading={impBusy} disabled={!impNo.trim()} onClick={importFromOrder}>Importera</Button>
            </div>
            {impMsg && <div role="status" style={{ ...hint, marginTop: 8, color: impMsg.ok ? 'var(--green-fg)' : 'var(--danger)', fontWeight: 600 }}>{impMsg.text}</div>}
          </div>
          <div>
            <label style={lab} htmlFor="ns-name">Namn *</label>
            <input id="ns-name" style={inp} value={f.name} maxLength={60} autoComplete="off" onChange={e => set({ name: e.target.value })} />
          </div>
          <div>
            <label style={lab} htmlFor="ns-a1">Gatuadress *</label>
            <input id="ns-a1" style={inp} value={f.address1} maxLength={120} autoComplete="off" onChange={e => set({ address1: e.target.value })} />
          </div>
          <div>
            <label style={lab} htmlFor="ns-a2">Adressrad 2</label>
            <input id="ns-a2" style={inp} value={f.address2} maxLength={120} autoComplete="off" placeholder="c/o, lägenhet eller portkod" onChange={e => set({ address2: e.target.value })} />
            <div style={hint}>Skriv till exempel "c/o Berg, portkod 1234". Portkoden hamnar på sista adressraden på etiketten.</div>
          </div>
          <div style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 130px) minmax(0, 1fr)', gap: 12 }}>
            <div>
              <label style={lab} htmlFor="ns-zip">Postnummer *</label>
              <input id="ns-zip" style={inp} inputMode="numeric" value={f.postcode} maxLength={6} autoComplete="off" onChange={e => set({ postcode: e.target.value })} />
            </div>
            <div>
              <label style={lab} htmlFor="ns-city">Ort *</label>
              <input id="ns-city" style={inp} value={f.city} maxLength={35} autoComplete="off" onChange={e => set({ city: e.target.value })} />
            </div>
          </div>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(210px, 1fr))', gap: 12 }}>
            <div>
              <label style={lab} htmlFor="ns-phone">Mobilnummer{qr ? ' *' : ''}</label>
              <input id="ns-phone" style={inp} type="tel" inputMode="tel" value={f.phone} autoComplete="off" placeholder="070 123 45 67" onChange={e => set({ phone: e.target.value })} />
            </div>
            <div>
              <label style={lab} htmlFor="ns-mail">E-post{qr ? ' *' : ''}</label>
              <input id="ns-mail" style={inp} type="email" inputMode="email" value={f.email} autoComplete="off" onChange={e => set({ email: e.target.value })} />
            </div>
          </div>
          <div style={hint}>
            {qr ? 'Båda behövs: PostNord skickar QR-koden till det här numret och den här adressen.' : 'Valfritt. Om du fyller i dem får kunden PostNords egna aviseringar om paketet.'}
          </div>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(210px, 1fr))', gap: 12 }}>
            <div>
              <label style={lab} htmlFor="ns-order">Koppla till order (valfritt)</label>
              <input id="ns-order" style={inp} inputMode="numeric" value={f.orderNumber} autoComplete="off" placeholder="Ordernummer" onChange={e => set({ orderNumber: e.target.value.replace(/\D/g, '') })} />
            </div>
            <div>
              <label style={lab} htmlFor="ns-note">Anteckning (valfritt)</label>
              <input id="ns-note" style={inp} value={f.note} maxLength={255} autoComplete="off" onChange={e => set({ note: e.target.value })} />
            </div>
          </div>
          {error && <div role="alert" style={{ padding: '10px 12px', borderRadius: 10, background: 'var(--danger-bg, #fde8e8)', color: 'var(--danger)', fontSize: 13.5, fontWeight: 600 }}>{error}</div>}
        </div>
      )}

      {step === 'confirm' && (
        <div style={{ fontSize: 14.5, lineHeight: 1.65, color: 'var(--ink-soft)' }}>
          <div style={{ marginBottom: 12 }}>
            {mode === 'pair' && <>Skapar <strong style={{ color: 'var(--ink)' }}>kit till kunden och en returetikett</strong> till Life Genomics. Etiketterna öppnas för utskrift.</>}
            {mode === 'return' && delivery === 'label' && <>Skapar <strong style={{ color: 'var(--ink)' }}>en returetikett</strong> från kunden till Life Genomics. Etiketten öppnas för utskrift.</>}
            {qr && <>Skapar <strong style={{ color: 'var(--ink)' }}>en retur med QR-kod</strong> från kunden till Life Genomics. PostNord skickar QR-koden som <strong style={{ color: 'var(--ink)' }}>SMS till {f.phone.trim()}</strong> och som <strong style={{ color: 'var(--ink)' }}>e-post till {f.email.trim()}</strong>.</>}
          </div>
          <div style={{ padding: '10px 12px', borderRadius: 12, background: 'var(--surface-2)', color: 'var(--ink)' }}>
            <strong>{f.name.trim()}</strong><br />
            {f.address1.trim()}{f.address2.trim() ? `, ${f.address2.trim()}` : ''}<br />
            {f.postcode.replace(/\s+/g, '')} {f.city.trim()}
            {f.orderNumber && <><br />Kopplas till order #{f.orderNumber}</>}
          </div>
          <div style={{ fontSize: 13, marginTop: 10, color: 'var(--ink-faint)' }}>En skapad fraktsedel kan inte tas bort här. Kontrollera uppgifterna först.</div>
          {error && <div role="alert" style={{ marginTop: 12, padding: '10px 12px', borderRadius: 10, background: 'var(--danger-bg, #fde8e8)', color: 'var(--danger)', fontSize: 13.5, fontWeight: 600 }}>{error}</div>}
        </div>
      )}

      {step === 'done' && result && (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 14, fontSize: 14.5 }}>
          {result.env === 'sandbox' && <div style={{ padding: '8px 12px', borderRadius: 10, background: 'var(--amber-bg)', color: 'var(--amber-fg)', fontWeight: 600 }}>TESTLÄGE: ingen riktig försändelse skapades.</div>}
          <div style={{ color: 'var(--ink-soft)' }}>
            {result.rows.map(r => (
              <div key={r.id}>{r.dir === 'out' ? 'Kit till kunden' : 'Retur till Life Genomics'}: <strong style={{ color: 'var(--ink)', fontVariantNumeric: 'tabular-nums' }}>{r.trackingId}</strong></div>
            ))}
            {result.rows[0]?.orderNumber && <div style={{ marginTop: 4 }}>Kopplad till order #{result.rows[0].orderNumber}. En anteckning skrevs på ordern.</div>}
          </div>
          {result.delivery === 'label' && result.rows[0] && (
            <div>
              <Button variant="primary" icon="printer" onClick={() => openShipmentLabels(result.rows[0].id, 'open').catch((e: any) => flash(e.message ?? 'Kunde inte öppna etiketterna'))}>Skriv ut etiketterna</Button>
              <div style={hint}>Skriv ut i 100 % skala, utan "anpassa till sida".</div>
            </div>
          )}
          {result.delivery === 'qr' && result.qr && (
            <div style={{ textAlign: 'center', padding: 14, border: '1px solid var(--line)', borderRadius: 14 }}>
              <img alt="QR-kod för retur" src={`data:image/png;base64,${result.qr.png}`} style={{ width: 260, maxWidth: '100%', imageRendering: 'pixelated', background: '#fff' }} />
              <div style={{ fontSize: 13.5, marginTop: 6 }}>Kod: <strong>{result.qr.code}</strong></div>
              <div style={{ fontSize: 13, marginTop: 6, color: 'var(--ink-soft)' }}>PostNord har skickat QR-koden som SMS och e-post till kunden. Du kan visa den här igen under Paket på väg.</div>
            </div>
          )}
        </div>
      )}
    </Modal>
  )
}
