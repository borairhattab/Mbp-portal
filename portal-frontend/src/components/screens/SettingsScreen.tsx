import { useState } from 'react'
import { useQuery, useMutation, useQueryClient, useInfiniteQuery } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { Icon } from '../ui/Icon'
import { Avatar } from '../ui/Avatar'
import { Modal, ConfirmModal } from '../ui/Modal'
import { Menu, MenuItem, MenuDivider } from '../ui/Menu'
import { OtpInput } from '../ui/OtpInput'
import { PortalUser, Role, AccessLogEntry, CatalogEntry } from '../../types'
import { usersApi, logsApi, catalogApi, authApi, adsApi, partnerKeysApi, partnerWebhookApi, provitaliaApi, PartnerKey } from '../../lib/api'
import { PaketScreen } from './PaketScreen'
import { DeviationsScreen } from './DeviationsScreen'
import { InvoicingScreen } from './InvoicingScreen'
import { AutoMessagesTab } from './AutoMessagesTab'
import { PostNordTab } from './PostNordTab'
import { EconomyTab } from './EconomyTab'
import { ViviTab } from './ViviTab'
import { KlinikerTab } from './KlinikerTab'
import { AvtalTab } from './AvtalTab'
import { userTitle } from '../../lib/userLabel'
import { fmtDateTime, parseTs, TZ, KATEGORIER, MATERIAL_OPTIONS } from '../../lib/utils'

type Tab = 'anvandare' | 'sakerhet' | 'atkomstlogg' | 'provkatalog' | 'ads' | 'partner' | 'provpaket' | 'avvikelser' | 'fakturering' | 'utskick' | 'postnord' | 'ekonomi' | 'vivi' | 'kliniker' | 'avtal'

interface Props {
  currentUser: PortalUser
  flash: (msg: string) => void
  onLogout?: () => void
  onOpenOrder: (id: number) => void
  deviationCount?: number
}

export function SettingsScreen({ currentUser, flash, onLogout, onOpenOrder, deviationCount = 0 }: Props) {
  // Aktiv flik sparas i sessionStorage så att refresh landar på samma flik.
  const [tab, setTabState] = useState<Tab>(() => {
    const ownerTabs: Tab[] = ['anvandare', 'provkatalog', 'ads', 'partner', 'fakturering', 'utskick', 'postnord', 'ekonomi', 'vivi', 'avtal']
    try {
      const saved = sessionStorage.getItem('mbp_settings_tab') as Tab | null
      if (saved && ['anvandare', 'sakerhet', 'atkomstlogg', 'provkatalog', 'ads', 'partner', 'provpaket', 'avvikelser', 'fakturering', 'ekonomi', 'vivi', 'kliniker', 'avtal'].includes(saved)
          && (currentUser.role === 'agare' || !ownerTabs.includes(saved))) return saved
    } catch { /* ignore */ }
    return currentUser.role === 'agare' ? 'anvandare' : 'sakerhet'
  })
  const setTab = (t: Tab) => {
    setTabState(t)
    try { sessionStorage.setItem('mbp_settings_tab', t) } catch { /* ignore */ }
  }

  const tabs: { key: Tab; label: string; ownerOnly?: boolean; desktopOnly?: boolean; badge?: number }[] = [
    { key: 'provpaket',   label: 'Provpaket' },
    { key: 'avvikelser',  label: 'Avvikelser',     badge: deviationCount },
    { key: 'fakturering', label: 'Fakturering',    ownerOnly: true, desktopOnly: true },
    { key: 'ekonomi',     label: 'Ekonomi',        ownerOnly: true },
    { key: 'anvandare',   label: 'Användare',      ownerOnly: true },
    { key: 'sakerhet',    label: 'Säkerhet & 2FA' },
    { key: 'atkomstlogg', label: 'Åtkomstlogg' },
    { key: 'provkatalog', label: 'Provkatalog',    ownerOnly: true },
    { key: 'ads',         label: 'Google Ads',     ownerOnly: true },
    { key: 'partner',     label: 'Partner-API',    ownerOnly: true },
    { key: 'utskick',     label: 'Automatiska utskick', ownerOnly: true },
    { key: 'postnord',    label: 'PostNord',       ownerOnly: true },
    { key: 'vivi',        label: 'Vivi Care',      ownerOnly: true },
    { key: 'kliniker',    label: 'Kliniker' },
    { key: 'avtal',       label: 'Avtal',          ownerOnly: true },
  ]

  return (
    <div style={{ animation: 'fadeUp .35s ease' }}>
      <h1 style={{ marginBottom: 24 }}>Inställningar</h1>

      {/* Tabs */}
      <div className="settings-tabs">
        {tabs
          .filter(t => !t.ownerOnly || currentUser.role === 'agare')
          .map(t => (
            <button
              key={t.key}
              className={t.desktopOnly ? 'hide-mobile' : undefined}
              onClick={() => setTab(t.key)}
              style={{
                whiteSpace: 'nowrap',
                padding: '10px 18px', background: 'none', border: 'none',
                borderBottom: '2px solid ' + (tab === t.key ? 'var(--teal)' : 'transparent'),
                fontSize: 14, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit',
                color: tab === t.key ? 'var(--teal-700)' : 'var(--ink-soft)',
                marginBottom: -1, transition: 'color .12s',
              }}
            >
              {t.label}
              {!!t.badge && (
                <span style={{
                  marginLeft: 7, fontSize: 11.5, fontWeight: 700, padding: '1px 8px', borderRadius: 999,
                  background: 'var(--amber-bg)', color: 'var(--amber-fg)',
                }}>{t.badge}</span>
              )}
            </button>
          ))}
      </div>

      {tab === 'provpaket'   && <PaketScreen currentUser={currentUser} flash={flash} />}
      {tab === 'avvikelser'  && <DeviationsScreen currentUser={currentUser} flash={flash} onOpenOrder={onOpenOrder} />}
      {tab === 'fakturering' && currentUser.role === 'agare' && <InvoicingScreen flash={flash} onOpenOrder={onOpenOrder} />}
      {tab === 'ekonomi' && currentUser.role === 'agare' && <EconomyTab flash={flash} />}
      {tab === 'anvandare'   && <UsersTab currentUser={currentUser} flash={flash} />}
      {tab === 'sakerhet'    && <SecurityTab currentUser={currentUser} flash={flash} />}
      {tab === 'atkomstlogg' && <LogTab />}
      {tab === 'provkatalog' && currentUser.role === 'agare' && <CatalogTab flash={flash} />}
      {tab === 'ads' && currentUser.role === 'agare' && <AdsTab flash={flash} />}
      {tab === 'partner' && currentUser.role === 'agare' && <PartnerTab flash={flash} />}
      {tab === 'utskick' && currentUser.role === 'agare' && <AutoMessagesTab flash={flash} />}
      {tab === 'postnord' && currentUser.role === 'agare' && <PostNordTab flash={flash} />}
      {tab === 'vivi' && currentUser.role === 'agare' && <ViviTab flash={flash} />}
      {tab === 'kliniker' && <KlinikerTab currentUser={currentUser} flash={flash} />}
      {tab === 'avtal' && currentUser.role === 'agare' && <AvtalTab currentUser={currentUser} flash={flash} />}

      {/* Logga ut — visas bara på mobil */}
      {onLogout && (
        <div className="hide-desktop" style={{ marginTop: 32 }}>
          <button
            onClick={onLogout}
            style={{
              width: '100%', padding: '13px 20px',
              borderRadius: 'var(--r-btn)', border: '1.5px solid var(--danger)',
              background: 'var(--danger-bg)', color: 'var(--danger)',
              fontSize: 14, fontWeight: 700, cursor: 'pointer',
              display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 8,
              fontFamily: 'inherit',
            }}
          >
            <Icon name="logout" size={16} />
            Logga ut
          </button>
        </div>
      )}
    </div>
  )
}

