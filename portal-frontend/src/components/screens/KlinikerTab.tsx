import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { BarcodeScannerModal } from '../ui/BarcodeScannerModal'
import { clinicsApi, type ClinicInfo, type ClinicUser } from '../../lib/api'
import type { Order, PortalUser } from '../../types'
import { buildXlsx, excelDate, type XlsxCell } from '../../lib/xlsx'
import { currentMonth, downloadBytes, monthLabel, shiftMonth, XLSX_MIME } from '../../lib/invoicing'

const inp: React.CSSProperties = {
  boxSizing: 'border-box', padding: '10px 12px', fontSize: 14, fontFamily: 'inherit', color: 'var(--ink)',
  background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 10, minWidth: 0,
}
const CLINIC_URL = 'https://minablodprover.se/klinik/'
const ACTIONS: Record<string, string> = {
  LOGIN: 'Inloggning', LOGIN_FAILED: 'Misslyckad inloggning', LOGOUT: 'Utloggning', PATIENT_VIEW: 'Öppnade patient', HD_SENT: 'Skickade hälsodeklaration',
  SAMPLED: 'Registrerade provtagning', UNDO: 'Ångrade registrering', PASSWORD_CHANGED: 'Bytte lösenord', TOTP_ENROLLED: 'Aktiverade authenticator',
  KITS_ASSIGNED: 'Tilldelade kit', KIT_RECALLED: 'Tog tillbaka kit', USER_CREATED: 'Skapade användare', PASSWORD_RESET: 'Återställde lösenord',
  USER_ENABLED: 'Aktiverade användare', MOBILE_CHANGED: 'Bytte mobilnummer', CLINIC_CREATED: 'Skapade kliniken', USER_DISABLED: 'Stängde av användare',
}
const when = (s: string) => s.slice(0, 16).replace('T', ' ')

const COUNTRY: Record<string, string> = { SE: 'Sverige', NO: 'Norge', DK: 'Danmark' }
const SELECTED_KEY = 'mbp-klinik-vald'

/** Inställningar > Kliniker: välj klinik i rullistan, sedan visas just den klinikens administration:
 *  provkit, fakturaunderlag, användare och logg. Ägaren kan lägga till nya kliniker. */
export function KlinikerTab({ currentUser, flash }: { currentUser: PortalUser; flash: (m: string) => void }) {
  const qc = useQueryClient()
  const { data, isLoading, error } = useQuery({ queryKey: ['clinics'], queryFn: clinicsApi.list })
  const clinics = data?.clinics ?? []
  const [picked, setPicked] = useState<number | null>(() => { const v = Number(localStorage.getItem(SELECTED_KEY)); return v > 0 ? v : null })
  const clinic = clinics.find(c => c.id === picked) ?? clinics[0]
  const choose = (id: number) => { setPicked(id); try { localStorage.setItem(SELECTED_KEY, String(id)) } catch { /* privat läge */ } }
  const isOwner = currentUser.role === 'agare'
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 20 }}>
      <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, margin: 0, maxWidth: 760 }}>
        Klinikportalen är en egen, begränsad yta där sjuksköterskan registrerar provtagningar:{' '}
        <a href={CLINIC_URL} target="_blank" rel="noopener noreferrer" style={{ color: 'var(--teal-700)', fontWeight: 600 }}>{CLINIC_URL}</a>.
        Kliniken ser bara patienter som valt kliniken, och bara provkit ni tilldelat den. Välj klinik nedan för att hantera just den.
      </p>
      {isLoading && <div style={{ color: 'var(--ink-faint)', fontSize: 13.5 }}>Läser in…</div>}
      {error && <div style={{ color: 'var(--red-fg, #B4362F)', fontSize: 13.5 }}>Kunde inte hämta klinikerna.</div>}
      {clinics.length > 0 && (
        <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
          <label htmlFor="klinik-val" style={{ fontWeight: 700, fontSize: 14 }}>Klinik</label>
          <select id="klinik-val" value={clinic?.id ?? ''} onChange={e => choose(Number(e.target.value))} style={{ ...inp, minWidth: 260, fontWeight: 600 }}>
            {clinics.map(c => <option key={c.id} value={c.id}>{c.name} ({COUNTRY[c.country] ?? c.country})</option>)}
          </select>
          <span style={{ fontSize: 13, color: 'var(--ink-soft)' }}>{clinics.length} {clinics.length === 1 ? 'klinik' : 'kliniker'}</span>
        </div>
      )}
      {clinic && <ClinicBlock key={clinic.id} clinic={clinic} currentUser={currentUser} flash={flash} />}
      {isOwner && <NewClinicCard flash={flash} onCreated={id => { choose(id); qc.invalidateQueries({ queryKey: ['clinics'] }) }} />}
    </div>
  )
}

