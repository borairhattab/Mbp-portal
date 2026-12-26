import { useEffect, useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { Modal, ConfirmModal } from '../ui/Modal'
import { agreementsApi, clinicsApi, type AgreementRow, type AgreementParty, type AgreementEvent, type AgreementSummary } from '../../lib/api'
import type { PortalUser } from '../../types'
import { AgreementText, placeholdersIn } from '../../lib/AgreementText'

const inp: React.CSSProperties = {
  boxSizing: 'border-box', padding: '10px 12px', fontSize: 14, fontFamily: 'inherit', color: 'var(--ink)',
  background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 10, minWidth: 0, width: '100%',
}
const lbl: React.CSSProperties = { display: 'flex', flexDirection: 'column', gap: 4, fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)' }
const th: React.CSSProperties = { textAlign: 'left', fontSize: 12, fontWeight: 700, color: 'var(--ink-soft)', padding: '6px 10px 6px 0', borderBottom: '1px solid var(--line)' }
const td: React.CSSProperties = { fontSize: 13.5, padding: '9px 10px 9px 0', borderBottom: '1px solid var(--line)', verticalAlign: 'top' }
const when = (s: string | null) => (s ? s.slice(0, 16).replace('T', ' ') : '')
const COMPANY = 'Galenius Health AB'

const STATUS: Record<AgreementRow['status'], { label: string; bg: string; fg: string }> = {
  sent:      { label: 'Väntar på signatur', bg: '#FFF1D6', fg: '#8A5A00' },
  signed:    { label: 'Signerat',           bg: 'var(--green-bg)', fg: '#155C39' },
  withdrawn: { label: 'Återkallat',         bg: '#EEE', fg: '#555' },
}
const chip = (s: AgreementRow['status']) => (
  <span style={{ fontSize: 11.5, fontWeight: 700, padding: '2px 8px', borderRadius: 99, background: STATUS[s].bg, color: STATUS[s].fg, whiteSpace: 'nowrap' }}>{STATUS[s].label}</span>
)

const EVENT_LABEL: Record<string, string> = {
  sent: 'Avtalet skickades (Galenius signerade)', sms_sent: 'SMS om avtalet skickades', sms_failed: 'SMS om avtalet kunde INTE skickas', mail_sent: 'Mejl om avtalet skickades',
  mail_failed: 'Mejl om avtalet skickades INTE', reminder_sent: 'Påminnelse begärdes', link_opened: 'Kliniken öppnade länken och loggade in', viewed: 'Avtalstexten visades för kliniken',
  read_to_end: 'Kliniken läste avtalet till slutet (scrollade ner)', printed: 'Avtalet skrevs ut / sparades som PDF', code_sent: 'SMS-kod för signering skickades', code_sms_failed: 'SMS-koden kunde INTE skickas',
  code_rate_limited: 'SMS-kod nekades (för många på en timme)', code_failed: 'Felaktig SMS-kod angavs', code_expired: 'Kod angavs men hade gått ut', code_locked: 'Koden spärrades (för många fel)',
  sign_rejected: 'Signeringen avvisades', signed: 'Avtalet signerades av kliniken', copy_mailed: 'Signerad kopia mejlades', copy_failed: 'Signerad kopia kunde INTE mejlas',
  withdrawn: 'Avtalet återkallades', staff_viewed: 'Personal öppnade avtalet', denied: 'Obehörigt försök att signera nekades',
}
const BAD_EVENTS = new Set(['sms_failed', 'mail_failed', 'code_sms_failed', 'code_rate_limited', 'code_failed', 'code_expired', 'code_locked', 'sign_rejected', 'copy_failed', 'denied'])
const SOURCE_NOTE: Record<AgreementEvent['source'], string> = { server: 'Servern', browser: 'Klinikens webbläsare', backfill: 'Återskapad i efterhand' }

/** Kort rad i listan: har kliniken öppnat och läst avtalet? */
function OpenedCell({ a }: { a: AgreementRow }) {
  const s: AgreementSummary | null = a.summary
  if (a.status === 'withdrawn') return <span style={{ color: 'var(--ink-faint)' }}>–</span>
  if (!s || s.viewCount === 0) {
    return <span style={{ color: a.status === 'signed' ? 'var(--ink-faint)' : '#8A5A00', fontWeight: 600 }}>Ej öppnat{s?.linkOpenedAt ? ' (länken öppnad)' : ''}</span>
  }
  return (
    <div style={{ lineHeight: 1.45 }}>
      <div><b style={{ color: '#155C39' }}>Öppnat</b> {when(s.firstViewedAt)}{s.viewCount > 1 ? ` · ${s.viewCount} gånger` : ''}</div>
      <div style={{ fontSize: 12, color: s.readToEndAt ? '#155C39' : '#8A5A00' }}>{s.readToEndAt ? `Läst till slutet ${when(s.readToEndAt)}` : 'Inte läst till slutet än'}</div>
    </div>
  )
}

/** Hela händelseloggen för ett avtal, äldst först, med kontroll av att loggen är orörd. */
function EventLog({ log, error }: { log: { events: AgreementEvent[]; chainOk: boolean; chainBrokenAt: number | null; summary: AgreementSummary } | null; error: boolean }) {
  if (error) return <div style={{ color: '#B4362F', fontSize: 13 }}>Kunde inte hämta händelseloggen.</div>
  if (!log) return <div style={{ color: 'var(--ink-faint)', fontSize: 13 }}>Läser in händelseloggen…</div>
  const s = log.summary
  return (
    <div style={{ borderTop: '1px solid var(--line)', marginTop: 16, paddingTop: 12, display: 'flex', flexDirection: 'column', gap: 8 }}>
      <b style={{ fontSize: 13 }}>Händelselogg ({log.events.length})</b>
      <div style={{ fontSize: 13, display: 'flex', flexDirection: 'column', gap: 3 }}>
        <div><span style={{ color: 'var(--ink-soft)' }}>Kliniken öppnade avtalet:</span> {s.viewCount > 0 ? <>första gången {when(s.firstViewedAt)}, senast {when(s.lastViewedAt)} ({s.viewCount} gånger) av {s.viewedBy.join(', ')}</> : <b style={{ color: '#8A5A00' }}>Nej, inte än</b>}</div>
        <div><span style={{ color: 'var(--ink-soft)' }}>Läst till slutet:</span> {s.readToEndAt ? `Ja, ${when(s.readToEndAt)} (${s.readToEndBy})` : 'Nej'}</div>
        <div><span style={{ color: 'var(--ink-soft)' }}>Signeraren själv öppnade avtalet:</span> {s.signerViewed ? 'Ja' : 'Nej'}</div>
      </div>
      <div style={{ fontSize: 12.5, color: log.chainOk ? '#155C39' : '#B4362F', fontWeight: 600 }}>
        {log.chainOk ? 'Loggen är orörd: kedjan av fingeravtryck stämmer för alla rader.' : `VARNING: kedjan bryts vid rad ${log.chainBrokenAt}. Loggen kan ha ändrats.`}
      </div>
      <div style={{ overflowX: 'auto' }}>
        <table style={{ borderCollapse: 'collapse', width: '100%', minWidth: 560 }}>
          <thead><tr><th style={th}>Tid</th><th style={th}>Händelse</th><th style={th}>Vem</th><th style={th}>IP</th></tr></thead>
          <tbody>
            {log.events.map(e => (
              <tr key={e.id}>
                <td style={{ ...td, fontSize: 12.5, whiteSpace: 'nowrap' }}>{e.at.slice(0, 19).replace('T', ' ')}</td>
                <td style={{ ...td, fontSize: 12.5 }}>
                  <span style={{ color: BAD_EVENTS.has(e.event) ? '#B4362F' : 'inherit', fontWeight: 600 }}>{EVENT_LABEL[e.event] ?? e.event}</span>
                  {e.detail && <div style={{ color: 'var(--ink-faint)' }}>{e.detail}</div>}
                  <div style={{ color: 'var(--ink-faint)', fontSize: 11.5 }}>{SOURCE_NOTE[e.source]}{e.ua ? ` · ${e.ua.slice(0, 70)}` : ''}</div>
                </td>
                <td style={{ ...td, fontSize: 12.5 }}>{e.actorName || (e.actorType === 'system' ? 'Systemet' : '–')}{e.actorType === 'staff' ? ' (personal)' : ''}</td>
                <td style={{ ...td, fontSize: 12.5 }} className="mono">{e.ip || '–'}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <div style={{ fontSize: 11.5, color: 'var(--ink-faint)', lineHeight: 1.5 }}>
        Allt sparas för evigt och inget kan raderas via portalen. Händelser från klinikens webbläsare (länk öppnad, visad, läst, utskrift) visar vad kliniken fick se;
        att personen faktiskt läst texten kan ingen logg bevisa. Öppnas länken innan inloggning syns det först när personen loggat in.
      </div>
    </div>
  )
}

/** Samma ifyllnad som servern (mbp_agr_fill), så att förhandsgranskningen visar det som faktiskt skickas. */
const fill = (text: string, v: { name: string; org: string; address: string; signer: string }) =>
  text.split('{{klinik_bolag}}').join(v.name).split('{{klinik_orgnr}}').join(v.org).split('{{klinik_adress}}').join(v.address).split('{{signerare}}').join(v.signer)

/** Inställningar > Avtal: avtal mellan Galenius Health AB och samarbetande kliniker. Skriv mallen, skicka den till en klinik (du signerar i samma klick),
 *  och följ vilka som signerat. Kliniken signerar i klinikportalen med en SMS-kod. */
export function AvtalTab({ currentUser, flash }: { currentUser: PortalUser; flash: (m: string) => void }) {
  const qc = useQueryClient()
  const { data, isLoading, error } = useQuery({ queryKey: ['agreements'], queryFn: agreementsApi.list })
  const refresh = () => qc.invalidateQueries({ queryKey: ['agreements'] })
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 20 }}>
      <Card>
        <h2 style={{ margin: '0 0 8px' }}>Avtal med samarbetande kliniker</h2>
        <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.65, margin: '0 0 10px', maxWidth: 780 }}>
          Här hanterar ni avtal mellan {COMPANY} och de kliniker som tar provtagning åt Nipt Online. Avtalet skrivs här, skickas till en person på kliniken
          och signeras elektroniskt av båda parter.
        </p>
        <ol style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.7, margin: 0, paddingLeft: 20, maxWidth: 780 }}>
          <li><b>Skriv avtalstexten</b> och spara den som mall.</li>
          <li><b>Välj klinik och den person som ska signera</b>, kontrollera bolagsuppgifterna och klicka <b>Skicka avtal</b>. Då signerar du för {COMPANY}, och texten fryses.</li>
          <li>Personen får ett SMS, loggar in i klinikportalen och öppnar <b>Avtal</b>. Där läser hon avtalet och signerar med en <b>SMS-kod</b> till sin mobil.</li>
          <li>Båda parter får det signerade avtalet på mejl, med tid, namn och ett fingeravtryck av texten. Avtalet finns kvar här och i klinikportalen.</li>
        </ol>
      </Card>
      {isLoading && <div style={{ color: 'var(--ink-faint)', fontSize: 13.5 }}>Läser in…</div>}
      {error && <div style={{ color: 'var(--red-fg, #B4362F)', fontSize: 13.5 }}>Kunde inte hämta avtalen.</div>}
      {data && <>
        <TemplateCard data={data} flash={flash} onSaved={refresh} />
        <SendCard data={data} currentUser={currentUser} flash={flash} onSent={refresh} />
        <ListCard rows={data.agreements} flash={flash} onChanged={refresh} />
      </>}
    </div>
  )
}