/* ===== Google Ads – offline-konverteringar ===== */
function AdsTab({ flash }: { flash: (msg: string) => void }) {
  const qc = useQueryClient()
  const { data, isLoading } = useQuery({ queryKey: ['adsConversions'], queryFn: adsApi.preview })
  const [busy, setBusy] = useState(false)

  const download = async () => {
    setBusy(true)
    try {
      const res = await adsApi.exportCsv()
      if (!res.count) { flash('Inga nya konverteringar att exportera'); return }
      const blob = new Blob([res.csv], { type: 'text/csv;charset=utf-8' })
      const url = URL.createObjectURL(blob)
      const a = document.createElement('a')
      a.href = url; a.download = res.filename
      document.body.appendChild(a); a.click(); a.remove()
      URL.revokeObjectURL(url)
      qc.invalidateQueries({ queryKey: ['adsConversions'] })
      flash(res.count + ' konverteringar exporterade')
    } catch (e: any) { flash(e.message ?? 'Kunde inte skapa filen') } finally { setBusy(false) }
  }

  return (
    <Card>
      <h2 style={{ marginBottom: 6 }}>Köpsignal till Google Ads</h2>
      <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, marginBottom: 18, maxWidth: 640 }}>
        Skapar en fil som du själv laddar upp i Google Ads, så att Ads kan se vilka annonsklick som ledde till ett köp
        (per kampanj och sökord). <strong>Inget skickas automatiskt</strong> – inget lämnar systemet förrän du laddar upp filen.
      </p>

      <div style={{ background: 'var(--surface-2)', borderRadius: 12, padding: '14px 16px', marginBottom: 18, fontSize: 13, lineHeight: 1.65, maxWidth: 640 }}>
        <div style={{ fontWeight: 700, marginBottom: 6 }}>Det här ingår i filen</div>
        Annonsklickets ID (gclid), tidpunkten för köpet och ett fast värde ({data?.value ?? '1'} kr) med namnet <span className="mono">{data?.conversionName ?? 'Kop import'}</span>.<br />
        <strong>Ingår inte:</strong> namn, e-post, ordernummer, paket, ordervärde eller andra personuppgifter.
        Värdet är medvetet fast eftersom priset annars skulle avslöja paketet (till exempel tvillingar).
        Bara köp där besökaren godkänt marknadsföring har ett klick-ID.
      </div>

      <div style={{ display: 'flex', alignItems: 'center', gap: 16, flexWrap: 'wrap', marginBottom: 22 }}>
        <div>
          <div style={{ fontSize: 28, fontWeight: 800, lineHeight: 1 }}>{isLoading ? '–' : data?.pending ?? 0}</div>
          <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 4 }}>nya köp att exportera</div>
        </div>
        <Button variant="primary" icon="download" loading={busy} disabled={!data?.pending} onClick={download}>
          Ladda ner konverteringsfil
        </Button>
      </div>

      <div style={{ fontSize: 13, color: 'var(--ink-soft)', lineHeight: 1.7, maxWidth: 640 }}>
        <div style={{ fontWeight: 700, color: 'var(--ink)', marginBottom: 4 }}>Så laddar du upp</div>
        1. I Google Ads: Mål, Konverteringar, Uppladdningar, Ny uppladdning, välj CSV-filen.<br />
        2. Konverteringsåtgärden i Ads måste heta exakt <span className="mono">{data?.conversionName ?? 'Kop import'}</span> (typ: importera klick).<br />
        3. Ladda upp inom 90 dagar efter klicket. Redan exporterade köp tas inte med igen.
      </div>
    </Card>
  )
}

/* ===== Partner-API (Provitalia): API-nycklar ===== */
function PartnerTab({ flash }: { flash: (msg: string) => void }) {
  const qc = useQueryClient()
  const { data: keys = [], isLoading } = useQuery({ queryKey: ['partnerKeys'], queryFn: partnerKeysApi.list })

  const [createOpen, setCreateOpen] = useState(false)
  const [label, setLabel]           = useState('')
  const [allow, setAllow]           = useState('')
  const [busy, setBusy]             = useState(false)
  const [newKey, setNewKey]         = useState<string | null>(null)
  const [revoke, setRevoke]         = useState<PartnerKey | null>(null)
  const [edit, setEdit]             = useState<PartnerKey | null>(null)
  const [editAllow, setEditAllow]   = useState('')

  const refresh = () => qc.invalidateQueries({ queryKey: ['partnerKeys'] })

  const create = async () => {
    if (!label.trim()) return
    setBusy(true)
    try {
      const res = await partnerKeysApi.create(label.trim(), allow)
      setCreateOpen(false); setLabel(''); setAllow('')
      setNewKey(res.key)
      refresh()
    } catch (e: any) { flash(e.message ?? 'Kunde inte skapa nyckeln') } finally { setBusy(false) }
  }

  const doRevoke = async () => {
    if (!revoke) return
    setBusy(true)
    try {
      await partnerKeysApi.revoke(revoke.id)
      setRevoke(null); refresh(); flash('Nyckeln är spärrad')
    } catch (e: any) { flash(e.message ?? 'Kunde inte spärra') } finally { setBusy(false) }
  }

  const saveAllow = async () => {
    if (!edit) return
    setBusy(true)
    try {
      await partnerKeysApi.update(edit.id, editAllow)
      setEdit(null); refresh(); flash('IP-begränsningen är sparad')
    } catch (e: any) { flash(e.message ?? 'Kunde inte spara') } finally { setBusy(false) }
  }

  const copy = async (text: string) => {
    try { await navigator.clipboard.writeText(text); flash('Kopierat') } catch { flash('Kunde inte kopiera, markera och kopiera för hand') }
  }

  const lbl = { fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 6 } as const

  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 16, marginBottom: 20, flexWrap: 'wrap' }}>
        <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, maxWidth: 640, margin: 0 }}>
          API-nycklar som Provitalia använder för att skicka beställningar till oss. Nyckeln visas <strong>bara en gång</strong> när
          den skapas, så kopiera den direkt och skicka den säkert till Provitalias utvecklare. Spärrar du en nyckel slutar den fungera direkt.
        </p>
        <Button variant="primary" icon="plus" onClick={() => setCreateOpen(true)}>Skapa nyckel</Button>
      </div>

      <Card padding={0}>
        <div className="table-scroll">
          <table style={{ width: '100%', borderCollapse: 'collapse' }}>
            <thead>
              <tr>
                {['Beteckning', 'Nyckel', 'IP-begränsning', 'Skapad', 'Senast använd', 'Status', ''].map(h => (
                  <th key={h} style={{ textAlign: 'left', padding: '12px 16px', fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)', borderBottom: '1px solid var(--line)' }}>{h}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {keys.map(k => (
                <tr key={k.id} style={{ borderBottom: '1px solid var(--line)', opacity: k.active ? 1 : 0.6 }}>
                  <td style={{ padding: '14px 16px', fontSize: 13.5, fontWeight: 600 }}>{k.label}</td>
                  <td style={{ padding: '14px 16px', fontSize: 13 }}><span className="mono">{k.prefix}…</span></td>
                  <td style={{ padding: '14px 16px', fontSize: 12.5, color: k.ip_allowlist ? 'var(--ink)' : 'var(--ink-faint)', whiteSpace: 'pre-line' }}>
                    {k.ip_allowlist || 'Ingen (alla IP-adresser)'}
                  </td>
                  <td style={{ padding: '14px 16px', fontSize: 13, color: 'var(--ink-faint)' }}>
                    {fmtDateTime(k.created_at)}{k.created_by ? <div style={{ fontSize: 12 }}>{k.created_by}</div> : null}
                  </td>
                  <td style={{ padding: '14px 16px', fontSize: 13, color: 'var(--ink-faint)' }}>
                    {k.last_used_at ? <>{fmtDateTime(k.last_used_at)}<div style={{ fontSize: 12 }}>{k.last_used_ip}</div></> : 'Aldrig'}
                  </td>
                  <td style={{ padding: '14px 16px' }}>
                    <span style={{
                      fontSize: 12.5, fontWeight: 600, padding: '3px 10px', borderRadius: 999,
                      background: k.active ? 'var(--green-bg)' : 'var(--slate-bg)',
                      color: k.active ? 'var(--green-fg)' : 'var(--slate-fg)',
                    }}>{k.active ? 'Aktiv' : 'Spärrad'}</span>
                  </td>
                  <td style={{ padding: '14px 16px' }}>
                    {k.active && (
                      <Menu trigger={
                        <button style={{ background: 'none', border: 'none', cursor: 'pointer', color: 'var(--ink-soft)', padding: 4, borderRadius: 8, display: 'flex' }}>
                          <Icon name="dots" size={16} />
                        </button>
                      }>
                        <MenuItem icon="edit" onClick={() => { setEdit(k); setEditAllow(k.ip_allowlist) }}>Ändra IP-begränsning</MenuItem>
                        <MenuDivider />
                        <MenuItem icon="trash" danger onClick={() => setRevoke(k)}>Spärra nyckeln</MenuItem>
                      </Menu>
                    )}
                  </td>
                </tr>
              ))}
              {!isLoading && keys.length === 0 && (
                <tr><td colSpan={7} style={{ padding: '28px 16px', textAlign: 'center', fontSize: 13.5, color: 'var(--ink-faint)' }}>
                  Inga nycklar ännu. Skapa en när Provitalia ska börja skicka beställningar.
                </td></tr>
              )}
            </tbody>
          </table>
        </div>
      </Card>

      <WebhookCard flash={flash} />
      <AutoDeleteCard flash={flash} />
      <CorrectionsCard flash={flash} />

      <Modal
        open={createOpen}
        onClose={() => setCreateOpen(false)}
        title="Skapa API-nyckel"
        footer={<>
          <Button variant="secondary" onClick={() => setCreateOpen(false)}>Avbryt</Button>
          <Button variant="primary" loading={busy} disabled={!label.trim()} onClick={create}>Skapa nyckel</Button>
        </>}
      >
        <div style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
          <div>
            <label style={lbl}>Beteckning</label>
            <input value={label} onChange={e => setLabel(e.target.value)} maxLength={100} placeholder="t.ex. Provitalia produktion" style={{ width: '100%', height: 42, padding: '0 12px' }} />
          </div>
          <div>
            <label style={lbl}>Tillåtna IP-adresser (valfritt)</label>
            <textarea value={allow} onChange={e => setAllow(e.target.value)} rows={3} placeholder="En per rad, t.ex. 203.0.113.5 eller 198.51.100.0/24" style={{ width: '100%', padding: '10px 12px', fontFamily: 'inherit' }} />
            <p style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 6 }}>
              Lämna tomt tills du vet Provitalias serveradresser. Du kan lägga till dem senare. Med en lista nekas alla andra adresser.
            </p>
          </div>
        </div>
      </Modal>

      <Modal
        open={newKey !== null}
        onClose={() => setNewKey(null)}
        title="Din nya API-nyckel"
        footer={<Button variant="primary" onClick={() => setNewKey(null)}>Jag har kopierat nyckeln</Button>}
      >
        <p style={{ fontSize: 13.5, lineHeight: 1.6, marginBottom: 12 }}>
          <strong>Spara nyckeln nu.</strong> Den visas inte igen. Tappar du bort den får du spärra den och skapa en ny.
        </p>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <input readOnly value={newKey ?? ''} onFocus={e => e.currentTarget.select()} className="mono" style={{ flex: 1, height: 42, padding: '0 12px', fontSize: 13 }} />
          <Button variant="secondary" icon="copy" onClick={() => newKey && copy(newKey)}>Kopiera</Button>
        </div>
      </Modal>

      <Modal
        open={!!edit}
        onClose={() => setEdit(null)}
        title={`IP-begränsning – ${edit?.label ?? ''}`}
        footer={<>
          <Button variant="secondary" onClick={() => setEdit(null)}>Avbryt</Button>
          <Button variant="primary" loading={busy} onClick={saveAllow}>Spara</Button>
        </>}
      >
        <textarea value={editAllow} onChange={e => setEditAllow(e.target.value)} rows={4} placeholder="En per rad. Tomt = alla adresser tillåtna." style={{ width: '100%', padding: '10px 12px', fontFamily: 'inherit' }} />
        <p style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 6 }}>
          Adresser (t.ex. 203.0.113.5) eller IPv4-nät (t.ex. 198.51.100.0/24). Ändras direkt.
        </p>
      </Modal>

      <ConfirmModal
        open={!!revoke}
        onClose={() => setRevoke(null)}
        onConfirm={doRevoke}
        title="Spärra nyckeln"
        confirmLabel="Spärra"
        danger
        loading={busy}
        body={<>Nyckeln <strong>{revoke?.label}</strong> slutar fungera direkt och kan inte aktiveras igen. Provitalia kan då inte skicka eller hämta något tills de fått en ny nyckel.</>}
      />
    </div>
  )
}

