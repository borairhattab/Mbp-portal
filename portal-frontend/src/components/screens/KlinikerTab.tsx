import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { BarcodeScannerModal } from '../ui/BarcodeScannerModal'
import { clinicsApi, type ClinicDetails, type ClinicInfo, type ClinicUser } from '../../lib/api'
import type { Order, PortalUser } from '../../types'
import { noClinicLabel } from '../../lib/brands'
import { buildReportXlsx, fmtKr, reportFileName } from '../../lib/clinicReport'
import { BUSINESSES, businessLabel } from '../../lib/businesses'
import { currentMonth, downloadBytes, monthLabel, shiftMonth, XLSX_MIME } from '../../lib/invoicing'

const inp: React.CSSProperties = {
  boxSizing: 'border-box', padding: '10px 12px', fontSize: 14, fontFamily: 'inherit', color: 'var(--ink)',
  background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 10, minWidth: 0,
}
const CLINIC_URL = 'https://minablodprover.se/klinik/'
const ACTIONS: Record<string, string> = {
  LOGIN: 'Inloggning', LOGIN_FAILED: 'Misslyckad inloggning', LOGOUT: 'Utloggning', PATIENT_VIEW: 'Öppnade patient', HD_SENT: 'Skickade hälsodeklaration',
  SAMPLED: 'Registrerade provtagning', KIT_RESERVED: 'Sparade provkit i förväg', KIT_UNRESERVED: 'Tog bort förvalt provkit', UNDO: 'Ångrade registrering', PASSWORD_CHANGED: 'Bytte lösenord', TOTP_ENROLLED: 'Aktiverade authenticator',
  KITS_ASSIGNED: 'Tilldelade kit', KIT_RECALLED: 'Tog tillbaka kit', USER_CREATED: 'Skapade användare', PASSWORD_RESET: 'Återställde lösenord',
  USER_ENABLED: 'Aktiverade användare', CLINIC_UPDATED: 'Ändrade klinikuppgifter', CLINIC_ENABLED: 'Aktiverade kliniken', CLINIC_DISABLED: 'Avaktiverade kliniken', CLINIC_DELETED: 'Raderade kliniken', USER_DELETED: 'Raderade användare', MOBILE_CHANGED: 'Bytte mobilnummer', CLINIC_CREATED: 'Skapade kliniken', USER_DISABLED: 'Stängde av användare', DEVIATION_REPORTED: 'Rapporterade avvikelse', BOOKING_SET: 'Satte bokad tid', BOOKING_CLEARED: 'Tog bort bokad tid',
  AGREEMENT_SENT: 'Skickade avtal', AGREEMENT_WITHDRAWN: 'Återkallade avtal', AGREEMENT_CODE_SENT: 'Begärde SMS-kod för avtal', AGREEMENT_CODE_FAILED: 'Felaktig kod vid avtal', AGREEMENT_SIGNED: 'Signerade avtal',
  AGREEMENT_SMS_SENT: 'SMS om avtal skickat', AGREEMENT_SMS_FAILED: 'SMS om avtal misslyckades', AGREEMENT_MAIL_SENT: 'Mejl om avtal skickat', AGREEMENT_MAIL_FAILED: 'Mejl om avtal misslyckades',
  AGREEMENT_REMINDER_SENT: 'Påminnelse om avtal', AGREEMENT_LINK_OPENED: 'Öppnade avtalslänken', AGREEMENT_VIEWED: 'Läste avtalet (visades)', AGREEMENT_READ_TO_END: 'Läste avtalet till slutet',
  AGREEMENT_PRINTED: 'Skrev ut avtalet', AGREEMENT_CODE_SMS_FAILED: 'SMS-kod för avtal kunde inte skickas', AGREEMENT_CODE_RATE_LIMITED: 'För många SMS-koder för avtal', AGREEMENT_CODE_EXPIRED: 'Utgången kod vid avtal',
  AGREEMENT_CODE_LOCKED: 'Spärrad kod vid avtal', AGREEMENT_SIGN_REJECTED: 'Avtal kunde inte signeras', AGREEMENT_DENIED: 'Nekades signera avtal', AGREEMENT_COPY_MAILED: 'Signerad avtalskopia mejlad',
  AGREEMENT_COPY_FAILED: 'Signerad avtalskopia kunde inte mejlas', AGREEMENT_STAFF_VIEWED: 'Personal öppnade avtalet', AGREEMENT_TEMPLATE_SAVED: 'Sparade avtalsmall',
}
const when = (s: string) => s.slice(0, 16).replace('T', ' ')

const COUNTRY: Record<string, string> = { SE: 'Sverige', NO: 'Norge', DK: 'Danmark' }
const TYPE: Record<string, string> = { own: 'Egen klinik', partner: 'Partnerklinik' }
const SELECTED_KEY = 'mbp-klinik-vald'
const lbl: React.CSSProperties = { display: 'flex', flexDirection: 'column', gap: 4, fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)' }
const th: React.CSSProperties = { textAlign: 'left', fontSize: 12, fontWeight: 700, color: 'var(--ink-soft)', padding: '6px 10px 6px 0', borderBottom: '1px solid var(--line)' }
const td: React.CSSProperties = { fontSize: 13.5, padding: '8px 10px 8px 0', borderBottom: '1px solid var(--line)', verticalAlign: 'top' }
const badge = (text: string, bad = false): React.ReactElement => (
  <span style={{ fontSize: 11.5, fontWeight: 700, padding: '2px 8px', borderRadius: 99, background: bad ? 'var(--amber-bg, #FFF1D6)' : 'var(--green-bg)', color: bad ? '#8A5A00' : '#155C39', whiteSpace: 'nowrap' }}>{text}</span>
)

