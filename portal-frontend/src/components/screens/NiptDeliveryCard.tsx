import { useEffect, useRef, useState } from 'react'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { Icon } from '../ui/Icon'
import { CopyButton } from '../ui/CopyButton'
import { ConfirmModal } from '../ui/Modal'
import { ReferralModal } from './ReferralModal'
import { niptDeliveryApi } from '../../lib/api'
import { fmtDate, fmtDateTime } from '../../lib/utils'
import type { NiptDelivery } from '../../types'

/** Patientsidans adress (reveal-sidan och förhandsvisningen ligger på niptonline.se, inte på portalens domän). */
const NIPT_ORIGIN = 'https://niptonline.se'

const kb = (n: number) => n >= 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} kB`

/** datetime-local ("2026-11-21T14:00", lokal tid) -> ISO, eller null om tomt. */
const localToIso = (v: string) => v ? new Date(v).toISOString() : null
const isoToLocal = (iso: string | null) => {
  if (!iso) return ''
  const d = new Date(iso); if (isNaN(d.getTime())) return ''
  const p = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`
}

/**
 * Längst ner i orderdetaljen för niptonline-ordrar: (1) redigerad provsvars-PDF och (2) "Det stora ögonblicket"
 * (kön som kön-PDF och/eller digitalt avslöjande, med en delbar länk som patienten själv skapar).
 * Originalrapporten laddas aldrig upp. Könet visas aldrig i portalen förrän personalen aktivt klickar "Visa vad som är inställt".
 */
