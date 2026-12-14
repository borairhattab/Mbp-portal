import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { authApi } from '../../lib/api'
import { Icon } from '../ui/Icon'
import { OtpInput } from '../ui/OtpInput'

interface Props {
  onLogin: () => void
  /** Visas överst, t.ex. när sessionen gått ut. */
  notice?: string
}

export function LoginScreen({ onLogin, notice }: Props) {
  const [step, setStep]         = useState<'credentials' | 'totp'>('credentials')
  const [stepToken, setStepToken] = useState('')
  const [userEmail, setUserEmail] = useState('')
  const [totpCode, setTotpCode]  = useState('')
  const [remember, setRemember]  = useState(false)
  const [showPw, setShowPw]      = useState(false)
  const [error, setError]        = useState('')
  const [loading, setLoading]    = useState(false)
  const [totpError, setTotpError]= useState(false)
  const [otpKey, setOtpKey]      = useState(0)

  const { register, handleSubmit, formState: { errors } } = useForm<{ email: string; password: string }>()

  const onCredentials = handleSubmit(async ({ email, password }) => {
    setError('')
    setLoading(true)
    try {
      const res = await authApi.login(email, password)
      setStepToken(res.step_token)
      setUserEmail(res.email)
      setStep('totp')
    } catch (e: any) {
      setError(e.message || 'Inloggningen misslyckades.')
    } finally {
      setLoading(false)
    }
  })

  const onTotp = async () => {
    if (totpCode.length < 6) return
    setLoading(true)
    setTotpError(false)
    setError('')
    try {
      await authApi.verifyTotp(stepToken, totpCode, remember)
      onLogin()
    } catch (e: any) {
      setTotpError(true)
      setError(e.message || 'Felaktig kod.')
      setTotpCode('')
      setOtpKey(k => k + 1)
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    if (totpCode.length === 6 && !loading) onTotp()
  }, [totpCode])

  const base = import.meta.env.BASE_URL

  return (
    <div className="lg-page">
      <style>{LOGIN_CSS}</style>
      <div className="lg-wrap">
        {/* Logotyper – på en ljus platta så att originalfärgerna (rosa/teal) syns mot den mörka bakgrunden */}
        <div className="lg-logos">
          <img src={base + 'logo-minablodprover.png'} alt="Mina Blodprover" className="lg-logo lg-logo-mbp" />
          <span className="lg-logo-divider" aria-hidden="true" />
          <img src={base + 'logo-niptonline.png'} alt="Niptonline" className="lg-logo lg-logo-nipt" />
        </div>

        <div className="lg-card">
          {step === 'credentials' ? (
            <form onSubmit={onCredentials}>
              <h1 className="lg-h">Välkommen tillbaka</h1>
              <p className="lg-sub">Logga in i orderportalen för att hantera beställningar och provsvar.</p>
              {notice && <div className="lg-error" role="status">{notice}</div>}

              <label className="lg-field">
                <span className="lg-label">E-postadress</span>
                <div className="lg-input-wrap">
                  <span className="lg-input-icon"><Icon name="mail" size={17} /></span>
                  <input
                    className="lg-input"
                    type="email"
                    placeholder="din@email.se"
                    autoComplete="email"
                    {...register('email', { required: true })}
                  />
                </div>
                {errors.email && <span className="lg-field-error">E-post krävs</span>}
              </label>

              <label className="lg-field">
                <span className="lg-label">Lösenord</span>
                <div className="lg-input-wrap">
                  <span className="lg-input-icon"><Icon name="lock" size={17} /></span>
                  <input
                    className="lg-input lg-input-pw"
                    type={showPw ? 'text' : 'password'}
                    placeholder="••••••••"
                    autoComplete="current-password"
                    {...register('password', { required: true })}
                  />
                  <button type="button" className="lg-eye" onClick={() => setShowPw(v => !v)} aria-label={showPw ? 'Dölj lösenord' : 'Visa lösenord'}>
                    <Icon name={showPw ? 'eyeOff' : 'eye'} size={17} />
                  </button>
                </div>
              </label>

              <div className="lg-row">
                <label className="lg-remember">
                  <input type="checkbox" checked={remember} onChange={e => setRemember(e.target.checked)} />
                  <span>Kom ihåg den här enheten</span>
                </label>
                <a href="#" className="lg-link">Glömt lösenord?</a>
              </div>

              {error && (
                <div className="lg-error" role="alert">
                  <Icon name="alert" size={16} />
                  {error}
                </div>
              )}

              <button type="submit" className="lg-btn" disabled={loading}>
                {loading ? <Icon name="loader" size={17} style={{ animation: 'spin .8s linear infinite' }} /> : 'Fortsätt'}
              </button>
            </form>
          ) : (
            <div>
              <button
                className="lg-back"
                onClick={() => { setStep('credentials'); setError(''); setTotpCode('') }}
              >
                <Icon name="arrowLeft" size={15} /> Tillbaka
              </button>

              <div className="lg-shield"><Icon name="shield" size={26} /></div>

              <h1 className="lg-h">Bekräfta din identitet</h1>
              <p className="lg-sub">
                Öppna <strong>Microsoft Authenticator</strong> och ange den 6-siffriga koden för{' '}
                <strong>{userEmail}</strong>.
              </p>

              <div className={'lg-otp' + (totpError ? ' lg-otp-err' : '')}>
                <OtpInput key={otpKey} value={totpCode} onChange={setTotpCode} error={totpError} disabled={loading} />
              </div>

              {totpError && (
                <p className="lg-otp-msg">Felaktig kod. Prova igen eller vänta på nästa kod.</p>
              )}

              <p className="lg-hint">Koden roterar var 30:e sekund.</p>

              <button className="lg-btn" disabled={loading || totpCode.length < 6} onClick={onTotp}>
                {loading ? <Icon name="loader" size={17} style={{ animation: 'spin .8s linear infinite' }} /> : 'Verifiera & logga in'}
              </button>
            </div>
          )}
        </div>

        <div className="lg-trust">
          <span><Icon name="shield" size={14} /> Tvåfaktorsinloggning</span>
          <span><Icon name="lock" size={14} /> Krypterad anslutning</span>
        </div>
      </div>
    </div>
  )
}