/* Webhook-inställningar: dit vi skickar besked till Provitalia (t.ex. "remiss skickad") */
function WebhookCard({ flash }: { flash: (msg: string) => void }) {
  const qc = useQueryClient()
  const { data, isLoading } = useQuery({ queryKey: ['partnerWebhook'], queryFn: partnerWebhookApi.get })
  const [url, setUrl]           = useState('')
  const [dirty, setDirty]       = useState(false)
  const [busy, setBusy]         = useState<string | null>(null)
  const [secret, setSecret]     = useState<string | null>(null)
  const [confirmSecret, setConfirmSecret] = useState(false)
  const [testRes, setTestRes]   = useState<{ ok: boolean; http: number | null; error: string } | null>(null)

  const shownUrl = dirty ? url : (data?.url ?? '')
  const refresh = () => qc.invalidateQueries({ queryKey: ['partnerWebhook'] })

  const saveUrl = async () => {
    setBusy('url')
    try { await partnerWebhookApi.setUrl(url.trim()); setDirty(false); setTestRes(null); refresh(); flash(url.trim() ? 'Webhook-adressen är sparad' : 'Webhook-adressen är borttagen') }
    catch (e: any) { flash(e.message ?? 'Kunde inte spara') } finally { setBusy(null) }
  }
  const makeSecret = async () => {
    setBusy('secret'); setConfirmSecret(false)
    try { const r = await partnerWebhookApi.secret(); setSecret(r.secret); refresh() }
    catch (e: any) { flash(e.message ?? 'Kunde inte skapa hemligheten') } finally { setBusy(null) }
  }
  const runTest = async () => {
    setBusy('test'); setTestRes(null)
    try { setTestRes(await partnerWebhookApi.test()) }
    catch (e: any) { flash(e.message ?? 'Kunde inte skicka testet') } finally { setBusy(null) }
  }
  const copy = async (text: string) => {
    try { await navigator.clipboard.writeText(text); flash('Kopierat') } catch { flash('Kunde inte kopiera, markera och kopiera för hand') }
  }

  return (
    <Card style={{ marginTop: 20 }}>
      <h2 style={{ marginBottom: 6 }}>Webhook till Provitalia</h2>
      <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, maxWidth: 680, marginBottom: 16 }}>
        När du markerar "Remiss skickad" skickar systemet ett automatiskt besked till den här adressen hos Provitalia, så att de kan
        säga till patienten att gå och provta. Beskedet innehåller bara order-id och händelse, inga personuppgifter, och signeras med hemligheten nedan.
        Adressen får du av Provitalias utvecklare. Tills den är inlagd väntar beskeden och skickas automatiskt när den finns.
      </p>

      <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 6 }}>Webhook-adress (https)</label>
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginBottom: 18 }}>
        <input value={shownUrl} onChange={e => { setUrl(e.target.value); setDirty(true) }} placeholder="https://…"
          style={{ flex: 1, minWidth: 260, height: 42, padding: '0 12px' }} disabled={isLoading} />
        <Button variant="primary" loading={busy === 'url'} disabled={!dirty} onClick={saveUrl}>Spara</Button>
      </div>

      <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 6 }}>Signeringshemlighet</label>
      <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap', marginBottom: 18 }}>
        <span className="mono" style={{ fontSize: 13, color: 'var(--ink-soft)' }}>{data?.hasSecret ? `${data.secretPrefix}…` : 'Ingen hemlighet skapad'}</span>
        <Button variant="secondary" loading={busy === 'secret'} onClick={() => data?.hasSecret ? setConfirmSecret(true) : makeSecret()}>
          {data?.hasSecret ? 'Byt hemlighet' : 'Skapa hemlighet'}
        </Button>
      </div>

      <div style={{ display: 'flex', gap: 12, alignItems: 'center', flexWrap: 'wrap' }}>
        <Button variant="secondary" icon="send" loading={busy === 'test'} disabled={!data?.url || !data?.hasSecret} onClick={runTest}>Skicka testanrop</Button>
        {testRes && (
          <span style={{ fontSize: 13, fontWeight: 600, color: testRes.ok ? 'var(--green-fg)' : 'var(--danger)' }}>
            {testRes.ok ? `Mottagaren svarade ${testRes.http}. Det fungerar.` : `Misslyckades: ${testRes.error || 'inget svar'}`}
          </span>
        )}
      </div>

      <Modal
        open={secret !== null}
        onClose={() => setSecret(null)}
        title="Din webhook-hemlighet"
        footer={<Button variant="primary" onClick={() => setSecret(null)}>Jag har kopierat hemligheten</Button>}
      >
        <p style={{ fontSize: 13.5, lineHeight: 1.6, marginBottom: 12 }}>
          <strong>Spara hemligheten nu.</strong> Den visas inte igen. Ge den säkert till Provitalias utvecklare, som använder den för att kontrollera att beskeden kommer från oss.
        </p>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <input readOnly value={secret ?? ''} onFocus={e => e.currentTarget.select()} className="mono" style={{ flex: 1, height: 42, padding: '0 12px', fontSize: 13 }} />
          <Button variant="secondary" icon="copy" onClick={() => secret && copy(secret)}>Kopiera</Button>
        </div>
      </Modal>

      <ConfirmModal
        open={confirmSecret}
        onClose={() => setConfirmSecret(false)}
        onConfirm={makeSecret}
        title="Byta hemlighet"
        confirmLabel="Byt hemlighet"
        danger
        body={<>Den gamla hemligheten slutar gälla direkt. Provitalia måste uppdatera sin mottagare med den nya, annars avvisar de våra besked tills det är gjort.</>}
      />
    </Card>
  )
}

