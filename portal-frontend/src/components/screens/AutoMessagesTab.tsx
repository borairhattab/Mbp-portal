import { useState, useEffect } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { autoMessagesApi, AutoMessagesSettings } from '../../lib/api'

const PHONE_KEY = 'mbp_autosms_test_phone'

/* Tecken som ryms i SMS-standardens vanliga teckenuppsättning (GSM 7-bit). Övriga (emoji, snirkliga citattecken, tankstreck) tvingar UCS-2. */
const GSM = "@£$¥èéùìòÇ\nØø\rÅåÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà"
const EX_LINK = 'https://niptonline.se/p/k7Xa9fQ2'

function fillExample(text: string, name = 'Anna', link = EX_LINK) {
  return text.replace(/\{förnamn\}/g, name).replace(/\{länk\}/g, link)
}

/** Antal tecken och SMS-delar för ett exempel (länken räknas med sin verkliga längd). */
function smsInfo(text: string) {
  const s = fillExample(text)
  const chars = Array.from(s)
  const unicode = chars.some(c => !GSM.includes(c))
  const single = unicode ? 70 : 160
  const multi = unicode ? 67 : 153
  const n = chars.length
  const parts = n === 0 ? 0 : n <= single ? 1 : Math.ceil(n / multi)
  return { n, parts, unicode }
}

const box: React.CSSProperties = { width: '100%', minHeight: 110, padding: '10px 12px', fontSize: 14, lineHeight: 1.5, fontFamily: 'inherit', borderRadius: 10, border: '1.5px solid var(--line)', resize: 'vertical', background: 'var(--surface)', color: 'var(--ink)' }

/** Fält för mobilnummer + knapp "Skicka test-SMS". Skickar texten som den står just nu (även osparad) med exempeldata. */
function TestSms({ text, phone, setPhone, flash }: { text: string; phone: string; setPhone: (p: string) => void; flash: (m: string) => void }) {
  const [busy, setBusy] = useState(false)
  const send = async () => {
    setBusy(true)
    try {
      const r = await autoMessagesApi.testSms(phone, text)
      flash('Test-SMS skickat till ' + r.to)
    } catch (e: any) { flash(e.message ?? 'Kunde inte skicka test-SMS') } finally { setBusy(false) }
  }
  return (
    <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginTop: 10 }}>
      <input
        type="tel" inputMode="tel" placeholder="Ditt mobilnummer, t.ex. 0701234567" value={phone}
        onChange={e => setPhone(e.target.value)} aria-label="Mobilnummer för test-SMS"
        style={{ height: 38, padding: '0 12px', width: 250 }}
      />
      <Button variant="secondary" size="sm" icon="send" loading={busy} disabled={!phone.trim() || !text.trim()} onClick={send}>Skicka test-SMS</Button>
    </div>
  )
}

function SmsField({ label, value, onChange, phone, setPhone, flash }: { label: string; value: string; onChange: (v: string) => void; phone: string; setPhone: (p: string) => void; flash: (m: string) => void }) {
  const info = smsInfo(value)
  const noLink = !value.includes('{länk}')
  return (
    <div style={{ marginBottom: 14 }}>
      <div style={{ fontSize: 13, fontWeight: 600, marginBottom: 6 }}>{label}</div>
      <textarea style={box} value={value} onChange={e => onChange(e.target.value)} />
      <div style={{ fontSize: 12.5, color: noLink ? 'var(--danger)' : 'var(--ink-faint)', marginTop: 4 }}>
        {noLink
          ? 'Texten måste innehålla {länk}.'
          : <>Exempel med namnet Anna: {info.n} tecken = <strong>{info.parts} SMS-del{info.parts === 1 ? '' : 'ar'}</strong>{info.unicode ? ' (innehåller tecken som gör SMS:et dyrare, till exempel emoji eller snirkliga citattecken)' : ''}</>}
      </div>
      <div style={{ marginTop: 8, padding: '10px 12px', background: 'var(--surface-2)', borderRadius: 10, fontSize: 13, whiteSpace: 'pre-wrap', color: 'var(--ink-soft)' }}>{fillExample(value)}</div>
      <TestSms text={value} phone={phone} setPhone={setPhone} flash={flash} />
    </div>
  )
}

/** Strömbrytare (role="switch"): grön med "På" när aktiv, grå med "Av" när inaktiv. */
export function Switch({ checked, onChange, label }: { checked: boolean; onChange: (v: boolean) => void; label: string }) {
  return (
    <button
      type="button"
      role="switch"
      aria-checked={checked}
      aria-label={label}
      onClick={() => onChange(!checked)}
      style={{
        display: 'inline-flex', alignItems: 'center', gap: 10, border: 'none', background: 'none',
        cursor: 'pointer', padding: 0, fontFamily: 'inherit', flex: '0 0 auto',
      }}
    >
      <span style={{
        width: 52, height: 30, borderRadius: 999, position: 'relative', flex: '0 0 auto',
        background: checked ? 'var(--green-fg, #1f8a4c)' : '#c3bbb0',
        transition: 'background .15s',
      }}>
        <span style={{
          position: 'absolute', top: 3, left: checked ? 25 : 3, width: 24, height: 24, borderRadius: '50%',
          background: '#fff', boxShadow: '0 1px 3px rgba(0,0,0,.3)', transition: 'left .15s',
        }} />
      </span>
      <span style={{ fontSize: 14, fontWeight: 700, minWidth: 22, color: checked ? 'var(--green-fg, #1f8a4c)' : 'var(--ink-faint)' }}>
        {checked ? 'På' : 'Av'}
      </span>
    </button>
  )
}