type Loaded = NonNullable<ReturnType<typeof useQuery<Awaited<ReturnType<typeof agreementsApi.list>>>>['data']>

function TemplateCard({ data, flash, onSaved }: { data: Loaded; flash: (m: string) => void; onSaved: () => void }) {
  const t = data.template
  const [title, setTitle] = useState(t.title)
  const [body, setBody] = useState(t.body)
  const [busy, setBusy] = useState(false)
  const [preview, setPreview] = useState(false)
  const dirty = title !== t.title || body !== t.body
  const ph = useMemo(() => placeholdersIn(body + ' ' + title), [body, title])
  useEffect(() => { setTitle(t.title); setBody(t.body) }, [t.title, t.body])

  const useDraft = () => {
    if (body.trim() && !window.confirm('Ersätta texten i rutan med utkastet?')) return
    setBody(data.draftBody)
    if (!title.trim()) setTitle('Samarbetsavtal om provtagning')
  }
  const save = async () => {
    setBusy(true)
    try { await agreementsApi.saveTemplate(title, body); flash('Mallen är sparad'); onSaved() } catch (e) { flash((e as Error).message) } finally { setBusy(false) }
  }
  return (
    <Card>
      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', alignItems: 'center', marginBottom: 12 }}>
        <h2 style={{ margin: 0 }}>Avtalsmall</h2>
        <div style={{ fontSize: 12.5, color: 'var(--ink-faint)' }}>{t.updatedAt ? `Senast sparad ${when(t.updatedAt)} av ${t.updatedBy}` : 'Ingen mall sparad än'}</div>
      </div>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
        <label style={lbl}>Rubrik<input style={inp} value={title} onChange={e => setTitle(e.target.value)} maxLength={200} /></label>
        <label style={lbl}>Avtalstext
          <textarea style={{ ...inp, minHeight: 360, lineHeight: 1.5, fontFamily: 'inherit', resize: 'vertical' }} value={body} onChange={e => setBody(e.target.value)} />
        </label>
        <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', lineHeight: 1.6 }}>
          Formatering: <code># Rubrik</code>, <code>## Underrubrik</code>, <code>- punkt</code> och en tom rad mellan stycken. Dessa fylls i automatiskt när avtalet skickas:{' '}
          <code>{'{{klinik_bolag}}'}</code>, <code>{'{{klinik_orgnr}}'}</code>, <code>{'{{klinik_adress}}'}</code>, <code>{'{{signerare}}'}</code>.
          Text i [hakparentes] är platshållare du själv ska fylla i. Avtalet går inte att skicka förrän de är borta.
        </div>
        {ph.length > 0 && (
          <div style={{ background: '#FFF1D6', color: '#7A520B', borderRadius: 10, padding: '10px 14px', fontSize: 13 }}>
            <b>{ph.length} platshållare att fylla i:</b>
            <ul style={{ margin: '6px 0 0', paddingLeft: 18 }}>{ph.slice(0, 8).map(p => <li key={p}>{p.length > 140 ? p.slice(0, 140) + '…' : p}</li>)}</ul>
          </div>
        )}
        <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
          <Button onClick={save} loading={busy} disabled={!dirty || !title.trim() || !body.trim()}>Spara mallen</Button>
          <Button variant="secondary" onClick={() => setPreview(true)} disabled={!body.trim()}>Förhandsgranska</Button>
          <Button variant="ghost" onClick={useDraft}>Fyll i med utkast</Button>
          {dirty && <span style={{ alignSelf: 'center', fontSize: 12.5, color: 'var(--ink-faint)' }}>Osparade ändringar</span>}
        </div>
      </div>
      <Modal open={preview} onClose={() => setPreview(false)} title={title || 'Förhandsgranskning'} wide>
        <AgreementText body={body} />
      </Modal>
    </Card>
  )
}