/* Automatisk radering av Provitalia-uppgifter (AV som standard; annars raderar du själv i orderlistan) */
function AutoDeleteCard({ flash }: { flash: (msg: string) => void }) {
  const qc = useQueryClient()
  const { data } = useQuery({ queryKey: ['partnerAutoDelete'], queryFn: provitaliaApi.autoDelete })
  const [enabled, setEnabled] = useState<boolean | null>(null)
  const [days, setDays] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const curEnabled = enabled ?? data?.enabled ?? false
  const curDays = days ?? String(data?.patient_days ?? 30)
  const dirty = (enabled !== null && enabled !== data?.enabled) || (days !== null && Number(days) !== data?.patient_days)

  const save = async () => {
    setBusy(true)
    try {
      await provitaliaApi.setAutoDelete(curEnabled, Number(curDays))
      setEnabled(null); setDays(null)
      qc.invalidateQueries({ queryKey: ['partnerAutoDelete'] })
      flash(curEnabled ? 'Automatisk radering är påslagen' : 'Automatisk radering är avstängd')
    } catch (e: any) { flash(e.message ?? 'Kunde inte spara') } finally { setBusy(false) }
  }

  return (
    <Card style={{ marginTop: 20 }}>
      <h2 style={{ marginBottom: 6 }}>Automatisk radering</h2>
      <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, maxWidth: 680, marginBottom: 14 }}>
        Som standard raderas <strong>ingenting</strong> automatiskt. När Provitalia har kvitterat att de hämtat provsvaret visas ordern som
        "Redo att raderas", och du raderar själv, en eller flera ordrar åt gången, i orderlistan. Slår du på automatisk radering raderas PDF-filen
        {' '}10 dagar efter kvittensen och patientuppgifterna (namn, e-post, telefon, adress och personnummer) efter antalet dagar nedan. Ordernummer, paket och belopp finns alltid kvar.
      </p>
      <label style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 14, fontWeight: 600, marginBottom: 14, cursor: 'pointer' }}>
        <input type="checkbox" checked={curEnabled} onChange={e => setEnabled(e.target.checked)} />
        Radera automatiskt efter kvittens
      </label>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginBottom: 16, opacity: curEnabled ? 1 : 0.5 }}>
        <span style={{ fontSize: 13.5, color: 'var(--ink-soft)' }}>Radera patientuppgifter</span>
        <input type="number" min={1} max={3650} value={curDays} onChange={e => setDays(e.target.value)} disabled={!curEnabled} style={{ width: 90, height: 38, padding: '0 10px' }} />
        <span style={{ fontSize: 13.5, color: 'var(--ink-soft)' }}>dagar efter kvittens</span>
      </div>
      <Button variant="primary" loading={busy} disabled={!dirty} onClick={save}>Spara</Button>
    </Card>
  )
}

/* Rättelse av provsvar på samma order (AV som standard tills Provitalia sagt att de tar emot händelserna) */
function CorrectionsCard({ flash }: { flash: (msg: string) => void }) {
  const qc = useQueryClient()
  const { data } = useQuery({ queryKey: ['partnerCorrections'], queryFn: provitaliaApi.corrections })
  const [busy, setBusy] = useState(false)
  const on = data?.enabled ?? false

  const toggle = async (next: boolean) => {
    setBusy(true)
    try {
      await provitaliaApi.setCorrections(next)
      qc.invalidateQueries({ queryKey: ['partnerCorrections'] })
      qc.invalidateQueries({ queryKey: ['orders'] })
      flash(next ? 'Rättelse på samma order är påslagen' : 'Rättelse på samma order är avstängd')
    } catch (e: any) { flash(e.message ?? 'Kunde inte spara') } finally { setBusy(false) }
  }

  return (
    <Card style={{ marginTop: 20 }}>
      <h2 style={{ marginBottom: 6 }}>Rättelse av provsvar</h2>
      <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, maxWidth: 680, marginBottom: 14 }}>
        När den här är <strong>påslagen</strong> kan Provitalia begära rättelse av ett provsvar de redan kvitterat, och du kan ladda upp en rättad PDF på samma order
        (ny version, Provitalia får <span className="mono">result_corrected</span> och kvitterar på nytt). Du kan också avslå en begäran. Är den <strong>avstängd</strong> fungerar allt som förut:
        en kvitterad fil kan inte bytas och begäranden avvisas.
      </p>
      <p style={{ fontSize: 13, color: 'var(--amber-fg)', background: 'var(--amber-bg)', padding: '8px 12px', borderRadius: 8, lineHeight: 1.5, maxWidth: 680, marginBottom: 14 }}>
        Slå inte på den förrän Provitalia har sagt att deras mottagare tar emot <span className="mono">result_corrected</span> och <span className="mono">correction_declined</span>. Okända händelser kan annars gå förlorade.
      </p>
      <label style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 14, fontWeight: 600, cursor: busy ? 'wait' : 'pointer' }}>
        <input type="checkbox" checked={on} disabled={busy || !data} onChange={e => toggle(e.target.checked)} />
        Tillåt rättelse på samma order
      </label>
    </Card>
  )
}

