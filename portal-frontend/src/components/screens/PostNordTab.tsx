import { useState, useEffect } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { postnordApi, PnSettings } from '../../lib/api'
import { Switch } from './AutoMessagesTab'

const lab: React.CSSProperties = { fontSize: 13, fontWeight: 600, marginBottom: 6 }
const hint: React.CSSProperties = { fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 4, lineHeight: 1.5 }

function KeyField({ env, has, value, onChange, flash }: { env: 'prod' | 'sandbox'; has: boolean; value: string; onChange: (v: string) => void; flash: (m: string) => void }) {
  const [busy, setBusy] = useState(false)
  const check = async () => {
    setBusy(true)
    try {
      const r = await postnordApi.check(env)
      flash(r.ok ? `Nyckeln (${env === 'prod' ? 'skarp' : 'test'}) fungerar` : `Nyckeln fungerar inte: ${r.message}`)
    } catch (e: any) { flash(e.message ?? 'Kunde inte kontrollera nyckeln') } finally { setBusy(false) }
  }
  return (
    <div style={{ marginBottom: 14 }}>
      <div style={lab}>Nyckel, {env === 'prod' ? 'skarp (produktion)' : 'test (sandlåda)'} {has && <span style={{ color: 'var(--green-fg)', fontWeight: 700 }}>· sparad</span>}</div>
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center' }}>
        <input
          type="password" autoComplete="off" spellCheck={false} value={value} onChange={e => onChange(e.target.value)}
          placeholder={has ? 'Klistra in en ny nyckel för att byta' : 'Klistra in nyckeln'}
          aria-label={`PostNord-nyckel ${env}`} style={{ height: 38, padding: '0 12px', width: 330, maxWidth: '100%' }}
        />
        <Button variant="secondary" size="sm" loading={busy} disabled={!has && !value.trim()} onClick={check} title="Kontrollerar mot PostNord utan att skapa något">Kontrollera sparad nyckel</Button>
      </div>
    </div>
  )
}

