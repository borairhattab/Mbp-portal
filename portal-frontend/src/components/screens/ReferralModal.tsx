import { useEffect, useRef, useState } from 'react'
import { Modal, ConfirmModal } from '../ui/Modal'
import { Button } from '../ui/Button'
import { viviReferralKey } from './ViviJournalModal'
import { niptDeliveryApi } from '../../lib/api'
import { buildReferralPdf, type ReferralForm, type ReferralTemplate } from '../../lib/referralPdf'
import type { NiptDelivery } from '../../types'

const inp: React.CSSProperties = {
  width: '100%', boxSizing: 'border-box', padding: '10px 12px', fontSize: 14, fontFamily: 'inherit', color: 'var(--ink)',
  background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 10, lineHeight: 1.5,
}

/** Formuläret "Skriv remiss": förifylls från ordern, byggs till PDF här och sparas i remiss-facket. */
export function ReferralModal({ orderId, hasExisting, onClose, onSaved, flash }: {
  orderId: number
  hasExisting: boolean
  onClose: () => void
  onSaved: (d: NiptDelivery) => void
  flash: (m: string) => void
}) {
  const [form, setForm] = useState<ReferralForm | null>(null)
  const [orderNumber, setOrderNumber] = useState('')
  const [templates, setTemplates] = useState<ReferralTemplate[]>([])
  const [template, setTemplate] = useState<ReferralTemplate | null>(null)
  const [askSwitch, setAskSwitch] = useState<ReferralTemplate | null>(null)
  const [warnings, setWarnings] = useState<string[]>([])
  const [error, setError] = useState('')
  const [busy, setBusy] = useState<'preview' | 'download' | 'save' | null>(null)
  const [replaced, setReplaced] = useState<string[]>([])
  const [askReplace, setAskReplace] = useState(false)
  const [askDiscard, setAskDiscard] = useState(false)
  const dirty = useRef(false)

  useEffect(() => {
    let alive = true
    niptDeliveryApi.referralPrefill(orderId)
      .then(({ warnings: w, orderNumber: n, templates: t, ...f }) => { if (alive) { setForm({ ...f, question: '', anamnes: '' }); setWarnings(w); setOrderNumber(n); setTemplates(t) } })
      .catch((e: any) => { if (alive) setError(e?.message ?? 'Kunde inte hämta uppgifterna') })
    return () => { alive = false }
  }, [orderId])

  const set = (k: keyof ReferralForm) => (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => {
    const v = e.target.value
    dirty.current = true
    setForm(f => f && { ...f, [k]: v })
  }
  const applyTemplate = (t: ReferralTemplate) => {
    setTemplate(t); setAskSwitch(null); setReplaced([])
    setForm(f => f && { ...f, question: t.question, anamnes: t.anamnes })
  }
  // Byte av mall skriver över frågeställning och anamnes: fråga först om något av dem ändrats för hand.
  const chooseTemplate = (t: ReferralTemplate) => {
    if (t.key === template?.key) return
    if (template && form && (form.question !== template.question || form.anamnes !== template.anamnes)) setAskSwitch(t)
    else applyTemplate(t)
  }
  const close = () => { if (dirty.current) setAskDiscard(true); else onClose() }

  const missing = !form ? [] : [
    !template && 'mall',
    !form.receiver.trim() && 'remissmottagande enhet',
    template && (!form.question.trim() || form.question.includes('___')) && 'frågeställningen',
    template && (!form.anamnes.trim() || form.anamnes.includes('___')) && 'anamnesen (fyll i eller stryk ___)',
    !form.pnr.trim() && 'personnummer',
  ].filter(Boolean) as string[]

  const build = async () => {
    const r = await buildReferralPdf(form!)
    setReplaced(r.replaced)
    return r
  }

  const preview = async () => {
    // Fönstret öppnas direkt vid klicket, annars blockeras det medan PDF:en byggs.
    const win = window.open('', '_blank')
    setBusy('preview')
    try {
      const url = URL.createObjectURL((await build()).blob)
      if (win) win.location.href = url; else flash('Webbläsaren blockerade förhandsvisningen. Använd Ladda ner.')
      setTimeout(() => URL.revokeObjectURL(url), 60_000)
    } catch (e: any) { win?.close(); flash(e?.message ?? 'Kunde inte skapa PDF:en') } finally { setBusy(null) }
  }

  const download = async () => {
    setBusy('download')
    try {
      const url = URL.createObjectURL((await build()).blob)
      const a = document.createElement('a')
      a.href = url; a.download = `remiss-${orderNumber}.pdf`; a.click()
      setTimeout(() => URL.revokeObjectURL(url), 10_000)
    } catch (e: any) { flash(e?.message ?? 'Kunde inte skapa PDF:en') } finally { setBusy(null) }
  }

  const save = async () => {
    setAskReplace(false)
    setBusy('save')
    try {
      const { blob } = await build()
      const r = await niptDeliveryApi.uploadRemiss(orderId, new File([blob], `remiss-${orderNumber}.pdf`, { type: 'application/pdf' }))
      // Texten sparas i sessionen så att "Skicka till Vivi Care" kan förifylla remissen. Tas bort när posten skickats.
      try {
        const f = form!
        sessionStorage.setItem(viviReferralKey(orderId), [
          `Remiss till ${f.receiver.trim()}.`, `Frågeställning: ${f.question.trim()}`, `Anamnes: ${f.anamnes.trim()}`,
        ].join('\n'))
      } catch { /* ignore */ }
      onSaved(r.delivery)
      flash('Remissen är sparad. Mejla patienten när du vill att hen hämtar den.')
      onClose()
    } catch (e: any) { flash(e?.message ?? 'Kunde inte spara remissen') } finally { setBusy(null) }
  }

  const field = (label: string, k: keyof ReferralForm, rows = 0, type = 'text') => (
    <label style={{ display: 'block', marginBottom: 12 }}>
      <span style={{ display: 'block', fontSize: 12.5, fontWeight: 700, color: 'var(--ink-soft)', marginBottom: 5 }}>{label}</span>
      {rows
        ? <textarea value={form![k]} onChange={set(k)} rows={rows} style={{ ...inp, resize: 'vertical' }} />
        : <input type={type} value={form![k]} onChange={set(k)} style={inp} />}
    </label>
  )
  const box = (t: React.ReactNode) => (
    <div style={{ fontSize: 13, lineHeight: 1.55, color: 'var(--amber-fg)', background: 'var(--amber-bg)', padding: '9px 12px', borderRadius: 10, marginBottom: 12 }}>{t}</div>
  )

  return (
    <>
      <Modal open onClose={close} title="Skriv remiss" wide>
        {error && box(error)}
        {!error && !form && <div style={{ fontSize: 14, color: 'var(--ink-faint)' }}>Hämtar uppgifter…</div>}
        {form && <>
          {warnings.map(w => <div key={w}>{box(w)}</div>)}
          <div style={{ marginBottom: 14 }}>
            <div style={{ fontSize: 12.5, fontWeight: 700, color: 'var(--ink-soft)', marginBottom: 6 }}>Välj mall</div>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              {templates.map(t => <Button key={t.key} variant={template?.key === t.key ? 'primary' : 'secondary'} size="sm"
                icon={template?.key === t.key ? 'check' : undefined} onClick={() => chooseTemplate(t)}>{t.label}</Button>)}
            </div>
          </div>
          {template?.warnings.map(w => <div key={w}>{box(w)}</div>)}
          {field('1. Remitterande enhet', 'unit', 4)}
          {field('2. Remitterande läkare', 'doctor')}
          {field('3. Remissmottagande enhet', 'receiver', 3)}
          <div style={{ fontSize: 13.5, fontWeight: 700, margin: '4px 0 8px' }}>4. Patient</div>
          {field('Personnummer', 'pnr')}
          {field('Namn', 'name')}
          {field('Adress', 'address', 2)}
          {field('Telefon', 'phone')}
          {field('5. Frågeställning', 'question', 3)}
          {field('6. Remissdatum', 'date', 0, 'date')}
          {field('7. Anamnes', 'anamnes', 16)}

          {missing.length > 0 && box(`Kvar att fylla i innan remissen kan sparas: ${missing.join(', ')}.`)}
          {replaced.length > 0 && box(`Vissa tecken kunde inte skrivas ut och ersattes: ${replaced.join(', ')}.`)}
          <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', lineHeight: 1.55, marginBottom: 12 }}>
            Remissen raderas automatiskt från ordern. Ladda ner en kopia till journalen. Läkarens namn skrivs ut, men PDF:en är inte signerad.
          </div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <Button variant="primary" icon="check" loading={busy === 'save'} disabled={!!busy || missing.length > 0}
              onClick={() => hasExisting ? setAskReplace(true) : save()}>Spara till ordern</Button>
            <Button variant="secondary" icon="eye" loading={busy === 'preview'} disabled={!!busy} onClick={preview}>Förhandsgranska</Button>
            <Button variant="secondary" icon="download" loading={busy === 'download'} disabled={!!busy} onClick={download}>Ladda ner</Button>
          </div>
        </>}
      </Modal>
      <ConfirmModal open={askReplace} onClose={() => setAskReplace(false)} onConfirm={save}
        title="Ersätt remissen?" body="Det finns redan en remiss på ordern. Den ersätts av den nya." confirmLabel="Ersätt" />
      <ConfirmModal open={!!askSwitch} onClose={() => setAskSwitch(null)} onConfirm={() => askSwitch && applyTemplate(askSwitch)}
        title="Byt mall?" body="Det du har ändrat i frågeställningen och anamnesen skrivs över." confirmLabel="Byt mall" />
      <ConfirmModal open={askDiscard} onClose={() => setAskDiscard(false)} onConfirm={onClose}
        title="Stäng utan att spara?" body="Det du har ändrat i formuläret sparas inte." confirmLabel="Stäng" danger />
    </>
  )
}