/* ===== Användare ===== */
function UsersTab({ currentUser, flash }: { currentUser: PortalUser; flash: (msg: string) => void }) {
  const qc = useQueryClient()
  const { data: users = [] } = useQuery({ queryKey: ['users'], queryFn: usersApi.list })

  const [inviteOpen, setInviteOpen]   = useState(false)
  const [inviteName, setInviteName]   = useState('')
  const [inviteEmail, setInviteEmail] = useState('')
  const [inviteRole, setInviteRole]   = useState<Role>('lakare')
  const [inviteLoading, setInviteLoading] = useState(false)

  const [confirmDelete, setConfirmDelete] = useState<PortalUser | null>(null)

  const [titleUser, setTitleUser]   = useState<PortalUser | null>(null)
  const [titleValue, setTitleValue] = useState('')
  const [titleLoading, setTitleLoading] = useState(false)
  const saveTitle = async () => {
    if (!titleUser) return
    setTitleLoading(true)
    try {
      await usersApi.update(titleUser.id, { title: titleValue.trim() })
      qc.invalidateQueries({ queryKey: ['users'] })
      setTitleUser(null)
      flash('Titel sparad')
    } catch (e: any) { flash(e.message) } finally { setTitleLoading(false) }
  }

  const sendInvite = async () => {
    if (!inviteName || !inviteEmail) return
    setInviteLoading(true)
    try {
      await usersApi.invite(inviteName, inviteEmail, inviteRole)
      qc.invalidateQueries({ queryKey: ['users'] })
      setInviteOpen(false)
      setInviteName(''); setInviteEmail(''); setInviteRole('lakare')
      flash('Inbjudan skickad till ' + inviteEmail)
    } catch (e: any) {
      flash(e.message)
    } finally {
      setInviteLoading(false)
    }
  }

  const updateUser = async (id: number, data: { role?: string; status?: string }) => {
    try {
      await usersApi.update(id, data)
      qc.invalidateQueries({ queryKey: ['users'] })
      flash('Uppdaterat')
    } catch (e: any) { flash(e.message) }
  }

  const reset2fa = async (id: number) => {
    try {
      await usersApi.reset2fa(id)
      qc.invalidateQueries({ queryKey: ['users'] })
      flash('2FA nollställd')
    } catch (e: any) { flash(e.message) }
  }

  const deleteUser = async (id: number) => {
    try {
      await usersApi.delete(id)
      qc.invalidateQueries({ queryKey: ['users'] })
      setConfirmDelete(null)
      flash('Användaren borttagen')
    } catch (e: any) { flash(e.message) }
  }

  const statusStyle = (status: string) => ({
    fontSize: 11.5, fontWeight: 600, padding: '2px 9px', borderRadius: 999,
    background: status === 'active' ? 'var(--green-bg)' : status === 'invited' ? 'var(--amber-bg)' : 'var(--slate-bg)',
    color: status === 'active' ? 'var(--green-fg)' : status === 'invited' ? 'var(--amber-fg)' : 'var(--slate-fg)',
  })

  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 20 }}>
        <div>
          <div style={{ fontSize: 14, color: 'var(--ink-soft)' }}>
            {users.filter(u => u.status === 'active').length} aktiva · {users.filter(u => u.status === 'invited').length} inbjudna
          </div>
        </div>
        <Button variant="primary" icon="plus" onClick={() => setInviteOpen(true)}>
          Bjud in användare
        </Button>
      </div>

      <Card padding={0}>
        <div className="table-scroll">
        <table style={{ width: '100%', borderCollapse: 'collapse' }}>
          <thead>
            <tr>
              {['Användare', 'Roll', 'Titel', '2FA', 'Status', 'Senast aktiv', ''].map(h => (
                <th key={h} style={{
                  textAlign: 'left', padding: '12px 16px',
                  fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)',
                  borderBottom: '1px solid var(--line)',
                }}>{h}</th>
              ))}
            </tr>
          </thead>
          <tbody>
            {users.map(u => (
              <tr key={u.id} style={{ borderBottom: '1px solid var(--line)' }}>
                <td style={{ padding: '14px 16px' }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
                    <Avatar name={u.name} size={34} />
                    <div>
                      <div style={{ fontSize: 13.5, fontWeight: 600 }}>
                        {u.name} {u.id === currentUser.id && <span style={{ color: 'var(--ink-faint)', fontWeight: 400 }}>(du)</span>}
                      </div>
                      <div style={{ fontSize: 12, color: 'var(--ink-faint)' }}>{u.email}</div>
                    </div>
                  </div>
                </td>
                <td style={{ padding: '14px 16px' }}>
                  <span style={{
                    fontSize: 12.5, fontWeight: 600, padding: '3px 10px', borderRadius: 999,
                    background: u.role === 'agare' ? 'var(--teal-50)' : 'var(--surface-2)',
                    color: u.role === 'agare' ? 'var(--teal-700)' : 'var(--ink-soft)',
                  }}>
                    {u.role === 'agare' ? 'Ägare' : 'Läkare'}
                  </span>
                </td>
                <td style={{ padding: '14px 16px' }}>
                  <button
                    onClick={() => { setTitleUser(u); setTitleValue(u.title ?? '') }}
                    title="Ändra titel"
                    style={{
                      background: 'none', border: 'none', cursor: 'pointer', padding: 0, fontFamily: 'inherit',
                      fontSize: 13, color: u.title ? 'var(--ink)' : 'var(--ink-faint)',
                      display: 'flex', alignItems: 'center', gap: 6,
                    }}
                  >
                    {u.title || '—'} <Icon name="edit" size={12} style={{ color: 'var(--ink-faint)' }} />
                  </button>
                </td>
                <td style={{ padding: '14px 16px' }}>
                  <span style={{
                    fontSize: 12.5, fontWeight: 600, padding: '3px 10px', borderRadius: 999,
                    background: u.twofa ? 'var(--green-bg)' : 'var(--amber-bg)',
                    color: u.twofa ? 'var(--green-fg)' : 'var(--amber-fg)',
                  }}>
                    {u.twofa ? 'Aktiv' : 'Ej satt'}
                  </span>
                </td>
                <td style={{ padding: '14px 16px' }}>
                  <span style={statusStyle(u.status)}>
                    {u.status === 'active' ? 'Aktiv' : u.status === 'invited' ? 'Inbjuden' : 'Inaktiv'}
                  </span>
                </td>
                <td style={{ padding: '14px 16px', fontSize: 13, color: 'var(--ink-faint)' }}>
                  {u.last_active_at ? fmtDateTime(u.last_active_at) : '—'}
                </td>
                <td style={{ padding: '14px 16px' }}>
                  {u.id !== currentUser.id && (
                    <Menu trigger={
                      <button style={{ background: 'none', border: 'none', cursor: 'pointer', color: 'var(--ink-soft)', padding: 4, borderRadius: 8, display: 'flex' }}>
                        <Icon name="dots" size={16} />
                      </button>
                    }>
                      <MenuItem onClick={() => updateUser(u.id, { role: u.role === 'agare' ? 'lakare' : 'agare' })}>
                        {u.role === 'agare' ? 'Gör till läkare' : 'Gör till ägare'}
                      </MenuItem>
                      <MenuItem icon="reset" onClick={() => reset2fa(u.id)}>Nollställ 2FA</MenuItem>
                      <MenuDivider />
                      <MenuItem
                        onClick={() => updateUser(u.id, { status: u.status === 'inactive' ? 'active' : 'inactive' })}
                      >
                        {u.status === 'inactive' ? 'Återaktivera' : 'Inaktivera'}
                      </MenuItem>
                      <MenuItem icon="trash" danger onClick={() => setConfirmDelete(u)}>
                        Ta bort användare
                      </MenuItem>
                    </Menu>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        </div>
      </Card>

      {/* Bjud in modal */}
      <Modal
        open={inviteOpen}
        onClose={() => setInviteOpen(false)}
        title="Bjud in användare"
        footer={
          <>
            <Button variant="secondary" onClick={() => setInviteOpen(false)}>Avbryt</Button>
            <Button variant="primary" loading={inviteLoading} onClick={sendInvite}>Skicka inbjudan</Button>
          </>
        }
      >
        <div style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
          <div>
            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 6 }}>Namn</label>
            <input value={inviteName} onChange={e => setInviteName(e.target.value)} placeholder="För- och efternamn" style={{ width: '100%', height: 42, padding: '0 12px' }} />
          </div>
          <div>
            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 6 }}>E-post</label>
            <input type="email" value={inviteEmail} onChange={e => setInviteEmail(e.target.value)} placeholder="namn@email.se" style={{ width: '100%', height: 42, padding: '0 12px' }} />
          </div>
          <div>
            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 8 }}>Roll</label>
            <div style={{ display: 'flex', gap: 8 }}>
              {(['lakare', 'agare'] as Role[]).map(r => (
                <button
                  key={r}
                  onClick={() => setInviteRole(r)}
                  style={{
                    flex: 1, padding: '10px', borderRadius: 'var(--r-btn)',
                    border: '1.5px solid ' + (inviteRole === r ? 'var(--teal)' : 'var(--line)'),
                    background: inviteRole === r ? 'var(--teal-50)' : 'transparent',
                    color: inviteRole === r ? 'var(--teal-700)' : 'var(--ink-soft)',
                    fontSize: 13.5, fontWeight: 600, cursor: 'pointer',
                  }}
                >
                  {r === 'lakare' ? 'Läkare' : 'Ägare'}
                </button>
              ))}
            </div>
          </div>
        </div>
      </Modal>

      {/* Ändra titel */}
      <Modal
        open={!!titleUser}
        onClose={() => setTitleUser(null)}
        title={`Titel – ${titleUser?.name ?? ''}`}
        footer={
          <>
            <Button variant="secondary" onClick={() => setTitleUser(null)}>Avbryt</Button>
            <Button variant="primary" loading={titleLoading} onClick={saveTitle}>Spara</Button>
          </>
        }
      >
        <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
          <input
            value={titleValue}
            onChange={e => setTitleValue(e.target.value)}
            placeholder="t.ex. Specialistläkare"
            maxLength={100}
            style={{ width: '100%', height: 42, padding: '0 12px' }}
          />
          <p style={{ fontSize: 12, color: 'var(--ink-faint)' }}>
            Visas som användarens titel i portalen (t.ex. under Ansvarig läkare och i åtkomstloggen). Lämna tomt för att visa Ägare/Läkare. Titeln påverkar inte behörigheter och visas inte för patienter.
          </p>
        </div>
      </Modal>

      <ConfirmModal
        open={!!confirmDelete}
        onClose={() => setConfirmDelete(null)}
        onConfirm={() => confirmDelete && deleteUser(confirmDelete.id)}
        title="Ta bort användare"
        confirmLabel="Ta bort"
        danger
        body={
          <p style={{ fontSize: 14, lineHeight: 1.6 }}>
            Är du säker på att du vill ta bort <strong>{confirmDelete?.name}</strong>? Åtgärden kan inte ångras.
          </p>
        }
      />
    </div>
  )
}

