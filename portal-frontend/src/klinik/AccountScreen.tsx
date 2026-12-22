import { useEffect, useState } from 'react'
import QRCode from 'qrcode'
import { clinicApi, type Me } from './api'
import { PasswordInput } from './PasswordInput'

/** Konto: byt lösenord och aktivera authenticator-app (som alternativ till SMS-kod vid inloggning). */
export function AccountScreen({ me, onChanged }: { me: Me; onChanged: () => void }) {
  const [cur, setCur] = useState(''); const [pw, setPw] = useState(''); const [pw2, setPw2] = useState('')
  const [pwMsg, setPwMsg] = useState(''); const [pwErr, setPwErr] = useState('')
  const [setup, setSetup] = useState<{ secret: string; qr: string } | null>(null)
  const [code, setCode] = useState(''); const [tErr, setTErr] = useState(''); const [tMsg, setTMsg] = useState('')

  useEffect(() => { setSetup(null); setCode('') }, [me.totpEnrolled])

  const changePw = async (e: React.FormEvent) => {
    e.preventDefault(); setPwErr(''); setPwMsg('')
    if (pw !== pw2) { setPwErr('De nya lösenorden är inte lika.'); return }
    try { await clinicApi.changePassword(cur, pw); setPwMsg('Lösenordet är ändrat.'); setCur(''); setPw(''); setPw2('') } catch (err) { setPwErr((err as Error).message) }
  }
  const startSetup = async () => {
    setTErr(''); setTMsg('')
    try { const r = await clinicApi.totpSetup(); setSetup({ secret: r.secret, qr: await QRCode.toDataURL(r.uri, { width: 220, margin: 1 }) }) } catch (err) { setTErr((err as Error).message) }
  }
  const confirm = async (e: React.FormEvent) => {
    e.preventDefault(); setTErr('')
    try { await clinicApi.totpConfirm(code); setTMsg('Authenticator är aktiverad. Du kan välja den vid nästa inloggning.'); onChanged() } catch (err) { setTErr((err as Error).message) }
  }

  return (
    <>
      <h1 className="kl-h1">Konto</h1>
      <div className="kl-card kl-pad"><div className="kl-kv"><span>Inloggad som</span><span style={{ fontWeight: 700 }}>{me.name}{me.title ? `, ${me.title}` : ''} ({me.username})</span></div>
        <div className="kl-kv"><span>Klinik</span><span>{me.clinic.name}</span></div></div>

      {me.staff && <div className="kl-card kl-pad"><div className="kl-msg">Du är inne som personal med personalportalens inloggning. Lösenord och tvåstegsinloggning hanteras där.</div></div>}
      {!me.staff && <>
      <div className="kl-card kl-pad">
        <h2>Authenticator-app</h2>
        {me.totpEnrolled
          ? <div className="kl-msg">Aktiverad. Du kan välja Authenticator när du loggar in.</div>
          : !setup
            ? <><div style={{ fontSize: 14.5 }}>Använd en app som Google Authenticator eller Microsoft Authenticator i stället för SMS-kod.</div>
                <div><button className="kl-sec" onClick={startSetup}>Aktivera authenticator</button></div></>
            : <form className="kl-form" onSubmit={confirm}>
                <div style={{ fontSize: 14.5 }}>Skanna QR-koden i appen och skriv in den sexsiffriga koden den visar.</div>
                <img src={setup.qr} width={220} height={220} alt="QR-kod för authenticator" style={{ borderRadius: 12, border: '1px solid var(--line)' }} />
                <div style={{ fontSize: 12.5, color: 'var(--ink-soft)' }}>Eller skriv in nyckeln för hand: <span className="mono" style={{ wordBreak: 'break-all' }}>{setup.secret}</span></div>
                <label>Kod från appen<input inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code} onChange={e => setCode(e.target.value.replace(/\D/g, ''))} /></label>
                <button className="kl-pri" type="submit" disabled={code.length !== 6}>Bekräfta</button>
              </form>}
        {tErr && <div className="kl-err" role="alert">{tErr}</div>}
        {tMsg && <div className="kl-msg" role="status">{tMsg}</div>}
      </div>

      <div className="kl-card kl-pad">
        <h2>Byt lösenord</h2>
        <form className="kl-form" onSubmit={changePw}>
          <label>Nuvarande lösenord<PasswordInput value={cur} onChange={e => setCur(e.target.value)} autoComplete="current-password" /></label>
          <label>Nytt lösenord (minst 8 tecken)<PasswordInput value={pw} onChange={e => setPw(e.target.value)} autoComplete="new-password" /></label>
          <label>Upprepa nytt lösenord<PasswordInput value={pw2} onChange={e => setPw2(e.target.value)} autoComplete="new-password" /></label>
          {pwErr && <div className="kl-err" role="alert">{pwErr}</div>}
          {pwMsg && <div className="kl-msg" role="status">{pwMsg}</div>}
          <button className="kl-pri" type="submit" disabled={!cur || pw.length < 8}>Spara lösenord</button>
        </form>
      </div>
      </>}
    </>
  )
}
