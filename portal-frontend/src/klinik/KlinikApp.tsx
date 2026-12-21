import { useEffect, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Users, Package, ShieldCheck, CalendarDays } from 'lucide-react'
import { clinicApi, setUnauthorizedHandler, type Me } from './api'
import { LoginScreen, ChangePasswordScreen } from './LoginScreen'
import { PatientsScreen } from './PatientsScreen'
import { PatientScreen } from './PatientScreen'
import { TidbokScreen } from './TidbokScreen'
import { KitsScreen } from './KitsScreen'
import { AccountScreen } from './AccountScreen'

const LOGO = `${import.meta.env.BASE_URL}logo-niptonline.png`
type Tab = 'patients' | 'tidbok' | 'kits' | 'account'

export function KlinikApp() {
  const qc = useQueryClient()
  const [me, setMe] = useState<Me | null | undefined>(undefined)   // undefined = laddar, null = utloggad
  const [tab, setTab] = useState<Tab>('patients')
  const [patientId, setPatientId] = useState<number | null>(null)

  useEffect(() => {
    setUnauthorizedHandler(() => { setMe(null); qc.clear() })
    clinicApi.me().then(setMe).catch(() => setMe(null))
    return () => setUnauthorizedHandler(null)
  }, [qc])

  const logout = async () => {
    try { await clinicApi.logout() } catch { /* ignoreras: vi loggar ut lokalt ändå */ }
    qc.clear(); setMe(null); setTab('patients'); setPatientId(null)
  }

  if (me === undefined) return <div className="kl-login"><div className="kl-login-in" style={{ alignItems: 'center' }}>Laddar…</div></div>
  if (me === null) return <LoginScreen logo={LOGO} onLoggedIn={setMe} />
  if (me.mustChange) return <ChangePasswordScreen logo={LOGO} forced onDone={() => clinicApi.me().then(setMe)} onLogout={logout} />

  const go = (t: Tab) => { setTab(t); setPatientId(null) }
  const nav = (t: Tab, label: string, icon: React.ReactNode, extra = '') => (
    <button className={`kl-nav${tab === t ? ' on' : ''}${extra}`} onClick={() => go(t)} aria-current={tab === t ? 'page' : undefined}>{icon}{label}</button>
  )
  const items = (extra = '') => (<>
    {nav('patients', 'Patienter', <Users size={19} aria-hidden />, extra)}
    {nav('tidbok', 'Tidbok', <CalendarDays size={19} aria-hidden />, extra)}
    {nav('kits', 'Provkit', <Package size={19} aria-hidden />, extra)}
    {nav('account', 'Konto', <ShieldCheck size={19} aria-hidden />, extra)}
  </>)

  return (
    <div className="kl-app">
      <nav className="kl-side" aria-label="Meny">
        <img src={LOGO} alt="Nipt Online" />
        {items()}
        <div className="kl-who"><b>{me.clinic.name}</b>{me.name}{me.title ? `, ${me.title}` : ''}<br /><button onClick={logout}>Logga ut</button></div>
      </nav>
      <div className="kl-main">
        <header className="kl-top"><img src={LOGO} alt="Nipt Online" /><button className="kl-sec" onClick={logout}>Logga ut</button></header>
        <main className="kl-page" style={tab === 'tidbok' ? { maxWidth: 1180 } : undefined}>
          {tab === 'patients' && (patientId === null
            ? <PatientsScreen onOpen={setPatientId} />
            : <PatientScreen id={patientId} onBack={() => setPatientId(null)} />)}
          {tab === 'tidbok' && (patientId === null
            ? <TidbokScreen onOpen={setPatientId} />
            : <PatientScreen id={patientId} onBack={() => setPatientId(null)} />)}
          {tab === 'kits' && <KitsScreen />}
          {tab === 'account' && <AccountScreen me={me} onChanged={() => clinicApi.me().then(setMe)} />}
        </main>
        <div className="kl-tabs">{items()}</div>
      </div>
    </div>
  )
}