/** Inställningar > Kliniker: överst ett kort för att administrera kliniker och användare, sedan en rullista där man väljer
 *  klinik och får just den klinikens uppgifter, provkit, fakturaunderlag, användare och logg. */
export function KlinikerTab({ currentUser, flash }: { currentUser: PortalUser; flash: (m: string) => void }) {
  const qc = useQueryClient()
  const { data, isLoading, error } = useQuery({ queryKey: ['clinics'], queryFn: clinicsApi.list })
  const clinics = [...(data?.clinics ?? [])].sort((a, b) => Number(b.active) - Number(a.active) || a.id - b.id)
  const [picked, setPicked] = useState<number | null>(() => { const v = Number(localStorage.getItem(SELECTED_KEY)); return v > 0 ? v : null })
  const clinic = clinics.find(c => c.id === picked) ?? clinics[0]
  const choose = (id: number) => { setPicked(id); try { localStorage.setItem(SELECTED_KEY, String(id)) } catch { /* privat läge */ } }
  const isOwner = currentUser.role === 'agare'
  const refresh = () => qc.invalidateQueries({ queryKey: ['clinics'] })
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 20 }}>
      <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, margin: 0, maxWidth: 760 }}>
        Klinikportalen är en egen, begränsad yta där sjuksköterskan registrerar provtagningar:{' '}
        <a href={CLINIC_URL} target="_blank" rel="noopener noreferrer" style={{ color: 'var(--teal-700)', fontWeight: 600 }}>{CLINIC_URL}</a>.
        Kliniken ser bara patienter som valt kliniken, och bara provkit ni tilldelat den.
      </p>
      {isLoading && <div style={{ color: 'var(--ink-faint)', fontSize: 13.5 }}>Läser in…</div>}
      {error && <div style={{ color: 'var(--red-fg, #B4362F)', fontSize: 13.5 }}>Kunde inte hämta klinikerna.</div>}
      {isOwner && clinics.length > 0 && <OverviewCard clinics={clinics} flash={flash} onOpen={choose} onCreated={id => { choose(id); refresh() }} />}
      {clinics.length > 0 && (
        <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
          <label htmlFor="klinik-val" style={{ fontWeight: 700, fontSize: 14 }}>Välj klinik</label>
          <select id="klinik-val" value={clinic?.id ?? ''} onChange={e => choose(Number(e.target.value))} style={{ ...inp, minWidth: 280, fontWeight: 600 }}>
            {clinics.map(c => <option key={c.id} value={c.id}>{c.name} ({COUNTRY[c.country] ?? c.country}){c.active ? '' : ' – avaktiverad'}</option>)}
          </select>
        </div>
      )}
      {clinic && <ClinicBlock key={clinic.id} clinic={clinic} currentUser={currentUser} flash={flash} onGone={() => { setPicked(null); refresh() }} />}
    </div>
  )
}