function SendCard({ data, currentUser, flash, onSent }: { data: Loaded; currentUser: PortalUser; flash: (m: string) => void; onSent: () => void }) {
  const clinicsQ = useQuery({ queryKey: ['clinics'], queryFn: clinicsApi.list })
  const clinics = (clinicsQ.data?.clinics ?? []).filter(c => c.active)
  const [clinicId, setClinicId] = useState<number | null>(null)
  const clinic = clinics.find(c => c.id === clinicId) ?? clinics[0]
  const users = (clinic?.users ?? []).filter(u => u.status === 'active')
  const [userId, setUserId] = useState<number | null>(null)
  const user = users.find(u => u.id === userId) ?? users.find(u => u.mobile) ?? users[0]
  const saved: AgreementParty | undefined = clinic ? data.counterparties[String(clinic.id)] : undefined
  const [party, setParty] = useState({ name: '', org: '', address: '' })
  const [confirmed, setConfirmed] = useState(false)
  const [busy, setBusy] = useState(false)
  const [preview, setPreview] = useState(false)
  useEffect(() => { setParty({ name: saved?.name ?? '', org: saved?.org ?? '', address: saved?.address ?? '' }); setUserId(null) }, [clinic?.id, saved?.name, saved?.org, saved?.address])

  const t = data.template
  const filled = user ? fill(t.body, { ...party, signer: user.title ? `${user.name}, ${user.title}` : user.name }) : t.body
  const left = placeholdersIn(filled + ' ' + t.title)
  const problems: string[] = []
  if (!t.title.trim() || t.body.trim().length < 100) problems.push('Spara avtalstexten först.')
  if (left.length) problems.push(`Texten har ${left.length} platshållare kvar att fylla i.`)
  if (!clinic) problems.push('Det finns ingen aktiv klinik.')
  if (!user) problems.push('Kliniken har ingen aktiv användare som kan signera.')
  else if (!user.mobile) problems.push('Den valda personen saknar mobilnummer (behövs för SMS-koden).')
  if (!party.name.trim() || !party.org.trim() || !party.address.trim()) problems.push('Fyll i klinikens bolagsnamn, organisationsnummer och adress.')
  const already = data.agreements.find(a => a.status === 'sent' && user && a.signerUserId === user.id)
  if (already) problems.push('Det finns redan ett skickat avtal till den personen som inte är signerat.')

  const send = async () => {
    if (!clinic || !user) return
    setBusy(true)
    try {
      const r = await agreementsApi.send({ clinicId: clinic.id, userId: user.id, confirm: true, counterpartyName: party.name, counterpartyOrg: party.org, counterpartyAddress: party.address })
      flash(r.smsSent ? `Avtalet är skickat och signerat av dig. ${user.name} har fått ett SMS${r.mailSent ? ' och klinikens mejladress har fått ett mejl' : ' (inget mejl skickades: kliniken saknar mejladress)'}, båda med länk som öppnar avtalet.` : 'Avtalet är skickat, men SMS:et gick inte iväg. Skicka en påminnelse.')
      setConfirmed(false); onSent()
    } catch (e) { flash((e as Error).message) } finally { setBusy(false) }
  }

  return (
    <Card>
      <h2 style={{ margin: '0 0 12px' }}>Skicka avtal till en klinik</h2>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 12, maxWidth: 640 }}>
        <label style={lbl}>Klinik
          <select style={inp} value={clinic?.id ?? ''} onChange={e => setClinicId(Number(e.target.value))}>
            {clinics.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
          </select>
        </label>
        <label style={lbl}>Person som signerar för kliniken
          <select style={inp} value={user?.id ?? ''} onChange={e => setUserId(Number(e.target.value))}>
            {users.map(u => <option key={u.id} value={u.id}>{u.name}{u.title ? `, ${u.title}` : ''}{u.mobile ? '' : ' (saknar mobil)'}</option>)}
          </select>
        </label>
        <div style={{ fontSize: 12.5, fontWeight: 700, color: 'var(--ink-soft)', marginTop: 4 }}>Bolaget som tecknar avtalet (fylls i i avtalstexten)</div>
        <label style={lbl}>Bolagsnamn<input style={inp} value={party.name} onChange={e => setParty({ ...party, name: e.target.value })} /></label>
        <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap' }}>
          <label style={{ ...lbl, flex: '1 1 180px' }}>Organisationsnummer<input style={inp} value={party.org} onChange={e => setParty({ ...party, org: e.target.value })} placeholder="556677-8899" /></label>
          <label style={{ ...lbl, flex: '2 1 280px' }}>Adress<input style={inp} value={party.address} onChange={e => setParty({ ...party, address: e.target.value })} placeholder="Gatan 1, 123 45 Stad" /></label>
        </div>
        <div><Button variant="secondary" onClick={() => setPreview(true)} disabled={!t.body.trim()}>Förhandsgranska avtalet med dessa uppgifter</Button></div>
        <label style={{ display: 'flex', gap: 10, alignItems: 'flex-start', fontSize: 13.5, lineHeight: 1.5 }}>
          <input type="checkbox" checked={confirmed} onChange={e => setConfirmed(e.target.checked)} style={{ width: 18, height: 18, marginTop: 2, flex: 'none' }} />
          <span>Jag har läst avtalet och signerar det elektroniskt för {COMPANY} som {currentUser.name} när jag klickar på Skicka avtal. Avtalets text fryses då.</span>
        </label>
        {problems.length > 0 && <ul style={{ margin: 0, paddingLeft: 18, fontSize: 13, color: '#8A5A00' }}>{problems.map(p => <li key={p}>{p}</li>)}</ul>}
        <div><Button onClick={send} loading={busy} disabled={!confirmed || problems.length > 0}>Skicka avtal</Button></div>
      </div>
      <Modal open={preview} onClose={() => setPreview(false)} title={t.title || 'Förhandsgranskning'} wide>
        <AgreementText body={filled} />
      </Modal>
    </Card>
  )
}