/** Rubrikrad: titel till vänster, strömbrytare till höger. */
function CardHead({ title, checked, onChange, label }: { title: string; checked: boolean; onChange: (v: boolean) => void; label: string }) {
  return (
    <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 6 }}>
      <h2 style={{ margin: 0 }}>{title}</h2>
      <Switch checked={checked} onChange={onChange} label={label} />
    </div>
  )
}

function When({ day, time, onDay, onTime, disabled }: { day: number; time: string; onDay: (n: number) => void; onTime: (t: string) => void; disabled?: boolean }) {
  return (
    <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginBottom: 14, opacity: disabled ? 0.5 : 1 }}>
      <span style={{ fontSize: 13.5, color: 'var(--ink-soft)' }}>Skickas</span>
      <input type="number" min={0} max={90} value={day} disabled={disabled} onChange={e => onDay(Math.max(0, Math.min(90, Number(e.target.value) || 0)))} style={{ width: 70, height: 38, padding: '0 10px' }} />
      <span style={{ fontSize: 13.5, color: 'var(--ink-soft)' }}>dagar efter att provkitet skickats, kl.</span>
      <input type="time" value={time} disabled={disabled} onChange={e => onTime(e.target.value)} style={{ height: 38, padding: '0 10px' }} />
    </div>
  )
}

