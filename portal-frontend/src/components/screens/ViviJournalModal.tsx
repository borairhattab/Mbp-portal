import { useCallback, useEffect, useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import QRCode from 'qrcode'
import { Modal, ConfirmModal } from '../ui/Modal'
import { Button } from '../ui/Button'
import { viviApi, ApiError, type ViviPrefill } from '../../lib/api'

const inp: React.CSSProperties = {
  width: '100%', boxSizing: 'border-box', padding: '10px 12px', fontSize: 14, fontFamily: 'inherit', color: 'var(--ink)',
  background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 10, lineHeight: 1.5, resize: 'vertical',
}
const lab: React.CSSProperties = { display: 'block', fontSize: 12.5, fontWeight: 700, color: 'var(--ink-soft)', marginBottom: 5 }

/** Remisstext som ReferralModal sparar i sessionen när remissen sparats, så att den kan följa med till journalen. */
export const viviReferralKey = (orderId: number) => `mbp_vivi_ref_${orderId}`

/** Standardbedömning för ett normalt provsvar utan remiss (ägarens text). Kan ändras i fönstret före inskick. */
export const VIVI_LOW_RISK_TEXT = 'Nipt visar låg risk för samtliga testade avvikelser.'

/** Standardbedömning vid högrisk (ägarens text). "___" är en lucka som läkaren fyller i; det går inte att skicka förrän den är ersatt. */
export const VIVI_HIGH_RISK_TEXT = 'Nipt visar hög risk för ___. Informationssamtal förs med patienten där de informeras om de olika alternativen och rekommendationen att gå vidare med invasiv fosterdiagnostik för att kartlägga närmare. Remiss utfärdas till specialistmödravården på patientens hemort.'
const BLANK = '___'

/**
 * Skicka till Vivi Care: personlig BankID-inloggning (QR), förhandsvisning av hälsodeklarationen,
 * remisstext och en kort bedömning från läkaren. Posten signeras inte här. Journalposter kan inte raderas.
 */
export function ViviJournalModal({ orderId, onClose, onDone, flash, defaultAssessment = '' }: { orderId: number; onClose: () => void; onDone?: () => void; flash: (m: string) => void; defaultAssessment?: string }) {
  const qc = useQueryClient()
  const [pre, setPre] = useState<ViviPrefill | null>(null)
  const [error, setError] = useState('')
  const [authed, setAuthed] = useState(false)
  const [includeHd, setIncludeHd] = useState(true)
  const [resend, setResend] = useState(false)
  const [idOk, setIdOk] = useState(false)
  const [referral, setReferral] = useState('')
  const [assessment, setAssessment] = useState(defaultAssessment)
  const assessRef = useRef<HTMLTextAreaElement>(null)
  const blankLeft = assessment.includes(BLANK)
  // Förifylld högrisktext: markera luckan direkt så att man kan skriva över den
  useEffect(() => {
    if (!defaultAssessment.includes(BLANK)) return
    const t = window.setTimeout(() => selectBlank(), 150)
    return () => window.clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [pre !== null])
  const selectBlank = () => {
    const el = assessRef.current
    if (!el) return
    const i = el.value.indexOf(BLANK)
    if (i < 0) return
    el.focus(); el.setSelectionRange(i, i + BLANK.length)
  }
  const useHighRisk = () => { setAssessment(VIVI_HIGH_RISK_TEXT); window.setTimeout(selectBlank, 0) }
  const [showHd, setShowHd] = useState(false)
  const [hdEdit, setHdEdit] = useState('')
  const [sign, setSign] = useState(true)
  const [confirm, setConfirm] = useState(false)
  const [busy, setBusy] = useState(false)

  // BankID
  const [bank, setBank] = useState<'idle' | 'starting' | 'waiting' | 'failed'>('idle')
  const [autostart, setAutostart] = useState('')
  const canvas = useRef<HTMLCanvasElement>(null)
  const qrText = useRef('')
  const timer = useRef<number | null>(null)
  const alive = useRef(true)

  useEffect(() => { alive.current = true; return () => { alive.current = false; if (timer.current) window.clearTimeout(timer.current) } }, [])

  useEffect(() => {
    viviApi.prefill(orderId)
      .then(p => {
        if (!alive.current) return
        setPre(p); setAuthed(p.authenticated); setHdEdit(p.hdText)
        setIncludeHd(!!p.hdText && !p.hdSentAt)
        try { setReferral(sessionStorage.getItem(viviReferralKey(orderId)) ?? '') } catch { /* ignore */ }
      })
      .catch((e: any) => { if (alive.current) setError(e?.message ?? 'Kunde inte hämta underlaget') })
  }, [orderId])

  const drawQr = useCallback((text: string) => {
    qrText.current = text
    if (canvas.current && text) QRCode.toCanvas(canvas.current, text, { width: 232, margin: 1 }).catch(() => {})
  }, [])

  const poll = useCallback((id: string) => {
    viviApi.bankidPoll(id).then(r => {
      if (!alive.current) return
      if (r.state === 'authenticated') { setAuthed(true); setBank('idle'); qc.invalidateQueries({ queryKey: ['viviStatus'] }); return }
      if (r.state === 'failed') { setBank('failed'); return }
      if (r.qr && r.qr !== qrText.current) drawQr(r.qr)
      timer.current = window.setTimeout(() => poll(id), 1500)
    }).catch((e: any) => { if (alive.current) { setBank('failed'); setError(e?.message ?? 'BankID-fel') } })
  }, [drawQr, qc])

  const startBankId = async () => {
    setError(''); setBank('starting')
    try {
      const r = await viviApi.bankidStart()
      if (!alive.current) return
      setAutostart(r.autostartToken); setBank('waiting')
      window.setTimeout(() => drawQr(r.qr), 0)
      timer.current = window.setTimeout(() => poll(r.id), 1500)
    } catch (e: any) { setBank('failed'); setError(e?.message ?? 'Kunde inte starta BankID') }
  }

  const send = async () => {
    setConfirm(false); setBusy(true); setError('')
    try {
      const r = await viviApi.journal(orderId, { includeHd, confirmResend: resend, confirmIdentity: idOk, referral, assessment, sign, hdText: hdChanged ? hdEdit : '' })
      try { sessionStorage.removeItem(viviReferralKey(orderId)) } catch { /* ignore */ }
      qc.invalidateQueries({ queryKey: ['orders'] })
      flash(!sign ? 'Skickat till Vivi Care. Signera posten i Vivi Care.'
        : r.unsigned?.length ? `Skickat till Vivi Care, men signeringen misslyckades för ${r.unsigned.join(', ')}. Signera i Vivi Care.`
        : 'Skickat och signerat i Vivi Care.')
      onClose()
      onDone?.()
    } catch (e: any) {
      const data = e instanceof ApiError ? (e.data as { code?: string; data?: { need_auth?: boolean } }) : null
      if (data?.code === 'mbp_vivi_partial') {
        // En del gick redan till Vivi Care: läs om vad som är skickat så att den inte skickas igen.
        setError(e?.message ?? 'Delvis skickat')
        viviApi.prefill(orderId).then(p => { if (alive.current) { setPre(p); setIncludeHd(false) } }).catch(() => {})
        qc.invalidateQueries({ queryKey: ['orders'] })
      } else if (data?.code === 'mbp_vivi_auth' || data?.data?.need_auth) { setAuthed(false); setBank('idle'); setError('Inloggningen i Vivi Care har gått ut. Logga in med BankID igen.') }
      else setError(e?.message ?? 'Kunde inte skicka till Vivi Care')
    } finally { setBusy(false) }
  }

  const hdSent = !!pre?.hdSentAt
  const hasHd = !!pre?.hdText
  const hdChanged = includeHd && hasHd && hdEdit !== (pre?.hdText ?? '')
  const hdEmpty = includeHd && hasHd && !hdEdit.trim()
  const nothing = !(includeHd && hasHd) && !referral.trim() && !assessment.trim()
  const parts = [includeHd && hasHd ? 'hälsodeklarationen' : '', referral.trim() ? 'remisstexten' : '', assessment.trim() ? 'bedömningen' : ''].filter(Boolean)

  return (
    <>
      <Modal open onClose={onClose} title="Skicka till Vivi Care" wide
        footer={authed && pre ? (
          <>
            <Button variant="secondary" onClick={onClose} disabled={busy}>Avbryt</Button>
            <Button variant="primary" icon="send" loading={busy} disabled={nothing || blankLeft || hdEmpty || (includeHd && hdSent && !resend) || (!!pre?.identity.mismatch && !idOk)} onClick={() => setConfirm(true)}>Skicka till journal</Button>
          </>
        ) : undefined}>
        {!pre && !error && <div style={{ color: 'var(--ink-faint)', fontSize: 14 }}>Hämtar underlag…</div>}
        {error && <div role="alert" style={{ background: 'var(--danger-bg)', color: 'var(--danger)', padding: '10px 12px', borderRadius: 10, fontSize: 13.5, marginBottom: 12 }}>{error}</div>}
        {pre && pre.warnings.map((w, i) => <div key={i} style={{ background: 'var(--amber-bg, #fff6e0)', padding: '10px 12px', borderRadius: 10, fontSize: 13.5, marginBottom: 12 }}>{w}</div>)}

        {pre && !authed && (
          <div style={{ textAlign: 'center' }}>
            <p style={{ fontSize: 14, color: 'var(--ink-soft)', lineHeight: 1.6, margin: '0 0 14px' }}>
              Logga in i Vivi Care med ditt eget BankID. Inloggningen gäller i ungefär en timme och används bara för att skicka journalposten.
            </p>
            {bank === 'waiting' && (
              <div style={{ marginBottom: 14 }}>
                <canvas ref={canvas} width={232} height={232} style={{ width: 232, height: 232, borderRadius: 8, border: '1px solid var(--line)' }} />
                <div style={{ fontSize: 13, color: 'var(--ink-soft)', margin: '8px 0' }}>Starta BankID-appen och skanna QR-koden.</div>
                {autostart && <a href={`https://app.bankid.com/?autostarttoken=${encodeURIComponent(autostart)}&redirect=null`} style={{ fontSize: 13 }}>Öppna BankID på den här enheten</a>}
              </div>
            )}
            {bank === 'failed' && <div style={{ color: 'var(--danger)', fontSize: 13.5, marginBottom: 10 }}>BankID-inloggningen misslyckades.</div>}
            {bank !== 'waiting' && <Button variant="primary" loading={bank === 'starting'} onClick={startBankId}>{bank === 'failed' ? 'Försök igen' : 'Logga in med BankID'}</Button>}
          </div>
        )}

        {pre && authed && (
          <div>
            <div style={{ background: 'var(--surface-2)', borderRadius: 10, padding: '10px 12px', fontSize: 13.5, lineHeight: 1.55, marginBottom: 14 }}>
              <strong>Journalförs på:</strong> {pre.identity.name || '–'}, {pre.identity.pnr}
              <span style={{ color: 'var(--ink-faint)' }}> ({pre.identity.source === 'halsodeklaration' ? 'enligt hälsodeklarationen' : 'enligt ordern'})</span>
              {pre.identity.mismatch && (
                <label style={{ display: 'flex', alignItems: 'flex-start', gap: 8, marginTop: 8, color: 'var(--danger)', cursor: 'pointer' }}>
                  <input type="checkbox" checked={idOk} onChange={e => setIdOk(e.target.checked)} style={{ marginTop: 3 }} />
                  <span>Personnumret på ordern skiljer sig från hälsodeklarationens. Jag har kontrollerat att posten ska skapas på personen ovan.</span>
                </label>
              )}
            </div>

            {pre.records.length > 0 && (
              <div style={{ background: 'var(--surface-2)', borderRadius: 10, padding: '10px 12px', fontSize: 13, lineHeight: 1.55, marginBottom: 14 }}>
                <strong>Tidigare skickat:</strong>{' '}
                {pre.records.map(r => `${r.parts.join(' + ')} (${r.at.slice(0, 16).replace('T', ' ')}, ${r.by}, ${r.signed ? 'signerad' : 'ej signerad'})`).join('; ')}
              </div>
            )}

            <div style={{ marginBottom: 14 }}>
              <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 14, cursor: hasHd ? 'pointer' : 'default' }}>
                <input type="checkbox" checked={includeHd && hasHd} disabled={!hasHd || (hdSent && !resend)} onChange={e => setIncludeHd(e.target.checked)} />
                <span><strong>Hälsodeklarationen</strong>{!hasHd ? ' (finns inte, kan redan vara raderad)' : ''}</span>
              </label>
              {hdSent && (
                <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, color: 'var(--ink-soft)', margin: '6px 0 0 24px', cursor: 'pointer' }}>
                  <input type="checkbox" checked={resend} onChange={e => { setResend(e.target.checked); if (e.target.checked) setIncludeHd(true) }} />
                  <span>Redan skickad {pre.hdSentAt?.slice(0, 10)}. Skicka igen (skapar en ny post).</span>
                </label>
              )}
              {hasHd && (
                <div style={{ margin: '8px 0 0 24px' }}>
                  <button type="button" onClick={() => setShowHd(s => !s)} style={{ border: 'none', background: 'none', padding: 0, color: 'var(--teal-700)', fontSize: 13, cursor: 'pointer' }}>
                    {showHd ? 'Dölj texten' : 'Visa och redigera texten'}{hdChanged && !showHd ? ' (ändrad)' : ''}
                  </button>
                  {showHd && (
                    <div style={{ marginTop: 8 }}>
                      <textarea value={hdEdit} onChange={e => setHdEdit(e.target.value)} rows={16} maxLength={30000} style={{ ...inp, fontSize: 12.5 }} />
                      <div style={{ fontSize: 12.5, color: hdEmpty ? 'var(--danger, #b42318)' : 'var(--ink-faint)', marginTop: 4, lineHeight: 1.5 }}>
                        {hdEmpty ? 'Texten får inte vara tom.' : 'Rätta det som är felifyllt, t.ex. ett svar. Ändringen gäller bara journalposten. Hälsodeklarationen i portalen ändras inte.'}
                        {hdChanged && <> <button type="button" onClick={() => setHdEdit(pre.hdText)} style={{ border: 'none', background: 'none', padding: 0, color: 'var(--teal-700)', fontSize: 12.5, cursor: 'pointer' }}>Återställ originaltexten</button></>}
                      </div>
                    </div>
                  )}
                </div>
              )}
            </div>

            <label style={{ display: 'block', marginBottom: 14 }}>
              <span style={lab}>Remiss (valfritt)</span>
              <textarea value={referral} onChange={e => setReferral(e.target.value)} rows={4} maxLength={8000} style={inp}
                placeholder="Skriv eller klistra in remisstexten. Fylls i automatiskt när du sparat en remiss här i portalen." />
            </label>
            <label style={{ display: 'block' }}>
              <span style={lab}>Bedömning / kommentar från läkare (valfritt)</span>
              <textarea ref={assessRef} value={assessment} onChange={e => setAssessment(e.target.value)} rows={5} maxLength={4000} style={inp}
                placeholder="Kort bedömning som hamnar under rubriken Bedömning i journalen." />
              {blankLeft && (
                <div style={{ marginTop: 6, fontSize: 13, color: 'var(--danger, #b42318)', fontWeight: 600 }}>
                  Fyll i luckan (___) innan du skickar: vilken avvikelse NIPT visar hög risk för.
                </div>
              )}
              <div style={{ display: 'flex', gap: 16, flexWrap: 'wrap', marginTop: 6 }}>
                {assessment !== VIVI_LOW_RISK_TEXT && (
                  <button type="button" onClick={() => setAssessment(VIVI_LOW_RISK_TEXT)}
                    style={{ border: 'none', background: 'none', padding: 0, color: 'var(--teal-700)', fontSize: 13, cursor: 'pointer' }}>
                    Använd standardtext: låg risk
                  </button>
                )}
                {assessment !== VIVI_HIGH_RISK_TEXT && (
                  <button type="button" onClick={useHighRisk}
                    style={{ border: 'none', background: 'none', padding: 0, color: 'var(--teal-700)', fontSize: 13, cursor: 'pointer' }}>
                    Använd standardtext: hög risk
                  </button>
                )}
              </div>
            </label>
            <label style={{ display: 'flex', alignItems: 'flex-start', gap: 8, fontSize: 14, cursor: 'pointer', marginTop: 14 }}>
              <input type="checkbox" checked={sign} onChange={e => setSign(e.target.checked)} style={{ marginTop: 3 }} />
              <span><strong>Signera journalposterna direkt</strong> med din inloggning. Signerade poster låses och kan inte ändras i Vivi Care.</span>
            </label>
            <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 10, lineHeight: 1.5 }}>
              Provsvar, meddelanden, SMS och samtalsloggar följer inte med. Hälsodeklarationen och remissen skickas som egna journalposter ("Nipt journal" och "Remiss"). Bedömningen följer med i den första.{sign ? '' : ' Signera posterna själv i Vivi Care.'}
            </div>
          </div>
        )}
      </Modal>
      <ConfirmModal open={confirm} onClose={() => setConfirm(false)} onConfirm={send} loading={busy}
        title="Skicka till Vivi Care?"
        body={<div style={{ fontSize: 14, lineHeight: 1.6 }}>Du skickar {parts.join(', ')} till patientens journal som {Number(includeHd && hasHd) + Number(!!referral.trim()) > 1 ? 'separata journalposter' : 'en journalpost'}. {sign ? ' Posterna signeras direkt och låses.' : ''} En journalpost kan inte tas bort efteråt.{hdChanged ? ' Hälsodeklarationens text är ändrad jämfört med originalet.' : ''}</div>}
        confirmLabel="Skicka till journal" />
    </>
  )
}