const LOGIN_CSS = `
.lg-page{
  min-height:100vh; display:flex; align-items:center; justify-content:center;
  padding:32px 16px; position:relative; overflow:hidden; color:#fff;
  background:
    radial-gradient(1000px 600px at 15% 8%, rgba(26,157,171,.35), transparent 60%),
    radial-gradient(900px 600px at 92% 96%, rgba(21,138,154,.28), transparent 60%),
    linear-gradient(160deg,#071E23,#0B2F36 55%,#07242A);
}
.lg-page::before{
  content:""; position:absolute; inset:0; pointer-events:none;
  background-image:linear-gradient(rgba(255,255,255,.035) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.035) 1px,transparent 1px);
  background-size:56px 56px;
  -webkit-mask-image:radial-gradient(circle at 50% 45%,#000,transparent 75%);
          mask-image:radial-gradient(circle at 50% 45%,#000,transparent 75%);
}
.lg-wrap{ position:relative; width:100%; max-width:440px; animation:fadeUp .45s ease; }

.lg-logos{
  display:flex; align-items:center; justify-content:center; gap:18px;
  width:fit-content; max-width:100%; margin:0 auto 26px; padding:10px 22px;
  background:rgba(255,255,255,.96); border-radius:18px;
  box-shadow:0 18px 48px -18px rgba(0,0,0,.55), inset 0 -1px 0 rgba(15,110,123,.08);
}
.lg-logo{ width:auto; display:block; object-fit:contain; }
.lg-logo-mbp{ height:54px; }
.lg-logo-nipt{ height:48px; }
.lg-logo-divider{ width:1px; align-self:stretch; background:linear-gradient(transparent, #D8DFDF 25%, #D8DFDF 75%, transparent); }

.lg-card{
  background:rgba(255,255,255,.07); border:1px solid rgba(255,255,255,.14); border-radius:24px;
  padding:40px 36px; color:#fff;
  -webkit-backdrop-filter:blur(22px); backdrop-filter:blur(22px);
  box-shadow:0 30px 80px -30px rgba(0,0,0,.6), inset 0 1px 0 rgba(255,255,255,.12);
}
.lg-h{ font-family:var(--font-serif); font-weight:400; font-size:36px; line-height:1.15; letter-spacing:-.01em; margin-bottom:8px; color:#fff; }
.lg-sub{ color:rgba(255,255,255,.64); font-size:14.5px; line-height:1.6; margin-bottom:28px; }
.lg-sub strong{ color:#fff; font-weight:600; }

.lg-field{ display:block; margin-bottom:16px; }
.lg-label{ display:block; margin-bottom:7px; font-size:12px; font-weight:600; letter-spacing:.08em; text-transform:uppercase; color:rgba(255,255,255,.7); }
.lg-input-wrap{ position:relative; }
.lg-input-icon{ position:absolute; left:15px; top:50%; transform:translateY(-50%); color:rgba(255,255,255,.45); display:flex; pointer-events:none; }
.lg-input{
  width:100%; height:50px; padding:0 15px 0 44px; font-size:14.5px; color:#fff;
  background:rgba(255,255,255,.06); border:1px solid rgba(255,255,255,.16); border-radius:13px; outline:none;
}
.lg-input-pw{ padding-right:46px; }
.lg-input::placeholder{ color:rgba(255,255,255,.35); }
.lg-input:focus{ border-color:#4FD0DD; background:rgba(255,255,255,.09); box-shadow:0 0 0 4px rgba(79,208,221,.16); }
.lg-input:-webkit-autofill{ -webkit-text-fill-color:#fff; -webkit-box-shadow:0 0 0 1000px #0f3c44 inset; caret-color:#fff; }
.lg-eye{ position:absolute; right:12px; top:50%; transform:translateY(-50%); background:none; border:none; color:rgba(255,255,255,.5); display:flex; padding:4px; cursor:pointer; }
.lg-eye:hover{ color:#fff; }
.lg-field-error{ display:block; margin-top:5px; font-size:12px; color:#FF9C94; }

.lg-row{ display:flex; align-items:center; justify-content:space-between; gap:12px; margin:8px 0 24px; flex-wrap:wrap; }
.lg-remember{ display:flex; align-items:center; gap:8px; cursor:pointer; font-size:13.5px; color:rgba(255,255,255,.68); }
.lg-remember input{ width:16px; height:16px; accent-color:#27B7C6; cursor:pointer; }
.lg-link{ font-size:13px; font-weight:500; color:#7FE0EA; text-decoration:none; }
.lg-link:hover{ text-decoration:underline; }

.lg-error{ display:flex; align-items:center; gap:8px; margin-bottom:16px; padding:10px 14px; border-radius:11px; font-size:13.5px;
  background:rgba(255,120,110,.14); border:1px solid rgba(255,120,110,.35); color:#FFC4BF; }

.lg-btn{
  width:100%; height:52px; display:flex; align-items:center; justify-content:center; gap:8px;
  border:none; border-radius:13px; cursor:pointer; font-family:inherit; font-size:15.5px; font-weight:700; color:#fff;
  background:linear-gradient(135deg,#27B7C6,#158A9A);
  box-shadow:0 10px 30px -10px rgba(39,183,198,.7), inset 0 1px 0 rgba(255,255,255,.3);
  transition:transform .14s, box-shadow .14s, filter .14s;
}
.lg-btn:hover:not(:disabled){ transform:translateY(-1px); filter:brightness(1.06); box-shadow:0 14px 34px -10px rgba(39,183,198,.8), inset 0 1px 0 rgba(255,255,255,.3); }
.lg-btn:disabled{ opacity:.5; cursor:not-allowed; }

.lg-back{ display:flex; align-items:center; gap:6px; margin-bottom:24px; padding:0; background:none; border:none; font-family:inherit; font-size:13.5px; font-weight:600; color:#7FE0EA; cursor:pointer; }
.lg-shield{ width:54px; height:54px; border-radius:16px; display:flex; align-items:center; justify-content:center; margin-bottom:18px;
  background:rgba(79,208,221,.12); border:1px solid rgba(79,208,221,.3); color:#7FE0EA; }

.lg-otp input{
  background:rgba(255,255,255,.07) !important; border:1px solid rgba(255,255,255,.18) !important;
  color:#fff !important; box-shadow:none !important;
}
.lg-otp input[value]:not([value=""]){ border-color:rgba(79,208,221,.6) !important; background:rgba(79,208,221,.1) !important; }
.lg-otp input:focus{ border-color:#4FD0DD !important; box-shadow:0 0 0 4px rgba(79,208,221,.16) !important; }
.lg-otp-err input{ border-color:#FF8A80 !important; background:rgba(255,120,110,.1) !important; }
.lg-otp-msg{ color:#FFB4AD; font-size:13px; margin-top:10px; }
.lg-hint{ font-size:12.5px; color:rgba(255,255,255,.5); margin:14px 0 26px; }

.lg-trust{ display:flex; justify-content:center; gap:18px; flex-wrap:wrap; margin-top:24px; font-size:12.5px; color:rgba(255,255,255,.5); }
.lg-trust span{ display:flex; align-items:center; gap:6px; }

@media (max-width:480px){
  .lg-card{ padding:30px 22px; border-radius:20px; }
  .lg-h{ font-size:30px; }
  .lg-logos{ padding:12px 18px; gap:12px; }
  .lg-logo-mbp{ height:42px; } .lg-logo-nipt{ height:37px; }
}
`