/** Överblick över alla kliniker och alla användare, plus "Ny klinik". Klick på en rad öppnar kliniken i rullistan nedanför. */
function OverviewCard({ clinics, flash, onOpen, onCreated }: { clinics: ClinicInfo[]; flash: (m: string) => void; onOpen: (id: number) => void; onCreated: (id: number) => void }) {
  const [expanded, setExpanded] = useState(false) // infälld som standard
  const [adding, setAdding] = useState(false)
  const users = clinics.flatMap(c => c.users.map(u => ({ u, c })))
  const open = (id: number) => { onOpen(id); document.getElementById('klinik-val')?.scrollIntoView({ behavior: 'smooth', block: 'center' }) }
  return (
    <Card>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
        <button type="button" onClick={() => setExpanded(!expanded)} aria-expanded={expanded} aria-controls="klinik-admin-innehall"
          style={{ all: 'unset', cursor: 'pointer', display: 'flex', alignItems: 'center', gap: 10, flex: '1 1 auto', minWidth: 0 }}>
          <span aria-hidden="true" style={{ display: 'inline-block', transition: 'transform .15s', transform: expanded ? 'rotate(90deg)' : 'none', fontSize: 14, color: 'var(--ink-soft)' }}>▶</span>
          <h2 style={{ margin: 0 }}>Administrera kliniker och användare</h2>
          <span style={{ fontSize: 13, color: 'var(--ink-soft)' }}>{clinics.length} {clinics.length === 1 ? 'klinik' : 'kliniker'} · {users.length} {users.length === 1 ? 'användare' : 'användare'}</span>
        </button>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <a href="/klinik/" target="_blank" rel="noopener" style={{ fontSize: 13.5, fontWeight: 600, color: 'var(--ink)', textDecoration: 'underline' }}>Öppna klinikportalen</a>
          {expanded && <Button variant={adding ? 'secondary' : 'primary'} onClick={() => setAdding(!adding)}>{adding ? 'Stäng' : '+ Ny klinik'}</Button>}
        </div>
      </div>
      {expanded && <div id="klinik-admin-innehall" style={{ marginTop: 10 }}>
      <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', marginBottom: 14, maxWidth: 700 }}>
        Alla kliniker och användare på ett ställe. Välj en klinik för att ändra dess uppgifter, tilldela provkit, se fakturaunderlag och hantera dess användare.
      </div>
      {adding && <NewClinicForm flash={flash} onCreated={id => { setAdding(false); onCreated(id) }} />}
      <div style={{ overflowX: 'auto' }}>
        <table style={{ width: '100%', borderCollapse: 'collapse', minWidth: 560 }}>
          <thead><tr><th style={th}>Klinik</th><th style={th}>Land</th><th style={th}>Verksamheter</th><th style={th}>Status</th><th style={th}>Användare</th><th style={th}>Provkit</th><th style={th} /></tr></thead>
          <tbody>
            {clinics.map(c => (
              <tr key={c.id}>
                <td style={{ ...td, fontWeight: 700 }}>{c.name}<div style={{ fontWeight: 400, fontSize: 12.5, color: 'var(--ink-soft)' }}>{TYPE[c.type] ?? c.type}</div></td>
                <td style={td}>{COUNTRY[c.country] ?? c.country}</td>
                <td style={td}>{(c.services ?? []).length ? c.services.map(businessLabel).join(', ') : <span style={{ color: '#B4362F' }}>ingen</span>}</td>
                <td style={td}>{c.active ? badge('Aktiv') : badge('Avaktiverad', true)}</td>
                <td style={td}>{c.users.length}</td>
                <td style={td}>{c.kits.filter(k => k.status === 'assigned').length} lediga{c.kits.some(k => k.status === 'used') ? ` · ${c.kits.filter(k => k.status === 'used').length} använda` : ''}</td>
                <td style={{ ...td, textAlign: 'right' }}><Button variant="secondary" size="sm" onClick={() => open(c.id)}>Öppna</Button></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <h3 style={{ margin: '18px 0 6px', fontSize: 15 }}>Alla användare</h3>
      {users.length === 0
        ? <div style={{ fontSize: 13.5, color: 'var(--ink-faint)' }}>Inga användare ännu. Välj en klinik och lägg till användare där.</div>
        : (
          <div style={{ overflowX: 'auto' }}>
            <table style={{ width: '100%', borderCollapse: 'collapse', minWidth: 560 }}>
              <thead><tr><th style={th}>Användare</th><th style={th}>Klinik</th><th style={th}>Mobil</th><th style={th}>Status</th><th style={th}>Senast inne</th><th style={th} /></tr></thead>
              <tbody>
                {users.map(({ u, c }) => (
                  <tr key={u.id}>
                    <td style={{ ...td, fontWeight: 700 }}>{u.name}<div style={{ fontWeight: 400, fontSize: 12.5, color: u.title ? 'var(--ink-soft)' : '#B4362F' }}>{u.title || 'titel saknas'}</div><div className="mono" style={{ fontWeight: 400, fontSize: 12.5, color: 'var(--ink-soft)' }}>{u.username}</div></td>
                    <td style={td}>{c.name}</td>
                    <td style={td}>{u.mobile || <span style={{ color: '#B4362F' }}>saknas</span>}</td>
                    <td style={td}>{u.status === 'inactive' ? badge('Avstängd', true) : u.locked ? badge('Låst', true) : badge('Aktiv')}{u.totp ? ' ' : ''}{u.totp && <span style={{ fontSize: 12, color: 'var(--ink-soft)' }}> authenticator</span>}</td>
                    <td style={td}>{u.lastLoginAt ? when(u.lastLoginAt) : 'aldrig'}</td>
                    <td style={{ ...td, textAlign: 'right' }}><Button variant="secondary" size="sm" onClick={() => open(c.id)}>Öppna</Button></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>}
    </Card>
  )
}

function NewClinicForm({ flash, onCreated }: { flash: (m: string) => void; onCreated: (id: number) => void }) {
  const [f, setF] = useState<ClinicDetails>({ name: '', country: 'SE', type: 'partner', address: '', phone: '', email: '', notes: '', services: ['niptonline_se'] })
  const [busy, setBusy] = useState(false)
  const set = <K extends keyof ClinicDetails>(k: K, v: ClinicDetails[K]) => setF(p => ({ ...p, [k]: v }))
  const create = async () => {
    setBusy(true)
    try { const r = await clinicsApi.create(f); flash(`Kliniken "${r.name}" skapades. Lägg nu till provkit och användare.`); onCreated(r.id) }
    catch (e) { flash((e as Error).message) } finally { setBusy(false) }
  }
  return (
    <div style={{ background: 'var(--surface-2, #F6F4EE)', borderRadius: 12, padding: 14, marginBottom: 16, display: 'flex', flexDirection: 'column', gap: 10 }}>
      <strong>Ny klinik</strong>
      <ClinicFields f={f} set={set} />
      <div><Button onClick={create} disabled={busy || !f.name.trim()}>{busy ? 'Skapar…' : 'Skapa klinik'}</Button></div>
    </div>
  )
}

function ClinicFields({ f, set }: { f: ClinicDetails; set: <K extends keyof ClinicDetails>(k: K, v: ClinicDetails[K]) => void }) {
  return (
    <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
      <label style={{ ...lbl, flex: '2 1 260px' }}>Klinikens namn<input style={inp} value={f.name} onChange={e => set('name', e.target.value)} maxLength={160} /></label>
      <label style={lbl}>Land
        <select style={inp} value={f.country} onChange={e => set('country', e.target.value)}>{Object.entries(COUNTRY).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
      <label style={lbl}>Typ
        <select style={inp} value={f.type} onChange={e => set('type', e.target.value as 'own' | 'partner')}><option value="partner">Partnerklinik</option><option value="own">Egen klinik</option></select></label>
      <label style={{ ...lbl, flex: '2 1 300px' }}>Adress<input style={inp} value={f.address} onChange={e => set('address', e.target.value)} maxLength={255} placeholder="Gata, postnummer, ort" /></label>
      <label style={lbl}>Telefon<input style={{ ...inp, width: 170 }} value={f.phone} onChange={e => set('phone', e.target.value)} inputMode="tel" placeholder="+46 …" /></label>
      <label style={{ ...lbl, flex: '1 1 220px' }}>E-post<input style={inp} value={f.email} onChange={e => set('email', e.target.value)} inputMode="email" autoCapitalize="none" /></label>
      <fieldset style={{ flex: '1 1 100%', border: '1px solid var(--line)', borderRadius: 10, margin: 0, padding: '8px 12px 10px' }}>
        <legend style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', padding: '0 6px' }}>Samarbetet gäller (styr vilka verksamheter kliniken får rapportera avvikelser för)</legend>
        <div style={{ display: 'flex', gap: 18, flexWrap: 'wrap' }}>
          {BUSINESSES.map(b => (
            <label key={b.key} style={{ display: 'flex', alignItems: 'center', gap: 7, fontSize: 14, fontWeight: 500 }}>
              <input type="checkbox" checked={f.services.includes(b.key)} onChange={e => set('services', e.target.checked ? [...f.services, b.key] : f.services.filter(k => k !== b.key))} />
              {b.label}
            </label>
          ))}
        </div>
        {f.services.length === 0 && <div style={{ fontSize: 12.5, color: '#B4362F', marginTop: 6 }}>Ingen verksamhet vald: kliniken kan inte rapportera avvikelser.</div>}
      </fieldset>
      <label style={{ ...lbl, flex: '1 1 100%' }}>Anteckning (intern)<input style={inp} value={f.notes} onChange={e => set('notes', e.target.value)} maxLength={500} placeholder="T.ex. kontaktperson, öppettider" /></label>
    </div>
  )
}

/** Klinikens uppgifter: ändra, avaktivera/aktivera och (om den aldrig använts) radera. */
function DetailsCard({ clinic, flash, onGone }: { clinic: ClinicInfo; flash: (m: string) => void; onGone: () => void }) {
  const qc = useQueryClient()
  const refresh = () => qc.invalidateQueries({ queryKey: ['clinics'] })
  const initial: ClinicDetails = { name: clinic.name, country: clinic.country, type: clinic.type, address: clinic.address, phone: clinic.phone, email: clinic.email, notes: clinic.notes, services: clinic.services ?? [] }
  const [f, setF] = useState<ClinicDetails>(initial)
  const [busy, setBusy] = useState(false)
  const set = <K extends keyof ClinicDetails>(k: K, v: ClinicDetails[K]) => setF(p => ({ ...p, [k]: v }))
  const dirty = JSON.stringify(f) !== JSON.stringify(initial)
  const run = async (fn: () => Promise<unknown>, done: string, after?: () => void) => {
    setBusy(true)
    try { await fn(); flash(done); refresh(); after?.() } catch (e) { flash((e as Error).message) } finally { setBusy(false) }
  }
  const save = () => run(() => clinicsApi.update(clinic.id, f), 'Klinikens uppgifter sparades')
  const toggle = () => {
    if (clinic.active && !window.confirm(`Avaktivera ${clinic.name}? Användarna kan inte logga in och kliniken kan inte väljas på nya ordrar. Historik och fakturaunderlag finns kvar, och du kan aktivera den igen.`)) return
    return run(() => clinicsApi.setActive(clinic.id, !clinic.active), clinic.active ? 'Kliniken är avaktiverad' : 'Kliniken är aktiverad')
  }
  const remove = () => {
    if (!window.confirm(`Radera ${clinic.name} för alltid? Kliniken och dess ${clinic.users.length} användare tas bort. Det går inte att ångra.`)) return
    return run(() => clinicsApi.remove(clinic.id), 'Kliniken är raderad', onGone)
  }
  return (
    <Card>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
        <h2 style={{ margin: 0 }}>Uppgifter {clinic.active ? badge('Aktiv') : badge('Avaktiverad', true)}</h2>
      </div>
      <ClinicFields f={f} set={set} />
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', marginTop: 14 }}>
        <Button onClick={save} disabled={busy || !dirty || !f.name.trim()}>Spara ändringar</Button>
        <Button variant="secondary" onClick={toggle} disabled={busy}>{clinic.active ? 'Avaktivera kliniken' : 'Aktivera kliniken'}</Button>
        {clinic.deletable
          ? <Button variant="secondary" onClick={remove} disabled={busy} style={{ color: '#B4362F' }}>Radera kliniken</Button>
          : <span style={{ fontSize: 12.5, color: 'var(--ink-faint)', alignSelf: 'center' }}>Kan inte raderas: kliniken har använts (provkit, ordrar eller inloggningar). Avaktivera den i stället.</span>}
      </div>
    </Card>
  )
}

function ClinicBlock({ clinic, currentUser, flash, onGone }: { clinic: ClinicInfo; currentUser: PortalUser; flash: (m: string) => void; onGone: () => void }) {
  return (
    <>
      <h2 style={{ margin: '4px 0 0' }}>{clinic.name}</h2>
      {currentUser.role === 'agare' && <DetailsCard clinic={clinic} flash={flash} onGone={onGone} />}
      <KitsCard clinic={clinic} flash={flash} />
      <ReportCard clinic={clinic} flash={flash} />
      {currentUser.role === 'agare' && <UsersCard clinic={clinic} flash={flash} />}
      <AuditCard clinic={clinic} />
    </>
  )
}

/** Fakturaunderlag per månad: antal genomförda provtagningar hos kliniken, som Excel utan personuppgifter. */
function ReportCard({ clinic, flash }: { clinic: ClinicInfo; flash: (m: string) => void }) {
  const [month, setMonth] = useState(() => shiftMonth(currentMonth(), -1))
  const { data, isLoading, error } = useQuery({ queryKey: ['clinic-report', clinic.id, month], queryFn: () => clinicsApi.report(clinic.id, month) })
  const download = () => {
    if (!data) return
    downloadBytes(reportFileName(clinic.name, month), buildReportXlsx(data), XLSX_MIME)
    flash('Fakturaunderlaget laddades ner')
  }
  return (
    <Card>
      <h2 style={{ marginBottom: 4 }}>Fakturaunderlag</h2>
      <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', marginBottom: 14 }}>
        Genomförda provtagningar per månad med land och ersättning enligt Bilaga A, även om patienten senare får pengarna tillbaka. Ångrade registreringar ingår inte. Samma rapport kan kliniken själv hämta i klinikportalen.
      </div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
        <Button variant="secondary" onClick={() => setMonth(shiftMonth(month, -1))} aria-label="Föregående månad">‹</Button>
        <strong style={{ minWidth: 130, textAlign: 'center' }}>{monthLabel(month)}</strong>
        <Button variant="secondary" onClick={() => setMonth(shiftMonth(month, 1))} disabled={month >= currentMonth()} aria-label="Nästa månad">›</Button>
        <span style={{ fontSize: 14 }}>
          {isLoading ? 'Räknar…' : error ? 'Kunde inte hämta underlaget.' : <><strong>{data?.count ?? 0}</strong> provtagningar · <strong>{fmtKr(data?.total ?? 0)}</strong> exkl. moms</>}
        </span>
        <Button onClick={download} disabled={!data || data.count === 0}>Ladda ner Excel</Button>
      </div>
    </Card>
  )
}

function KitsCard({ clinic, flash }: { clinic: ClinicInfo; flash: (m: string) => void }) {
  const qc = useQueryClient()
  const [text, setText] = useState('')
  const [scan, setScan] = useState(false)
  const [busy, setBusy] = useState(false)
  const [rejected, setRejected] = useState<{ id: string; reason: string }[]>([])
  const refresh = () => qc.invalidateQueries({ queryKey: ['clinics'] })
  const stock = clinic.kits.filter(k => k.status === 'assigned')
  const used = clinic.kits.filter(k => k.status === 'used')
  const ids = text.split(/[\s,;]+/).filter(Boolean)

  const add = async () => {
    setBusy(true); setRejected([])
    try {
      const r = await clinicsApi.addKits(clinic.id, ids)
      setRejected(r.rejected)
      setText(r.rejected.map(x => x.id).join('\n'))
      flash(r.added.length ? `${r.added.length} kit tilldelade ${clinic.name}${r.rejected.length ? `, ${r.rejected.length} avvisade` : ''}` : 'Inga kit tilldelades')
      refresh()
    } catch (e) { flash((e as Error).message) } finally { setBusy(false) }
  }
  /** Skannat kit tilldelas direkt. Avvisas det (t.ex. fel siffra) hamnar koden i rutan så att den kan rättas och tilldelas manuellt. */
  const addScanned = async (code: string) => {
    setBusy(true)
    try {
      const r = await clinicsApi.addKits(clinic.id, [code])
      if (r.added.length) { flash(`${code} tilldelat ${clinic.name}`); refresh() }
      if (r.rejected.length) {
        setRejected(r.rejected)
        setText(t => (t.trim() ? t.trim() + '\n' : '') + r.rejected.map(x => x.id).join('\n'))
        flash(`${code} avvisades. Rätta koden i rutan och tilldela igen`)
      }
    } catch (e) {
      setText(t => (t.trim() ? t.trim() + '\n' : '') + code)
      flash((e as Error).message)
    } finally { setBusy(false) }
  }
  const recall = async (kitId: string) => {
    if (!window.confirm(`Ta tillbaka ${kitId} från kliniken? Det går bara för oanvända kit.`)) return
    try { await clinicsApi.recallKit(clinic.id, kitId); flash(`${kitId} återtaget`); refresh() } catch (e) { flash((e as Error).message) }
  }
  const onScan = (code: string) => { setScan(false); void addScanned(code) }

  return (
    <Card>
      <h2 style={{ marginBottom: 4 }}>Provkit hos kliniken</h2>
      <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', marginBottom: 14 }}>{stock.length} i lager, {used.length} använda. Sjuksköterskan kan bara välja bland kit i lager.</div>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 10, maxWidth: 520 }}>
        <textarea style={{ ...inp, minHeight: 90, fontFamily: "'Spline Sans Mono', monospace" }} aria-label="Provkit-ID att tilldela" placeholder={'Skriv in provkit-ID, ett per rad. Skannade kit tilldelas direkt'} value={text} onChange={e => setText(e.target.value)} />
        <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
          <Button variant="secondary" icon="camera" onClick={() => setScan(true)}>Skanna med kameran</Button>
          <Button variant="primary" disabled={busy || ids.length === 0} onClick={add}>{busy ? 'Tilldelar…' : `Tilldela ${ids.length || ''} kit`.trim()}</Button>
        </div>
        {rejected.length > 0 && (
          <div role="alert" style={{ background: '#FBF0DC', color: '#7A520C', borderRadius: 10, padding: '10px 12px', fontSize: 13 }}>
            Avvisade (finns kvar i rutan):{' '}{rejected.map(r => `${r.id} (${r.reason})`).join(', ')}
          </div>
        )}
      </div>
      {clinic.kits.length > 0 && (
        <div style={{ marginTop: 16, display: 'flex', flexWrap: 'wrap', gap: 8 }}>
          {clinic.kits.map(k => (
            <span key={k.kitId} className="mono" style={{ display: 'inline-flex', alignItems: 'center', gap: 8, padding: '5px 10px', borderRadius: 999, fontSize: 12.5, fontWeight: 600,
              background: k.status === 'used' ? 'var(--slate-bg)' : 'var(--teal-50)', color: k.status === 'used' ? 'var(--slate-fg)' : 'var(--teal-700)' }}>
              {k.kitId}{k.status === 'used' ? ' · använt' : ''}
              {k.status === 'assigned' && <button onClick={() => recall(k.kitId)} aria-label={`Ta tillbaka ${k.kitId}`} title="Ta tillbaka" style={{ border: 'none', background: 'none', cursor: 'pointer', color: 'inherit', padding: 0, fontSize: 14, lineHeight: 1 }}>×</button>}
            </span>
          ))}
        </div>
      )}
      <BarcodeScannerModal open={scan} onClose={() => setScan(false)} onResult={onScan} />
    </Card>
  )
}

function UsersCard({ clinic, flash }: { clinic: ClinicInfo; flash: (m: string) => void }) {
  const qc = useQueryClient()
  const refresh = () => qc.invalidateQueries({ queryKey: ['clinics'] })
  const [username, setUsername] = useState(''); const [name, setName] = useState(''); const [title, setTitle] = useState(''); const [mobile, setMobile] = useState('')
  const [pw, setPw] = useState('')
  const [secret, setSecret] = useState<{ username: string; password: string | null } | null>(null)
  const [busy, setBusy] = useState(false)

  const create = async () => {
    setBusy(true)
    try { const r = await clinicsApi.createUser(clinic.id, { username, name, title, mobile, password: pw.trim() || undefined }); setSecret({ username: r.username, password: r.password }); setUsername(''); setName(''); setTitle(''); setMobile(''); setPw(''); refresh() }
    catch (e) { flash((e as Error).message) } finally { setBusy(false) }
  }
  const reset = async (u: ClinicUser) => {
    const own = window.prompt(`Återställa lösenordet för ${u.username}? Hen måste välja ett nytt vid nästa inloggning.\n\nSkriv ett eget tillfälligt lösenord (minst 8 tecken), eller lämna tomt för ett slumpat. Tryck Avbryt för att inte återställa.`, '')
    if (own === null) return
    try { const r = await clinicsApi.resetPw(u.id, own.trim() || undefined); setSecret(r); refresh() } catch (e) { flash((e as Error).message) }
  }
  const changeTitle = async (u: ClinicUser) => {
    const t = window.prompt(`Titel för ${u.name} (t.ex. Sjuksköterska):`, u.title || '')
    if (!t || !t.trim()) return
    try { await clinicsApi.setTitle(u.id, t.trim()); flash('Titeln är uppdaterad'); refresh() } catch (e) { flash((e as Error).message) }
  }
  const changeMobile = async (u: ClinicUser) => {
    const m = window.prompt(`Nytt mobilnummer för ${u.username} (med landskod, t.ex. +46…):`, u.mobile || '')
    if (!m || !m.trim()) return
    try { await clinicsApi.setMobile(u.id, m.trim()); flash('Mobilnumret är uppdaterat'); refresh() } catch (e) { flash((e as Error).message) }
  }
  const removeUser = async (u: ClinicUser) => {
    if (!window.confirm(`Radera ${u.username} för alltid? Det går inte att ångra.`)) return
    try { await clinicsApi.removeUser(u.id); flash('Användaren är raderad'); refresh() } catch (e) { flash((e as Error).message) }
  }
  const toggle = async (u: ClinicUser) => {
    try { await clinicsApi.setStatus(u.id, u.status === 'active' ? 'inactive' : 'active'); refresh() } catch (e) { flash((e as Error).message) }
  }

  return (
    <Card>
      <h2 style={{ marginBottom: 4 }}>Användare</h2>
      <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', marginBottom: 14, maxWidth: 680 }}>
        Varje användare hör till exakt en klinik. De loggar in med lösenord och en kod (SMS till mobilen eller authenticator-app) och väljer ett eget lösenord första gången.
      </div>
      {secret && (
        <div role="status" style={{ background: 'var(--green-bg)', color: '#155C39', borderRadius: 12, padding: '12px 14px', marginBottom: 14, fontSize: 14 }}>
          {secret.password
            ? <><strong>Tillfälligt lösenord för {secret.username}:</strong> <span className="mono" style={{ fontWeight: 700, userSelect: 'all' }}>{secret.password}</span>
              <div style={{ fontSize: 12.5, marginTop: 4 }}>Visas bara nu. Skicka det på ett säkert sätt (inte i vanligt mejl tillsammans med användarnamnet). Hen byter det vid första inloggningen.</div></>
            : <><strong>Lösenordet för {secret.username} är satt till det du skrev.</strong>
              <div style={{ fontSize: 12.5, marginTop: 4 }}>Det visas inte igen. Hen byter det vid första inloggningen.</div></>}
          <Button variant="secondary" size="sm" onClick={() => setSecret(null)} style={{ marginTop: 8 }}>Dölj</Button>
        </div>
      )}
      {clinic.users.length === 0 && <div style={{ fontSize: 13.5, color: 'var(--ink-faint)', marginBottom: 12 }}>Inga användare ännu.</div>}
      {clinic.users.map(u => (
        <div key={u.id} style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', padding: '10px 0', borderTop: '1px solid var(--line)' }}>
          <div style={{ minWidth: 0 }}>
            <div style={{ fontWeight: 700 }}>{u.name}{u.title ? <span style={{ fontWeight: 500, color: 'var(--ink-soft)' }}>, {u.title}</span> : <span style={{ fontWeight: 500, color: '#B4362F', fontSize: 12.5 }}> · titel saknas</span>} <span className="mono" style={{ fontWeight: 500, color: 'var(--ink-soft)', fontSize: 12.5 }}>({u.username})</span></div>
            <div style={{ fontSize: 12.5, color: 'var(--ink-soft)' }}>
              {u.status === 'inactive' ? 'Avstängd · ' : ''}{u.locked ? 'Låst efter felförsök · ' : ''}{u.mustChange ? 'Har inte valt eget lösenord · ' : ''}
              {u.mobile || 'inget mobilnummer'} · {u.totp ? 'authenticator aktiv' : 'SMS-kod'}{u.lastLoginAt ? ` · senast inne ${when(u.lastLoginAt)}` : ' · aldrig inloggad'}
            </div>
          </div>
          <div style={{ display: 'flex', gap: 8 }}>
            <Button variant="secondary" size="sm" onClick={() => changeTitle(u)}>Ändra titel</Button>
            <Button variant="secondary" size="sm" onClick={() => changeMobile(u)}>Ändra mobil</Button>
            <Button variant="secondary" size="sm" onClick={() => reset(u)}>Återställ lösenord</Button>
            <Button variant="secondary" size="sm" onClick={() => toggle(u)}>{u.status === 'active' ? 'Stäng av' : 'Aktivera'}</Button>
            {u.deletable && <Button variant="secondary" size="sm" onClick={() => removeUser(u)} style={{ color: '#B4362F' }}>Radera</Button>}
          </div>
        </div>
      ))}
      <div style={{ borderTop: '1px solid var(--line)', marginTop: 8, paddingTop: 14, display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'flex-end' }}>
        <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)' }}>Användarnamn
          <input style={{ ...inp, width: 150 }} value={username} onChange={e => setUsername(e.target.value.toLowerCase())} autoCapitalize="none" /></label>
        <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)' }}>Namn
          <input style={{ ...inp, width: 170 }} value={name} onChange={e => setName(e.target.value)} /></label>
        <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)' }}>Titel (krävs)
          <input style={{ ...inp, width: 170 }} value={title} onChange={e => setTitle(e.target.value)} placeholder="Sjuksköterska" maxLength={80} /></label>
        <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)' }}>Mobil (krävs, SMS-kod)
          <input style={{ ...inp, width: 170 }} value={mobile} onChange={e => setMobile(e.target.value)} placeholder="+46…" inputMode="tel" /></label>
        <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)' }}>Eget tillfälligt lösenord (valfritt)
          <input style={{ ...inp, width: 190 }} value={pw} onChange={e => setPw(e.target.value)} placeholder="tomt = slumpat" autoComplete="off" /></label>
        <Button variant="primary" disabled={busy || !username || !name || !title.trim() || !mobile.trim()} onClick={create}>Skapa användare</Button>
      </div>
    </Card>
  )
}

function AuditCard({ clinic }: { clinic: ClinicInfo }) {
  const [open, setOpen] = useState(false)
  const { data } = useQuery({ queryKey: ['clinicAudit', clinic.id], queryFn: () => clinicsApi.audit(clinic.id), enabled: open })
  return (
    <Card>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
        <h2 style={{ margin: 0 }}>Klinikens aktivitet</h2>
        <Button variant="secondary" size="sm" onClick={() => setOpen(o => !o)}>{open ? 'Dölj' : 'Visa senaste 200'}</Button>
      </div>
      {open && (
        <div style={{ marginTop: 12, fontSize: 13 }}>
          {(data?.events ?? []).map(e => (
            <div key={e.id} style={{ display: 'flex', gap: 10, padding: '6px 0', borderTop: '1px solid var(--line)', flexWrap: 'wrap' }}>
              <span className="mono" style={{ color: 'var(--ink-soft)', fontSize: 12 }}>{when(e.created_at)}</span>
              <span style={{ fontWeight: 600 }}>{e.actor || '–'}</span>
              <span>{ACTIONS[e.action] ?? e.action}{e.order_id ? ` · order ${e.order_id}` : ''}{e.detail ? ` · ${e.detail}` : ''}</span>
            </div>
          ))}
          {data && data.events.length === 0 && <div style={{ color: 'var(--ink-faint)' }}>Ingen aktivitet ännu.</div>}
        </div>
      )}
    </Card>
  )
}

/** Vad patienten valde i kassan: klinik, hur provet tas och om hen vill ha hjälp med tidbokning (med egna önskemål). */
function PatientChoice({ order }: { order: Order }) {
  const c = order.noClinic
  const label = noClinicLabel(order)
  const how = c?.mode === 'other' ? 'Annan klinik i Sverige. Provkit skickas hem, patienten tar det med till kliniken.'
    : c?.mode === 'clinic' ? 'Provtagning på kliniken, inget kit hem.' : ''
  return (
    <div style={{ background: 'var(--surface-2)', borderRadius: 12, padding: '12px 14px', margin: '10px 0 14px' }}>
      <div style={{ fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)', marginBottom: 3 }}>Patientens val i kassan</div>
      <div style={{ fontSize: 15, fontWeight: 700 }}>{label || 'Inget klinikval sparat på ordern'}</div>
      {how && <div style={{ fontSize: 13, color: 'var(--ink-soft)', marginTop: 2 }}>{how}</div>}
      {c?.bookingHelp && order.clinicBookedAt && (
        <div style={{ marginTop: 10, fontSize: 13.5, padding: '9px 12px', borderRadius: 10, background: 'var(--green-bg)', color: 'var(--green-fg)', lineHeight: 1.5 }}>
          <b>Hjälp med bokning: tid bokad {bookedText(order.clinicBookedAt)}.</b>
        </div>
      )}
      {c?.bookingHelp && !order.clinicBookedAt && (
        <div style={{ marginTop: 10, fontSize: 13.5, padding: '9px 12px', borderRadius: 10, background: 'var(--amber-bg)', color: 'var(--amber-fg)', lineHeight: 1.5 }}>
          <b>Patienten vill ha hjälp med tidbokning{label ? ` hos ${label}` : ''}.</b>
          {c.bookingWishes && <div style={{ marginTop: 3, whiteSpace: 'pre-wrap' }}>Önskemål: {c.bookingWishes}</div>}
        </div>
      )}
    </div>
  )
}

/** Klinikval på en norsk order (patientens val i kassan sätter det automatiskt när kassan är byggd). Syns bara i personalportalen. */
export function OrderClinicCard({ order }: { order: Order }) {
  const qc = useQueryClient()
  const { data } = useQuery({ queryKey: ['clinics'], queryFn: clinicsApi.list, staleTime: 60_000 })
  const current = order.clinicId ?? 0
  const [value, setValue] = useState<number>(current)
  const [msg, setMsg] = useState(''); const [busy, setBusy] = useState(false)
  const sampled = !!order.clinicSampledAt
  const active = (data?.clinics ?? []).filter(c => c.active)

  const save = async () => {
    setBusy(true); setMsg('')
    try { await clinicsApi.setOrderClinic(order.id, value || null); setMsg('Sparat.'); qc.invalidateQueries({ queryKey: ['orders'] }) }
    catch (e) { setMsg((e as Error).message) } finally { setBusy(false) }
  }
  return (
    <Card>
      <h2 style={{ marginBottom: 4 }}>Klinik (klinikportalen)</h2>
      <PatientChoice order={order} />
      <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', marginBottom: 12, lineHeight: 1.55 }}>
        Bara ordrar där patienten valt Kliniken i Strömstad syns i klinikportalen. Annan klinik eller ingen klinik: ordern hanteras här som vanligt, med kit hemskickat.
      </div>
      {sampled ? (
        <div style={{ fontSize: 13.5 }}>Kliniken har registrerat provtagning ({order.clinicSampledAt?.slice(0, 16).replace('T', ' ')}). Valet går inte att ändra.</div>
      ) : (
        <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center' }}>
          <select style={{ ...inp, minWidth: 220 }} aria-label="Klinik" value={value} onChange={e => setValue(Number(e.target.value))}>
            <option value={0}>Ingen (hanteras i portalen)</option>
            {active.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
          </select>
          <Button variant="primary" size="sm" disabled={busy || value === current} onClick={save}>Spara</Button>
          {msg && <span role="status" style={{ fontSize: 13, color: 'var(--ink-soft)' }}>{msg}</span>}
        </div>
      )}
      {(current > 0 || order.noClinic?.mode === 'other') && !sampled && <OrderBooking order={order} />}
    </Card>
  )
}

const WEEKDAYS = ['söndag', 'måndag', 'tisdag', 'onsdag', 'torsdag', 'fredag', 'lördag']
/** "2027-01-04 10:30" -> "måndag 4 jan 2027 kl. 10.30" */
function bookedText(at: string): string {
  const m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/.exec(at)
  if (!m) return at
  const d = new Date(Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3])))
  const mon = ['jan', 'feb', 'mar', 'apr', 'maj', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'][Number(m[2]) - 1]
  return `${WEEKDAYS[d.getUTCDay()]} ${Number(m[3])} ${mon} ${m[1]} kl. ${m[4]}.${m[5]}`
}

/** Bokad tid hos kliniken: personalen anger tiden när den bokats (hos kliniken eller av patienten). Visas för sjuksköterskan. */
function OrderBooking({ order }: { order: Order }) {
  const qc = useQueryClient()
  const cur = order.clinicBookedAt ?? ''
  const [date, setDate] = useState(cur.slice(0, 10)); const [time, setTime] = useState(cur.slice(11, 16))
  const [msg, setMsg] = useState(''); const [busy, setBusy] = useState(false)
  useEffect(() => { setDate(cur.slice(0, 10)); setTime(cur.slice(11, 16)) }, [cur])
  const today = new Date().toISOString().slice(0, 10)
  const run = async (fn: () => Promise<unknown>, ok: string) => {
    setBusy(true); setMsg('')
    try { await fn(); setMsg(ok); qc.invalidateQueries({ queryKey: ['orders'] }) } catch (e) { setMsg((e as Error).message) } finally { setBusy(false) }
  }
  return (
    <div style={{ marginTop: 16, paddingTop: 14, borderTop: '1px solid var(--line)' }}>
      <h3 style={{ margin: '0 0 4px', fontSize: 15 }}>Bokad tid hos {order.clinicId ? 'kliniken' : 'vald klinik'}</h3>
      <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', marginBottom: 10, lineHeight: 1.55 }}>
        Ange tiden när den är bokad, av dig eller av patienten. {order.clinicId ? 'Den syns för sjuksköterskan i klinikportalen och sorterar listan. ' : ''}Patienten får ett mejl med klinikens namn, adress, datum och tid, och ser tiden på sin sida. Provtagning sker bara på mandagar.
      </div>
      {cur && <div style={{ fontSize: 14, marginBottom: 10 }}><strong>{bookedText(cur)}</strong>{order.clinicBookedBy ? <span style={{ color: 'var(--ink-faint)' }}> · satt av {order.clinicBookedBy}</span> : null}</div>}
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center' }}>
        <input type="date" style={{ ...inp, width: 170 }} aria-label="Datum" min={today} value={date} onChange={e => setDate(e.target.value)} />
        <input type="time" style={{ ...inp, width: 120 }} aria-label="Klockslag" value={time} onChange={e => setTime(e.target.value)} />
        <Button variant="primary" size="sm" disabled={busy || !date || !time || `${date} ${time}` === cur} onClick={() => run(() => clinicsApi.setBooking(order.id, { date, time }), 'Tiden är sparad.')}>{cur ? 'Ändra tid' : 'Spara tid'}</Button>
        {cur && <Button variant="secondary" size="sm" disabled={busy} onClick={() => { if (window.confirm('Ta bort den bokade tiden?')) run(() => clinicsApi.setBooking(order.id, { clear: true }), 'Tiden är borttagen.') }}>Ta bort tid</Button>}
        {msg && <span role="status" style={{ fontSize: 13, color: 'var(--ink-soft)' }}>{msg}</span>}
      </div>
      {date && new Date(date + 'T12:00:00Z').getUTCDay() !== 1 && <div style={{ fontSize: 12.5, color: 'var(--amber-fg)', marginTop: 6 }}>Obs: {date} är inte en måndag.</div>}
    </div>
  )
}