export function NiptDeliveryCard({ orderId, initial, flash, writeSignal = 0 }: {
  orderId: number
  initial: NiptDelivery | null | undefined
  /** Räknas upp utifrån (t.ex. från "Att göra nu") för att öppna Skriv remiss. */
  writeSignal?: number
  flash: (m: string) => void
}) {
  const [d, setD] = useState<NiptDelivery | null>(initial ?? null)
  const fileRef = useRef<HTMLInputElement>(null)
  const sexFileRef = useRef<HTMLInputElement>(null)
  const remissFileRef = useRef<HTMLInputElement>(null)
  const [remissUploading, setRemissUploading] = useState(false)
  const [delRemiss, setDelRemiss] = useState(false)
  const [writing, setWriting] = useState(false)
  // Öppnar bara vid en ny signal, inte när kortet monteras om efter ett flikbyte
  const seenSignal = useRef(writeSignal)
  useEffect(() => { if (writeSignal !== seenSignal.current) { seenSignal.current = writeSignal; setWriting(true) } }, [writeSignal])
  const [notifyRemissAsk, setNotifyRemissAsk] = useState(false)
  const [sexUploading, setSexUploading] = useState(false)
  const [delSex, setDelSex] = useState(false)
  const [notifyAsk, setNotifyAsk] = useState(false)
  const [uploading, setUploading] = useState(false)
  const [open, setOpen] = useState(false)
  const [busy, setBusy] = useState<string | null>(null)
  const [delPdf, setDelPdf] = useState(false)
  const [delRv, setDelRv] = useState(false)

  // Reveal-formulär
  const [editing, setEditing] = useState(false)
  const [sex, setSex] = useState<'girl' | 'boy' | ''>('')
  const [unlock, setUnlock] = useState('')
  const [reqPnr, setReqPnr] = useState(true)
  const [confirmSex, setConfirmSex] = useState(false)
  const [shown, setShown] = useState<string | null>(null)
  const [link, setLink] = useState<{ url: string; mailed: boolean } | null>(null)
  const [mailAsk, setMailAsk] = useState(false)

  const pdf = d?.pdf ?? null
  const rv = d?.reveal ?? null
  const sexPdf = d?.sexPdf ?? null
  const sexThere = !!sexPdf && !sexPdf.purgedAt
  const hasPnr = d?.hasPnr ?? false
  const pdfThere = !!pdf && !pdf.purgedAt
  const remiss = d?.remiss ?? null
  const remissThere = !!remiss && !remiss.purgedAt
  const showForm = editing || !rv?.isSet

  const run = async (key: string, fn: () => Promise<void>, errMsg: string) => {
    setBusy(key)
    try { await fn() } catch (e: any) { flash(e?.message ?? errMsg) } finally { setBusy(null) }
  }

  const upload = (file: File) => {
    if (!(file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf'))) { flash('Välj en PDF-fil'); return }
    if (file.size > 10 * 1024 * 1024) { flash('Filen är för stor (högst 10 MB)'); return }
    setUploading(true)
    niptDeliveryApi.uploadPdf(orderId, file)
      .then(r => { setD(r.delivery); flash('PDF:en är uppladdad. Patienten kan hämta den på sin sida.') })
      .catch((e: any) => flash(e?.message ?? 'Kunde inte ladda upp filen'))
      .finally(() => setUploading(false))
  }

  const uploadRemiss = (file: File) => {
    if (!(file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf'))) { flash('Välj en PDF-fil'); return }
    if (file.size > 10 * 1024 * 1024) { flash('Filen är för stor (högst 10 MB)'); return }
    setRemissUploading(true)
    niptDeliveryApi.uploadRemiss(orderId, file)
      .then(r => { setD(r.delivery); flash('Remissen är uppladdad. Mejla patienten när du vill att hen hämtar den.') })
      .catch((e: any) => flash(e?.message ?? 'Kunde inte ladda upp filen'))
      .finally(() => setRemissUploading(false))
  }

  const uploadSex = (file: File) => {
    if (!(file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf'))) { flash('Välj en PDF-fil'); return }
    if (file.size > 10 * 1024 * 1024) { flash('Filen är för stor (högst 10 MB)'); return }
    setSexUploading(true)
    niptDeliveryApi.uploadSexPdf(orderId, file)
      .then(r => { setD(r.delivery); flash('PDF:en med könsuppgiften är uppladdad.') })
      .catch((e: any) => flash(e?.message ?? 'Kunde inte ladda upp filen'))
      .finally(() => setSexUploading(false))
  }

  const saveReveal = () => run('save', async () => {
    const base = { unlockAt: localToIso(unlock), requirePnr: reqPnr && hasPnr }
    const r = await niptDeliveryApi.setReveal(orderId, sex ? { sex, confirmed: true, ...base } : base)
    setD(r.delivery); setEditing(false); setConfirmSex(false); setSex(''); setShown(null)
    flash('Uppgiften är sparad. Skapa nu en länk till patienten.')
  }, 'Kunde inte spara')

  const startEdit = () => {
    setEditing(true); setSex(''); setShown(null)
    setUnlock(isoToLocal(rv?.unlockAt ?? null)); setReqPnr(rv?.requirePnr ?? true)
  }
  const hasText = !!rv?.hasText
  const canSave = !!sex || hasText || sexThere

  const section = (title: string, children: React.ReactNode) => (
    <div style={{ padding: '14px 0', borderTop: '1px solid var(--line)' }}>
      <div style={{ fontSize: 14.5, fontWeight: 700, marginBottom: 8 }}>{title}</div>
      {children}
    </div>
  )
  const note = (t: React.ReactNode, warn?: boolean) => (
    <div style={{ fontSize: 12.5, lineHeight: 1.55, color: warn ? 'var(--amber-fg)' : 'var(--ink-faint)', background: warn ? 'var(--amber-bg)' : undefined, padding: warn ? '8px 10px' : 0, borderRadius: warn ? 8 : 0, marginTop: 6 }}>{t}</div>
  )
  const row = (label: string, value: React.ReactNode) => (
    <div style={{ display: 'flex', gap: 10, fontSize: 13.5, padding: '3px 0' }}>
      <span style={{ width: 150, flexShrink: 0, color: 'var(--ink-faint)' }}>{label}</span><span style={{ flex: 1, minWidth: 0 }}>{value}</span>
    </div>
  )

  return (
    <Card style={{ marginTop: 20 }}>
      {/* Infälld från början: rubriken är knappen. Status visas bredvid så att du ser om något redan är inlagt. */}
      <button
        type="button"
        onClick={() => setOpen(o => !o)}
        aria-expanded={open}
        style={{ display: 'flex', alignItems: 'center', gap: 9, width: '100%', background: 'none', border: 'none', cursor: 'pointer', padding: 0, font: 'inherit', textAlign: 'left', marginBottom: open ? 4 : 0 }}
      >
        <span style={{ display: 'inline-flex', color: 'var(--ink-faint)', transform: open ? 'rotate(90deg)' : 'none', transition: 'transform .15s' }}>
          <Icon name="chevRight" size={16} />
        </span>
        <h2 style={{ margin: 0, flex: 1 }}>Leverans till patienten: remiss, redigerad rapport och reveal</h2>
        {!open && (remissThere || pdfThere || sexThere || rv?.isSet) && (
          <span style={{ fontSize: 12, fontWeight: 700, padding: '2px 9px', borderRadius: 999, background: 'var(--green-bg)', color: 'var(--green-fg)' }}>
            {[remissThere && 'Remiss', pdfThere && 'PDF', sexThere && 'Kön-PDF', rv?.isSet && 'Reveal'].filter(Boolean).join(' · ')} inlagt
          </span>
        )}
      </button>
      {open && <>
      <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', lineHeight: 1.55, marginBottom: 6 }}>
        Remiss till provtagningen, och för patienter som fått en modifierad rapport. Originalet från Life Genomics laddas inte upp hit och lagras inte hos oss. Allt här raderas automatiskt.
      </div>
      {!hasPnr && note('Ordern saknar personnummer. Patienten kan då inte öppna PDF:en eller reveal-sidan med personnummerkontroll.', true)}

      <input ref={fileRef} type="file" accept="application/pdf,.pdf" style={{ display: 'none' }}
        onChange={e => { const f = e.target.files?.[0]; e.target.value = ''; if (f) upload(f) }} />
      <input ref={sexFileRef} type="file" accept="application/pdf,.pdf" style={{ display: 'none' }}
        onChange={e => { const f = e.target.files?.[0]; e.target.value = ''; if (f) uploadSex(f) }} />
      <input ref={remissFileRef} type="file" accept="application/pdf,.pdf" style={{ display: 'none' }}
        onChange={e => { const f = e.target.files?.[0]; e.target.value = ''; if (f) uploadRemiss(f) }} />

      {/* ---------- 0. Allmänremiss ---------- */}
      {section('Allmänremiss', (
        <>
          {remissThere ? (
            <>
              {row('Uppladdad', `${fmtDateTime(remiss!.uploadedAt ?? '')}${remiss!.uploadedBy ? ` av ${remiss!.uploadedBy}` : ''} · ${kb(remiss!.size)}`)}
              {row('Hämtad av patienten', remiss!.downloads > 0 ? `${remiss!.downloads} gång${remiss!.downloads === 1 ? '' : 'er'}, första ${fmtDateTime(remiss!.firstDownloadAt ?? '')}` : 'Inte hämtad än')}
              {row('Patienten aviserad', remiss!.notifiedAt ? `Mejlad ${fmtDateTime(remiss!.notifiedAt)}` : 'Inte aviserad än. Patienten får inget meddelande förrän du mejlar.')}
              {row('Raderas automatiskt', remiss!.purgeAt ? fmtDate(remiss!.purgeAt) : '–')}
              {remiss!.locked && note('Patientens nedladdning är spärrad efter fem felaktiga personnummer.', true)}
              <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 10 }}>
                <Button variant={remiss!.notifiedAt ? 'secondary' : 'primary'} size="sm" icon="mail" onClick={() => setNotifyRemissAsk(true)}>
                  {remiss!.notifiedAt ? 'Mejla patienten igen' : 'Mejla patienten länk till remissen'}
                </Button>
                <Button variant="secondary" size="sm" icon="eye" onClick={() => window.open(niptDeliveryApi.remissUrl(orderId), '_blank', 'noopener')}>Visa PDF</Button>
                <Button variant="secondary" size="sm" icon="file" loading={remissUploading} onClick={() => remissFileRef.current?.click()}>Byt fil</Button>
                <Button variant="secondary" size="sm" icon="edit" onClick={() => setWriting(true)}>Skriv ny remiss</Button>
                {remiss!.locked && <Button variant="primary" size="sm" icon="lock" loading={busy === 'unlock-remiss'}
                  onClick={() => run('unlock-remiss', async () => { setD((await niptDeliveryApi.unlock(orderId, 'remiss')).delivery); flash('Nedladdningen är upplåst') }, 'Kunde inte låsa upp')}>Lås upp</Button>}
                <Button variant="danger" size="sm" icon="trash" onClick={() => setDelRemiss(true)}>Radera nu</Button>
              </div>
            </>
          ) : (
            <>
              <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.55 }}>
                {remiss?.purgedAt ? `Remissen raderades ${fmtDateTime(remiss.purgedAt)}.` : 'Ingen remiss är uppladdad.'} Skriv en remiss här eller ladda upp en PDF. Patienten hämtar den på sin sida med sitt personnummer och du väljer själv när hen får länken.
              </div>
              <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 10 }}>
                <Button variant="primary" size="sm" icon="edit" onClick={() => setWriting(true)}>Skriv remiss</Button>
                <Button variant="secondary" size="sm" icon="file" loading={remissUploading} onClick={() => remissFileRef.current?.click()}>Ladda upp remiss (PDF)</Button>
              </div>
            </>
          )}
        </>
      ))}

      {/* ---------- 1. Redigerad PDF ---------- */}
      {section('Redigerad provsvars-PDF', (
        <>
          {pdfThere ? (
            <>
              {row('Uppladdad', `${fmtDateTime(pdf!.uploadedAt ?? '')}${pdf!.uploadedBy ? ` av ${pdf!.uploadedBy}` : ''} · ${kb(pdf!.size)}`)}
              {row('Hämtad av patienten', pdf!.downloads > 0 ? `${pdf!.downloads} gång${pdf!.downloads === 1 ? '' : 'er'}, första ${fmtDateTime(pdf!.firstDownloadAt ?? '')}` : 'Inte hämtad än')}
              {row('Patienten aviserad', pdf!.notifiedAt ? `Mejlad ${fmtDateTime(pdf!.notifiedAt)}` : 'Inte aviserad än. Patienten får inget meddelande förrän du mejlar.')}
              {row('Raderas automatiskt', pdf!.purgeAt ? fmtDate(pdf!.purgeAt) : '–')}
              {pdf!.locked && note('Patientens nedladdning är spärrad efter fem felaktiga personnummer.', true)}
              <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 10 }}>
                <Button variant={pdf!.notifiedAt ? 'secondary' : 'primary'} size="sm" icon="mail" onClick={() => setNotifyAsk(true)}>
                  {pdf!.notifiedAt ? 'Mejla patienten igen' : 'Mejla patienten att provsvaret finns'}
                </Button>
                <Button variant="secondary" size="sm" icon="eye" onClick={() => window.open(niptDeliveryApi.pdfUrl(orderId), '_blank', 'noopener')}>Visa PDF</Button>
                <Button variant="secondary" size="sm" icon="file" loading={uploading} onClick={() => fileRef.current?.click()}>Byt fil</Button>
                {pdf!.locked && <Button variant="primary" size="sm" icon="lock" loading={busy === 'unlock-pdf'}
                  onClick={() => run('unlock-pdf', async () => { setD((await niptDeliveryApi.unlock(orderId, 'pdf')).delivery); flash('Nedladdningen är upplåst') }, 'Kunde inte låsa upp')}>Lås upp</Button>}
                <Button variant="danger" size="sm" icon="trash" onClick={() => setDelPdf(true)}>Radera nu</Button>
              </div>
            </>
          ) : (
            <>
              <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.55 }}>
                {pdf?.purgedAt ? `PDF:en raderades ${fmtDateTime(pdf.purgedAt)}.` : 'Ingen PDF är uppladdad.'} Ladda upp den redigerade rapporten. Patienten hämtar den på sin sida med sitt personnummer.
              </div>
              <div style={{ marginTop: 10 }}>
                <Button variant="primary" size="sm" icon="file" loading={uploading} onClick={() => fileRef.current?.click()}>Ladda upp PDF</Button>
              </div>
              {note('Ta bort könsuppgiften på riktigt ur filen (text, tabeller, diagram, metadata). En svart ruta över texten räcker inte, texten går då att markera och kopiera. Kontrollera även avsnittet om könskromosomer.', false)}
            </>
          )}
        </>
      ))}

      {/* ---------- 2. Det stora ögonblicket ---------- */}
      {section('Det stora ögonblicket: könsuppgiften till patienten', (
        <>
          {rv?.isSet && !editing && (
            <>
              {row('Inlagd', `${fmtDateTime(rv.setAt ?? '')}${rv.setBy ? ` av ${rv.setBy}` : ''}`)}
              {row('Patienten får välja mellan', [rv.hasPdf ? 'Ladda ner som fil (PDF)' : '', rv.hasText ? 'Det stora ögonblicket (Öppna / Dela med anhöriga)' : ''].filter(Boolean).join(' och '))}
              {rv.hasText && row('Kön', shown
                ? <strong>{shown}</strong>
                : <Button variant="ghost" size="sm" icon="eye" loading={busy === 'peek'}
                    onClick={() => run('peek', async () => { const r = await niptDeliveryApi.revealValue(orderId); setShown(r.label); setTimeout(() => setShown(null), 10000) }, 'Kunde inte läsa')}>Visa vad som är inställt</Button>)}
              {rv.hasPdf && sexPdf && row('Kön-PDF', `${fmtDateTime(sexPdf.uploadedAt ?? '')}${sexPdf.uploadedBy ? ` av ${sexPdf.uploadedBy}` : ''} · ${kb(sexPdf.size)}${sexPdf.downloads ? ` · hämtad ${sexPdf.downloads} gång${sexPdf.downloads === 1 ? '' : 'er'}` : ' · inte hämtad än'}`)}
              {row('Öppnas först', rv.unlockAt ? fmtDateTime(rv.unlockAt) : 'Direkt (inget datumlås)')}
              {row('Personnummer', rv.requirePnr ? 'Krävs' : 'Krävs inte')}
              {row('Länk till patienten', rv.hasLink ? (rv.linkSentAt ? `Mejlad ${fmtDateTime(rv.linkSentAt)}` : 'Skapad (inte mejlad)') : 'Ingen länk skapad än')}
              {rv.firstOpenAt && row('Öppnad av patienten', `${fmtDateTime(rv.firstOpenAt)}, länken gäller till ${fmtDateTime(rv.expiresAt ?? '')}`)}
              {rv.hasText && row('Länk till anhöriga', rv.share
                ? `Skapad ${fmtDateTime(rv.share.createdAt ?? '')}, ${rv.share.expired ? 'utgången' : `gäller till ${fmtDateTime(rv.share.expiresAt ?? '')}`} · ${rv.share.opens ? `öppnad ${rv.share.opens} gång${rv.share.opens === 1 ? '' : 'er'}${rv.share.firstOpenAt ? `, första ${fmtDateTime(rv.share.firstOpenAt)}` : ''}` : 'inte öppnad än'}`
                : 'Patienten har inte skapat någon än')}
              {row('Raderas automatiskt', rv.purgeAt ? fmtDate(rv.purgeAt) : '–')}
              {rv.locked && note('Sidan är spärrad efter fem felaktiga personnummer. Lås upp eller skapa en ny länk.', true)}
              <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 10 }}>
                <Button variant="primary" size="sm" icon="send" loading={busy === 'link'}
                  onClick={() => run('link', async () => { const r = await niptDeliveryApi.revealLink(orderId, false); setD(r.delivery); setLink({ url: r.url, mailed: false }) }, 'Kunde inte skapa länk')}>
                  {rv.hasLink ? 'Skapa ny länk' : 'Skapa länk'}
                </Button>
                <Button variant="secondary" size="sm" icon="mail" onClick={() => setMailAsk(true)}>Skapa länk och mejla patienten</Button>
                <Button variant="secondary" size="sm" icon="external" onClick={() => window.open(`${NIPT_ORIGIN}/avslojande/?demo=girl&view=${rv.hasPdf && rv.hasText ? 'both' : rv.hasPdf ? 'pdf' : 'moment'}`, '_blank', 'noopener')}>Förhandsvisa</Button>
                {rv.locked && <Button variant="secondary" size="sm" icon="lock" loading={busy === 'unlock-rv'}
                  onClick={() => run('unlock-rv', async () => { setD((await niptDeliveryApi.unlock(orderId, 'rv')).delivery); flash('Sidan är upplåst') }, 'Kunde inte låsa upp')}>Lås upp</Button>}
                {rv.hasPdf && <Button variant="secondary" size="sm" icon="eye" onClick={() => window.open(niptDeliveryApi.sexPdfUrl(orderId), '_blank', 'noopener')}>Visa kön-PDF</Button>}
                <Button variant="secondary" size="sm" icon="edit" onClick={startEdit}>Ändra</Button>
                <Button variant="danger" size="sm" icon="trash" onClick={() => setDelRv(true)}>Radera</Button>
              </div>
              {link && (
                <div style={{ marginTop: 12, padding: 12, borderRadius: 10, background: 'var(--teal-50)' }}>
                  <div style={{ fontSize: 13, fontWeight: 600, marginBottom: 6 }}>
                    {link.mailed ? 'Länken är mejlad. Den visas bara nu.' : 'Länken visas bara nu. Kopiera den eller skapa en ny senare (den gamla slutar då fungera).'}
                  </div>
                  <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
                    <input readOnly value={link.url} onFocus={e => e.currentTarget.select()}
                      style={{ flex: 1, minWidth: 0, fontFamily: 'monospace', fontSize: 12.5, padding: '8px 10px', borderRadius: 8, border: '1px solid var(--line)', background: 'var(--card)' }} />
                    <CopyButton value={link.url} />
                  </div>
                </div>
              )}
            </>
          )}

          {showForm && (
            <>
              <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.55, marginBottom: 12 }}>
                Patienten får en egen länk, skild från provsvaret. Lägg in det som ska finnas: en kön-PDF (till den som ska förbereda överraskningen), ett kön för det digitala avslöjandet, eller båda. Könet finns inte på sidan eller i mejlet förrän patienten själv öppnar det.
              </div>

              <div style={{ fontSize: 13.5, fontWeight: 650, marginBottom: 6 }}>Kön-PDF (valfri)</div>
              <div style={{ marginBottom: 14 }}>
                {sexThere ? (
                  <div style={{ fontSize: 13.5, display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
                    <span>{fmtDateTime(sexPdf!.uploadedAt ?? '')} · {kb(sexPdf!.size)}</span>
                    <Button variant="secondary" size="sm" icon="eye" onClick={() => window.open(niptDeliveryApi.sexPdfUrl(orderId), '_blank', 'noopener')}>Visa</Button>
                    <Button variant="secondary" size="sm" icon="file" loading={sexUploading} onClick={() => sexFileRef.current?.click()}>Byt fil</Button>
                    <Button variant="danger" size="sm" icon="trash" onClick={() => setDelSex(true)}>Radera</Button>
                  </div>
                ) : (
                  <Button variant="secondary" size="sm" icon="file" loading={sexUploading} onClick={() => sexFileRef.current?.click()}>Ladda upp PDF med könsuppgift</Button>
                )}
              </div>

              <div style={{ fontSize: 13.5, fontWeight: 650, marginBottom: 4 }}>Digitalt avslöjande (valfritt)</div>
              <div style={{ fontSize: 12.5, color: 'var(--ink-soft)', marginBottom: 8, lineHeight: 1.5 }}>
                {hasText
                  ? 'Ett kön är redan inlagt. Välj bara om du vill ändra det (en redan delad länk till anhöriga slutar då fungera).'
                  : 'Patienten kan öppna det själv eller dela en länk med anhöriga. Konfettin blir rosa (flicka) eller blå (pojke). Kön enligt originalrapporten:'}
              </div>
              <div role="radiogroup" aria-label="Kön enligt originalrapporten" style={{ display: 'flex', gap: 8, marginBottom: 14 }}>
                {([['girl', 'Flicka'], ['boy', 'Pojke']] as const).map(([v, l]) => (
                  <button key={v} type="button" role="radio" aria-checked={sex === v} onClick={() => setSex(sex === v ? '' : v)}
                    style={{ padding: '10px 22px', borderRadius: 10, fontSize: 14, fontWeight: 700, cursor: 'pointer',
                      border: '2px solid ' + (sex === v ? (v === 'girl' ? '#d9568a' : '#2f7fd3') : 'var(--line)'),
                      background: sex === v ? (v === 'girl' ? '#fde6ef' : '#e0f0ff') : 'var(--surface)', color: 'var(--ink)' }}>{l}</button>
                ))}
              </div>

              <label style={{ display: 'block', fontSize: 13, fontWeight: 600, marginBottom: 4 }}>Öppnas först (valfritt, gäller patientens länk)</label>
              <input type="datetime-local" value={unlock} onChange={e => setUnlock(e.target.value)}
                style={{ padding: '8px 10px', borderRadius: 8, border: '1px solid var(--line)', fontSize: 14, background: 'var(--card)' }} />
              <div style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 4 }}>Före den här tidpunkten går inget att öppna eller ladda ner. Lämna tomt för att öppna direkt.</div>
              <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13.5, marginTop: 12, cursor: hasPnr ? 'pointer' : 'not-allowed' }}>
                <input type="checkbox" checked={reqPnr && hasPnr} disabled={!hasPnr} onChange={e => setReqPnr(e.target.checked)} />
                Kräv patientens personnummer (rekommenderas)
              </label>
              <div style={{ display: 'flex', gap: 8, marginTop: 14 }}>
                <Button variant="primary" size="sm" disabled={!canSave} loading={busy === 'save' && !confirmSex} onClick={() => sex ? setConfirmSex(true) : saveReveal()}>Spara</Button>
                {editing && <Button variant="secondary" size="sm" onClick={() => { setEditing(false); setSex('') }}>Avbryt</Button>}
              </div>
              {note('Könet skrivs aldrig i orderanteckningar, mejl, loggar eller filnamn. Om du anger ett kön får du bekräfta det mot originalrapporten innan det sparas. PDF:en och det digitala avslöjandet måste visa samma kön: portalen kan inte jämföra dem, så titta på kön-PDF:en själv.', false)}
              {note('Länken till anhöriga skapar patienten själv. Den kräver inget personnummer och gäller 7 dagar från att den skapades.', false)}
            </>
          )}
        </>
      ))}
      </>}

      <ConfirmModal open={notifyAsk} onClose={() => busy !== 'notify' && setNotifyAsk(false)} title="Mejla patienten" confirmLabel="Skicka mejl" loading={busy === 'notify'}
        onConfirm={() => run('notify', async () => { const r = await niptDeliveryApi.notify(orderId); setD(r.delivery); setNotifyAsk(false); flash('Patienten är mejlad att provsvaret finns') }, 'Kunde inte skicka mejlet')}
        body={<>Patienten får ett mejl med länken till sin personliga sida, där provsvaret kan laddas ner med personnumret. Mejlet säger inget om innehållet eller kön.</>} />

      <ConfirmModal open={notifyRemissAsk} onClose={() => busy !== 'notify-remiss' && setNotifyRemissAsk(false)} title="Mejla patienten länk till remissen" confirmLabel="Skicka mejl" loading={busy === 'notify-remiss'}
        onConfirm={() => run('notify-remiss', async () => { const r = await niptDeliveryApi.notifyRemiss(orderId); setD(r.delivery); setNotifyRemissAsk(false); flash('Patienten är mejlad att remissen finns') }, 'Kunde inte skicka mejlet')}
        body={<>Patienten får ett mejl med länken till sin personliga sida, där remissen kan laddas ner med personnumret.</>} />

      <ConfirmModal open={delRemiss} onClose={() => busy !== 'del-remiss' && setDelRemiss(false)} danger title="Radera remissen" confirmLabel="Radera permanent" loading={busy === 'del-remiss'}
        onConfirm={() => run('del-remiss', async () => { setD((await niptDeliveryApi.deleteRemiss(orderId)).delivery); setDelRemiss(false); flash('Remissen är raderad') }, 'Kunde inte radera')}
        body={<>Filen raderas från servern och patienten kan inte hämta den längre. Det går inte att ångra.</>} />

      <ConfirmModal open={confirmSex} onClose={() => busy !== 'save' && setConfirmSex(false)} onConfirm={saveReveal}
        title="Stämmer det med originalrapporten?" confirmLabel={sex === 'girl' ? 'Ja, flicka' : 'Ja, pojke'} loading={busy === 'save'}
        body={<>Du har valt <strong>{sex === 'girl' ? 'FLICKA (rosa konfetti)' : sex === 'boy' ? 'POJKE (blå konfetti)' : ''}</strong>. Kontrollera mot originalrapporten, ett fel här syns på festen.{hasText ? ' En redan delad länk till anhöriga slutar fungera.' : ''}</>} />

      <ConfirmModal open={mailAsk} onClose={() => busy !== 'mail' && setMailAsk(false)} title="Mejla länken till patienten" confirmLabel="Skapa och mejla" loading={busy === 'mail'}
        onConfirm={() => run('mail', async () => { const r = await niptDeliveryApi.revealLink(orderId, true); setD(r.delivery); setLink({ url: r.url, mailed: r.mailed }); setMailAsk(false); flash('Länken är mejlad till patienten') }, 'Kunde inte mejla')}
        body={<>Patienten får ett mejl med en personlig länk till det stora ögonblicket. Mejlet säger inget om kön. En tidigare länk till patienten slutar fungera (länken som patienten delat med anhöriga påverkas inte).</>} />

      <ConfirmModal open={delPdf} onClose={() => busy !== 'del-pdf' && setDelPdf(false)} danger title="Radera den redigerade PDF:en" confirmLabel="Radera permanent" loading={busy === 'del-pdf'}
        onConfirm={() => run('del-pdf', async () => { setD((await niptDeliveryApi.deletePdf(orderId)).delivery); setDelPdf(false); flash('PDF:en är raderad') }, 'Kunde inte radera')}
        body={<>Filen raderas från servern och patienten kan inte hämta den längre. Det går inte att ångra.</>} />

      <ConfirmModal open={delSex} onClose={() => busy !== 'del-sex' && setDelSex(false)} danger title="Radera PDF:en med könsuppgift" confirmLabel="Radera permanent" loading={busy === 'del-sex'}
        onConfirm={() => run('del-sex', async () => { setD((await niptDeliveryApi.deleteSexPdf(orderId)).delivery); setDelSex(false); flash('PDF:en med könsuppgift är raderad') }, 'Kunde inte radera')}
        body={<>Filen raderas från servern och valet "Ladda ner som fil" försvinner för patienten. Det går inte att ångra.</>} />

      <ConfirmModal open={delRv} onClose={() => busy !== 'del-rv' && setDelRv(false)} danger title="Radera det stora ögonblicket" confirmLabel="Radera permanent" loading={busy === 'del-rv'}
        onConfirm={() => run('del-rv', async () => { setD((await niptDeliveryApi.deleteReveal(orderId)).delivery); setDelRv(false); setLink(null); setShown(null); flash('Det stora ögonblicket är raderat') }, 'Kunde inte radera')}
        body={<>Könet, kön-PDF:en och alla länkar (även den som patienten delat med anhöriga) raderas. Det går inte att ångra.</>} />

      {/* Utanför det hopfällda innehållet, så att Skriv remiss kan öppnas även när kortet är hopfällt (från Att göra nu) */}
      {writing && <ReferralModal orderId={orderId} hasExisting={remissThere} onClose={() => setWriting(false)} onSaved={setD} flash={flash} />}
    </Card>
  )
}
