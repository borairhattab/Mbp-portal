import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { Icon } from '../ui/Icon'
import { telephonyApi } from '../../lib/api'
import { fmtDateTime } from '../../lib/utils'
import { PortalUser, TelephonyItem, TelephonyStatus } from '../../types'
import { orderLabel } from '../../lib/brands'
import { PhoneQueueCard } from './PhoneQueueCard'

interface Props {
  currentUser: PortalUser
  flash: (msg: string) => void
  onOpenOrder: (id: number, focus?: string | null) => void
}

const label: React.CSSProperties = { fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 4 }
const input: React.CSSProperties = { width: '100%', height: 42, padding: '0 12px' }
const hint: React.CSSProperties = { fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 6, lineHeight: 1.5 }

function CardTitle({ icon, children }: { icon: Parameters<typeof Icon>[0]['name']; children: React.ReactNode }) {
  return (
    <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 14, fontSize: 15, fontWeight: 700, color: 'var(--ink)' }}>
      <Icon name={icon} size={18} style={{ color: 'var(--teal-700)' }} /> {children}
    </div>
  )
}

export function TelefoniScreen({ currentUser, flash, onOpenOrder }: Props) {
  const qc = useQueryClient()
  const isOwner = currentUser.role === 'agare'

  const { data: status, isLoading } = useQuery<TelephonyStatus>({ queryKey: ['telephonyStatus'], queryFn: telephonyApi.status })
  const { data: log } = useQuery({ queryKey: ['telephonyLog'], queryFn: () => telephonyApi.log({ limit: 100 }), refetchInterval: 20_000 })

  const refreshStatus = () => qc.invalidateQueries({ queryKey: ['telephonyStatus'] })

  // Vidarekoppling
  const [fwdNumber, setFwdNumber] = useState('')
  const [fwdBusy, setFwdBusy] = useState(false)
  useEffect(() => { if (status) setFwdNumber(status.forwarding.number) }, [status?.forwarding.number])

  const saveForwarding = async (data: { enabled?: boolean; number?: string }) => {
    setFwdBusy(true)
    try {
      await telephonyApi.forwarding(data)
      await refreshStatus()
      flash(data.enabled === undefined ? 'Vidarekopplingsnumret sparat' : data.enabled ? 'Vidarekoppling på' : 'Vidarekoppling av')
    } catch (e: any) { flash(e.message) }
    setFwdBusy(false)
  }

  // Mitt mobilnummer
  const [mobile, setMobile] = useState('')
  useEffect(() => { if (status) setMobile(status.myMobile) }, [status?.myMobile])
  const saveMobile = async () => {
    try { await telephonyApi.myMobile(mobile); await refreshStatus(); flash('Mobilnummer sparat') }
    catch (e: any) { flash(e.message) }
  }

  // Aviseringar (ägare)
  const [alertNumber, setAlertNumber] = useState('')
  const [alertBusy, setAlertBusy] = useState(false)
  useEffect(() => { if (status?.alerts) setAlertNumber(status.alerts.number) }, [status?.alerts?.number])
  const saveAlerts = async (data: { newOrderSms?: boolean; mailFailSms?: boolean; number?: string }, msg: string) => {
    setAlertBusy(true)
    try { await telephonyApi.alerts(data); await refreshStatus(); flash(msg) }
    catch (e: any) { flash(e.message) }
    setAlertBusy(false)
  }
  const testAlert = async () => {
    setAlertBusy(true)
    try { await telephonyApi.alertsTest(); flash('Test-SMS skickat') }
    catch (e: any) { flash(e.message) }
    setAlertBusy(false)
  }

  // 46elks-uppgifter (ägare)
  const [user46, setUser46] = useState('')
  const [pass46, setPass46] = useState('')
  const [credBusy, setCredBusy] = useState(false)
  const saveCreds = async () => {
    setCredBusy(true)
    try {
      await telephonyApi.credentials(user46.trim(), pass46.trim())
      setUser46(''); setPass46('')
      await refreshStatus()
      flash('46elks kopplat till numret')
    } catch (e: any) { flash(e.message); refreshStatus() }
    setCredBusy(false)
  }
  const sync = async () => {
    try { await telephonyApi.sync(); await refreshStatus(); flash('Numret synkat med 46elks') }
    catch (e: any) { flash(e.message) }
  }

  // Skicka SMS / ring till fritt nummer
  const [to, setTo] = useState('')
  const [msg, setMsg] = useState('')
  const [sending, setSending] = useState(false)
  const sendSms = async () => {
    setSending(true)
    try {
      await telephonyApi.sms({ to, message: msg.trim() })
      setMsg(''); flash('SMS skickat')
      qc.invalidateQueries({ queryKey: ['telephonyLog'] })
    } catch (e: any) { flash(e.message) }
    setSending(false)
  }
  const callNumber = async () => {
    try {
      const r = await telephonyApi.call({ to })
      flash(`Din mobil (${r.ringing}) ringer nu – svara så kopplas ${to}`)
      qc.invalidateQueries({ queryKey: ['telephonyLog'] })
    } catch (e: any) { flash(e.message) }
  }

  const items: TelephonyItem[] = [...(log?.items ?? [])].reverse()

  const openItem = async (it: TelephonyItem) => {
    if (it.orderId) { onOpenOrder(it.orderId); return }
    // Okänd avsändare: förifyll numret och markera som läst.
    setTo(it.peer)
    if (it.direction === 'in' && !it.read) {
      await telephonyApi.markRead({ peer: it.peer }).catch(() => {})
      refreshStatus(); qc.invalidateQueries({ queryKey: ['telephonyLog'] })
    }
    window.scrollTo?.({ top: 0 })
  }

  if (isLoading || !status) {
    return <div style={{ padding: 60, textAlign: 'center', color: 'var(--ink-faint)' }}>
      <Icon name="loader" size={20} style={{ animation: 'spin .8s linear infinite' }} />
    </div>
  }

  return (
    <div style={{ animation: 'fadeUp .35s ease', maxWidth: 920 }}>
      <div style={{ marginBottom: 24 }}>
        <h1>Telefoni</h1>
        <p style={{ fontSize: 13, color: 'var(--ink-faint)', marginTop: 3 }}>
          niptonlines nummer: <strong style={{ color: 'var(--ink-soft)' }}>{status.number}</strong> – vidarekoppling, SMS och uppringning
        </p>
      </div>

      {!status.configured && (
        <Card style={{ marginBottom: 16, background: 'var(--amber-bg)', borderColor: 'transparent' }}>
          <div style={{ fontSize: 13.5, color: 'var(--amber-fg)', fontWeight: 600 }}>
            46elks är inte kopplat än. {isOwner ? 'Fyll i kontouppgifterna längst ner på sidan.' : 'Be en ägare koppla det under Telefoni.'}
          </div>
        </Card>
      )}

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(380px, 1fr))', gap: 16, marginBottom: 16 }}>
        {/* Vidarekoppling */}
        <Card>
          <CardTitle icon="phoneCall">Vidarekoppling</CardTitle>
          <label style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 14, fontWeight: 600, cursor: isOwner ? 'pointer' : 'default' }}>
            <input type="checkbox" checked={status.forwarding.enabled} disabled={!isOwner || fwdBusy || !status.configured}
              onChange={e => saveForwarding({ enabled: e.target.checked })} style={{ width: 18, height: 18 }} />
            {status.forwarding.enabled ? 'På – samtal till numret ringer din mobil' : 'Av – samtal till numret avvisas'}
          </label>
          <div style={{ marginTop: 14 }}>
            <label style={label}>Ring vidare till</label>
            <div style={{ display: 'flex', gap: 8 }}>
              <input value={fwdNumber} onChange={e => setFwdNumber(e.target.value)} placeholder="070-123 45 67"
                disabled={!isOwner} style={input} />
              {isOwner && <Button disabled={fwdBusy || !fwdNumber.trim() || fwdNumber === status.forwarding.number}
                onClick={() => saveForwarding({ number: fwdNumber })}>Spara</Button>}
            </div>
            <p style={hint}>Du ser patientens nummer när det ringer. {!isOwner && 'Bara ägare kan ändra vidarekopplingen.'}</p>
          </div>
        </Card>

        {/* Mitt mobilnummer */}
        <Card>
          <CardTitle icon="user">Mitt mobilnummer</CardTitle>
          <label style={label}>Dit uppringningar kopplas</label>
          <div style={{ display: 'flex', gap: 8 }}>
            <input value={mobile} onChange={e => setMobile(e.target.value)} placeholder={status.forwarding.number || '070-123 45 67'} style={input} />
            <Button disabled={mobile === status.myMobile} onClick={saveMobile}>Spara</Button>
          </div>
          <p style={hint}>
            När du trycker "Ring upp patient" ringer 46elks först din mobil och kopplar sedan patienten, som ser niptonlines nummer.
            {status.callbackTo ? <> Just nu ringer det till <strong>{status.callbackTo}</strong>.</> : ' Lämnar du fältet tomt används vidarekopplingsnumret.'}
          </p>
        </Card>
      </div>

      <PhoneQueueCard isOwner={isOwner} configured={status.configured} flash={flash} onOpenOrder={onOpenOrder} />

      {/* Fritt SMS / samtal */}
      <Card style={{ marginBottom: 16 }}>
        <CardTitle icon="sms">Skicka SMS eller ring ett nummer</CardTitle>
        <div style={{ display: 'grid', gridTemplateColumns: 'minmax(180px, 260px) 1fr', gap: 12 }} className="tel-grid">
          <div>
            <label style={label}>Mottagare</label>
            <input value={to} onChange={e => setTo(e.target.value)} placeholder="070-123 45 67 eller +31 6 …" style={input} />
            {/^\s*(\+|00)(?!46)/.test(to) && <p style={{ ...hint, marginTop: 4 }}>Utländskt nummer: SMS kostar mer, och samtal går bara till svenska nummer.</p>}
            <Button icon="phoneCall" fullWidth style={{ marginTop: 8 }} disabled={!to.trim() || !status.configured} onClick={callNumber}>Ring upp</Button>
          </div>
          <div>
            <label style={label}>Meddelande</label>
            <textarea value={msg} onChange={e => setMsg(e.target.value.slice(0, 640))} rows={4}
              style={{ width: '100%', boxSizing: 'border-box', border: '1.5px solid var(--line)', borderRadius: 10, padding: '10px 12px', fontSize: 13.5, fontFamily: 'inherit', resize: 'vertical' }} />
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginTop: 8 }}>
              <span style={{ fontSize: 12, color: 'var(--ink-faint)' }}>{msg.length}/640 tecken</span>
              <Button variant="primary" icon="send" loading={sending} disabled={sending || !to.trim() || !msg.trim() || !status.configured} onClick={sendSms}>Skicka SMS</Button>
            </div>
          </div>
        </div>
        <p style={hint}>Bara svenska nummer. SMS skickas med avsändarnamnet {status.smsSender} – mottagaren kan inte svara. För SMS till en patient: öppna ordern och välj "Skicka SMS" i menyn (⋯), så sparas det på ordern. Skriv aldrig provsvar i SMS.</p>
      </Card>

      {/* Aktivitet */}
      <Card padding={0} style={{ marginBottom: 16, overflow: 'hidden' }}>
        <div style={{ padding: '18px 24px 12px' }}><CardTitle icon="clock">Senaste aktivitet</CardTitle></div>
        {items.length === 0 ? (
          <div style={{ padding: '8px 24px 28px', fontSize: 13.5, color: 'var(--ink-faint)' }}>Inga samtal eller SMS ännu.</div>
        ) : items.map(it => (
          <button key={it.id} onClick={() => openItem(it)} style={{
            display: 'flex', gap: 12, alignItems: 'flex-start', width: '100%', textAlign: 'left', fontFamily: 'inherit',
            padding: '12px 24px', border: 'none', borderTop: '1px solid var(--line)', cursor: 'pointer',
            background: it.direction === 'in' && !it.read ? 'var(--teal-50)' : 'transparent',
          }}>
            <Icon name={it.kind === 'sms' ? 'sms' : 'phoneCall'} size={17} style={{ color: 'var(--ink-soft)', marginTop: 2, flexShrink: 0 }} />
            <div style={{ minWidth: 0, flex: 1 }}>
              <div style={{ fontSize: 13.5, color: 'var(--ink)', fontWeight: it.direction === 'in' && !it.read ? 700 : 500 }}>
                {it.kind === 'sms' ? (it.direction === 'in' ? 'SMS-svar från' : 'SMS till') : 'Samtal till'}{' '}
                {it.customerName || it.peer}
                {it.orderNumber && <span style={{ fontFamily: 'var(--font-mono)', color: 'var(--teal-700)', marginLeft: 8 }}>{orderLabel(it.orderNumber, 'niptonline', it.market)}</span>}
              </div>
              {it.text && <div style={{ fontSize: 12.5, color: 'var(--ink-soft)', marginTop: 2, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{it.text}</div>}
              <div style={{ fontSize: 11.5, color: 'var(--ink-faint)', marginTop: 2 }}>
                {fmtDateTime(it.createdAt)}{it.direction === 'out' && it.userName ? ` · ${it.userName}` : ''}
                {it.status === 'delivered' && ' · levererat'}{it.status === 'failed' && ' · misslyckades'}
                {!it.orderId && ` · ${it.peer}`}
              </div>
            </div>
          </button>
        ))}
      </Card>

      {/* 46elks-inloggning (ägare) */}
      {isOwner && status.alerts && (
        <Card style={{ marginBottom: 16 }}>
          <CardTitle icon="sms">Aviseringar till din mobil</CardTitle>
          <label style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 14, fontWeight: 600, cursor: 'pointer', marginBottom: 8 }}>
            <input type="checkbox" checked={status.alerts.newOrderSms} disabled={alertBusy || !status.configured}
              onChange={e => saveAlerts({ newOrderSms: e.target.checked }, e.target.checked ? 'SMS vid ny order på' : 'SMS vid ny order av')} />
            SMS när en ny niptonline-order är betald
          </label>
          <label style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 14, fontWeight: 600, cursor: 'pointer', marginBottom: 12 }}>
            <input type="checkbox" checked={status.alerts.mailFailSms} disabled={alertBusy || !status.configured}
              onChange={e => saveAlerts({ mailFailSms: e.target.checked }, e.target.checked ? 'Larm vid misslyckade mejl på' : 'Larm vid misslyckade mejl av')} />
            SMS när ett ordermejl inte kunde skickas
          </label>
          <label style={label}>Skicka till</label>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <input value={alertNumber} onChange={e => setAlertNumber(e.target.value)} placeholder="+46 70 123 45 67" style={{ ...input, maxWidth: 260 }} />
            <Button disabled={alertBusy || !alertNumber.trim() || alertNumber === status.alerts.number} onClick={() => saveAlerts({ number: alertNumber }, 'Numret sparat')}>Spara</Button>
            <Button disabled={alertBusy || !status.configured || !status.alerts.number} onClick={testAlert}>Skicka test-SMS</Button>
          </div>
          <p style={hint}>Texten innehåller bara ordernummer och paket, aldrig patientuppgifter. Misslyckade mejl syns dessutom i klockan i portalen.</p>
        </Card>
      )}

      {isOwner && (
        <Card>
          <CardTitle icon="lock">46elks-koppling</CardTitle>
          <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', marginBottom: 12 }}>
            Status: <strong style={{ color: status.configured ? 'var(--green-fg)' : 'var(--danger)' }}>{status.configured ? 'Uppgifter sparade' : 'Ej konfigurerat'}</strong>
            {status.configured && <> · Numret {status.linked ? 'är kopplat' : 'är inte kopplat än'}</>}
          </p>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: 12, marginBottom: 10 }}>
            <div><label style={label}>API-användarnamn</label>
              <input value={user46} onChange={e => setUser46(e.target.value)} autoComplete="off" placeholder="u…" style={input} /></div>
            <div><label style={label}>API-lösenord</label>
              <input type="password" value={pass46} onChange={e => setPass46(e.target.value)} autoComplete="new-password" placeholder="••••••••" style={input} /></div>
          </div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <Button variant="primary" loading={credBusy} disabled={credBusy || !user46.trim() || !pass46.trim()} onClick={saveCreds}>
              {status.configured ? 'Byt uppgifter' : 'Spara och koppla'}
            </Button>
            {status.configured && <Button onClick={sync}>Synka numret med 46elks</Button>}
          </div>
          <p style={hint}>Uppgifterna sparas krypterade och visas aldrig igen. Hämta dem i 46elks-dashboarden under Account. Spara kopplar numret och pekar inkommande SMS hit.</p>
        </Card>
      )}
    </div>
  )
}
