import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Modal } from '../ui/Modal'
import { Button } from '../ui/Button'
import { packageChangeApi, telephonyApi } from '../../lib/api'
import type { PkgOption, PkgState } from '../../lib/api'
import { kr, fmtDateTime } from '../../lib/utils'

/**
 * Byt paket på en lagd niptonline-order.
 *  - Uppgradering: skicka en Stripe-betallänk för mellanskillnaden (aktuellt listpris), eller koppla en betalning som redan gjorts.
 *  - Nedgradering: skillnaden återbetalas via Stripe och paketet byts direkt.
 * Personalen måste först bocka i att labbet bekräftat att bytet går.
 */
export function PackageChangeModal({ open, onClose, orderId, orderNumber, canSms, flash, onChanged }: {
  open: boolean; onClose: () => void; orderId: number; orderNumber: string; canSms: boolean
  flash: (m: string) => void; onChanged: () => void
}) {
  const qc = useQueryClient()
  const [to, setTo] = useState('')
  const [mode, setMode] = useState<'link' | 'paid'>('link')
  const [labOk, setLabOk] = useState(false)
  const [reset, setReset] = useState(false)
  const [notify, setNotify] = useState(true)
  const [pick, setPick] = useState('')
  const [manualPi, setManualPi] = useState('')
  const [busy, setBusy] = useState<string | null>(null)
  const [confirmDown, setConfirmDown] = useState(false)
  const [smsPreview, setSmsPreview] = useState(false)

  const { data: st } = useQuery<PkgState>({
    queryKey: ['pkgState', orderId, mode === 'paid' && !!to],
    queryFn: () => packageChangeApi.state(orderId, mode === 'paid'),
    enabled: open,
    refetchInterval: q => (open && q.state.data?.pending ? 20_000 : false),
  })

  useEffect(() => { if (!open) { setTo(''); setMode('link'); setLabOk(false); setReset(false); setNotify(true); setPick(''); setManualPi(''); setConfirmDown(false); setSmsPreview(false) } }, [open])

  // Väntande länk som blivit betald medan fönstret är öppet (historiken växer, länken försvinner).
  const [histLen, setHistLen] = useState<number | null>(null)
  useEffect(() => {
    if (!st) return
    if (histLen !== null && st.history.length > histLen) { flash('Betalningen är registrerad och paketet är bytt'); onChanged(); }
    setHistLen(st.history.length)
  }, [st?.history.length]) // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { if (!open) setHistLen(null) }, [open])

  const opt: PkgOption | undefined = st?.options.find(o => o.slug === to)
  const up = opt?.direction === 'up'
  const needReset = (st?.warnings.length ?? 0) > 0

  const run = async (key: string, fn: () => Promise<unknown>, okMsg: string, close = false) => {
    if (busy) return
    setBusy(key)
    try {
      await fn()
      flash(okMsg)
      await qc.invalidateQueries({ queryKey: ['pkgState', orderId] })
      onChanged()
      if (close) onClose()
    } catch (e: any) { flash(e.message ?? 'Något gick fel') }
    setBusy(null)
  }

  const copy = (t: string) => { navigator.clipboard.writeText(t); flash('Kopierat') }
  const pending = st?.pending ?? null
  const piToUse = pick || manualPi.trim()

  return (
    <Modal open={open} onClose={() => !busy && onClose()} title={`Byt paket · order ${orderNumber}`} maxWidth={560}>
      {!st && <p style={{ color: 'var(--ink-faint)' }}>Hämtar …</p>}
      {st && (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
          <div style={{ fontSize: 14 }}>
            Nuvarande paket: <strong>{st.current?.label ?? 'okänt'}</strong>{st.current?.price ? ` (${kr(st.current.price)} listpris)` : ''}
          </div>

          {!st.eligible && !pending && (
            <div style={{ padding: '12px 14px', borderRadius: 11, background: 'var(--amber-bg)', color: 'var(--amber-fg)', fontSize: 13.5 }}>
              <strong>Paketbyte går inte att göra här.</strong> {st.reason}
            </div>
          )}

          {pending && (
            <div style={{ padding: '14px 16px', borderRadius: 12, border: '1.5px solid var(--teal)', background: 'var(--teal-50)' }}>
              <strong>Väntar på betalning: {kr(pending.amount)} för {pending.toLabel}</strong>
              <div style={{ fontSize: 12.5, color: 'var(--ink-soft)', marginTop: 3 }}>
                Skapad {pending.createdAt ? fmtDateTime(pending.createdAt) : ''}{pending.createdBy ? ` av ${pending.createdBy}` : ''}
                {pending.sent.includes('email') ? ' · mejlad till patienten' : ''}. När patienten betalat byts paketet automatiskt.
              </div>
              <div style={{ display: 'flex', gap: 8, marginTop: 10, alignItems: 'center' }}>
                <input readOnly value={pending.url} onFocus={e => e.currentTarget.select()} style={{ flex: 1, height: 36, padding: '0 10px', fontFamily: 'var(--font-mono)', fontSize: 12 }} />
                <Button size="sm" icon="copy" onClick={() => copy(pending.url)}>Kopiera</Button>
              </div>
              <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 10 }}>
                <Button size="sm" icon="mail" loading={busy === 'mail'} onClick={() => run('mail', () => packageChangeApi.sendLink(orderId), 'Länken mejlad till patienten')}>Mejla länken</Button>
                {canSms && <Button size="sm" icon="sms" onClick={() => setSmsPreview(v => !v)}>Skicka som SMS</Button>}
                <Button size="sm" icon="refund" loading={busy === 'check'} onClick={() => run('check', () => packageChangeApi.check(orderId), 'Kontrollerat mot Stripe')}>Kontrollera betalning</Button>
                <Button size="sm" variant="danger" icon="x" loading={busy === 'cancel'} onClick={() => run('cancel', () => packageChangeApi.cancel(orderId), 'Betallänken avbruten')}>Avbryt länken</Button>
              </div>
              {smsPreview && (
                <div style={{ marginTop: 10, padding: 10, borderRadius: 10, background: 'var(--surface)', border: '1px solid var(--line)', fontSize: 13 }}>
                  <div style={{ color: 'var(--ink-soft)', marginBottom: 6 }}>SMS som skickas till patientens nummer:</div>
                  <div style={{ whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>{pending.smsText}</div>
                  <div style={{ marginTop: 8 }}>
                    <Button size="sm" variant="primary" icon="send" loading={busy === 'sms'} onClick={() => run('sms', () => telephonyApi.sms({ order_id: orderId, message: pending.smsText }), 'SMS skickat')}>Skicka SMS</Button>
                  </div>
                </div>
              )}
            </div>
          )}

          {st.eligible && !pending && (
            <>
              <div>
                <div style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', marginBottom: 6 }}>Byt till</div>
                {st.options.length === 0 && <div style={{ color: 'var(--ink-faint)', fontSize: 13.5 }}>Inga andra paket att byta till.</div>}
                {st.options.map(o => (
                  <label key={o.slug} style={{ display: 'flex', gap: 10, alignItems: 'center', padding: '9px 12px', marginBottom: 6, borderRadius: 10, cursor: 'pointer',
                    border: `1.5px solid ${to === o.slug ? 'var(--teal)' : 'var(--line)'}`, background: to === o.slug ? 'var(--teal-50)' : 'var(--surface)' }}>
                    <input type="radio" name="pkg" checked={to === o.slug} onChange={() => { setTo(o.slug); setConfirmDown(false); setPick('') }} />
                    <span style={{ flex: 1 }}><strong>{o.label}</strong> <span style={{ color: 'var(--ink-faint)' }}>({kr(o.price)})</span></span>
                    <span style={{ fontWeight: 600, color: o.direction === 'up' ? 'var(--ink)' : 'var(--teal-700)' }}>
                      {o.direction === 'up' ? `patienten betalar ${kr(o.amount)}` : `patienten får tillbaka ${kr(o.amount)}`}
                    </span>
                  </label>
                ))}
                <div style={{ fontSize: 11.5, color: 'var(--ink-faint)' }}>Skillnaden räknas på aktuellt listpris.</div>
              </div>

              {opt && st.warnings.length > 0 && (
                <div style={{ padding: '12px 14px', borderRadius: 11, background: 'var(--amber-bg)', color: 'var(--amber-fg)', fontSize: 13.5, lineHeight: 1.5 }}>
                  <strong>Labbet har redan fått uppgifter om det gamla paketet:</strong>
                  <ul style={{ margin: '4px 0 6px', paddingLeft: 18 }}>{st.warnings.map(w => <li key={w}>{w}</li>)}</ul>
                  <label style={{ display: 'flex', gap: 8, alignItems: 'flex-start', cursor: 'pointer' }}>
                    <input type="checkbox" checked={reset} onChange={e => setReset(e.target.checked)} style={{ marginTop: 3 }} />
                    <span>Nollställ remiss- och Dr.Portal-markeringarna så att ny remiss/överföring kan göras (annars lämnas de som de är).</span>
                  </label>
                </div>
              )}

              {opt && up && (
                <div>
                  <div style={{ display: 'flex', gap: 8, marginBottom: 8 }}>
                    <Button size="sm" variant={mode === 'link' ? 'primary' : 'secondary'} onClick={() => setMode('link')}>Skicka betallänk</Button>
                    <Button size="sm" variant={mode === 'paid' ? 'primary' : 'secondary'} onClick={() => setMode('paid')}>Redan betalat</Button>
                  </div>
                  {mode === 'link' && (
                    <div style={{ fontSize: 13, color: 'var(--ink-soft)' }}>
                      Skapar en Stripe-betallänk på {kr(opt.amount)} märkt med ordernumret. Du skickar den till patienten (mejl eller SMS) och paketet byts automatiskt när hen betalat.
                    </div>
                  )}
                  {mode === 'paid' && (
                    <div style={{ fontSize: 13 }}>
                      <div style={{ color: 'var(--ink-soft)', marginBottom: 6 }}>Lyckade Stripe-betalningar på {kr(opt.amount)} de senaste 30 dagarna som inte hör till någon order:</div>
                      {st.candidates.filter(c => Math.abs(c.amount - opt.amount) < 0.01).length === 0 && <div style={{ color: 'var(--ink-faint)' }}>Inga hittades. Klistra in betalningens ID (pi_…) nedan.</div>}
                      {st.candidates.filter(c => Math.abs(c.amount - opt.amount) < 0.01).map(c => (
                        <label key={c.id} style={{ display: 'flex', gap: 8, alignItems: 'center', padding: '6px 0', cursor: 'pointer' }}>
                          <input type="radio" name="cand" checked={pick === c.id} onChange={() => { setPick(c.id); setManualPi('') }} />
                          <span style={{ fontFamily: 'var(--font-mono)', fontSize: 12 }}>{c.id.slice(0, 14)}…</span>
                          <span>{kr(c.amount)} · {c.createdAt}</span>
                          {c.emailMatch && <span style={{ color: 'var(--green-fg)', fontWeight: 600 }}>· samma e-post som ordern</span>}
                        </label>
                      ))}
                      <input value={manualPi} placeholder="pi_… (om betalningen inte syns ovan)" onChange={e => { setManualPi(e.target.value); setPick('') }}
                        style={{ width: '100%', height: 36, padding: '0 10px', marginTop: 6, fontFamily: 'var(--font-mono)', fontSize: 12 }} />
                      <label style={{ display: 'flex', gap: 8, alignItems: 'center', marginTop: 8, cursor: 'pointer' }}>
                        <input type="checkbox" checked={notify} onChange={e => setNotify(e.target.checked)} /> Mejla patienten en bekräftelse på bytet
                      </label>
                    </div>
                  )}
                </div>
              )}

              {opt && !up && (
                <div style={{ fontSize: 13, color: 'var(--ink-soft)' }}>
                  {kr(opt.amount)} återbetalas via Stripe till patientens betalsätt och paketet byts direkt. Patienten får ett bekräftelsemejl. Återbetalningen går inte att ångra.
                </div>
              )}

              {opt && (
                <label style={{ display: 'flex', gap: 8, alignItems: 'flex-start', cursor: 'pointer', padding: '10px 12px', borderRadius: 10, background: 'var(--surface-2)', fontSize: 13.5 }}>
                  <input type="checkbox" checked={labOk} onChange={e => setLabOk(e.target.checked)} style={{ marginTop: 3 }} />
                  <span><strong>Labbet har bekräftat att bytet går.</strong> Du kan inte fortsätta utan den bekräftelsen.</span>
                </label>
              )}
            </>
          )}

          {st.history.length > 0 && (
            <div style={{ borderTop: '1px solid var(--line)', paddingTop: 10, fontSize: 13 }}>
              <div style={{ fontWeight: 600, color: 'var(--ink-soft)', marginBottom: 4 }}>Tidigare paketbyten på ordern</div>
              {st.history.map((h, i) => (
                <div key={i}>{fmtDateTime(h.at)} · {h.from} → {h.to} ({h.kind === 'upgrade' ? '+' : '−'}{kr(h.diff)}){h.by ? ` · ${h.by}` : ''}</div>
              ))}
            </div>
          )}

          <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            <Button variant="secondary" onClick={onClose} disabled={!!busy}>Stäng</Button>
            {st.eligible && !pending && opt && up && mode === 'link' && (
              <Button variant="primary" icon="send" loading={busy === 'link'} disabled={!labOk}
                onClick={() => run('link', () => packageChangeApi.link(orderId, opt.slug, reset), 'Betallänken är skapad')}>Skapa betallänk ({kr(opt.amount)})</Button>
            )}
            {st.eligible && !pending && opt && up && mode === 'paid' && (
              <Button variant="primary" icon="check" loading={busy === 'attach'} disabled={!labOk || !piToUse}
                onClick={() => run('attach', () => packageChangeApi.attach(orderId, opt.slug, piToUse, reset, notify), `Paketet bytt till ${opt.label}`, true)}>Registrera och byt paket</Button>
            )}
            {st.eligible && !pending && opt && !up && !confirmDown && (
              <Button variant="primary" disabled={!labOk} onClick={() => setConfirmDown(true)}>Byt och återbetala {kr(opt.amount)}</Button>
            )}
            {st.eligible && !pending && opt && !up && confirmDown && (
              <Button variant="danger" icon="refund" loading={busy === 'down'}
                onClick={() => run('down', () => packageChangeApi.downgrade(orderId, opt.slug, reset), `Paketet bytt till ${opt.label}, ${kr(opt.amount)} återbetalas`, true)}>
                Bekräfta: återbetala {kr(opt.amount)} nu
              </Button>
            )}
          </div>
        </div>
      )}
    </Modal>
  )
}