function ListCard({ rows, flash, onChanged }: { rows: AgreementRow[]; flash: (m: string) => void; onChanged: () => void }) {
  const [view, setView] = useState<AgreementRow | null>(null)
  const [log, setLog] = useState<Awaited<ReturnType<typeof agreementsApi.view>> | null>(null)
  const [logErr, setLogErr] = useState(false)
  const openView = (a: AgreementRow) => {
    setView(a); setLog(null); setLogErr(false)
    agreementsApi.view(a.id).then(setLog).catch(() => setLogErr(true))
  }
  const [withdraw, setWithdraw] = useState<AgreementRow | null>(null)
  const [busy, setBusy] = useState(false)
  const remind = async (a: AgreementRow) => {
    try { await agreementsApi.remind(a.id); flash(`Påminnelse skickad till ${a.signerName}`) } catch (e) { flash((e as Error).message) }
  }
  const doWithdraw = async () => {
    if (!withdraw) return
    setBusy(true)
    try { await agreementsApi.withdraw(withdraw.id); flash('Avtalet är återkallat'); setWithdraw(null); onChanged() } catch (e) { flash((e as Error).message) } finally { setBusy(false) }
  }
  return (
    <Card>
      <h2 style={{ margin: '0 0 12px' }}>Skickade avtal</h2>
      {rows.length === 0 ? <div style={{ fontSize: 13.5, color: 'var(--ink-faint)' }}>Inga avtal har skickats än.</div> : (
        <div style={{ overflowX: 'auto' }}>
          <table style={{ borderCollapse: 'collapse', width: '100%', minWidth: 760 }}>
            <thead><tr><th style={th}>Klinik</th><th style={th}>Signerare</th><th style={th}>Status</th><th style={th}>Kliniken har öppnat</th><th style={th}>Skickat</th><th style={th}>Signerat</th><th style={th} /></tr></thead>
            <tbody>
              {rows.map(a => (
                <tr key={a.id}>
                  <td style={td}><b>{a.counterpartyName || a.clinicName}</b><div style={{ fontSize: 12, color: 'var(--ink-faint)' }}>{a.title}</div></td>
                  <td style={td}>{a.signerName}</td>
                  <td style={td}>{chip(a.status)}</td>
                  <td style={td}><OpenedCell a={a} /></td>
                  <td style={td}>{when(a.sentAt)}</td>
                  <td style={td}>{when(a.signedAt) || '–'}</td>
                  <td style={{ ...td, textAlign: 'right', whiteSpace: 'nowrap' }}>
                    <Button variant="secondary" size="sm" onClick={() => openView(a)}>Visa</Button>{' '}
                    {a.status === 'sent' && <><Button variant="secondary" size="sm" onClick={() => remind(a)}>Påminn</Button>{' '}<Button variant="secondary" size="sm" onClick={() => setWithdraw(a)}>Återkalla</Button></>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <Modal open={!!view} onClose={() => setView(null)} title={view?.title ?? ''} wide>
        {view && <>
          <div style={{ fontSize: 13, color: 'var(--ink-soft)', marginBottom: 12 }}>Mellan {view.company} och {view.counterpartyName || view.clinicName} · {chip(view.status)}</div>
          <AgreementText body={view.body} />
          <div style={{ borderTop: '1px solid var(--line)', marginTop: 16, paddingTop: 12, fontSize: 13, display: 'flex', flexDirection: 'column', gap: 6 }}>
            <b>Signaturer</b>
            <div><span style={{ color: 'var(--ink-soft)' }}>För {view.company}:</span> {view.sentBy}, {when(view.sentAt)} (IP {view.sentIp})</div>
            {view.status === 'signed'
              ? <div><span style={{ color: 'var(--ink-soft)' }}>För {view.counterpartyName || view.clinicName}:</span> {view.signerName} ({view.signedUsername}), {when(view.signedAt)}, SMS-kod till {view.signedMobile} (IP {view.signedIp})</div>
              : view.status === 'withdrawn'
                ? <div style={{ color: 'var(--ink-soft)' }}>Återkallat {when(view.withdrawnAt)} av {view.withdrawnBy}.</div>
                : <div style={{ color: 'var(--ink-soft)' }}>Väntar på {view.signerName}.</div>}
            <div style={{ fontSize: 11.5, color: 'var(--ink-faint)', wordBreak: 'break-all' }}>Fingeravtryck (SHA-256): {view.hash} · Avtals-ID {view.id}</div>
          </div>
          <EventLog log={log} error={logErr} />
        </>}
      </Modal>
      <ConfirmModal open={!!withdraw} onClose={() => setWithdraw(null)} onConfirm={doWithdraw} title="Återkalla avtalet?"
        body={`Avtalet till ${withdraw?.signerName ?? ''} går inte längre att signera. Du kan skicka ett nytt efteråt.`} confirmLabel="Återkalla" danger loading={busy} />
    </Card>
  )
}