export function PostNordTab({ flash }: { flash: (msg: string) => void }) {
  const qc = useQueryClient()
  const { data, isLoading, error } = useQuery({ queryKey: ['pnSettings'], queryFn: postnordApi.getSettings })
  const [s, setS] = useState<PnSettings | null>(null)
  const [keys, setKeys] = useState<{ prod: string; sandbox: string }>({ prod: '', sandbox: '' })
  const [busy, setBusy] = useState(false)
  useEffect(() => { if (data && !s) setS(data) }, [data, s])

  if (isLoading) return <Card>Laddar…</Card>
  if (error || !data || !s) return <Card>Kunde inte läsa inställningarna.</Card>

  const set = (p: Partial<PnSettings>) => setS({ ...s, ...p })
  const save = async () => {
    setBusy(true)
    try {
      const body: Parameters<typeof postnordApi.saveSettings>[0] = {
        enabled: s.enabled, env: s.env, reference: s.reference, weightKg: s.weightKg, warnOutDays: s.warnOutDays, warnInDays: s.warnInDays, retentionDays: s.retentionDays,
        keys: { ...(keys.prod.trim() ? { prod: keys.prod.trim() } : {}), ...(keys.sandbox.trim() ? { sandbox: keys.sandbox.trim() } : {}) },
      }
      const r = await postnordApi.saveSettings(body)
      setS(r); setKeys({ prod: '', sandbox: '' })
      qc.setQueryData(['pnSettings'], r)
      qc.invalidateQueries({ queryKey: ['pnState'] })
      flash('PostNord-inställningar sparade')
    } catch (e: any) { flash(e.message ?? 'Kunde inte spara') } finally { setBusy(false) }
  }
  const keyOk = s.env === 'prod' ? data.hasKeyProd || keys.prod.trim() !== '' : data.hasKeySandbox || keys.sandbox.trim() !== ''

  return (
    <div style={{ display: 'grid', gap: 16, maxWidth: 780 }}>
      <Card>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 6 }}>
          <h2 style={{ margin: 0 }}>Fraktsedel via PostNord-API</h2>
          <Switch checked={s.enabled} onChange={v => set({ enabled: v })} label="Fraktsedel via PostNord-API" />
        </div>
        <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.55, margin: '0 0 14px' }}>
          På: orderdetaljen får knappen "Skapa fraktsedel" som bokar utgående kit (Home Small Prio) och retur till Life Genomics i ett steg, och visar spårning.
          Av: du använder den gamla PostNord-mallen som förut.
        </p>
        <div style={lab}>Läge</div>
        <div style={{ display: 'flex', gap: 10, marginBottom: 6, flexWrap: 'wrap' }}>
          {(['prod', 'sandbox'] as const).map(e => (
            <button key={e} type="button" onClick={() => set({ env: e })} style={{
              padding: '8px 14px', borderRadius: 10, cursor: 'pointer', fontFamily: 'inherit', fontSize: 13.5, fontWeight: 650,
              border: '1.5px solid ' + (s.env === e ? 'var(--teal)' : 'var(--line)'),
              background: s.env === e ? 'var(--teal-50, var(--surface-2))' : 'var(--surface)', color: s.env === e ? 'var(--teal-700)' : 'var(--ink-soft)',
            }}>{e === 'prod' ? 'Skarp (riktiga försändelser)' : 'Test (sandlåda, inget skickas)'}</button>
          ))}
        </div>
        {s.env === 'sandbox' && <div style={{ ...hint, color: 'var(--amber-fg)' }}>Testläge: etiketterna får texten TEST och ingen försändelse skapas hos PostNord.</div>}
        {s.enabled && !keyOk && <div style={{ ...hint, color: 'var(--danger)' }}>Nyckel saknas för valt läge, så knappen visas inte förrän den är sparad.</div>}
      </Card>

      <Card>
        <h2 style={{ margin: '0 0 12px' }}>Nycklar</h2>
        <KeyField env="prod" has={data.hasKeyProd} value={keys.prod} onChange={v => setKeys(k => ({ ...k, prod: v }))} flash={flash} />
        <KeyField env="sandbox" has={data.hasKeySandbox} value={keys.sandbox} onChange={v => setKeys(k => ({ ...k, sandbox: v }))} flash={flash} />
        <div style={hint}>Nycklarna sparas krypterade och visas aldrig igen. Klistra in en ny för att byta. Spara först, kontrollera sedan.</div>
      </Card>

      <Card>
        <h2 style={{ margin: '0 0 12px' }}>Etiketter</h2>
        <div style={{ marginBottom: 14 }}>
          <div style={lab}>Referens som skrivs ut på etiketterna</div>
          <input value={s.reference} maxLength={35} onChange={e => set({ reference: e.target.value })} style={{ height: 38, padding: '0 12px', width: 280, maxWidth: '100%' }} />
          <div style={hint}>Ordernumret skickas som en andra referens till PostNord men skrivs inte ut.</div>
        </div>
        <div style={{ marginBottom: 14 }}>
          <div style={lab}>Vikt per paket (kg)</div>
          <input type="number" step="0.05" min={0.05} max={3} value={s.weightKg} onChange={e => set({ weightKg: Number(e.target.value) || 0.5 })} style={{ height: 38, padding: '0 12px', width: 110 }} />
        </div>
        <h2 style={{ margin: '18px 0 12px' }}>Paket på väg</h2>
        <div style={{ display: 'flex', gap: 22, flexWrap: 'wrap', marginBottom: 14 }}>
          <div>
            <div style={lab}>Markera kit som oinlämnat efter (dagar)</div>
            <input type="number" min={1} max={30} value={s.warnOutDays} onChange={e => set({ warnOutDays: Number(e.target.value) || 2 })} style={{ height: 38, padding: '0 12px', width: 90 }} />
          </div>
          <div>
            <div style={lab}>Markera retur som ej inlämnad efter (dagar)</div>
            <input type="number" min={1} max={60} value={s.warnInDays} onChange={e => set({ warnInDays: Number(e.target.value) || 7 })} style={{ height: 38, padding: '0 12px', width: 90 }} />
          </div>
          <div>
            <div style={lab}>Radera kunduppgifter på manuella fraktsedlar efter (dagar)</div>
            <input type="number" min={7} max={365} value={s.retentionDays} onChange={e => set({ retentionDays: Number(e.target.value) || 30 })} style={{ height: 38, padding: '0 12px', width: 90 }} />
          </div>
        </div>
        <div style={{ ...hint, marginBottom: 16 }}>Returen räknas från att kitet levererats. Raderingen gäller namn, adress, telefon, e-post, etikett och QR på manuella fraktsedlar, räknat från leverans. Försändelsenummer och status finns kvar.</div>
        <div style={{ fontSize: 13, color: 'var(--ink-soft)', lineHeight: 1.6 }}>
          Kundnummer {s.customerNumber} · {s.sender.name}, {s.sender.street}, {s.sender.postcode} {s.sender.city}<br />
          Utgående tjänst {s.serviceOut} (PostNord Home Small Prio) · Retur tjänst {s.serviceRet} (PostNord Return)
        </div>
      </Card>

      <div><Button variant="primary" loading={busy} onClick={save}>Spara</Button></div>
    </div>
  )
}