function NewClinicCard({ flash, onCreated }: { flash: (m: string) => void; onCreated: (id: number) => void }) {
  const [name, setName] = useState(''); const [country, setCountry] = useState('SE'); const [type, setType] = useState<'own' | 'partner'>('partner')
  const [busy, setBusy] = useState(false)
  const create = async () => {
    setBusy(true)
    try { const r = await clinicsApi.create({ name, country, type }); setName(''); flash(`Kliniken "${r.name}" skapades. Lägg nu till provkit och användare.`); onCreated(r.id) }
    catch (e) { flash((e as Error).message) } finally { setBusy(false) }
  }
  return (
    <Card>
      <h2 style={{ marginBottom: 4 }}>Ny klinik</h2>
      <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', marginBottom: 14, maxWidth: 680 }}>
        Kliniken får egna provkit, egna användare och eget fakturaunderlag. Efter att den skapats väljs den i rullistan ovan.
      </div>
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center' }}>
        <input value={name} onChange={e => setName(e.target.value)} placeholder="Klinikens namn" aria-label="Klinikens namn" maxLength={160} style={{ ...inp, flex: '1 1 240px' }} />
        <select value={country} onChange={e => setCountry(e.target.value)} aria-label="Land" style={inp}>
          {Object.entries(COUNTRY).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </select>
        <select value={type} onChange={e => setType(e.target.value as 'own' | 'partner')} aria-label="Typ" style={inp}>
          <option value="partner">Partnerklinik</option>
          <option value="own">Egen klinik</option>
        </select>
        <Button onClick={create} disabled={busy || !name.trim()}>{busy ? 'Skapar…' : 'Skapa klinik'}</Button>
      </div>
    </Card>
  )
}

function ClinicBlock({ clinic, currentUser, flash }: { clinic: ClinicInfo; currentUser: PortalUser; flash: (m: string) => void }) {
  return (
    <>
      <h2 style={{ margin: '4px 0 0' }}>{clinic.name}</h2>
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
    const rows: XlsxCell[][] = [
      ['Ordernummer', 'Provtagningsdatum', 'Klockslag', 'Provkit-ID'].map(v => ({ v, style: 'header' as const })),
      ...data.rows.map(r => {
        const d = excelDate(r.sampledAt.slice(0, 10))
        return [r.orderNumber, d === null ? '' : { v: d, style: 'date' as const }, r.sampledAt.slice(11, 16), r.kitId] as XlsxCell[]
      }),
    ]
    const summary: XlsxCell[][] = [
      [{ v: `${clinic.name}: fakturaunderlag ${monthLabel(month)}`, style: 'title' }],
      [{ v: 'Genomförda provtagningar registrerade i klinikportalen. Ångrade registreringar ingår inte. Underlaget innehåller inga personuppgifter.', style: 'muted' }],
      [],
      [{ v: 'Antal provtagningar', style: 'bold' }, { v: data.count, style: 'int' }],
    ]
    downloadBytes(`${clinic.name.toLowerCase().replace(/[^a-zåäö0-9]+/g, '-')}-fakturaunderlag-${month}.xlsx`, buildXlsx([
      { name: 'Sammanfattning', widths: [28, 14], rows: summary },
      { name: 'Provtagningar', widths: [16, 18, 11, 18], rows, headerRow: true },
    ]), XLSX_MIME)
    flash('Fakturaunderlaget laddades ner')
  }
  return (
    <Card>
      <h2 style={{ marginBottom: 4 }}>Fakturaunderlag</h2>
      <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', marginBottom: 14 }}>
        Genomförda provtagningar per månad, även om patienten senare får pengarna tillbaka. Ångrade registreringar ingår inte.
      </div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
        <Button variant="secondary" onClick={() => setMonth(shiftMonth(month, -1))} aria-label="Föregående månad">‹</Button>
        <strong style={{ minWidth: 130, textAlign: 'center' }}>{monthLabel(month)}</strong>
        <Button variant="secondary" onClick={() => setMonth(shiftMonth(month, 1))} disabled={month >= currentMonth()} aria-label="Nästa månad">›</Button>
        <span style={{ fontSize: 14 }}>
          {isLoading ? 'Räknar…' : error ? 'Kunde inte hämta underlaget.' : <><strong>{data?.count ?? 0}</strong> provtagningar</>}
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
  const recall = async (kitId: string) => {
    if (!window.confirm(`Ta tillbaka ${kitId} från kliniken? Det går bara för oanvända kit.`)) return
    try { await clinicsApi.recallKit(clinic.id, kitId); flash(`${kitId} återtaget`); refresh() } catch (e) { flash((e as Error).message) }
  }
  const onScan = (code: string) => { setScan(false); setText(t => (ids.includes(code) ? t : (t.trim() ? t.trim() + '\n' : '') + code)) }

  return (
    <Card>
      <h2 style={{ marginBottom: 4 }}>Provkit hos kliniken</h2>
      <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', marginBottom: 14 }}>{stock.length} i lager, {used.length} använda. Sjuksköterskan kan bara välja bland kit i lager.</div>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 10, maxWidth: 520 }}>
        <textarea style={{ ...inp, minHeight: 90, fontFamily: "'Spline Sans Mono', monospace" }} aria-label="Provkit-ID att tilldela" placeholder={'Skanna eller skriv in provkit-ID, ett per rad'} value={text} onChange={e => setText(e.target.value)} />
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
  const [username, setUsername] = useState(''); const [name, setName] = useState(''); const [mobile, setMobile] = useState('')
  const [secret, setSecret] = useState<{ username: string; password: string } | null>(null)
  const [busy, setBusy] = useState(false)

  const create = async () => {
    setBusy(true)
    try { const r = await clinicsApi.createUser(clinic.id, { username, name, mobile }); setSecret({ username: r.username, password: r.password }); setUsername(''); setName(''); setMobile(''); refresh() }
    catch (e) { flash((e as Error).message) } finally { setBusy(false) }
  }
  const reset = async (u: ClinicUser) => {
    if (!window.confirm(`Återställa lösenordet för ${u.username}? Hen måste välja ett nytt vid nästa inloggning.`)) return
    try { const r = await clinicsApi.resetPw(u.id); setSecret(r); refresh() } catch (e) { flash((e as Error).message) }
  }
  const changeMobile = async (u: ClinicUser) => {
    const m = window.prompt(`Nytt mobilnummer för ${u.username} (med landskod, t.ex. +46…):`, u.mobile || '')
    if (!m || !m.trim()) return
    try { await clinicsApi.setMobile(u.id, m.trim()); flash('Mobilnumret är uppdaterat'); refresh() } catch (e) { flash((e as Error).message) }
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
          <strong>Tillfälligt lösenord för {secret.username}:</strong> <span className="mono" style={{ fontWeight: 700, userSelect: 'all' }}>{secret.password}</span>
          <div style={{ fontSize: 12.5, marginTop: 4 }}>Visas bara nu. Skicka det på ett säkert sätt (inte i vanligt mejl tillsammans med användarnamnet). Hen byter det vid första inloggningen.</div>
          <Button variant="secondary" size="sm" onClick={() => setSecret(null)} style={{ marginTop: 8 }}>Dölj</Button>
        </div>
      )}
      {clinic.users.length === 0 && <div style={{ fontSize: 13.5, color: 'var(--ink-faint)', marginBottom: 12 }}>Inga användare ännu.</div>}
      {clinic.users.map(u => (
        <div key={u.id} style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', padding: '10px 0', borderTop: '1px solid var(--line)' }}>
          <div style={{ minWidth: 0 }}>
            <div style={{ fontWeight: 700 }}>{u.name} <span className="mono" style={{ fontWeight: 500, color: 'var(--ink-soft)', fontSize: 12.5 }}>({u.username})</span></div>
            <div style={{ fontSize: 12.5, color: 'var(--ink-soft)' }}>
              {u.status === 'inactive' ? 'Avstängd · ' : ''}{u.locked ? 'Låst efter felförsök · ' : ''}{u.mustChange ? 'Har inte valt eget lösenord · ' : ''}
              {u.mobile || 'inget mobilnummer'} · {u.totp ? 'authenticator aktiv' : 'SMS-kod'}{u.lastLoginAt ? ` · senast inne ${when(u.lastLoginAt)}` : ' · aldrig inloggad'}
            </div>
          </div>
          <div style={{ display: 'flex', gap: 8 }}>
            <Button variant="secondary" size="sm" onClick={() => changeMobile(u)}>Ändra mobil</Button>
            <Button variant="secondary" size="sm" onClick={() => reset(u)}>Återställ lösenord</Button>
            <Button variant="secondary" size="sm" onClick={() => toggle(u)}>{u.status === 'active' ? 'Stäng av' : 'Aktivera'}</Button>
          </div>
        </div>
      ))}
      <div style={{ borderTop: '1px solid var(--line)', marginTop: 8, paddingTop: 14, display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'flex-end' }}>
        <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)' }}>Användarnamn
          <input style={{ ...inp, width: 150 }} value={username} onChange={e => setUsername(e.target.value.toLowerCase())} autoCapitalize="none" /></label>
        <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)' }}>Namn
          <input style={{ ...inp, width: 170 }} value={name} onChange={e => setName(e.target.value)} /></label>
        <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)' }}>Mobil (krävs, SMS-kod)
          <input style={{ ...inp, width: 170 }} value={mobile} onChange={e => setMobile(e.target.value)} placeholder="+46…" inputMode="tel" /></label>
        <Button variant="primary" disabled={busy || !username || !name || !mobile.trim()} onClick={create}>Skapa användare</Button>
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
    </Card>
  )
}