/* ===== Säkerhet & 2FA ===== */
function SecurityTab({ currentUser, flash }: { currentUser: PortalUser; flash: (msg: string) => void }) {
  const [setupMode, setSetupMode] = useState(false)
  const [setupData, setSetupData] = useState<{ secret: string; uri: string } | null>(null)
  const [qrDataUrl, setQrDataUrl] = useState('')
  const [confirmCode, setConfirmCode] = useState('')
  const [confirmError, setConfirmError] = useState(false)
  const [confirmLoading, setConfirmLoading] = useState(false)
  const [pwMode, setPwMode] = useState(false)
  const [pwCurrent, setPwCurrent] = useState('')
  const [pwNew, setPwNew] = useState('')
  const [pwLoading, setPwLoading] = useState(false)

  const startSetup = async () => {
    try {
      const data = await authApi.totpSetupInit()
      setSetupData(data)
      setSetupMode(true)
      // Generera QR i webbläsaren
      const QRCode = (await import('qrcode')).default
      const url = await QRCode.toDataURL(data.uri, { width: 200, margin: 2 })
      setQrDataUrl(url)
    } catch (e: any) { flash(e.message) }
  }

  const confirmSetup = async () => {
    if (!setupData || confirmCode.length < 6) return
    setConfirmLoading(true)
    setConfirmError(false)
    try {
      await authApi.totpSetupConfirm(confirmCode)
      setSetupMode(false)
      setSetupData(null)
      setConfirmCode('')
      flash('2FA konfigurerat! Använd Microsoft Authenticator vid nästa inloggning.')
    } catch {
      setConfirmError(true)
    } finally {
      setConfirmLoading(false)
    }
  }

  const changePassword = async () => {
    if (!pwCurrent || pwNew.length < 8) return
    setPwLoading(true)
    try {
      await authApi.changePassword(pwCurrent, pwNew)
      setPwMode(false); setPwCurrent(''); setPwNew('')
      flash('Lösenord ändrat')
    } catch (e: any) { flash(e.message) }
    finally { setPwLoading(false) }
  }

  return (
    <div style={{ maxWidth: 560 }}>
      {/* 2FA-sektion */}
      <Card style={{ marginBottom: 20 }}>
        <div style={{ display: 'flex', alignItems: 'flex-start', gap: 16, marginBottom: 16 }}>
          <div style={{
            width: 44, height: 44, borderRadius: 13,
            background: currentUser.twofa ? 'var(--green-bg)' : 'var(--amber-bg)',
            color: currentUser.twofa ? 'var(--green-fg)' : 'var(--amber-fg)',
            display: 'flex', alignItems: 'center', justifyContent: 'center', flexShrink: 0,
          }}>
            <Icon name="shield" size={22} />
          </div>
          <div style={{ flex: 1 }}>
            <h2 style={{ marginBottom: 4 }}>Tvåfaktorsautentisering</h2>
            <p style={{ fontSize: 13.5, color: 'var(--ink-soft)' }}>
              {currentUser.twofa
                ? 'Aktiverad med Microsoft Authenticator (TOTP)'
                : 'Inte konfigurerad. Konfigurera 2FA för ökad säkerhet.'}
            </p>
          </div>
          {currentUser.twofa && !setupMode && (
            <Button variant="secondary" size="sm" onClick={startSetup}>
              Konfigurera om
            </Button>
          )}
          {!currentUser.twofa && !setupMode && (
            <Button variant="primary" size="sm" icon="shield" onClick={startSetup}>
              Aktivera 2FA
            </Button>
          )}
        </div>

        {setupMode && setupData && (
          <div style={{
            padding: 20, borderRadius: 12, background: 'var(--surface-2)',
            border: '1px solid var(--line)', marginTop: 8,
          }}>
            <p style={{ fontSize: 13.5, marginBottom: 16, color: 'var(--ink)' }}>
              Scanna QR-koden med <strong>Microsoft Authenticator</strong> eller en annan TOTP-app.
            </p>
            {qrDataUrl && (
              <div style={{ marginBottom: 16, display: 'flex', justifyContent: 'center' }}>
                <img src={qrDataUrl} alt="TOTP QR-kod" style={{ width: 160, height: 160, imageRendering: 'pixelated' }} />
              </div>
            )}
            <div style={{ marginBottom: 16 }}>
              <p style={{ fontSize: 12, color: 'var(--ink-faint)', marginBottom: 6 }}>Manuell nyckel:</p>
              <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                <code style={{
                  fontFamily: 'var(--font-mono)', fontSize: 13, padding: '6px 10px',
                  background: 'var(--surface)', borderRadius: 8, border: '1px solid var(--line)',
                  flex: 1, letterSpacing: '.1em',
                }}>
                  {setupData.secret}
                </code>
                <button
                  onClick={() => { navigator.clipboard.writeText(setupData.secret); flash('Nyckel kopierad') }}
                  style={{ background: 'none', border: 'none', cursor: 'pointer', color: 'var(--ink-faint)', padding: 4 }}
                >
                  <Icon name="copy" size={15} />
                </button>
              </div>
            </div>
            <p style={{ fontSize: 13, color: 'var(--ink-soft)', marginBottom: 12 }}>
              Ange koden från appen för att bekräfta:
            </p>
            <OtpInput value={confirmCode} onChange={setConfirmCode} error={confirmError} disabled={confirmLoading} />
            {confirmError && (
              <p style={{ color: 'var(--danger)', fontSize: 13, marginTop: 8 }}>Felaktig kod. Prova igen.</p>
            )}
            <div style={{ display: 'flex', gap: 8, marginTop: 16 }}>
              <Button variant="secondary" size="sm" onClick={() => setSetupMode(false)}>Avbryt</Button>
              <Button variant="primary" size="sm" loading={confirmLoading} disabled={confirmCode.length < 6} onClick={confirmSetup}>
                Bekräfta
              </Button>
            </div>
          </div>
        )}
      </Card>

      {/* Lösenord */}
      <Card>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: pwMode ? 16 : 0 }}>
          <div>
            <h2 style={{ marginBottom: 3 }}>Lösenord</h2>
            <p style={{ fontSize: 13, color: 'var(--ink-faint)' }}>Ändra ditt inloggningslösenord</p>
          </div>
          {!pwMode && (
            <Button variant="secondary" size="sm" onClick={() => setPwMode(true)}>Ändra</Button>
          )}
        </div>
        {pwMode && (
          <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
            <div>
              <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Nuvarande lösenord</label>
              <input type="password" value={pwCurrent} onChange={e => setPwCurrent(e.target.value)} style={{ width: '100%', height: 42, padding: '0 12px' }} />
            </div>
            <div>
              <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Nytt lösenord (min 8 tecken)</label>
              <input type="password" value={pwNew} onChange={e => setPwNew(e.target.value)} style={{ width: '100%', height: 42, padding: '0 12px' }} />
            </div>
            <div style={{ display: 'flex', gap: 8 }}>
              <Button variant="secondary" size="sm" onClick={() => { setPwMode(false); setPwCurrent(''); setPwNew('') }}>Avbryt</Button>
              <Button variant="primary" size="sm" loading={pwLoading} disabled={!pwCurrent || pwNew.length < 8} onClick={changePassword}>
                Spara lösenord
              </Button>
            </div>
          </div>
        )}
      </Card>
    </div>
  )
}