export function AutoMessagesTab({ flash }: { flash: (msg: string) => void }) {
  const qc = useQueryClient()
  const { data, isLoading, error } = useQuery({ queryKey: ['autoMessages'], queryFn: autoMessagesApi.get })
  const [s, setS] = useState<AutoMessagesSettings | null>(null)
  const [busy, setBusy] = useState(false)
  const [phone, setPhoneState] = useState<string>(() => { try { return localStorage.getItem(PHONE_KEY) ?? '' } catch { return '' } })
  const setPhone = (p: string) => { setPhoneState(p); try { localStorage.setItem(PHONE_KEY, p) } catch { /* ignore */ } }

  useEffect(() => { if (data && !s) setS(data.settings) }, [data, s])

  if (isLoading) return <Card>Laddar…</Card>
  if (error || !data || !s) return <Card>Kunde inte läsa inställningarna.</Card>

  const dirty = JSON.stringify(s) !== JSON.stringify(data.settings)
  const set = (patch: Partial<AutoMessagesSettings>) => setS({ ...s, ...patch })
  const reset = (key: 'doctorMsg' | 'kitSms' | 'reminderSms') => setS({ ...s, [key]: { ...data.defaults[key], enabled: s[key].enabled } } as AutoMessagesSettings)

  const save = async () => {
    setBusy(true)
    try {
      const res = await autoMessagesApi.save(s)
      setS(res.settings)
      qc.setQueryData(['autoMessages'], { settings: res.settings, defaults: data.defaults })
      flash('Inställningarna är sparade')
    } catch (e: any) { flash(e.message ?? 'Kunde inte spara') } finally { setBusy(false) }
  }

  const dmPreview = fillExample(s.doctorMsg.text)

  return (
    <div>
      <Card>
        <CardHead title="Automatiska utskick till patienter" checked={s.enabled} onChange={v => set({ enabled: v })} label="Huvudbrytare för alla automatiska utskick" />
        <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, maxWidth: 700, marginBottom: 14 }}>
          Gäller niptonline-ordrar. Tiderna räknas från att <strong>provkitet markeras som skickat</strong> (samma ögonblick som mejlet "Ditt provkit är på väg"), svensk tid, även helger.
          Ändrade inställningar gäller <strong>nya</strong> kit-skick. Det som redan är schemalagt för en order påverkas bara av av/på-knapparna, som kontrolleras igen precis före utskicket.
          Varje utskick går högst en gång per order, och inte till avslutade, avbrutna eller återbetalda ordrar.
          Skriv {'{förnamn}'} där patientens förnamn ska stå och {'{länk}'} där portallänken ska stå (bara i SMS).
        </p>
        <div style={{ fontSize: 13, fontWeight: 600, color: s.enabled ? 'var(--ink-soft)' : 'var(--danger)' }}>
          {s.enabled ? 'Huvudbrytaren är på. Varje utskick nedan har sin egen brytare.' : 'Huvudbrytaren är av. Inget skickas automatiskt, inte ens kit-SMS:et.'}
        </div>
      </Card>

      <Card style={{ marginTop: 20, opacity: s.enabled ? 1 : 0.6 }}>
        <CardHead title="1. SMS när provkitet skickats" checked={s.kitSms.enabled} onChange={v => set({ kitSms: { ...s.kitSms, enabled: v } })} label="Kit-SMS" />
        <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, maxWidth: 700, marginBottom: 14 }}>
          Går ut direkt när provkitet markeras som skickat, tillsammans med mejlet. Länken öppnar hälsodeklarationen direkt.
        </p>
        <SmsField label="Text" value={s.kitSms.text} onChange={v => set({ kitSms: { ...s.kitSms, text: v } })} phone={phone} setPhone={setPhone} flash={flash} />
        <Button variant="secondary" size="sm" onClick={() => reset('kitSms')}>Återställ standardtext</Button>
      </Card>

      <Card style={{ marginTop: 20, opacity: s.enabled ? 1 : 0.6 }}>
        <CardHead title="2. Meddelande från din läkare (chatt)" checked={s.doctorMsg.enabled} onChange={v => set({ doctorMsg: { ...s.doctorMsg, enabled: v } })} label="Läkarmeddelande i chatten" />
        <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, maxWidth: 700, marginBottom: 14 }}>
          Läggs i patientens meddelandetråd. Patienten ser bara "Meddelande från din läkare", så namn och titel skriver du själv i texten.
          Patienten får <strong>vanlig mejlnotis</strong> ("Nytt meddelande från din läkare") med länk, ingen SMS-notis.
          Meddelandet är avstängt tills du slår på det.
        </p>
        <When day={s.doctorMsg.day} time={s.doctorMsg.time} disabled={!s.doctorMsg.enabled} onDay={n => set({ doctorMsg: { ...s.doctorMsg, day: n } })} onTime={t => set({ doctorMsg: { ...s.doctorMsg, time: t } })} />
        <div style={{ fontSize: 13, fontWeight: 600, marginBottom: 6 }}>Text</div>
        <textarea style={{ ...box, minHeight: 220 }} value={s.doctorMsg.text} onChange={e => set({ doctorMsg: { ...s.doctorMsg, text: e.target.value } })} />
        <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 4 }}>{dmPreview.length} tecken. Använd {'{förnamn}'} för förnamnet.</div>
        <div style={{ marginTop: 8, padding: '12px 14px', background: 'var(--surface-2)', borderRadius: 10, fontSize: 13.5, whiteSpace: 'pre-wrap', color: 'var(--ink-soft)' }}>
          <div style={{ fontSize: 11.5, fontWeight: 700, color: 'var(--ink-faint)', marginBottom: 6 }}>FÖRHANDSVISNING (Anna)</div>
          {dmPreview}
        </div>
        <div style={{ marginTop: 10 }}><Button variant="secondary" size="sm" onClick={() => reset('doctorMsg')}>Återställ standardtext</Button></div>
      </Card>

      <Card style={{ marginTop: 20, opacity: s.enabled ? 1 : 0.6 }}>
        <CardHead title="3. Påminnelse-SMS inför provtagning" checked={s.reminderSms.enabled} onChange={v => set({ reminderSms: { ...s.reminderSms, enabled: v } })} label="Påminnelse-SMS" />
        <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, maxWidth: 700, marginBottom: 14 }}>
          Går bara ut om provtagningen ännu inte är rapporterad. Är hälsodeklarationen inte ifylld används den första texten, annars den andra.
          Länken öppnar rätt formulär direkt. Avstängd tills du slår på den.
        </p>
        <When day={s.reminderSms.day} time={s.reminderSms.time} disabled={!s.reminderSms.enabled} onDay={n => set({ reminderSms: { ...s.reminderSms, day: n } })} onTime={t => set({ reminderSms: { ...s.reminderSms, time: t } })} />
        <SmsField label="Text när hälsodeklarationen saknas" value={s.reminderSms.textHd} onChange={v => set({ reminderSms: { ...s.reminderSms, textHd: v } })} phone={phone} setPhone={setPhone} flash={flash} />
        <SmsField label="Text när hälsodeklarationen är ifylld (påminn om att rapportera provtagning)" value={s.reminderSms.textSampling} onChange={v => set({ reminderSms: { ...s.reminderSms, textSampling: v } })} phone={phone} setPhone={setPhone} flash={flash} />
        <Button variant="secondary" size="sm" onClick={() => reset('reminderSms')}>Återställ standardtexter</Button>
      </Card>

      <div style={{ position: 'sticky', bottom: 12, marginTop: 20, display: 'flex', alignItems: 'center', gap: 14, padding: '12px 16px', background: 'var(--surface)', border: '1.5px solid var(--line)', borderRadius: 14, boxShadow: 'var(--shadow-btn)' }}>
        <Button variant="primary" loading={busy} disabled={!dirty} onClick={save}>Spara</Button>
        <span style={{ fontSize: 13, color: dirty ? 'var(--amber-fg)' : 'var(--ink-faint)', fontWeight: dirty ? 600 : 400 }}>
          {dirty ? 'Du har osparade ändringar' : 'Allt är sparat'}
        </span>
      </div>
    </div>
  )
}
