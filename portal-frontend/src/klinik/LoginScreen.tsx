import { useEffect, useState } from 'react'
import { clinicApi, type Me, type Method } from './api'
import { PasswordInput } from './PasswordInput'

/** Inloggning i två steg: användarnamn + lösenord + val av bekräftelse, sedan sexsiffrig kod. */
export function LoginScreen({ logo, onLoggedIn }: { logo: string; onLoggedIn: (me: Me) => void }) {
  const [username, setUsername] = useState('')
  const [password, setPassword] = useState('')
  const [method, setMethod] = useState<Method | ''>('sms')
  const [step, setStep] = useState<{ token: string; method: Method; mobile: string | null } | null>(null)
  const [code, setCode] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  // Ägare som redan är inloggad i personalportalen kan gå in direkt för en klinik, utan eget klinikkonto.
  const [staff, setStaff] = useState<{ name: string; clinics: { id: number; name: string }[] } | null>(null)
  useEffect(() => { clinicApi.staffClinics().then(setStaff).catch(() => setStaff(null)) }, [])
  const enterAsStaff = async (id: number) => {
    setBusy(true); setError('')
    try { onLoggedIn(await clinicApi.staffLogin(id)) } catch (err) { setError((err as Error).message) } finally { setBusy(false) }
  }

  const submitCred = async (e: React.FormEvent) => {
    e.preventDefault()
    if (!method) return
    setBusy(true); setError('')
    try {
      const r = await clinicApi.login(username, password, method)
      setStep({ token: r.stepToken, method: r.method, mobile: r.mobileMasked }); setCode(''); setPassword('')
    } catch (err) { setError((err as Error).message) } finally { setBusy(false) }
  }

  const submitCode = async (value: string) => {
    if (!step || value.length !== 6) return
    setBusy(true); setError('')
    try { onLoggedIn(await clinicApi.verify(step.token, value)) }
    catch (err) { setError((err as Error).message); setCode('') } finally { setBusy(false) }
  }

  return (
    <div className="kl-login">
      <div className="kl-login-in">
        <div className="kl-logo-pill"><img src={logo} alt="Nipt Online" /></div>
        <div className="kl-login-card">
          {!step ? (
            <form onSubmit={submitCred} style={{ display: 'contents' }}>
              <div><h1>Klinikportalen</h1><p>Registrera provtagningar.</p></div>
              {staff && staff.clinics.length > 0 && (
                <div style={{ display: 'flex', flexDirection: 'column', gap: 10, paddingBottom: 14, borderBottom: '1px solid rgba(255,255,255,.18)' }}>
                  <div style={{ fontSize: 14, color: 'rgba(255,255,255,.85)' }}>Du är inloggad i personalportalen som <strong>{staff.name}</strong>. Gå in direkt som personal:</div>
                  {staff.clinics.map(c => <button key={c.id} type="button" className="kl-pri" disabled={busy} onClick={() => enterAsStaff(c.id)}>{c.name}</button>)}
                  <div style={{ fontSize: 12.5, color: 'rgba(255,255,255,.65)' }}>Allt du gör loggas som personal. Eller logga in med ett klinikkonto nedan.</div>
                </div>
              )}
              <label className="kl-lbl">Användarnamn
                <input className="kl-field" value={username} onChange={e => setUsername(e.target.value)} autoComplete="username" autoCapitalize="none" spellCheck={false} />
              </label>
              <label className="kl-lbl">Lösenord
                <PasswordInput className="kl-field" value={password} onChange={e => setPassword(e.target.value)} autoComplete="current-password" />
              </label>
              <div style={{ fontSize: 13.5, color: 'rgba(255,255,255,.78)' }}>Välj hur du vill bekräfta:</div>
              <div className="kl-meth" role="group" aria-label="Bekräftelsemetod">
                <button type="button" className={method === 'sms' ? 'on' : ''} aria-pressed={method === 'sms'} onClick={() => setMethod('sms')}>SMS-kod</button>
                <button type="button" className={method === 'app' ? 'on' : ''} aria-pressed={method === 'app'} onClick={() => setMethod('app')}>Authenticator</button>
              </div>
              <div style={{ fontSize: 12.5, color: 'rgba(255,255,255,.7)', lineHeight: 1.5 }}>Första gången: välj <strong>SMS-kod</strong>. Authenticator kan du aktivera under Konto när du är inloggad.</div>
              {error && <div className="kl-err" role="alert">{error}</div>}
              <button className="kl-pri" type="submit" disabled={busy || !username || !password || !method}>{busy ? 'Kontrollerar…' : 'Logga in'}</button>
            </form>
          ) : (
            <>
              <button className="kl-back" onClick={() => { setStep(null); setError('') }}>← Tillbaka</button>
              <div>
                <h1>Ange koden</h1>
                <p>{step.method === 'sms' ? `Vi har skickat en 6-siffrig kod med SMS till ${step.mobile ?? 'din mobil'}.` : 'Öppna din authenticator-app och skriv in den 6-siffriga koden.'}</p>
              </div>
              <div className="kl-code">
                {[0, 1, 2, 3, 4, 5].map(i => <span key={i} className={`mono${i === code.length ? ' cur' : ''}`}>{code[i] ?? ''}</span>)}
                <input aria-label="6-siffrig kod" inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code} autoFocus disabled={busy}
                  onChange={e => { const v = e.target.value.replace(/\D/g, '').slice(0, 6); setCode(v); if (v.length === 6) void submitCode(v) }} />
              </div>
              {error && <div className="kl-err" role="alert">{error}</div>}
            </>
          )}
        </div>
      </div>
    </div>
  )
}

/** Visas när personalen skapat kontot eller återställt lösenordet: man måste välja ett eget innan något annat går att göra. */
export function ChangePasswordScreen({ logo, forced, onDone, onLogout }: { logo: string; forced?: boolean; onDone: () => void; onLogout: () => void }) {
  const [cur, setCur] = useState(''); const [pw, setPw] = useState(''); const [pw2, setPw2] = useState('')
  const [error, setError] = useState(''); const [busy, setBusy] = useState(false)
  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    if (pw !== pw2) { setError('De nya lösenorden är inte lika.'); return }
    setBusy(true); setError('')
    try { await clinicApi.changePassword(cur, pw); onDone() } catch (err) { setError((err as Error).message) } finally { setBusy(false) }
  }
  return (
    <div className="kl-login">
      <div className="kl-login-in">
        <div className="kl-logo-pill"><img src={logo} alt="Nipt Online" /></div>
        <form className="kl-login-card" onSubmit={submit}>
          <div><h1>Välj ett eget lösenord</h1><p>{forced ? 'Första gången (eller efter återställning) väljer du ett eget lösenord, minst 8 tecken.' : ''}</p></div>
          <label className="kl-lbl">Nuvarande lösenord<PasswordInput className="kl-field" value={cur} onChange={e => setCur(e.target.value)} autoComplete="current-password" /></label>
          <label className="kl-lbl">Nytt lösenord<PasswordInput className="kl-field" value={pw} onChange={e => setPw(e.target.value)} autoComplete="new-password" /></label>
          <label className="kl-lbl">Upprepa nytt lösenord<PasswordInput className="kl-field" value={pw2} onChange={e => setPw2(e.target.value)} autoComplete="new-password" /></label>
          {error && <div className="kl-err" role="alert">{error}</div>}
          <button className="kl-pri" type="submit" disabled={busy || !cur || pw.length < 8}>{busy ? 'Sparar…' : 'Spara lösenord'}</button>
          <button type="button" className="kl-back" onClick={onLogout}>Logga ut</button>
        </form>
      </div>
    </div>
  )
}