/* ===== Åtkomstlogg ===== */
function LogTab() {
  const [filter, setFilter] = useState<'all' | 'visningar' | 'raderingar'>('all')
  const [exporting, setExporting] = useState(false)
  // Servern ger 50 rader per sida – "Visa fler" hämtar nästa sida så att hela loggen går att nå.
  const { data, isLoading, hasNextPage, fetchNextPage, isFetchingNextPage } = useInfiniteQuery({
    queryKey: ['logs', filter],
    initialPageParam: 1,
    queryFn: ({ pageParam }) => logsApi.list(filter, pageParam),
    getNextPageParam: (last, all) => (last.length >= 50 ? all.length + 1 : undefined),
  })
  const logs = data?.pages.flat() ?? []

  const exportPDF = async () => {
    setExporting(true)
    try {
      const all = await logsApi.exportAll(filter)
      const filterLabel = filter === 'all' ? 'Alla åtgärder' : filter === 'visningar' ? 'Dekrypteringar' : 'Raderingar'
      const now = new Date().toLocaleString('sv-SE', { year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit' })
      const rows = all.map(log => {
        const d = parseTs(log.t)
        const ts = d.toLocaleString('sv-SE', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' })
        const role = userTitle(log.user).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        const cls = log.action.includes('RADERING') ? 'red' : 'teal'
        return `<tr><td>${ts}</td><td>${log.user.name}<br><span class="sub">${role}</span></td><td><span class="chip ${cls}">${log.action}</span></td><td>#${log.orderNumber}</td><td class="mono">${log.ip}</td></tr>`
      }).join('')
      const html = `<!DOCTYPE html><html lang="sv"><head><meta charset="UTF-8"><title>Åtkomstlogg – MBP Portal</title><style>
body{font-family:-apple-system,sans-serif;margin:40px;color:#111}
h1{font-size:20px;margin:0 0 4px}
.meta{color:#666;font-size:12px;margin-bottom:24px}
table{width:100%;border-collapse:collapse;font-size:12px}
th{text-align:left;padding:8px 10px;border-bottom:2px solid #ddd;font-size:11px;color:#666;text-transform:uppercase;letter-spacing:.5px}
td{padding:8px 10px;border-bottom:1px solid #eee;vertical-align:middle}
.sub{font-size:11px;color:#888}
.chip{display:inline-block;padding:2px 8px;border-radius:99px;font-size:11px;font-weight:600}
.teal{background:#e6f4f4;color:#0d7a7a}.red{background:#fdecea;color:#c0392b}
.mono{font-family:monospace}
@media print{body{margin:20px}}
</style></head><body>
<h1>Åtkomstlogg – MBP Portal</h1>
<p class="meta">Filter: ${filterLabel} &nbsp;·&nbsp; Exporterad: ${now} &nbsp;·&nbsp; ${all.length} poster</p>
<table><thead><tr><th>Tidpunkt</th><th>Användare</th><th>Åtgärd</th><th>Order #</th><th>IP</th></tr></thead><tbody>${rows}</tbody></table>
</body></html>`
      const win = window.open('', '_blank')
      if (win) { win.document.write(html); win.document.close(); win.focus(); setTimeout(() => win.print(), 300) }
    } finally { setExporting(false) }
  }

  const actionChip = (action: string) => ({
    fontSize: 12, fontWeight: 600, padding: '2px 9px', borderRadius: 999,
    background: action.includes('RADERING') ? 'var(--danger-bg)' : 'var(--teal-50)',
    color: action.includes('RADERING') ? 'var(--danger)' : 'var(--teal-700)',
  })

  return (
    <div>
      <div style={{ display: 'flex', gap: 6, marginBottom: 20, alignItems: 'center' }}>
        {[
          { key: 'all',       label: 'Alla' },
          { key: 'visningar', label: 'Dekrypteringar' },
          { key: 'raderingar',label: 'Raderingar' },
        ].map(f => (
          <button key={f.key} onClick={() => setFilter(f.key as any)} style={{
            padding: '6px 14px', borderRadius: 999, border: '1.5px solid',
            borderColor: filter === f.key ? 'var(--teal)' : 'var(--line)',
            background: filter === f.key ? 'var(--teal-50)' : 'transparent',
            color: filter === f.key ? 'var(--teal-700)' : 'var(--ink-soft)',
            fontSize: 13, fontWeight: 600, cursor: 'pointer',
          }}>
            {f.label}
          </button>
        ))}
        <div style={{ flex: 1 }} />
        <button onClick={exportPDF} disabled={exporting} style={{
          display: 'flex', alignItems: 'center', gap: 6,
          padding: '6px 14px', borderRadius: 999, border: '1.5px solid var(--line)',
          background: 'transparent', color: 'var(--ink-soft)', fontSize: 13, fontWeight: 600,
          cursor: exporting ? 'wait' : 'pointer', opacity: exporting ? 0.6 : 1,
        }}>
          <Icon name="download" size={14} />
          {exporting ? 'Hämtar…' : 'Exportera PDF'}
        </button>
      </div>

      <Card padding={0}>
        {isLoading ? (
          <div style={{ padding: 40, textAlign: 'center', color: 'var(--ink-faint)', display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 8 }}>
            <Icon name="loader" size={18} style={{ animation: 'spin .8s linear infinite' }} /> Hämtar logg…
          </div>
        ) : (
          <div className="table-scroll">
          <table style={{ width: '100%', borderCollapse: 'collapse' }}>
            <thead>
              <tr>
                {['Tidpunkt', 'Användare', 'Åtgärd', 'Order #', 'IP'].map(h => (
                  <th key={h} style={{ textAlign: 'left', padding: '12px 16px', fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)', borderBottom: '1px solid var(--line)' }}>{h}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {logs.map(log => (
                <tr key={log.id} style={{ borderBottom: '1px solid var(--line)' }}>
                  <td style={{ padding: '13px 16px', fontSize: 13, color: 'var(--ink-soft)', whiteSpace: 'nowrap' }}>{fmtDateTime(log.t)}</td>
                  <td style={{ padding: '13px 16px' }}>
                    <div style={{ fontSize: 13.5, fontWeight: 600 }}>{log.user.name}</div>
                    <div style={{ fontSize: 12, color: 'var(--ink-faint)' }}>{userTitle(log.user)}</div>
                  </td>
                  <td style={{ padding: '13px 16px' }}><span style={actionChip(log.action)}>{log.action}</span></td>
                  <td style={{ padding: '13px 16px', fontFamily: 'var(--font-mono)', fontSize: 13, color: 'var(--teal-700)' }}>#{log.orderNumber}</td>
                  <td style={{ padding: '13px 16px', fontSize: 13, color: 'var(--ink-faint)', fontFamily: 'var(--font-mono)' }}>{log.ip}</td>
                </tr>
              ))}
              {logs.length === 0 && (
                <tr><td colSpan={5} style={{ padding: 40, textAlign: 'center', color: 'var(--ink-faint)', fontSize: 13.5 }}>Ingen logg att visa.</td></tr>
              )}
            </tbody>
          </table>
          </div>
        )}
      </Card>
      {!isLoading && logs.length > 0 && (
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 14, marginTop: 16, flexWrap: 'wrap' }}>
          <span style={{ fontSize: 13, color: 'var(--ink-faint)' }}>
            {hasNextPage ? `Visar de ${logs.length} senaste` : `Visar alla ${logs.length} poster`}
          </span>
          {hasNextPage && (
            <button
              onClick={() => fetchNextPage()}
              disabled={isFetchingNextPage}
              style={{
                padding: '8px 18px', borderRadius: 999, border: '1.5px solid var(--line)',
                background: 'transparent', color: 'var(--ink-soft)', fontSize: 13, fontWeight: 600,
                cursor: isFetchingNextPage ? 'wait' : 'pointer', fontFamily: 'inherit',
              }}
            >
              {isFetchingNextPage ? 'Hämtar…' : 'Visa fler'}
            </button>
          )}
        </div>
      )}
    </div>
  )
}

/* ===== Provkatalog ===== */
function CatalogTab({ flash }: { flash: (msg: string) => void }) {
  const qc = useQueryClient()
  const [search, setSearch] = useState('')
  const [addOpen, setAddOpen] = useState(false)
  const [form, setForm] = useState({ kod: '', namn: '', material: '', kategori: 'Övrigt', visningsnamn: '' })
  const [addLoading, setAddLoading] = useState(false)
  const [editEntry, setEditEntry] = useState<CatalogEntry | null>(null)
  const [editForm, setEditForm] = useState({ visningsnamn: '', kategori: '', material: '' })
  const [editLoading, setEditLoading] = useState(false)

  const { data: catalog = [], isLoading } = useQuery({
    queryKey: ['catalog', search],
    queryFn: () => catalogApi.list(search),
  })

  const openEdit = (e: CatalogEntry) => {
    setEditEntry(e)
    setEditForm({ visningsnamn: e.visningsnamn ?? '', kategori: e.kategori, material: e.material })
  }

  const saveEdit = async () => {
    if (!editEntry) return
    setEditLoading(true)
    try {
      await catalogApi.update(editEntry.kod, editForm)
      qc.invalidateQueries({ queryKey: ['catalog'] })
      flash(`${editEntry.kod} uppdaterad`)
      setEditEntry(null)
    } catch (e: any) { flash(e.message) }
    finally { setEditLoading(false) }
  }

  const addEntry = async () => {
    if (!form.kod || !form.namn) return
    setAddLoading(true)
    try {
      await catalogApi.add(form)
      qc.invalidateQueries({ queryKey: ['catalog'] })
      setAddOpen(false)
      setForm({ kod: '', namn: '', material: '', kategori: 'Övrigt', visningsnamn: '' })
      flash(`La till ${form.namn} i katalogen`)
    } catch (e: any) { flash(e.message) }
    finally { setAddLoading(false) }
  }

  return (
    <div>
      <div style={{ display: 'flex', gap: 12, marginBottom: 20, flexWrap: 'wrap' }}>
        <div style={{ position: 'relative', flex: 1, minWidth: 240 }}>
          <span style={{ position: 'absolute', left: 12, top: '50%', transform: 'translateY(-50%)', color: 'var(--ink-faint)', display: 'flex', pointerEvents: 'none' }}>
            <Icon name="search" size={16} />
          </span>
          <input value={search} onChange={e => setSearch(e.target.value)} placeholder="Sök analyskod, namn, kategori…" style={{ width: '100%', height: 42, padding: '0 12px 0 40px' }} />
        </div>
        <Button variant="primary" icon="plus" onClick={() => setAddOpen(true)}>Lägg till analys</Button>
      </div>

      <Card padding={0}>
        {isLoading ? (
          <div style={{ padding: 40, textAlign: 'center', color: 'var(--ink-faint)', display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 8 }}>
            <Icon name="loader" size={18} style={{ animation: 'spin .8s linear infinite' }} /> Hämtar katalog…
          </div>
        ) : (
          <div className="table-scroll">
          <table style={{ width: '100%', borderCollapse: 'collapse' }}>
            <thead>
              <tr>
                {['Kod', 'Namn', 'Visningsnamn', 'Kategori', 'Material', ''].map(h => (
                  <th key={h} style={{ textAlign: 'left', padding: '12px 16px', fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)', borderBottom: '1px solid var(--line)' }}>{h}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {catalog.map(e => (
                <tr key={e.kod} style={{ borderBottom: '1px solid var(--line)' }}>
                  <td style={{ padding: '11px 16px', fontFamily: 'var(--font-mono)', fontSize: 12.5, fontWeight: 600, color: 'var(--teal-700)' }}>{e.kod}</td>
                  <td style={{ padding: '11px 16px', fontSize: 13.5 }}>{e.namn}</td>
                  <td style={{ padding: '11px 16px', fontSize: 13, color: e.visningsnamn ? 'var(--ink)' : 'var(--ink-faint)' }}>{e.visningsnamn || '—'}</td>
                  <td style={{ padding: '11px 16px', fontSize: 12.5, color: 'var(--ink-soft)' }}>{e.kategori}</td>
                  <td style={{ padding: '11px 16px' }}>
                    {e.material && (
                      <span style={{ fontSize: 11.5, padding: '2px 8px', borderRadius: 999, background: 'var(--teal-50)', color: 'var(--teal-700)', fontWeight: 600 }}>
                        {e.material}
                      </span>
                    )}
                  </td>
                  <td style={{ padding: '11px 16px' }}>
                    <button
                      onClick={() => openEdit(e)}
                      style={{ background: 'none', border: 'none', cursor: 'pointer', color: 'var(--ink-faint)', padding: 4, borderRadius: 6, display: 'flex' }}
                      title="Redigera"
                    >
                      <Icon name="edit" size={15} />
                    </button>
                  </td>
                </tr>
              ))}
              {catalog.length === 0 && !isLoading && (
                <tr><td colSpan={5} style={{ padding: 40, textAlign: 'center', color: 'var(--ink-faint)', fontSize: 13.5 }}>Ingen katalog hittad. Använd seed-knappen för att importera.</td></tr>
              )}
            </tbody>
          </table>
          </div>
        )}
      </Card>

      {/* Redigera analys-modal */}
      <Modal
        open={!!editEntry}
        onClose={() => setEditEntry(null)}
        title={`Redigera ${editEntry?.kod ?? ''}`}
        footer={
          <>
            <Button variant="secondary" onClick={() => setEditEntry(null)}>Avbryt</Button>
            <Button variant="primary" loading={editLoading} onClick={saveEdit}>Spara</Button>
          </>
        }
      >
        <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
          <div>
            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Kliniskt namn</label>
            <input value={editEntry?.namn ?? ''} disabled style={{ width: '100%', height: 42, padding: '0 12px', opacity: .6 }} />
          </div>
          <div>
            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Patientvänligt namn</label>
            <input
              value={editForm.visningsnamn}
              onChange={e => setEditForm(v => ({ ...v, visningsnamn: e.target.value }))}
              placeholder="t.ex. TSH"
              style={{ width: '100%', height: 42, padding: '0 12px' }}
              autoFocus
            />
          </div>
          <div>
            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Kategori</label>
            <select value={editForm.kategori} onChange={e => setEditForm(v => ({ ...v, kategori: e.target.value }))} style={{ width: '100%', height: 42, padding: '0 12px' }}>
              {KATEGORIER.map(k => <option key={k} value={k}>{k}</option>)}
            </select>
          </div>
          <div>
            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Material</label>
            <select value={editForm.material} onChange={e => setEditForm(v => ({ ...v, material: e.target.value }))} style={{ width: '100%', height: 42, padding: '0 12px' }}>
              <option value="">Välj material…</option>
              {MATERIAL_OPTIONS.map(m => <option key={m} value={m}>{m}</option>)}
            </select>
          </div>
        </div>
      </Modal>

      <Modal
        open={addOpen}
        onClose={() => setAddOpen(false)}
        title="Lägg till analys"
        footer={
          <>
            <Button variant="secondary" onClick={() => setAddOpen(false)}>Avbryt</Button>
            <Button variant="primary" loading={addLoading} disabled={!form.kod || !form.namn} onClick={addEntry}>
              Lägg till
            </Button>
          </>
        }
      >
        <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
          {[
            { label: 'Analyskod (t.ex. PTSH)', key: 'kod', placeholder: 'PTSH' },
            { label: 'Kliniskt namn', key: 'namn', placeholder: 'Tyrotropin (TSH)-P' },
            { label: 'Patientvänligt namn (frivilligt)', key: 'visningsnamn', placeholder: 'TSH' },
          ].map(f => (
            <div key={f.key}>
              <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>{f.label}</label>
              <input
                value={(form as any)[f.key]}
                onChange={e => setForm(v => ({ ...v, [f.key]: e.target.value }))}
                placeholder={f.placeholder}
                style={{ width: '100%', height: 42, padding: '0 12px' }}
              />
            </div>
          ))}
          <div>
            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Material</label>
            <select value={form.material} onChange={e => setForm(v => ({ ...v, material: e.target.value }))} style={{ width: '100%', height: 42, padding: '0 12px' }}>
              <option value="">Välj material…</option>
              {MATERIAL_OPTIONS.map(m => <option key={m} value={m}>{m}</option>)}
            </select>
          </div>
          <div>
            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Kategori</label>
            <select value={form.kategori} onChange={e => setForm(v => ({ ...v, kategori: e.target.value }))} style={{ width: '100%', height: 42, padding: '0 12px' }}>
              {KATEGORIER.map(k => <option key={k} value={k}>{k}</option>)}
            </select>
          </div>
        </div>
      </Modal>
    </div>
  )
}
