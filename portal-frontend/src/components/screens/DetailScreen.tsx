import { useState, useCallback, useEffect, useRef, Fragment } from 'react'
import { useQueryClient, useQuery } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { NiptDeliveryCard } from './NiptDeliveryCard'
import { Icon, IconName } from '../ui/Icon'
import { Button } from '../ui/Button'
import { StatusChip } from '../ui/StatusChip'
import { Avatar } from '../ui/Avatar'
import { CopyButton } from '../ui/CopyButton'
import { KitIdInput } from '../ui/KitIdInput'
import { Modal, ConfirmModal } from '../ui/Modal'
import { Menu, MenuItem, MenuDivider } from '../ui/Menu'
import { userTitle } from '../../lib/userLabel'
import { SmsModal, CallModal } from '../telephony/TelephonyModals'
import { statusLabel, provStageKey, orderNo, isNoOrder, isClinicTrack, isOtherTrack, noClinicLabel } from '../../lib/brands'
import { Order, PortalUser, STATUSES, EMAIL_TEMPLATES, OrderStatus, AnalysisEntry, Message, EVENT_TYPE_LABELS, ScheduledMessage, ThreadResponse, ProvitaliaInfo, PartnerEvent, ResultSmsPreview, KitHistoryEntry, CancelReason, AutoDoctorMsg } from '../../types'
import { telephonyApi, packageChangeApi, pnrApi, ordersApi, healthDeclarationApi, samplingTimeApi, niptProcessApi, messagesApi, eventsApi, provitaliaApi, postnordApi, viviApi, SITE_BASE, financeApi } from '../../lib/api'
import { kr, fmtDate, fmtDateTime, groupBy, daysAgoLabel } from '../../lib/utils'
import { splitAddress } from '../../lib/address'
import giddirLogo from '../../assets/giddir-logo.svg'
import geneplanetIcon from '../../assets/geneplanet-icon.svg'
import { NearestClinicsCard } from './NearestClinicsCard'
import { OrderClinicCard } from './KlinikerTab'
import { PostNordApiButton, PostNordCard } from './PostNordApi'
import { PackageChangeModal } from './PackageChangeModal'
import { LinkedShipments } from './ShipmentsScreen'
import { StatusTile, StatusStrip, TileMenuButton, EditIconButton } from './StatusTile'
import { NvSection, NvTabBar, NvDrawer, NvTab, NvTabKey, usesNewOrderView } from './OrderWorkView'
import { ScheduleBar, ScheduledList } from './ScheduledMessages'
import { todoPlan } from '../../lib/todoPlan'
import { ViviJournalModal, VIVI_LOW_RISK_TEXT, VIVI_HIGH_RISK_TEXT } from './ViviJournalModal'

/** Hur ofta en öppen meddelandetråd hämtas om (bara medan fliken syns). */
const MESSAGE_POLL_MS = 10_000

/** Fingeravtryck för en tråd – id, läst-status och trådstatus. Används för att bara byta state när något ändrats. */
const threadSig = (res: { status: string; messages: Message[]; autoDoctorMsg?: AutoDoctorMsg; scheduled?: ScheduledMessage[] }) =>
  res.status + '|' + (res.autoDoctorMsg ? res.autoDoctorMsg.state + '@' + (res.autoDoctorMsg.at ?? '') : '') + '|'
  + res.messages.map(m => `${m.id}:${m.readAt ?? ''}`).join(',') + '|'
  + (res.scheduled ?? []).map(m => `${m.id}@${m.sendAt}${m.patientRepliedSince ? '!' : ''}`).join(',')

interface Props {
  order: Order | null
  users: PortalUser[]
  currentUser: PortalUser
  onBack: () => void
  onStatusChange: (id: number, status: OrderStatus) => void
  onToggleGiddir: (id: number) => void
  onAddNote: (id: number, text: string, customerNote: boolean) => void
  onSendEmail: (id: number) => void
  onAssign: (id: number, userId: number | null) => void
  flash: (msg: string) => void
  focusSection?: string | null
  /** Nya arbetsvyn: notisklockan och huvudmenyn (mobil) skickas in från App. */
  bell?: React.ReactNode
  mobileMenu?: React.ReactNode
  oldView?: boolean
  onSetOldView?: (v: boolean) => void
}

/** Kort med hopfällbart innehåll – rubriken är knappen. Infällt från början. */
function CollapsibleCard({ title, count, defaultOpen = false, children }: {
  title: string; count?: number; defaultOpen?: boolean; children: React.ReactNode
}) {
  const [open, setOpen] = useState(defaultOpen)
  return (
    <Card>
      <button
        type="button"
        onClick={() => setOpen(o => !o)}
        aria-expanded={open}
        style={{
          display: 'flex', alignItems: 'center', gap: 9, width: '100%',
          background: 'none', border: 'none', cursor: 'pointer', padding: 0,
          font: 'inherit', textAlign: 'left',
        }}
      >
        <span style={{
          display: 'inline-flex', color: 'var(--ink-faint)',
          transform: open ? 'rotate(90deg)' : 'none', transition: 'transform .15s',
        }}>
          <Icon name="chevRight" size={16} />
        </span>
        <h2 style={{ margin: 0, flex: 1 }}>{title}</h2>
        {typeof count === 'number' && count > 0 && (
          <span style={{
            fontSize: 12, fontWeight: 700, padding: '2px 9px', borderRadius: 999,
            background: 'var(--surface-2)', color: 'var(--ink-faint)',
          }}>{count}</span>
        )}
      </button>
      {open && <div style={{ marginTop: 16 }}>{children}</div>}
    </Card>
  )
}

/** Språket patienten valde för provsvaret i norska kassan, som text. null om inget val finns (äldre ordrar, svenska ordrar). */
function reportLangLabel(v?: string | null): string | null {
  return v === 'sv' ? 'Svenska' : v === 'en' ? 'Engelska' : null
}

/**
 * Statusbricka med inbyggd registrering: klick på brickan öppnar länken (som förut), den lilla pilen öppnar en meny där
 * man markerar/tar bort markeringen. Brickan säger i ord om det är gjort ("Remiss skickad") eller inte ("Ej skickad").
 */
function MarkTile({ logo, logoHeight, label, brandText, href, onOpen, markText, doneText, stateDone, stateTodo, at, by, saving, onMark, onUnmark, note }: {
  logo?: string; logoHeight: number; label: string
  /** Text bredvid logotypen (för logotyper utan ordbild). */
  brandText?: string
  href: string
  /** Ersätter standardbeteendet (öppna href i ny flik) när brickan klickas. */
  onOpen?: () => void
  markText: string; doneText: string; stateDone: string; stateTodo: string
  at: string | null; by: string | null; saving: boolean
  onMark: () => void; onUnmark: () => void
  /** Rad överst i menyn (t.ex. språk på provsvaret inför överföring till Dr.Portal). */
  note?: { label: string; value: string }
}) {
  const info = at ? `${doneText} ${fmtDateTime(at)}${by ? ` · ${by}` : ''}` : ''
  return (
    <StatusTile
      brand={<>
        {logo && <img src={logo} alt="" style={{ height: logoHeight, width: 'auto' }} />}
        {(!logo || brandText) && <span style={{ fontWeight: 700, letterSpacing: '-.01em', fontSize: 15 }}>{brandText ?? label}</span>}
      </>}
      kind={at ? 'done' : 'todo'}
      text={at ? stateDone : stateTodo}
      title={at ? `${label} · ${info}` : `Öppna ${label}`}
      ariaLabel={at ? `${label} (${doneText.toLowerCase()})` : label}
      onMain={() => (onOpen ? onOpen() : window.open(href, '_blank', 'noopener,noreferrer'))}
      chevron={
        <Menu align="right" width={270} trigger={<TileMenuButton label={`${label} – registrera`} loading={saving} />}>
          {note && (
            <>
              <div style={{ padding: '8px 13px 8px', fontSize: 12.5, lineHeight: 1.35, color: 'var(--ink-soft)' }}>
                {note.label}: <strong style={{ color: 'var(--ink)' }}>{note.value}</strong>
              </div>
              <MenuDivider />
            </>
          )}
          {at ? (
            <>
              <div style={{ padding: '8px 13px 6px', fontSize: 12, lineHeight: 1.35, color: 'var(--green-fg)', fontWeight: 600 }}>
                <Icon name="check" size={13} style={{ verticalAlign: '-2px', marginRight: 5 }} />{doneText}
                <div style={{ color: 'var(--ink-faint)', fontWeight: 500 }}>{fmtDateTime(at)}{by ? ` · ${by}` : ''}</div>
              </div>
              <MenuDivider />
              <MenuItem icon="x" onClick={onUnmark}>Ångra markering</MenuItem>
            </>
          ) : (
            <MenuItem icon="check" onClick={onMark}>{markText}</MenuItem>
          )}
        </Menu>
      }
    />
  )
}

/**
 * Genväg till meddelandesektionen (bara NIPT-ordrar). Röd siffra = antal meddelanden från patienten sedan personalens
 * senaste svar (tråden öppen). Grå ikon utan siffra = inget väntar på svar, eller tråden är stängd.
 */
function MessageJumpButton({ count, closed, onClick, className }: { count: number; closed: boolean; onClick: () => void; className?: string }) {
  const tip = closed ? 'Meddelanden (tråden är stängd)' : count > 0 ? `${count} ${count === 1 ? 'meddelande väntar' : 'meddelanden väntar'} på svar` : 'Gå till meddelanden'
  return (
    <button
      type="button" className={className} onClick={onClick} title={tip} aria-label={tip}
      style={{
        position: 'relative', width: 42, height: 42, borderRadius: 'var(--r-btn)', flexShrink: 0,
        background: 'var(--surface)', border: '1.5px solid var(--line)', cursor: 'pointer',
        display: 'flex', alignItems: 'center', justifyContent: 'center',
        color: count > 0 && !closed ? 'var(--ink)' : 'var(--ink-faint)',
      }}
    >
      <Icon name="sms" size={18} />
      {count > 0 && !closed && (
        <span style={{
          position: 'absolute', top: -7, right: -7, minWidth: 20, height: 20, padding: '0 5px', borderRadius: 999,
          background: 'var(--danger)', color: '#fff', fontSize: 11.5, fontWeight: 700, lineHeight: '20px',
          textAlign: 'center', boxShadow: '0 0 0 2px var(--surface)',
        }}>{count > 9 ? '9+' : count}</span>
      )}
    </button>
  )
}

/** Provitalia: "Remisser skickade" (skickar notisen till Provitalia). Hela brickan öppnar menyn. */
function RemisserTile({ doneAt, doneBy, saving, remissAt, lpAt, onSet }: {
  doneAt: string | null; doneBy: string | null; saving: boolean; remissAt: string | null; lpAt: string | null
  onSet: (sent: boolean) => void
}) {
  const btnRef = useRef<HTMLButtonElement>(null)
  const ready = !!remissAt && !!lpAt
  return (
    <StatusTile
      brand={<span style={{ fontWeight: 700, letterSpacing: '-.01em', fontSize: 15 }}>Remisser</span>}
      kind={doneAt ? 'done' : 'todo'}
      text={doneAt ? 'Remisser skickade' : ready ? 'Redo att markeras' : 'Ej markerad'}
      hint={!doneAt && !ready ? 'Kräver Giddir och LabPortalen' : undefined}
      title={doneAt ? `Remisser skickade ${fmtDateTime(doneAt)}${doneBy ? ` · ${doneBy}` : ''}` : 'Markera att remissen är skickad i både Giddir och LabPortalen. Skickar notisen till Provitalia.'}
      ariaLabel="Remisser skickade"
      onMain={() => btnRef.current?.click()}
      loading={saving}
      chevron={
        <Menu align="right" width={290} trigger={<TileMenuButton ref={btnRef} label="Remisser skickade – registrera" loading={saving} />}>
          {doneAt ? (
            <>
              <div style={{ padding: '8px 13px 6px', fontSize: 12, lineHeight: 1.35, color: 'var(--green-fg)', fontWeight: 600 }}>
                <Icon name="check" size={13} style={{ verticalAlign: '-2px', marginRight: 5 }} />Remisser skickade
                <div style={{ color: 'var(--ink-faint)', fontWeight: 500 }}>{fmtDateTime(doneAt)}{doneBy ? ` · ${doneBy}` : ''}</div>
              </div>
              <MenuDivider />
              <MenuItem icon="x" onClick={() => onSet(false)}>Ångra markering</MenuItem>
            </>
          ) : (
            <>
              <MenuItem icon="check" disabled={!ready} onClick={() => onSet(true)}>Markera: Remisser skickade</MenuItem>
              {!ready && (
                <div style={{ padding: '2px 13px 8px', fontSize: 12, lineHeight: 1.4, color: 'var(--ink-faint)' }}>
                  Markera först att remissen är skickad i {!remissAt && !lpAt ? 'både Giddir och LabPortalen' : !remissAt ? 'Giddir' : 'LabPortalen'}.
                </div>
              )}
            </>
          )}
        </Menu>
      }
    />
  )
}

/** Adressen till din sparade fraktmall hos PostNord (kräver inloggning hos PostNord). Kan åsidosättas vid bygge. */
const DOCTORS_PORTAL_ADD_URL = 'https://doctors.geneplanet.com/patients/add'
const LABPORTALEN_URL = 'https://login.labportalen.se/'

// Frågar Tampermonkey-skriptet om en labportalen-flik redan är öppen. Svar inom ~1 s = ja. Äldre skript utan svar = nej.
function pingLabportalen(): Promise<boolean> {
  return new Promise((resolve) => {
    const id = Math.random().toString(36).slice(2) + Date.now().toString(36)
    window.postMessage({ source: 'mbp-portal', type: 'labportalen-ping', payload: { id } }, window.location.origin)
    const end = Date.now() + 1000
    const poll = () => {
      if (document.documentElement.getAttribute('data-mbp-lp-pong') === id) return resolve(true)
      if (Date.now() > end) return resolve(false)
      setTimeout(poll, 50)
    }
    poll()
  })
}

const POSTNORD_TEMPLATE_URL: string =
  (import.meta.env.VITE_POSTNORD_TEMPLATE_URL as string | undefined) ||
  'https://portal.postnord.com/shippingtoolpro/templates/use/tXQDhHKt4a3cqSckv24gi6tE0G9z9cPk'

/** Mobilnummer i PostNords format (+46…): tar bort mellanslag/bindestreck, 0 först blir +46. */
function toE164Se(raw: string): string {
  const d = (raw || '').replace(/[^\d+]/g, '')
  if (!d) return ''
  if (d.startsWith('+')) return d
  if (d.startsWith('00')) return '+' + d.slice(2)
  if (d.startsWith('0')) return '+46' + d.slice(1)
  return '+46' + d
}

/**
 * PostNord-hjälpen: knappen öppnar din fraktmall, pilen öppnar en panel med uppgifterna i exakt
 * samma ordning som PostNords formulär (klicka på en rad = kopiera). Därunder markeras "Fraktsedel skapad",
 * vilket ger en grön bock i hörnet på knappen.
 */
function PostNordButton({ shipTo, href, at, by, saving, onMark, onUnmark, onOpened }: {
  shipTo: NonNullable<Order['customer']['shipTo']>; href: string
  at: string | null; by: string | null; saving: boolean; onMark: () => void; onUnmark: () => void
  onOpened: (autofill: boolean) => void
}) {
  const [open, setOpen] = useState(false)
  const [copied, setCopied] = useState<string | null>(null)

  // Delar upp adressen i PostNords fält: "lgh 1102" → Adressrad 2, "c/o …" → C/o, "portkod 1234" → Portkod
  const { address1, co, address2, portkod } = splitAddress(shipTo.address1, shipTo.address2)
  const postcode = shipTo.postcode.replace(/\s+/g, '')
  const phone = toE164Se(shipTo.phone)
  const rows: { label: string; value: string }[] = [
    { label: 'För- och efternamn', value: shipTo.name },
    { label: 'C/o', value: co },
    { label: 'Adressrad 1', value: address1 },
    { label: 'Adressrad 2', value: address2 },
    { label: 'Postnummer', value: postcode },
    { label: 'Postort', value: shipTo.city },
    { label: 'Portkod', value: portkod },
    { label: 'Mobiltelefon', value: phone },
    { label: 'E-post', value: shipTo.email },
  ].filter(r => r.value)

  // Öppna mallen. Är fyllningsskriptet installerat skickas uppgifterna dit först (stannar i webbläsaren);
  // annars visas kopieringspanelen som reservväg.
  const openTemplate = () => {
    const installed = !!document.documentElement.getAttribute('data-mbp-postnord-script')
    if (installed) {
      window.postMessage({
        source: 'mbp-portal', type: 'postnord-fill',
        payload: { name: shipTo.name, co, address1, address2, postcode, city: shipTo.city, portkod, phone, email: shipTo.email },
      }, window.location.origin)
    } else {
      setOpen(true)
    }
    window.open(href, '_blank', 'noopener,noreferrer')
    onOpened(installed)
  }

  const copy = async (label: string, value: string) => {
    try { await navigator.clipboard.writeText(value) } catch {
      const ta = document.createElement('textarea'); ta.value = value; document.body.appendChild(ta); ta.select()
      document.execCommand('copy'); document.body.removeChild(ta)
    }
    setCopied(label); setTimeout(() => setCopied(c => (c === label ? null : c)), 1400)
  }
  const info = at ? `Fraktsedel skapad ${fmtDateTime(at)}${by ? ` · ${by}` : ''}` : ''

  return (
    <>
      <StatusTile
        brand={<>
          <Icon name="package" size={16} style={{ color: '#0E5A8A' }} />
          <span style={{ color: '#0E5A8A', fontWeight: 700, letterSpacing: '-.01em', fontSize: 15 }}>PostNord</span>
        </>}
        kind={at ? 'done' : 'todo'}
        text={at ? 'Fraktsedel skapad' : 'Ej skapad'}
        hint="Klicka för att öppna PostNord-mallen"
        title={at ? `Öppna PostNord · ${info}` : 'Öppna PostNord'}
        ariaLabel={at ? 'PostNord (fraktsedel skapad)' : 'PostNord'}
        onMain={openTemplate}
        chevron={<TileMenuButton label="PostNord – uppgifter att kopiera" expanded={open} onClick={() => setOpen(v => !v)} />}
      />
      <Modal open={open} onClose={() => setOpen(false)} title="Uppgifter till PostNord" maxWidth={460}>
        <div>
            <div style={{ padding: '8px 10px 6px', fontSize: 12, color: 'var(--ink-faint)', lineHeight: 1.4 }}>
              {document.documentElement.getAttribute('data-mbp-postnord-script')
                ? 'Uppgifterna fylls i automatiskt när du klickar PostNord. Här kan du kopiera enstaka fält.'
                : 'Klicka på en rad för att kopiera (samma ordning som i PostNords formulär). Med fyllningsskriptet installerat fylls allt i automatiskt.'}
            </div>
            {rows.map(r => (
              <button key={r.label} onClick={() => copy(r.label, r.value)} style={{
                width: '100%', display: 'flex', alignItems: 'center', gap: 10, textAlign: 'left',
                padding: '8px 10px', border: 'none', borderRadius: 8, cursor: 'pointer', fontFamily: 'inherit',
                background: copied === r.label ? 'var(--green-bg)' : 'none',
              }}
                onMouseEnter={e => { if (copied !== r.label) (e.currentTarget as HTMLElement).style.background = 'var(--surface-2)' }}
                onMouseLeave={e => { (e.currentTarget as HTMLElement).style.background = copied === r.label ? 'var(--green-bg)' : 'none' }}
              >
                <span style={{ width: 118, flexShrink: 0, fontSize: 11.5, fontWeight: 600, color: 'var(--ink-faint)' }}>{r.label}</span>
                <span style={{ flex: 1, minWidth: 0, fontSize: 13.5, fontWeight: 600, color: 'var(--ink)', overflowWrap: 'break-word', wordBreak: 'normal' }}>{r.value}</span>
                <Icon name={copied === r.label ? 'check' : 'copy'} size={15} style={{ color: copied === r.label ? 'var(--green-fg)' : 'var(--ink-faint)', flexShrink: 0 }} />
              </button>
            ))}
            <div style={{ height: 1, background: 'var(--line)', margin: '6px 8px' }} />
            {at ? (
              <div style={{ padding: '4px 10px 6px' }}>
                <div style={{ fontSize: 12, fontWeight: 700, color: 'var(--green-fg)' }}>
                  <Icon name="check" size={13} style={{ verticalAlign: '-2px', marginRight: 5 }} />Fraktsedel skapad
                </div>
                <div style={{ fontSize: 11.5, color: 'var(--ink-faint)', marginBottom: 6 }}>{fmtDateTime(at)}{by ? ` · ${by}` : ''}</div>
                <MenuItem icon="x" onClick={() => { onUnmark() }}>Ångra markering</MenuItem>
              </div>
            ) : (
              <MenuItem icon="check" onClick={() => { onMark(); setOpen(false) }}>
                {saving ? 'Sparar…' : 'Markera: Fraktsedel skapad'}
              </MenuItem>
            )}
        </div>
      </Modal>
    </>
  )
}

/** Paketet patienten valt, ur orderraden ("NIPT test online - NIPT Twins Pro" → "Twins Pro"). Bara NIPT-paket. */
function packageLabel(items: { name: string }[]): string | null {
  for (const it of items) {
    if (!/nipt/i.test(it.name)) continue
    const m = it.name.match(/\b(twins\s+pro|twins\s+basic|twins|standard|basic|pro)\b/i)
    if (!m) continue
    const k = m[1].toLowerCase().replace(/\s+/g, ' ')
    if (k === 'twins pro') return 'Twins Pro'
    if (k === 'twins basic' || k === 'twins') return 'Twins'
    if (k === 'standard') return 'Standard'
    if (k === 'basic') return 'Basic'
    if (k === 'pro') return 'Pro'
  }
  return null
}

export function DetailScreen({ order, users, currentUser, onBack, onStatusChange, onToggleGiddir, onAddNote, onSendEmail, onAssign, flash, focusSection, bell, mobileMenu, oldView = false, onSetOldView = () => {} }: Props) {
  const [nvTab, setNvTab] = useState<NvTabKey>(focusSection === 'messages' ? 'kontakt' : 'oversikt')
  const [nvMenu, setNvMenu] = useState(false)
  const [nvHeadOpen, setNvHeadOpen] = useState(true)
  const [nvPatOpen, setNvPatOpen] = useState(true)
  const [remissSignal, setRemissSignal] = useState(0)
  // Nya arbetsvyn: senast sedda patientmeddelande (lokalt per order). Öppnar du Kontakt räknas tråden som läst.
  const seenKey = `mbp_msg_seen_${order?.id ?? 0}`
  const [seenMsgId, setSeenMsgId] = useState<number>(() => { try { return parseInt(localStorage.getItem(seenKey) || '0', 10) || 0 } catch { return 0 } })
  const [pnr, setPnr]                   = useState<string | null>(null)
  const [pnrLoading, setPnrLoading]     = useState(false)
  const [giddirOpen, setGiddirOpen]     = useState(false)
  const [smsOpen, setSmsOpen]           = useState(false)
  const [callOpen, setCallOpen]         = useState(false)
  const [giddirLoading, setGiddirLoading]= useState(false)
  const [refundOpen, setRefundOpen]     = useState(false)
  const [pkgOpen, setPkgOpen]           = useState(false)
  const [refundLoading, setRefundLoading]= useState(false)
  const [refundAmount, setRefundAmount] = useState('')
  const [refundReason, setRefundReason] = useState('')
  const [refundFull, setRefundFull]     = useState(true)
  const [emailOpen, setEmailOpen]       = useState(false)
  const [kitIdOverride, setKitIdOverride] = useState<string | null | undefined>(undefined)
  const [kitIdInput, setKitIdInput]       = useState('')
  const [kitIdEditing, setKitIdEditing]   = useState(false)
  const [kitIdSaving, setKitIdSaving]     = useState(false)
  // Nytt provkit (kit förbrukat): rutan, fälten och en lokal kopia av historiken tills listan hämtats om
  const [kitNewOpen, setKitNewOpen]     = useState(false)
  const [kitNewId, setKitNewId]         = useState('')
  const [kitNewNote, setKitNewNote]     = useState('')
  const [kitNewSaving, setKitNewSaving] = useState(false)
  // Redan bokad fraktsedel vid nytt kit: hör den till det nya kitet (behåll) eller det gamla (arkivera)?
  const [kitShipChoice, setKitShipChoice] = useState<'keep' | 'archive' | null>(null)
  const [kitHistOverride, setKitHistOverride] = useState<KitHistoryEntry[] | undefined>(undefined)
  // Spärr: "Färdigbehandlad" (provkit skickat) på niptonline kräver registrerat Provkit-ID.
  const [kitGuardOpen, setKitGuardOpen]     = useState(false)
  const [kitGuardInput, setKitGuardInput]   = useState('')
  const [kitGuardSaving, setKitGuardSaving] = useState(false)
  // "Remiss skickad i Giddir": lokal kopia så att markeringen syns direkt (listan hämtas om i bakgrunden)
  const [remissOverride, setRemissOverride] = useState<{ at: string | null; by: string | null } | undefined>(undefined)
  const [pvOverride, setPvOverride] = useState<ProvitaliaInfo | null | undefined>(undefined)
  const [pvResending, setPvResending] = useState(false)
  const [pvUploading, setPvUploading] = useState(false)
  const [pvConfirm, setPvConfirm] = useState<'patient' | 'pdf' | null>(null)
  const [pvCorrFile, setPvCorrFile] = useState<File | null>(null)       // rättad PDF som väntar på bekräftelse
  const [pvDeclineOpen, setPvDeclineOpen] = useState(false)
  const [pvDeclining, setPvDeclining] = useState(false)
  const [pvCancelOpen, setPvCancelOpen] = useState(false)               // Avbryt order
  const [pvCancelReason, setPvCancelReason] = useState<CancelReason | ''>('')
  const [pvCancelling, setPvCancelling] = useState(false)
  const [pvRestoring, setPvRestoring] = useState(false)
  const [pvDestroyOpen, setPvDestroyOpen] = useState(false)             // Radera hela ordern
  const [pvDestroyText, setPvDestroyText] = useState('')
  const [pvDestroying, setPvDestroying] = useState(false)
  const [pvDeleting, setPvDeleting] = useState(false)
  const [remissSaving, setRemissSaving]     = useState(false)
  // "Remiss skickad i LabPortalen": samma slags manuella markering som för Giddir
  const [lpOverride, setLpOverride]         = useState<{ at: string | null; by: string | null } | undefined>(undefined)
  const [lpSaving, setLpSaving]             = useState(false)
  // Provitalia: "Remisser skickade" (båda remissystemen klara) skickar notisen till Provitalia
  const [doneOverride, setDoneOverride]     = useState<{ at: string | null; by: string | null } | undefined>(undefined)
  const [doneSaving, setDoneSaving]         = useState(false)
  // "Överförd till Dr.Portal" (Geneplanets läkarportal) – samma slags manuella markering
  // Flagga: lokal kopia så att den syns direkt (listan hämtas om i bakgrunden). Modalen frågar efter en valfri enradig anledning.
  const [flagOverride, setFlagOverride] = useState<{ on: boolean; by: string | null; at: string | null; note: string | null } | undefined>(undefined)
  const [flagOpen, setFlagOpen]         = useState(false)
  const [flagNote, setFlagNote]         = useState('')
  const [flagSaving, setFlagSaving]     = useState(false)
  const [drOverride, setDrOverride]         = useState<{ at: string | null; by: string | null } | undefined>(undefined)
  const [drSaving, setDrSaving]             = useState(false)
  const [pnOverride, setPnOverride]         = useState<{ at: string | null; by: string | null } | undefined>(undefined)
  const [pnSaving, setPnSaving]             = useState(false)
  // Meddelande med "Ångra" i några sekunder efter en markering
  const [undoBar, setUndoBar] = useState<{ msg: string; undo: () => void } | null>(null)
  const undoTimer = useRef<ReturnType<typeof setTimeout> | null>(null)
  const showUndo = (msg: string, undo: () => void) => {
    if (undoTimer.current) clearTimeout(undoTimer.current)
    setUndoBar({ msg, undo })
    undoTimer.current = setTimeout(() => setUndoBar(null), 7000)
  }
  const [noteText, setNoteText]         = useState('')
  const [noteKind, setNoteKind]         = useState<'intern' | 'kund'>('intern')
  const [noteLoading, setNoteLoading]   = useState(false)
  const [emailTemplate, setEmailTemplate] = useState(EMAIL_TEMPLATES[0])
  const [emailSubject, setEmailSubject]   = useState(EMAIL_TEMPLATES[0].subject)
  const [emailBody, setEmailBody]         = useState(EMAIL_TEMPLATES[0].body)
  const [emailLoading, setEmailLoading]   = useState(false)
  const [statusLoading, setStatusLoading] = useState(false)

  const [hdSendOpen, setHdSendOpen]         = useState(false)
  const [hdSendLoading, setHdSendLoading]   = useState(false)
  const [hdStatusOverride, setHdStatusOverride] = useState<Order['hdStatus'] | null>(null)
  const [hdSentAtOverride, setHdSentAtOverride] = useState<string | null>(null)
  const [hdDeletedAtOverride, setHdDeletedAtOverride] = useState<string | null>(null)
  const [hdAnswers, setHdAnswers]           = useState<{ answers: Record<string, string>; schema: any; submittedAt?: string } | null>(null)
  const [hdRevealLoading, setHdRevealLoading] = useState(false)
  const [hdDeleteOpen, setHdDeleteOpen]     = useState(false)
  const [hdDeleteLoading, setHdDeleteLoading] = useState(false)
  const [hdModalOpen, setHdModalOpen]       = useState(false)
  const [hdReopenedOverride, setHdReopenedOverride] = useState<boolean | null>(null)
  const [hdReopenLoading, setHdReopenLoading] = useState(false)
  const [hdAccessOverride, setHdAccessOverride] = useState<'none' | 'view' | 'edit' | null>(null)
  const [hdAccessLoading, setHdAccessLoading] = useState(false)

  const [samplingSendOpen, setSamplingSendOpen]         = useState(false)
  const [samplingSendLoading, setSamplingSendLoading]   = useState(false)
  const [samplingStatusOverride, setSamplingStatusOverride] = useState<Order['samplingStatus'] | null>(null)
  const [samplingSentAtOverride, setSamplingSentAtOverride] = useState<string | null>(null)
  // Raderad provtagningsrapport: status efter raderingen (vinner över order.samplingStatus tills listan hämtats om)
  const [samplingDeleted, setSamplingDeleted] = useState<{ status: Order['samplingStatus']; submittedAt: string | null } | null>(null)
  const [samplingDeleteOpen, setSamplingDeleteOpen]       = useState(false)
  const [samplingDeleteLoading, setSamplingDeleteLoading] = useState(false)

  const [niptSendOpen, setNiptSendOpen]                 = useState(false)
  const [niptSendLoading, setNiptSendLoading]           = useState(false)
  const [niptSentAtOverride, setNiptSentAtOverride]     = useState<string | null>(null)
  const [niptResultOpen, setNiptResultOpen]             = useState(false)
  const [niptResultLoading, setNiptResultLoading]       = useState(false)
  const [resultSms, setResultSms]                       = useState<ResultSmsPreview | null>(null)
  const [resultSmsSend, setResultSmsSend]               = useState(true)
  const [niptResultDeliveredAtOverride, setNiptResultDeliveredAtOverride] = useState<string | null>(null)
  const [niptSurveyOpen, setNiptSurveyOpen]             = useState(false)
  const [niptSurveyLoading, setNiptSurveyLoading]       = useState(false)
  const [niptSurveySentAtOverride, setNiptSurveySentAtOverride] = useState<string | null>(null)
  const [niptSurveyShowOpen, setNiptSurveyShowOpen]         = useState(false)
  const [niptSurveyShowLoading, setNiptSurveyShowLoading]   = useState(false)
  const [niptSurveyShownAtOverride, setNiptSurveyShownAtOverride] = useState<string | null>(null)
  const [niptCloseOpen, setNiptCloseOpen]               = useState(false)
  const [viviOpen, setViviOpen]                         = useState(false)
  const [viviPreset, setViviPreset]                     = useState<'' | 'low' | 'high'>('')
  const [viviThenClose, setViviThenClose]               = useState(false)
  const [niptCloseLoading, setNiptCloseLoading]         = useState(false)
  const [niptClosedAtOverride, setNiptClosedAtOverride] = useState<string | null>(null)

  const [messages, setMessages]                 = useState<Message[]>([])
  const [messagesStatus, setMessagesStatus]      = useState<'open' | 'closed'>('open')
  const [messagesLoading, setMessagesLoading]    = useState(false)
  const [autoDoctorMsg, setAutoDoctorMsg]        = useState<AutoDoctorMsg | null>(null)
  const [autoDoctorMsgBusy, setAutoDoctorMsgBusy] = useState(false)
  const [scheduledMsgs, setScheduledMsgs]        = useState<ScheduledMessage[]>([])
  // Tyst omhämtning av tråden (se effekten längre ned)
  const messagesSigRef      = useRef('')                 // fingeravtryck för det som visas
  const knownMessageIdsRef  = useRef<Set<number>>(new Set())
  const messagesVersionRef  = useRef(0)                  // höjs när vi själva skickar, så en sen hämtning inte skriver över
  const messagesStickRef    = useRef(true)               // true = användaren står längst ner i tråden
  const flashRef            = useRef(flash)
  flashRef.current = flash
  const qc = useQueryClient()
  const [messageText, setMessageText]            = useState('')
  const [messageSending, setMessageSending]      = useState(false)
  const [messageCloseLoading, setMessageCloseLoading] = useState(false)
  const [markUnreadLoading, setMarkUnreadLoading] = useState(false)

  const revealPnr = useCallback(async () => {
    if (!order) return
    setPnrLoading(true)
    try {
      const res = await pnrApi.reveal(order.id)
      setPnr(res.pnr)
      flash('Personnummer visat')
    } catch (e: any) {
      flash('Kunde inte hämta personnummer')
    } finally {
      setPnrLoading(false)
    }
  }, [order, flash])

  const handleGiddir = async () => {
    if (!order) return
    setGiddirLoading(true)
    try {
      await pnrApi.giddirMove(order.id)
      onToggleGiddir(order.id)
      setGiddirOpen(false)
      flash('Flyttad till Giddir · känslig data raderad')
    } catch (e: any) {
      flash('Något gick fel: ' + e.message)
    } finally {
      setGiddirLoading(false)
    }
  }

  const refundRemaining = order ? order.total - (order.totalRefunded || 0) : 0

  const openRefundModal = () => {
    setRefundFull(true)
    setRefundAmount(refundRemaining.toFixed(2))
    setRefundReason('')
    setRefundOpen(true)
  }

  const handleRefund = async () => {
    if (!order) return
    const amount = parseFloat(refundAmount.replace(',', '.'))
    if (!amount || amount <= 0) {
      flash('Ange ett belopp större än 0')
      return
    }
    setRefundLoading(true)
    try {
      await ordersApi.refund(order.id, amount, refundReason)
      onStatusChange(order.id, 'aterbetald')
      setRefundOpen(false)
      flash(`${kr(amount, order?.currency)} återbetalades`)
    } catch (e: any) {
      flash(e.message || 'Återbetalningen misslyckades')
    } finally {
      setRefundLoading(false)
    }
  }

  const doStatusChange = async (status: OrderStatus) => {
    if (!order || status === 'journal') return
    setStatusLoading(true)
    try {
      await ordersApi.updateStatus(order.id, status)
      onStatusChange(order.id, status)
      flash(`Status ändrad till "${statusLabel(status, order.brand, STATUSES[status].label, isClinicTrack(order))}"`)
    } catch (e: any) {
      flash(e?.message || 'Statusändringen misslyckades')
    } finally {
      setStatusLoading(false)
    }
  }

  const handleStatusChange = async (status: OrderStatus) => {
    if (!order || status === 'journal') return
    // niptonline: "Färdigbehandlad" skickar mejlet "Ditt provkit är på väg". Provkit-ID måste vara registrerat först.
    if (status === 'fardighbehandlad' && order.brand === 'niptonline' && !(kitIdOverride !== undefined ? kitIdOverride : order.kitId)) {
      setKitGuardInput('')
      setKitGuardOpen(true)
      return
    }
    await doStatusChange(status)
  }

  /** Spärr-dialogen: spara Provkit-ID och markera sedan som skickat i ett svep. */
  const handleKitGuardSave = async () => {
    if (!order) return
    const value = kitGuardInput.trim()
    if (!value) return
    setKitGuardSaving(true)
    try {
      const res = await ordersApi.setKitId(order.id, value)
      setKitIdOverride(res.kitId)
      setKitGuardOpen(false)
      flash('Provkit-ID sparat')
      await doStatusChange('fardighbehandlad')
    } catch (e: any) {
      flash(e?.message ?? 'Kunde inte spara Provkit-ID')
    } finally {
      setKitGuardSaving(false)
    }
  }

  const handleAddNote = async () => {
    if (!order || !noteText.trim()) return
    setNoteLoading(true)
    try {
      const note = await ordersApi.addNote(order.id, noteText, noteKind === 'kund')
      onAddNote(order.id, noteText, noteKind === 'kund')
      setNoteText('')
      flash('Anteckning sparad')
    } catch {
      flash('Kunde inte spara anteckning')
    } finally {
      setNoteLoading(false)
    }
  }

  const handleSendEmail = async () => {
    if (!order) return
    setEmailLoading(true)
    try {
      await ordersApi.sendEmail(order.id, emailSubject, emailBody)
      onSendEmail(order.id)
      setEmailOpen(false)
      flash('Mejl skickat till kund')
    } catch {
      flash('Mejlet kunde inte skickas')
    } finally {
      setEmailLoading(false)
    }
  }

  const handleSendHd = async () => {
    if (!order) return
    setHdSendLoading(true)
    try {
      const res = await healthDeclarationApi.send(order.id)
      setHdStatusOverride('sent')
      setHdSentAtOverride(res.sentAt)
      setHdSendOpen(false)
      flash('Hälsodeklaration skickad till patient')
    } catch (e: any) {
      flash('Kunde inte skicka hälsodeklarationen: ' + (e.message ?? 'okänt fel'))
    } finally {
      setHdSendLoading(false)
    }
  }

  const handleRevealHd = async () => {
    if (!order) return
    if (hdAnswers) { setHdModalOpen(true); return }
    setHdRevealLoading(true)
    try {
      const res = await healthDeclarationApi.reveal(order.id)
      setHdAnswers({ answers: res.answers, schema: res.schema, submittedAt: res.submittedAt })
      setHdModalOpen(true)
      flash('Hälsodeklaration visad')
    } catch (e: any) {
      flash('Kunde inte hämta hälsodeklarationen')
    } finally {
      setHdRevealLoading(false)
    }
  }

  // Öppnar Doctors Portal (Lägg till patient). Är fyllningsskriptet installerat skickas patientens uppgifter dit först
  // (stannar i webbläsaren, aldrig via adressfältet eller någon server); annars görs ingenting.
  const handleFillDoctorsPortal = () => {
    if (!hdAnswers) return
    if (!document.documentElement.getAttribute('data-mbp-doctors-script')) {
      flash('Fyllningsskriptet för Doctors Portal är inte installerat (tools/doctors-portal-fyll-i.user.js)')
      return
    }
    const a = hdAnswers.answers
    window.postMessage({
      source: 'mbp-portal', type: 'doctors-fill',
      payload: {
        first_name: a.first_name, last_name: a.last_name, phone: a.phone, email: a.email,
        height_cm: a.height_cm, weight_kg: a.weight_kg, personnummer: a.personnummer,
        edd: a.edd, last_ultrasound_date: a.last_ultrasound_date,
        gravida: a.gravida, para: a.para,
        // Provkit-ID fylls i i fältet "Provtagningskit-streckkod" (ett sökfält i Doctors Portal)
        kit_id: kitId,
        // Ja/nej-svaren (nyckel → 'ja' | 'nej' | 'vet_ej'); skriptet klickar rätt knapp per fråga
        yn: Object.fromEntries([
          'ivf', 'heparin', 'genetic_affected_pregnancy', 'family_genetic_history', 'chromosomal_carrier',
          'cancer_history', 'serum_albumin', 'cellular_immunotherapy', 'stem_cell_therapy', 'transplant', 'blood_transfusion',
          'reveal_fetal_sex',
        ].map(k => [k, a[k]])),
        // Provtagningstiden kommer från patientens rapportering av provtagning (inte hälsodeklarationen)
        sampling_date: samplingStatus === 'submitted' ? order?.samplingDate : null,
        sampling_time: samplingStatus === 'submitted' ? order?.samplingTime : null,
      },
    }, window.location.origin)
    window.open(DOCTORS_PORTAL_ADD_URL, '_blank', 'noopener,noreferrer')
  }

  // LabPortalen-knappen: öppnar labportalen och lämnar personnumret till Tampermonkey-skriptet (bara personnumret, bara inom
  // webbläsaren). Skriptet visar sedan en ruta i LabPortalen som förbereder remissen till Synlab respektive Unilabs och
  // skickar aldrig remissen. Personnumret hämtas med samma loggade anrop som "visa personnummer" (inget behöver visas först).
  const handleLabportalen = async () => {
    if (!order) return
    const scriptOn = !!document.documentElement.getAttribute('data-mbp-lp-script')
    // Finns labportalen redan öppen i en flik (inloggad)? Då öppnas ingen ny: skriptet svarar på en ping från den fliken.
    // En sida kan inte växla till en annan flik, så användaren hänvisas dit. Utan svar öppnas en flik med fast namn.
    const alreadyOpen = scriptOn ? await pingLabportalen() : false
    if (!alreadyOpen) {
      // 'noopener' utelämnas medvetet (det stänger av återanvändning av namngiven flik); kopplingen kapas i stället här.
      const lpTab = window.open(LABPORTALEN_URL, 'mbp-labportalen')
      if (lpTab) { try { lpTab.opener = null } catch { /* ignoreras */ } lpTab.focus() }
    }
    if (!document.documentElement.getAttribute('data-mbp-lp-script')) {
      flash('LabPortalen öppnas utan ifyllnad: skriptet är inte installerat (tools/labportalen-fyll-i.user.js)')
      return
    }
    if (!order.hasPnr || order.redacted) { flash('LabPortalen öppnas utan ifyllnad: personnumret finns inte sparat'); return }
    try {
      // Provitalia: längd/vikt följer med samma loggade anrop, så det görs alltid (även om personnumret redan visats).
      const isPv = order.brand === 'provitalia'
      const rev = (isPv || !pnr) ? await pnrApi.reveal(order.id) : null
      const personnummer = pnr ?? rev!.pnr
      window.postMessage({
        source: 'mbp-portal', type: 'labportalen-fill',
        // Provitalia-ordrar får gruppen Provitalia-vikt (annars NIPT), med längd/vikt om Provitalia skickat dem.
        payload: { personnummer, kind: isPv ? 'provitalia' : 'nipt', heightCm: rev?.heightCm, weightKg: rev?.weightKg },
      }, window.location.origin)
      flash(alreadyOpen ? 'LabPortalen är redan öppen: gå till den fliken, remissen förbereds där (rutan nere till höger)' : 'LabPortalen öppnas och remissen förbereds')
    } catch (e: any) {
      flash('Kunde inte hämta personnumret till LabPortalen')
    }
  }

  // Öppna den inskickade deklarationen för rättelse (patienten får formuläret med tidigare svar ifyllda) eller stäng den igen.
  // Styr per order vad patienten ser av sin inskickade deklaration (standard: inget).
  const handleHdAccess = async (mode: 'none' | 'view' | 'edit') => {
    if (!order || hdAccessLoading) return
    setHdAccessLoading(true)
    try {
      const res = await healthDeclarationApi.setAccess(order.id, mode)
      setHdAccessOverride(res.access)
      flash(mode === 'none' ? 'Dold för patienten' : mode === 'view' ? 'Synlig för patienten (bara läsa). Patienten får inget mejl, hen ser den på sin sida.' : 'Synlig för patienten, som även kan rätta själv. Patienten får inget mejl, hen ser den på sin sida.')
    } catch (e: any) {
      flash('Något gick fel: ' + (e.message ?? 'okänt fel'))
    } finally {
      setHdAccessLoading(false)
    }
  }

  const handleReopenHd = async (open: boolean) => {
    if (!order) return
    if (open && !window.confirm('Öppna hälsodeklarationen för rättelse?\n\nPatienten får ett mejl och kan se sina tidigare svar och skicka in igen. Det nya svaret ersätter det gamla. Har du redan fört in svaren i journalen behöver du föra in rättelsen där också.')) return
    setHdReopenLoading(true)
    try {
      const res = await healthDeclarationApi.reopen(order.id, open)
      setHdReopenedOverride(res.reopened)
      setHdAnswers(null)
      flash(open ? (res.mailed === false ? 'Öppnad för rättelse (mejlet kunde inte skickas, meddela patienten)' : 'Öppnad för rättelse · patienten har fått ett mejl') : 'Rättelsen är stängd')
    } catch (e: any) {
      flash('Något gick fel: ' + (e.message ?? 'okänt fel'))
    } finally {
      setHdReopenLoading(false)
    }
  }

  const handleDeleteHd = async () => {
    if (!order) return
    setHdDeleteLoading(true)
    try {
      const res = await healthDeclarationApi.delete(order.id)
      setHdStatusOverride('deleted')
      setHdDeletedAtOverride(res.deletedAt ?? new Date().toISOString())
      setHdAnswers(null)
      setHdDeleteOpen(false)
      flash('Hälsodeklaration raderad')
    } catch (e: any) {
      flash('Något gick fel: ' + (e.message ?? 'okänt fel'))
    } finally {
      setHdDeleteLoading(false)
    }
  }

  const handleReplaceKit = async () => {
    if (!order) return
    const value = kitNewId.trim()
    if (!value) return
    if (kitShip && !kitShipEffective) return
    setKitNewSaving(true)
    try {
      const res = await ordersApi.replaceKitId(order.id, value, kitNewNote.trim(), kitShip ? kitShipEffective ?? undefined : undefined)
      const keptShip = !!kitShip && kitShipEffective === 'keep'
      setKitIdOverride(res.kitId ?? null)
      setKitHistOverride(res.kitIdHistory ?? [])
      // Visa nollställningen direkt (listan hämtas om i bakgrunden)
      const none = { at: null, by: null }
      if (!keptShip) setPnOverride(none)
      setRemissOverride(none); setLpOverride(none); setDoneOverride(none); setDrOverride(none)
      setSamplingStatusOverride('none')
      setKitNewOpen(false); setKitNewId(''); setKitNewNote(''); setKitShipChoice(null)
      refetchPnState()
      onStatusChange(order.id, order.status)
      flash(keptShip
        ? 'Nytt provkit registrerat. Fraktsedeln behölls. Remisser och provtagning är nollställda'
        : 'Nytt provkit registrerat. Remisser, fraktsedel och provtagning är nollställda')
    } catch (e: any) {
      flash(e.message ?? 'Kunde inte registrera nytt provkit')
    } finally {
      setKitNewSaving(false)
    }
  }

  /** `scanned` = kod från streckkodsskanningen: sparas direkt utan klick på Spara. */
  const handleSaveKitId = async (scanned?: string) => {
    if (!order) return
    const value = (scanned ?? kitIdInput).trim()
    if (scanned !== undefined && !value) return
    setKitIdSaving(true)
    try {
      const res = await ordersApi.setKitId(order.id, value)
      setKitIdOverride(res.kitId)
      setKitIdEditing(false)
      onStatusChange(order.id, order.status) // uppdaterar orderlistan så att nytt ID syns om ordern öppnas igen
      flash(res.kitId ? 'Provkit-ID sparat' : 'Provkit-ID borttaget')
    } catch (e: any) {
      flash(e.message ?? 'Kunde inte spara Provkit-ID')
    } finally {
      setKitIdSaving(false)
    }
  }

  const handleRemissGiddir = async (sent: boolean) => {
    if (!order) return
    setRemissSaving(true)
    try {
      const res = await ordersApi.setRemissGiddir(order.id, sent)
      setRemissOverride({ at: res.remissGiddirAt, by: res.remissGiddirBy })
      if (res.provitalia !== undefined) setPvOverride(res.provitalia)
      onStatusChange(order.id, order.status) // hämtar om orderlistan så markeringen finns kvar när ordern öppnas igen
      if (sent) showUndo('Remiss markerad som skickad i Giddir', () => handleRemissGiddir(false)); else { setUndoBar(null); flash('Markeringen ångrad') }
    } catch (e: any) {
      flash(e.message ?? 'Kunde inte spara markeringen')
    } finally {
      setRemissSaving(false)
    }
  }

  // Provitalia: "Remisser skickade". Det är den här markeringen (inte Giddir/LabPortalen) som skickar notisen till Provitalia.
  const handleRemisserDone = async (sent: boolean) => {
    if (!order) return
    setDoneSaving(true)
    try {
      const res = await ordersApi.setRemisserDone(order.id, sent)
      setDoneOverride({ at: res.remisserDoneAt, by: res.remisserDoneBy })
      if (res.provitalia !== undefined) setPvOverride(res.provitalia)
      onStatusChange(order.id, order.status)
      setUndoBar(null)
      if (!sent) { flash('Markeringen ångrad') } else {
        const ev = res.provitalia?.events.find(e => e.event === 'referral_sent')
        flash(ev?.status === 'delivered' ? 'Remisser markerade. Provitalia är notifierad.'
            : ev?.status === 'waiting'   ? 'Remisser markerade. Notisen skickas när webhook-adressen är inlagd (Inställningar, Partner-API).'
            : 'Remisser markerade. Notisen till Provitalia kom inte fram än, nytt försök görs automatiskt.')
      }
    } catch (e: any) {
      flash(e.message ?? 'Kunde inte spara markeringen')
    } finally {
      setDoneSaving(false)
    }
  }

  const handleRemissLp = async (sent: boolean) => {
    if (!order) return
    setLpSaving(true)
    try {
      const res = await ordersApi.setRemissLp(order.id, sent)
      setLpOverride({ at: res.remissLpAt, by: res.remissLpBy })
      onStatusChange(order.id, order.status) // hämtar om orderlistan så markeringen finns kvar när ordern öppnas igen
      if (sent) showUndo('Remiss markerad som skickad i LabPortalen', () => handleRemissLp(false)); else { setUndoBar(null); flash('Markeringen ångrad') }
    } catch (e: any) {
      flash(e.message ?? 'Kunde inte spara markeringen')
    } finally {
      setLpSaving(false)
    }
  }

  const handleResendPartnerEvent = async (eventId: string) => {
    if (!order) return
    setPvResending(true)
    try {
      const ev = await ordersApi.resendPartnerEvent(order.id, eventId)
      const cur = pvOverride !== undefined ? pvOverride : (order.provitalia ?? null)
      if (cur) setPvOverride({ ...cur, events: cur.events.map(e => e.id === ev.id ? ev : e) })
      onStatusChange(order.id, order.status)
      flash(ev.status === 'delivered' ? 'Notisen kom fram till Provitalia'
          : ev.status === 'waiting'   ? 'Webhook-adress saknas (Inställningar, Partner-API)'
          : 'Notisen kom inte fram, nytt försök görs automatiskt')
    } catch (e: any) { flash(e.message ?? 'Kunde inte skicka igen') } finally { setPvResending(false) }
  }

  const handleUploadResult = async (file: File, correction = false) => {
    if (!order) return
    if (!(file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf'))) { flash('Välj en PDF-fil'); return }
    if (file.size > 10 * 1024 * 1024) { flash('Filen är för stor (högst 10 MB)'); return }
    setPvUploading(true)
    try {
      const res = await provitaliaApi.uploadResult(order.id, file, correction)
      setPvOverride(res.provitalia)
      onStatusChange(order.id, order.status)
      const what = correction ? 'Rättat provsvar' : 'Provsvar'
      const ev = [...res.provitalia.events].reverse().find(e => e.event === (correction ? 'result_corrected' : 'result_ready'))
      flash(ev?.status === 'delivered' ? `${what} uppladdat. Provitalia är notifierad.`
          : ev?.status === 'waiting'   ? `${what} uppladdat. Notisen skickas när webhook-adressen är inlagd (Inställningar, Partner-API).`
          : `${what} uppladdat. Notisen kom inte fram än, nytt försök görs automatiskt.`)
      return true
    } catch (e: any) { flash(e.message ?? 'Kunde inte ladda upp filen'); return false } finally { setPvUploading(false) }
  }

  /** Efter bekräftelsen: ladda upp den rättade PDF:en (rättelse efter Provitalias kvittens). */
  const handleConfirmCorrection = async () => {
    if (!pvCorrFile) return
    const ok = await handleUploadResult(pvCorrFile, true)
    if (ok) setPvCorrFile(null)
  }

  const handleDeclineCorrection = async () => {
    if (!order) return
    setPvDeclining(true)
    try {
      const res = await provitaliaApi.declineCorrection(order.id)
      setPvOverride(res.provitalia)
      onStatusChange(order.id, order.status)
      setPvDeclineOpen(false)
      flash('Begäran avslagen. Provitalia är notifierad.')
    } catch (e: any) { flash(e.message ?? 'Kunde inte avslå begäran') } finally { setPvDeclining(false) }
  }

  const handleCancelOrder = async () => {
    if (!order || !pvCancelReason) return
    setPvCancelling(true)
    try {
      const res = await provitaliaApi.cancel(order.id, pvCancelReason)
      setPvOverride(res.provitalia)
      onStatusChange(order.id, order.status)
      setPvCancelOpen(false); setPvCancelReason('')
      flash('Ordern är avbruten. Provitalia ser den som avbruten.')
    } catch (e: any) { flash(e.message ?? 'Kunde inte avbryta ordern') } finally { setPvCancelling(false) }
  }

  const handleRestoreOrder = async () => {
    if (!order) return
    setPvRestoring(true)
    try {
      const res = await provitaliaApi.restore(order.id)
      setPvOverride(res.provitalia)
      onStatusChange(order.id, order.status)
      flash('Avbrytandet är ångrat. Ordern är öppen igen.')
    } catch (e: any) { flash(e.message ?? 'Kunde inte ångra avbrytandet') } finally { setPvRestoring(false) }
  }

  const handleDestroyOrder = async () => {
    if (!order) return
    setPvDestroying(true)
    try {
      await provitaliaApi.destroy(order.id, pvDestroyText.trim())
      setPvDestroyOpen(false); setPvDestroyText('')
      flash(`Order ${orderNo(order)} är raderad.`)
      onStatusChange(order.id, order.status)
      onBack()
    } catch (e: any) { flash(e.message ?? 'Kunde inte radera ordern') } finally { setPvDestroying(false) }
  }

  const handleDeleteOne = async () => {
    if (!order || !pvConfirm) return
    setPvDeleting(true)
    try {
      const res = await provitaliaApi.deleteOne(order.id, pvConfirm)
      setPvOverride(res.provitalia)
      onStatusChange(order.id, order.status)
      flash(pvConfirm === 'patient' ? 'Patientuppgifterna är raderade' : 'PDF:en är raderad')
      setPvConfirm(null)
    } catch (e: any) { flash(e.message ?? 'Kunde inte radera') } finally { setPvDeleting(false) }
  }

  // Ekonomi (ägare): markera ordern som test så att den inte räknas i översiktens siffror.
  const handleFinanceExclude = async (exclude: boolean) => {
    if (!order) return
    try {
      await financeApi.excludeOrder(order.id, exclude)
      qc.invalidateQueries({ queryKey: ['orders'] })
      qc.invalidateQueries({ queryKey: ['finance-summary'] })
      flash(exclude ? 'Ordern räknas inte i ekonomin' : 'Ordern räknas i ekonomin igen')
    } catch (e: any) { flash(e.message ?? 'Kunde inte spara') }
  }

  const handleFlag = async (on: boolean, note?: string) => {
    if (!order) return
    setFlagSaving(true)
    try {
      const res = await ordersApi.flag(order.id, on, note)
      setFlagOverride({ on: res.flaggad, by: res.flaggadAv, at: res.flaggadAt, note: res.flaggadNot })
      onStatusChange(order.id, order.status)
      setFlagOpen(false); setFlagNote('')
      flash(res.flaggad ? 'Order flaggad' : 'Flagga borttagen')
    } catch (e: any) {
      flash(e.message ?? 'Kunde inte spara flaggan')
    } finally {
      setFlagSaving(false)
    }
  }

  const handleDrPortal = async (sent: boolean) => {
    if (!order) return
    setDrSaving(true)
    try {
      const res = await ordersApi.setDrPortal(order.id, sent)
      setDrOverride({ at: res.drPortalAt, by: res.drPortalBy })
      // Norska klinikordrar: Dr.Portal färdigbehandlar ordern i samma svep (utan mejl), servern svarar med nya statusen.
      const newStatus = res.status ?? order.status
      onStatusChange(order.id, newStatus)
      if (sent) {
        const doneToo = newStatus === 'fardighbehandlad' && order.status !== 'fardighbehandlad'
        showUndo(doneToo ? 'Överförd till Dr.Portal. Ordern är färdigbehandlad (ingen mejl till patienten)' : 'Markerad som överförd till Dr.Portal', () => handleDrPortal(false))
        if (res.warning) flash(res.warning)
      } else { setUndoBar(null); flash(order.status === 'fardighbehandlad' && newStatus === 'behandlas' ? 'Markeringen ångrad. Ordern är tillbaka på Behandlas' : 'Markeringen ångrad') }
    } catch (e: any) {
      flash(e.message ?? 'Kunde inte spara markeringen')
    } finally {
      setDrSaving(false)
    }
  }

  const handlePostnord = async (sent: boolean) => {
    if (!order) return
    setPnSaving(true)
    try {
      const res = await ordersApi.setPostnord(order.id, sent)
      setPnOverride({ at: res.postnordAt, by: res.postnordBy })
      onStatusChange(order.id, order.status)
      if (sent) showUndo('Fraktsedel markerad som skapad hos PostNord', () => handlePostnord(false)); else { setUndoBar(null); flash('Markeringen ångrad') }
    } catch (e: any) {
      flash(e.message ?? 'Kunde inte spara markeringen')
    } finally {
      setPnSaving(false)
    }
  }

  // Samma PDF som patienterna får under "Viktiga dokument" i patientportalen.
  const handleOpenInfoBlankett = () => {
    window.open(INFO_BLANKETT_URL, '_blank', 'noopener')
  }

  const handleSendSampling = async () => {
    if (!order) return
    setSamplingSendLoading(true)
    try {
      const res = await samplingTimeApi.send(order.id)
      setSamplingStatusOverride('sent')
      setSamplingSentAtOverride(res.sentAt)
      setSamplingSendOpen(false)
      flash('Förfrågan om provtagningstid skickad till patient')
    } catch (e: any) {
      flash('Kunde inte skicka förfrågan: ' + (e.message ?? 'okänt fel'))
    } finally {
      setSamplingSendLoading(false)
    }
  }

  const handleDeleteSampling = async () => {
    if (!order) return
    setSamplingDeleteLoading(true)
    try {
      const res = await samplingTimeApi.delete(order.id)
      setSamplingStatusOverride(null)
      setSamplingDeleted({ status: res.status, submittedAt: order.samplingSubmittedAt ?? null })
      if (res.sentAt) setSamplingSentAtOverride(res.sentAt)
      setSamplingDeleteOpen(false)
      onStatusChange(order.id, order.status) // hämtar om ordern så att noteringen och statusen syns överallt
      flash(res.already ? 'Det fanns ingen rapporterad provtagning att radera' : 'Provtagningen är raderad. Patienten kan rapportera på nytt')
    } catch (e: any) {
      flash('Kunde inte radera provtagningen: ' + (e.message ?? 'okänt fel'))
    } finally {
      setSamplingDeleteLoading(false)
    }
  }

  const handleSendNiptProcess = async () => {
    if (!order) return
    setNiptSendLoading(true)
    try {
      const res = await niptProcessApi.send(order.id)
      setNiptSentAtOverride(res.sentAt)
      setNiptSendOpen(false)
      flash('NIPT-processlänk skickad till patient')
    } catch (e: any) {
      flash('Kunde inte skicka länken: ' + (e.message ?? 'okänt fel'))
    } finally {
      setNiptSendLoading(false)
    }
  }

  // Förhandsvisning av provsvars-SMS när dialogen öppnas.
  useEffect(() => {
    if (!niptResultOpen || !order) return
    setResultSms(null)
    telephonyApi.resultSmsPreview(order.id)
      .then(p => { setResultSms(p); setResultSmsSend(p.canSend) })
      .catch(() => { setResultSms({ canSend: false, reason: 'Kunde inte hämta förhandsvisningen.', number: '', text: '' }); setResultSmsSend(false) })
  }, [niptResultOpen]) // eslint-disable-line react-hooks/exhaustive-deps

  const handleMarkResultDelivered = async () => {
    if (!order) return
    setNiptResultLoading(true)
    try {
      const res = await niptProcessApi.markResultDelivered(order.id, resultSmsSend && !!resultSms?.canSend)
      setNiptResultDeliveredAtOverride(res.deliveredAt)
      setNiptResultOpen(false)
      if (res.sms?.status === 'sent') flash('Provsvar markerat som rapporterat · SMS skickat till patienten')
      else if (res.sms?.status === 'failed') flash('Provsvar markerat som rapporterat, men SMS:et kunde inte skickas: ' + res.sms.message)
      else flash('Provsvar markerat som rapporterat')
    } catch (e: any) {
      flash('Något gick fel: ' + (e.message ?? 'okänt fel'))
    } finally {
      setNiptResultLoading(false)
    }
  }

  const handleSendSurvey = async () => {
    if (!order) return
    setNiptSurveyLoading(true)
    try {
      const res = await niptProcessApi.sendSurvey(order.id)
      setNiptSurveySentAtOverride(res.sentAt)
      setNiptSurveyOpen(false)
      flash('Enkäten är skickad till patienten')
    } catch (e: any) {
      flash('Kunde inte skicka enkäten: ' + (e.message ?? 'okänt fel'))
    } finally {
      setNiptSurveyLoading(false)
    }
  }

  // Gör enkäten synlig på patientsidan utan att skicka mejl (läkaren kontaktar patienten själv).
  const handleShowSurvey = async () => {
    if (!order) return
    setNiptSurveyShowLoading(true)
    try {
      const res = await niptProcessApi.showSurvey(order.id)
      setNiptSurveyShownAtOverride(res.shownAt)
      setNiptSurveyShowOpen(false)
      flash('Enkäten visas nu på patientens sida (inget mejl skickades)')
    } catch (e: any) {
      flash('Kunde inte visa enkäten: ' + (e.message ?? 'okänt fel'))
    } finally {
      setNiptSurveyShowLoading(false)
    }
  }

  const handleCloseNiptProcess = async () => {
    if (!order) return
    setNiptCloseLoading(true)
    try {
      const res = await niptProcessApi.close(order.id)
      setNiptClosedAtOverride(res.closedAt)
      setNiptCloseOpen(false)
      setMessagesStatus('closed')
      flash('Ärendet är avslutat — patientens länk är inte längre aktiv')
    } catch (e: any) {
      flash('Något gick fel: ' + (e.message ?? 'okänt fel'))
    } finally {
      setNiptCloseLoading(false)
    }
  }

  // Svar från servern efter något vi själva gjort (skicka, schemalägg, ångra). Det är nyare än en eventuell hämtning som pågår,
  // så den ska inte skriva över det. autoDoctorMsg ingår inte i dessa svar och rörs inte.
  const applyThread = (res: ThreadResponse) => {
    messagesVersionRef.current++
    messagesSigRef.current = threadSig({ ...res, autoDoctorMsg: autoDoctorMsg ?? undefined })
    knownMessageIdsRef.current = new Set(res.messages.map(m => m.id))
    messagesStickRef.current = true // det egna svaret ska alltid synas
    setMessages(res.messages)
    setMessagesStatus(res.status)
    setScheduledMsgs(res.scheduled ?? [])
  }

  const handleSendStaffMessage = async () => {
    if (!order || !messageText.trim()) return
    setMessageSending(true)
    try {
      const res = await messagesApi.send(order.id, messageText.trim())
      applyThread(res)
      setMessageText('')
    } catch (e: any) {
      flash('Kunde inte skicka meddelandet: ' + (e.message ?? 'okänt fel'))
    } finally {
      setMessageSending(false)
    }
  }

  // "Markera som oläst": ordern får prick/etikett i listan och fångas av filtret "Olästa meddelanden".
  // Gemensamt för all personal. Nästa gång någon öppnar ordern markeras den som sedd igen.
  // Spärra / släpp det automatiska läkarmeddelandet för den här ordern (knappen överst i meddelandekortet).
  const handleAutoDoctorMsg = async (block: boolean) => {
    if (!order || autoDoctorMsgBusy) return
    setAutoDoctorMsgBusy(true)
    try {
      const res = block ? await messagesApi.blockAutoDoctorMsg(order.id) : await messagesApi.unblockAutoDoctorMsg(order.id)
      messagesSigRef.current = ''
      setAutoDoctorMsg(res)
      flash(block ? 'Automatiskt läkarmeddelande blockerat för den här ordern' : 'Blockeringen borttagen')
    } catch (e: any) {
      flash('Kunde inte ändra: ' + (e.message ?? 'okänt fel'))
    } finally {
      setAutoDoctorMsgBusy(false)
    }
  }

  const handleMarkUnread = async () => {
    if (!order) return
    setMarkUnreadLoading(true)
    try {
      await eventsApi.markUnread(order.id)
      qc.invalidateQueries({ queryKey: ['unseenEvents'] })
      qc.invalidateQueries({ queryKey: ['orders'] })
      flash('Markerad som oläst – finns under Olästa meddelanden i listan')
    } catch (e: any) {
      flash('Något gick fel: ' + (e.message ?? 'okänt fel'))
    } finally {
      setMarkUnreadLoading(false)
    }
  }

  const handleCloseMessageThread = async () => {
    if (!order) return
    setMessageCloseLoading(true)
    try {
      await messagesApi.close(order.id)
      setMessagesStatus('closed')
      flash('Meddelandetråden stängd')
    } catch (e: any) {
      flash('Något gick fel: ' + (e.message ?? 'okänt fel'))
    } finally {
      setMessageCloseLoading(false)
    }
  }

  // Djuplänk från "nytt patientmeddelande"-mejlet (?focus=messages) – rulla ner
  // till meddelandekortet när ordern öppnats.
  const messagesAnchorRef = useRef<HTMLDivElement>(null)
  useEffect(() => {
    if (focusSection !== 'messages' || !order) return
    const t = setTimeout(() => {
      messagesAnchorRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })
    }, 350)
    return () => clearTimeout(t)
  }, [focusSection, order?.id])

  // När den omhämtade ordern visar det nya kitet tar vi bort de lokala kopiorna (så att senare ändringar, t.ex. en ny
  // provtagningsrapport från patienten, inte döljs av en gammal lokal markering).
  const kitHistLen = order?.kitIdHistory?.length ?? 0
  useEffect(() => {
    setKitHistOverride(undefined); setSamplingStatusOverride(null)
    setRemissOverride(undefined); setLpOverride(undefined); setDoneOverride(undefined); setDrOverride(undefined); setPnOverride(undefined)
  }, [kitHistLen])

  // Nollställ Provkit-ID-fältet när en annan order öppnas i samma vy
  useEffect(() => {
    setKitIdOverride(undefined); setKitIdInput(''); setKitIdEditing(false)
    setRemissOverride(undefined); setDrOverride(undefined); setPnOverride(undefined); setPvOverride(undefined)
  }, [order?.id])

  // Meddelandetråden: första hämtningen visar "Laddar…". Därefter hämtas den tyst var 10:e sekund
  // medan fliken syns, och direkt när man kommer tillbaka till fliken. State byts bara om något
  // faktiskt ändrats (nytt meddelande, läst-status, trådstatus), så tråden varken blinkar eller
  // hoppar. Fel vid tyst hämtning ignoreras – nästa varv försöker igen.
  useEffect(() => {
    if (!order || !order.items.some(item => item.name.toLowerCase().includes('nipt'))) return
    const orderId = order.id
    let cancelled = false
    let inFlight = false
    messagesSigRef.current = ''
    knownMessageIdsRef.current = new Set()
    messagesStickRef.current = true
    setAutoDoctorMsg(null)
    setScheduledMsgs([])
    setMessagesLoading(true)

    const load = async (initial: boolean) => {
      if (inFlight) return
      inFlight = true
      const version = messagesVersionRef.current
      try {
        const res = await messagesApi.list(orderId)
        if (cancelled || version !== messagesVersionRef.current) return
        const sig = threadSig(res)
        if (sig === messagesSigRef.current) return
        const known = knownMessageIdsRef.current
        const fromPatient = initial ? [] : res.messages.filter(m => m.sender === 'patient' && !known.has(m.id))
        messagesSigRef.current = sig
        knownMessageIdsRef.current = new Set(res.messages.map(m => m.id))
        setMessages(res.messages)
        setMessagesStatus(res.status)
        setAutoDoctorMsg(res.autoDoctorMsg ?? null)
        setScheduledMsgs(res.scheduled ?? [])
        if (fromPatient.length) {
          // Personalen tittar på ordern just nu → händelsen är sedd, klockan ska inte lysa för den.
          eventsApi.markSeen(orderId)
            .then(() => {
              qc.invalidateQueries({ queryKey: ['unseenEvents'] })
              qc.invalidateQueries({ queryKey: ['orders'] })
            })
            .catch(() => {})
          // Står man och läser äldre meddelanden hoppar vi inte – men säger till att något nytt kommit.
          if (!messagesStickRef.current) flashRef.current('Nytt meddelande från patienten – längst ned i tråden')
        }
      } catch { /* tyst */ } finally {
        inFlight = false
        if (initial && !cancelled) setMessagesLoading(false)
      }
    }

    load(true)
    const timer = setInterval(() => { if (!document.hidden) load(false) }, MESSAGE_POLL_MS)
    const onVisible = () => { if (!document.hidden) load(false) }
    document.addEventListener('visibilitychange', onVisible)
    return () => {
      cancelled = true
      clearInterval(timer)
      document.removeEventListener('visibilitychange', onVisible)
    }
  }, [order?.id])

  // Tråden visas äldst först i en scrollbar ruta. Är man längst ner (eller har själv skickat)
  // följer den med till nyaste meddelandet; läser man äldre meddelanden ligger den kvar.
  const messagesListRef = useRef<HTMLDivElement>(null)
  // Nya arbetsvyn: när Kontakt-fliken öppnas hoppar tråden alltid längst ner (och räknas som läst)
  useEffect(() => { if (nvTab === 'kontakt') messagesStickRef.current = true }, [nvTab])
  useEffect(() => {
    const el = messagesListRef.current
    if (el && messagesStickRef.current) el.scrollTop = el.scrollHeight
  }, [messages, messagesLoading, nvTab])
  // ...och sidan scrollas så att slutet av chatten (senaste meddelandet och skrivrutan) syns, inte bara tråden inuti kortet.
  // Körs när fliken öppnas och när tråden precis laddats klart. Väntar en stund så layouten hunnit sätta sig.
  const messagesBottomRef = useRef<HTMLDivElement>(null)
  useEffect(() => {
    if (nvTab !== 'kontakt' || messagesLoading) return
    const go = () => {
      const list = messagesListRef.current
      if (list) list.scrollTop = list.scrollHeight
      messagesBottomRef.current?.scrollIntoView({ block: 'end' })
    }
    go()
    const t1 = setTimeout(go, 60)
    const t2 = setTimeout(go, 250)
    return () => { clearTimeout(t1); clearTimeout(t2) }
  }, [nvTab, messagesLoading])
  useEffect(() => {
    if (nvTab !== 'kontakt' || messages.length === 0) return
    const last = Math.max(...messages.map(m => m.id))
    if (last > seenMsgId) {
      setSeenMsgId(last)
      try { localStorage.setItem(seenKey, String(last)) } catch { /* ignore */ }
    }
  }, [nvTab, messages]) // eslint-disable-line react-hooks/exhaustive-deps

  // PostNord-API (fraktsedel + spårning): läget hämtas bara för niptonline-ordrar som inte flyttats/raderats.
  // OBS: hooken måste ligga FÖRE `if (!order)` nedan (hooks får inte köras villkorligt), därför används `order?.`.
  const pnApiEligible = !!order && order.brand === 'niptonline' && !order.giddir && !order.redacted && !!order.customer.shipTo
  // Paketbyte (uppgradera/nedgradera): visar knappen, bannern och väntande betallänk (bara niptonline)
  const { data: pkgState } = useQuery({
    queryKey: ['pkgState', order?.id, false], queryFn: () => packageChangeApi.state(order!.id),
    enabled: !!order && order.brand === 'niptonline',
    refetchInterval: q => (q.state.data?.pending ? 60_000 : false),
  })
  const { data: pnState, refetch: refetchPnState } = useQuery({
    queryKey: ['pnState', order?.id], queryFn: () => postnordApi.state(order!.id),
    enabled: pnApiEligible, staleTime: 60 * 1000, refetchOnWindowFocus: false,
  })
  // Vivi Care (journalföring): knappen visas bara om det är påslaget och användaren får journalföra. Hooken före `if (!order)`.
  const { data: viviStatus } = useQuery({
    queryKey: ['viviStatus'], queryFn: viviApi.status,
    enabled: !!order && order.brand === 'niptonline', staleTime: 5 * 60 * 1000, refetchOnWindowFocus: false,
  })

  if (!order) {
    return (
      <div style={{ padding: 40, textAlign: 'center', color: 'var(--ink-faint)' }}>
        Välj en beställning i listan.
      </div>
    )
  }

  // Min lokala markering 'skickad' ska inte dölja att patienten sedan har lämnat in – då gäller servern.
  const hdStatus    = (hdStatusOverride === 'sent' && order.hdStatus === 'submitted') ? order.hdStatus : (hdStatusOverride ?? order.hdStatus)
  const hdSentAt    = hdSentAtOverride ?? order.hdSentAt
  const hdDeletedAt = hdDeletedAtOverride ?? order.hdDeletedAt
  const hdAccess = hdStatus === 'submitted' ? (hdAccessOverride ?? order.hdAccess ?? 'none') : 'none'
  const hdReopened = (hdReopenedOverride ?? order.hdReopened ?? false) && hdStatus === 'submitted'

  const isNiptOrder    = order.items.some(item => item.name.toLowerCase().includes('nipt'))
  // niptonline-ordrar skickar alla patientmejl från menyn "Mejla patient" i sidhuvudet
  const isNiptBrand    = order.brand === 'niptonline'
  // Vivi Care påslaget, får journalföra och ordern ännu inte journalförd: "Avsluta ärende" journalför först och avslutar sedan.
  const journalBeforeClose = isNiptBrand && !!viviStatus?.enabled && !!viviStatus.canJournal && !order.viviHdSentAt
  const startClose = () => { if (journalBeforeClose) { setViviPreset('low'); setViviThenClose(true); setViviOpen(true) } else setNiptCloseOpen(true) }
  // Provitalia-patienter kontaktas aldrig från portalen – all kommunikation går via Provitalia.
  const isProvitaliaBrand = order.brand === 'provitalia'
  const telPhone = (order.customer.shipTo?.phone || order.customer.phone || '').trim()
  const telTarget = { orderId: order.id, orderNumber: orderNo(order), name: order.customer.name, phone: telPhone, niptonline: isNiptBrand }
  // Förnamn/efternamn för kopiering. Saknar svaret de separata fälten delas hela namnet vid sista mellanslaget.
  const { firstName, lastName } = (() => {
    const c = order.customer
    if (c.firstName !== undefined || c.lastName !== undefined) return { firstName: c.firstName ?? '', lastName: c.lastName ?? '' }
    const i = c.name.lastIndexOf(' ')
    return i < 0 ? { firstName: c.name, lastName: '' } : { firstName: c.name.slice(0, i), lastName: c.name.slice(i + 1) }
  })()
  const kitId          = kitIdOverride !== undefined ? kitIdOverride : (order.kitId ?? null)
  const kitHistory     = kitHistOverride ?? order.kitIdHistory ?? []
  const remissAt       = remissOverride !== undefined ? remissOverride.at : (order.remissGiddirAt ?? null)
  const remissBy       = remissOverride !== undefined ? remissOverride.by : (order.remissGiddirBy ?? null)
  const lpAt           = lpOverride !== undefined ? lpOverride.at : (order.remissLpAt ?? null)
  const lpBy           = lpOverride !== undefined ? lpOverride.by : (order.remissLpBy ?? null)
  const doneAt         = doneOverride !== undefined ? doneOverride.at : (order.remisserDoneAt ?? null)
  const doneBy         = doneOverride !== undefined ? doneOverride.by : (order.remisserDoneBy ?? null)
  const pv             = pvOverride !== undefined ? pvOverride : (order.provitalia ?? null)
  const displayName    = order.customer.name || (pv?.patientDeletedAt ? 'Patientuppgifter raderade' : '—')
  const flagOn         = flagOverride ? flagOverride.on : !!order.flaggad
  const flagBy         = flagOverride ? flagOverride.by : (order.flaggadAv ?? null)
  const flagAtTs       = flagOverride ? flagOverride.at : (order.flaggadAt ?? null)
  const flagNoteTxt    = flagOverride ? flagOverride.note : (order.flaggadNot ?? null)
  const drAt           = drOverride !== undefined ? drOverride.at : (order.drPortalAt ?? null)
  const drBy           = drOverride !== undefined ? drOverride.by : (order.drPortalBy ?? null)
  const pnAt           = pnOverride !== undefined ? pnOverride.at : (order.postnordAt ?? null)
  // Redan bokad fraktsedel (PostNord-API) som "Nytt kit" måste ta ställning till
  const kitShip = pnState?.booked
    ? { out: pnState.outId, ret: pnState.retId, at: pnState.bookedAt ?? null }
    : (order.pnOutId || order.pnRetId) ? { out: order.pnOutId ?? null, ret: order.pnRetId ?? null, at: order.pnBookedAt ?? null } : null
  const kitShipRecent = !!kitShip && (!kitShip.at || Date.now() - new Date(kitShip.at.replace(' ', 'T')).getTime() < 48 * 3600 * 1000)
  // Nyligen bokad: användaren måste välja. Äldre bokning: förvalt "hörde till gamla kitet".
  const kitShipEffective: 'keep' | 'archive' | null = kitShip ? (kitShipChoice ?? (kitShipRecent ? null : 'archive')) : null
  const pnBy           = pnOverride !== undefined ? pnOverride.by : (order.postnordBy ?? null)
  // Gäller bara den rapport som raderades: rapporterar patienten på nytt (ny submittedAt) visas den nya.
  const samplingDeletedActive = !!samplingDeleted && samplingStatusOverride == null
    && order.samplingStatus === 'submitted' && (order.samplingSubmittedAt ?? null) === samplingDeleted.submittedAt
  const samplingStatus = samplingDeletedActive
    ? samplingDeleted!.status
    : (samplingStatusOverride === 'sent' && order.samplingStatus === 'submitted') ? order.samplingStatus : (samplingStatusOverride ?? order.samplingStatus)
  const samplingSentAt = samplingSentAtOverride ?? order.samplingSentAt

  const niptProcessSentAt   = niptSentAtOverride ?? order.niptProcessSentAt
  const niptResultDeliveredAt = niptResultDeliveredAtOverride ?? order.niptResultDeliveredAt
  const niptClosedAt = niptClosedAtOverride ?? order.niptClosedAt
  const niptSurveySentAt = niptSurveySentAtOverride ?? order.niptSurveySentAt ?? null
  const niptSurveyShownAt = niptSurveyShownAtOverride ?? order.niptSurveyShownAt ?? null
  const niptSurveyDone = !!order.niptSurveyDone

  const assignee = users.find(u => u.id === order.assignee) ?? null
  const pkgLabel = packageLabel(order.items)

  const snapshotGroups = order.packageSnapshot
    ? groupBy(order.packageSnapshot, (a: AnalysisEntry) => a.kategori)
    : null

  // ── Delblock: samma JSX används av både gamla vyn och nya arbetsvyn ──
  const statusTiles = (
    <>
            {/* Statusbrickor */}
            <StatusStrip>
              {/* Norska klinikordrar (Strömstad) behöver ingen remiss i Giddir/LabPortalen och skickar inget kit. */}
              {!isClinicTrack(order) && (
              <MarkTile
                logo={giddirLogo} logoHeight={14} label="Giddir"
                href="https://clinicx.giddir.com/login"
                markText="Markera: Remiss skickad" doneText="Remiss skickad i Giddir"
                stateDone="Remiss skickad" stateTodo="Ej skickad"
                at={remissAt} by={remissBy} saving={remissSaving}
                onMark={() => handleRemissGiddir(true)} onUnmark={() => handleRemissGiddir(false)}
              />
              )}

              {!isClinicTrack(order) && (
              <MarkTile
                logoHeight={14} label="LabPortalen"
                href={LABPORTALEN_URL} onOpen={handleLabportalen}
                markText="Markera: Remiss skickad" doneText="Remiss skickad i LabPortalen"
                stateDone="Remiss skickad" stateTodo="Ej skickad"
                at={lpAt} by={lpBy} saving={lpSaving}
                onMark={() => handleRemissLp(true)} onUnmark={() => handleRemissLp(false)}
              />
              )}

              {isProvitaliaBrand && (
                <RemisserTile
                  doneAt={doneAt} doneBy={doneBy} saving={doneSaving} remissAt={remissAt} lpAt={lpAt}
                  onSet={handleRemisserDone}
                />
              )}

              {isNiptBrand && (
                <MarkTile
                  logo={geneplanetIcon} logoHeight={16} label="Dr.Portal" brandText="Dr.Portal"
                  href="https://doctors.geneplanet.com/login"
                  markText={isClinicTrack(order) ? 'Markera: Överförd (färdigbehandlar ordern)' : 'Markera: Överförd till Dr.Portal'} doneText="Överförd till Dr.Portal"
                  stateDone="Överförd" stateTodo="Ej överförd"
                  at={drAt} by={drBy} saving={drSaving}
                  note={reportLangLabel(order.niptReportLang) ? { label: 'Språk på provsvaret', value: reportLangLabel(order.niptReportLang)! } : undefined}
                  onMark={() => handleDrPortal(true)} onUnmark={() => handleDrPortal(false)}
                />
              )}

              {isNiptBrand && !order.giddir && !order.redacted && order.customer.shipTo && !isClinicTrack(order) && (() => {
                const legacyBtn = (
                  <PostNordButton
                    shipTo={order.customer.shipTo!}
                    href={POSTNORD_TEMPLATE_URL}
                    onOpened={(autofill) => flash(autofill ? 'PostNord-mallen öppnas och fylls i' : 'PostNord-mallen öppnas. Kopiera uppgifterna från pilen')}
                    at={pnAt} by={pnBy} saving={pnSaving}
                    onMark={() => handlePostnord(true)} onUnmark={() => handlePostnord(false)}
                  />
                )
                if (!pnState?.enabled) return legacyBtn
                return (
                  <PostNordApiButton
                    order={order} state={pnState} manualAt={pnState.booked ? null : pnAt}
                    onChanged={() => { refetchPnState(); qc.invalidateQueries({ queryKey: ['pnTrack', order.id] }); onStatusChange(order.id, order.status) }}
                    flash={flash} legacy={legacyBtn}
                  />
                )
              })()}
            </StatusStrip>
    </>
  )

  const bRefund = (
    <>
      {/* Paketbyte: genomförda byten och väntande betallänk */}
      {((order.packageChanges?.length ?? 0) > 0 || pkgState?.pending) && (
        <div style={{
          display: 'flex', alignItems: 'flex-start', gap: 12, padding: '16px 20px', borderRadius: 14, marginBottom: 24,
          background: 'var(--teal-50)', border: '1.5px solid var(--teal)', color: 'var(--ink)',
        }}>
          <Icon name="package" size={18} style={{ flexShrink: 0, marginTop: 1, color: 'var(--teal)' }} />
          <div style={{ fontSize: 13.5, lineHeight: 1.55, flex: 1 }}>
            <strong>Paketbyte på ordern</strong>
            {(order.packageChanges ?? []).map((c, i) => (
              <div key={i}>{fmtDateTime(c.at)} · {c.from} → {c.to} ({c.kind === 'upgrade' ? '+' : '−'}{kr(c.diff)}){c.by ? ` · ${c.by}` : ''}</div>
            ))}
            {pkgState?.pending && (
              <div style={{ marginTop: 4 }}>
                <strong>Väntar på betalning:</strong> {kr(pkgState.pending.amount)} för {pkgState.pending.toLabel}.{' '}
                <button type="button" onClick={() => setPkgOpen(true)} style={{ background: 'none', border: 'none', padding: 0, color: 'var(--teal-700)', fontWeight: 600, cursor: 'pointer', font: 'inherit', textDecoration: 'underline' }}>Öppna</button>
              </div>
            )}
          </div>
        </div>
      )}
      {/* Återbetalning: ordern kan ha ändrats (t.ex. paketbyte) trots att orderraden står kvar som köpt */}
      {(order.totalRefunded || 0) > 0 && order.status !== 'avbruten' && (() => {
        const fullyRefunded = order.totalRefunded >= order.total - 0.005
        return (
          <div style={{
            display: 'flex', alignItems: 'flex-start', gap: 12,
            padding: '16px 20px', borderRadius: 14,
            background: 'var(--amber-bg)', border: '1.5px solid rgba(153,104,15,.35)',
            color: 'var(--amber-fg)', marginBottom: 24,
          }}>
            <Icon name="alert" size={18} style={{ flexShrink: 0, marginTop: 1 }} />
            <div style={{ fontSize: 13.5, lineHeight: 1.55, flex: 1 }}>
              <strong>
                {fullyRefunded
                  ? `Hela ordern är återbetald (${kr(order.totalRefunded, order.currency)}).`
                  : `Delvis återbetald: ${kr(order.totalRefunded, order.currency)} av ${kr(order.total, order.currency)}. Patienten har betalat ${kr(order.total - order.totalRefunded, order.currency)}.`}
              </strong>
              {!fullyRefunded && (
                <div>Orderraden och remissens analyser visar fortfarande vad som först beställdes. Kontrollera anledningen nedan, den kan betyda att paketet ändrats.</div>
              )}
              {(order.refunds || []).map(r => {
                const m = (r.reason || '').match(/^(.*?)\s*\[([^\]]+)\]\s*$/)
                const why = (m ? m[1] : r.reason || '').trim()
                const by = m ? m[2] : ''
                return (
                  <div key={r.id} style={{ marginTop: 6, color: 'var(--ink)' }}>
                    <strong>−{kr(r.amount, order?.currency)}</strong>
                    {r.t ? ` · ${fmtDateTime(r.t)}` : ''}{by ? ` · ${by}` : ''}
                    {' – '}{why || <em style={{ color: 'var(--ink-faint)' }}>ingen anledning angiven</em>}
                  </div>
                )
              })}
            </div>
          </div>
        )
      })()}

    </>
  )

  const bCancelled = (
    <>
      {/* Avbruten/misslyckad beställning */}
      {order.status === 'avbruten' && (
        <div style={{
          display: 'flex', alignItems: 'flex-start', gap: 12, flexWrap: 'wrap',
          padding: '16px 20px', borderRadius: 14,
          background: 'var(--danger-bg)', border: '1.5px solid #e6b3af',
          color: 'var(--danger)', marginBottom: 24,
        }}>
          <Icon name="alert" size={18} style={{ flexShrink: 0, marginTop: 1 }} />
          <div style={{ fontSize: 13.5, lineHeight: 1.5 }}>
            <strong>Beställningen gick inte igenom.</strong> Betalningen avbröts eller misslyckades –
            ingen betald order finns. Raden visas här för överblick över hur många köp som inte slutförs.
            Skicka inte hälsodeklaration eller remiss för den här ordern.
          </div>
        </div>
      )}

    </>
  )

  const bGiddir = (
    <>
      {/* Giddir-banner */}
      {order.status !== 'aterbetald' && order.status !== 'avbruten' && (
        order.giddir ? (
          <div style={{
            display: 'flex', alignItems: 'center', gap: 14, flexWrap: 'wrap',
            padding: '16px 20px', borderRadius: 14,
            background: 'var(--green-bg)', border: '1.5px solid #b0d9bb',
            marginBottom: 24,
          }}>
            <div style={{
              width: 40, height: 40, borderRadius: 11,
              background: '#fff', color: 'var(--green-fg)',
              display: 'flex', alignItems: 'center', justifyContent: 'center', flexShrink: 0,
            }}>
              <Icon name="shield" size={20} />
            </div>
            <div style={{ flex: 1 }}>
              <div style={{ fontSize: 14, fontWeight: 700, color: 'var(--green-fg)' }}>
                Flyttad till Giddir · känslig data raderad
              </div>
              {order.giddirAt && (
                <div style={{ fontSize: 12.5, color: 'var(--green-fg)', opacity: .8, marginTop: 2 }}>
                  {fmtDateTime(order.giddirAt)}
                </div>
              )}
            </div>
            <span style={{
              padding: '4px 12px', borderRadius: 999,
              background: '#fff', color: 'var(--green-fg)',
              fontSize: 12, fontWeight: 700,
            }}>
              Klar
            </span>
          </div>
        ) : null
      )}

    </>
  )

  const bClosed = (
    <>
      {/* NIPT-ärendet avslutat */}
      {isNiptOrder && niptClosedAt && (
        <div style={{
          display: 'flex', alignItems: 'center', gap: 14, flexWrap: 'wrap',
          padding: '16px 20px', borderRadius: 14,
          background: 'var(--slate-bg)', border: '1.5px solid var(--line)',
          marginBottom: 24,
        }}>
          <div style={{
            width: 40, height: 40, borderRadius: 11,
            background: '#fff', color: 'var(--ink-soft)',
            display: 'flex', alignItems: 'center', justifyContent: 'center', flexShrink: 0,
          }}>
            <Icon name="shield" size={20} />
          </div>
          <div style={{ flex: 1 }}>
            <div style={{ fontSize: 14, fontWeight: 700, color: 'var(--ink)' }}>
              NIPT-ärendet är avslutat
            </div>
            <div style={{ fontSize: 12.5, color: 'var(--ink-soft)', marginTop: 2 }}>
              Avslutat {fmtDateTime(niptClosedAt)} · patientens processlänk är spärrad och meddelandetråden stängd.
            </div>
          </div>
        </div>
      )}


    </>
  )

  const stepperCard = (
    <>
      {/* NIPT-process – samma steg som patienten ser på sin sida */}
      {isNiptOrder && (() => {
        const kitDone = order.payment.status === 'betald'
        const hdDone = hdStatus === 'submitted' || hdStatus === 'deleted'
        const samplingDone = samplingStatus === 'submitted'
        const resultDone = !!niptResultDeliveredAt

        const niptSteps = [
          { label: 'Test-kit', done: kitDone, sub: order.status === 'behandlas' ? 'Förbereds för leverans' : 'Skickat' },
          {
            label: 'Hälso\u00ADdeklaration', done: hdDone,
            // Ifylld deklaration (inte raderad) kan öppnas direkt från steget – samma som "Visa hälsodeklaration".
            onClick: hdStatus === 'submitted' && !hdRevealLoading ? handleRevealHd : undefined,
            sub: hdRevealLoading ? 'Dekrypterar…' : hdStatus === 'submitted' ? 'Inskickad · Visa' : hdDone ? 'Inskickad' : 'Väntar på patient',
          },
          { label: 'Provtagning', done: samplingDone, sub: samplingDone ? 'Registrerad' : (hdDone ? 'Väntar på patient' : 'Kräver hälso\u00ADdeklaration') },
          { label: 'Provsvar', done: resultDone, sub: resultDone ? 'Rapporterat' : (samplingDone ? 'Analyseras' : 'Ej klart än') },
        ]

        return (
          <Card style={{ marginBottom: 24 }}>
            <h2 style={{ marginBottom: 20 }}>NIPT-process</h2>
            <div className="nipt-steps" style={{ display: 'flex', alignItems: 'flex-start' }}>
              {niptSteps.map((s, i) => {
                const isActive = ! s.done && niptSteps.slice( 0, i ).every( p => p.done )
                return (
                  <Fragment key={s.label}>
                    <div
                      className="nipt-step"
                      onClick={'onClick' in s ? s.onClick : undefined}
                      role={'onClick' in s && s.onClick ? 'button' : undefined}
                      tabIndex={'onClick' in s && s.onClick ? 0 : undefined}
                      onKeyDown={e => { if ('onClick' in s && s.onClick && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); s.onClick() } }}
                      style={{
                        display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 8, width: 96, flexShrink: 1, minWidth: 0,
                        cursor: 'onClick' in s && s.onClick ? 'pointer' : 'default',
                      }}
                    >
                      <div className="nipt-step-circle" style={{
                        width: 36, height: 36, borderRadius: '50%', flexShrink: 0,
                        display: 'flex', alignItems: 'center', justifyContent: 'center',
                        background: s.done ? 'var(--green-fg)' : '#fff',
                        border: s.done ? 'none' : isActive ? '2px solid var(--teal)' : '1.5px solid var(--line)',
                        color: s.done ? '#fff' : isActive ? 'var(--teal)' : 'var(--ink-faint)',
                        boxShadow: isActive ? '0 0 0 5px var(--teal-50)' : 'none',
                      }}>
                        {s.done ? <Icon name="check" size={17} /> : <span style={{ fontSize: 13, fontWeight: 700 }}>{i + 1}</span>}
                      </div>
                      <div style={{ textAlign: 'center' }}>
                        <div className="nipt-step-label" style={{
                          fontSize: 12.5, fontWeight: 700,
                          color: s.done ? 'var(--green-fg)' : isActive ? 'var(--teal-700)' : 'var(--ink-faint)',
                        }}>
                          {s.label}
                        </div>
                        <div className="nipt-step-sub" style={{
                          fontSize: 11, marginTop: 2,
                          color: 'onClick' in s && s.onClick ? 'var(--teal-700)' : 'var(--ink-faint)',
                          textDecoration: 'onClick' in s && s.onClick ? 'underline' : 'none',
                        }}>{s.sub}</div>
                      </div>
                    </div>
                    {i < niptSteps.length - 1 && (
                      <div className="nipt-step-line" style={{ flex: 1, minWidth: 6, height: 2, marginTop: 17, background: s.done ? 'var(--green-fg)' : 'var(--line)' }} />
                    )}
                  </Fragment>
                )
              })}
            </div>
          </Card>
        )
      })()}

    </>
  )

  const lProducts = (
    <>
          {/* Beställda produkter */}
          <Card>
            <h2 style={{ marginBottom: 18 }}>Beställda produkter</h2>
            {order.items.map(item => (
              <div key={item.id} style={{
                display: 'flex', alignItems: 'flex-start', gap: 14,
                padding: '14px 0', borderBottom: '1px solid var(--line)',
              }}>
                <div style={{
                  width: 38, height: 38, borderRadius: 10,
                  background: 'var(--teal-50)', color: 'var(--teal)',
                  display: 'flex', alignItems: 'center', justifyContent: 'center', flexShrink: 0,
                }}>
                  <Icon name="drop" size={18} />
                </div>
                <div style={{ flex: 1 }}>
                  <div style={{ fontSize: 14, fontWeight: 600 }}>{item.name}</div>
                  {item.sku && (
                    <div style={{ fontSize: 12, color: 'var(--ink-faint)', fontFamily: 'var(--font-mono)', marginTop: 2 }}>
                      SKU: {item.sku}
                    </div>
                  )}
                </div>
                <div style={{ fontSize: 14, fontWeight: 600, whiteSpace: 'nowrap' }}>
                  {kr(item.subtotal, order?.currency)}
                </div>
              </div>
            ))}

            {/* Summering */}
            <div style={{ marginTop: 16, display: 'flex', flexDirection: 'column', gap: 8, alignItems: 'flex-end' }}>
              {[
                { label: 'Delsumma', value: kr(order.subtotal, order.currency) },
                { label: 'Frakt',    value: kr(order.shipping, order.currency) },
                { label: order.totalTax > 0 ? 'Varav moms' : 'Moms', value: kr(order.totalTax ?? 0, order.currency) },
              ].map(r => (
                <div key={r.label} style={{ display: 'flex', gap: 32, fontSize: 13.5, color: 'var(--ink-soft)' }}>
                  <span>{r.label}</span><span>{r.value}</span>
                </div>
              ))}
              <div style={{
                display: 'flex', gap: 32, fontSize: 16, fontWeight: 700, color: 'var(--ink)',
                paddingTop: 10, borderTop: '2px solid var(--line)', marginTop: 4,
              }}>
                <span>Totalt</span><span>{kr(order.total, order.currency)}</span>
              </div>
              {(order.totalRefunded || 0) > 0 && (
                <>
                  <div style={{ display: 'flex', gap: 32, fontSize: 13.5, color: 'var(--amber-fg)' }}>
                    <span>Återbetalat</span><span>−{kr(order.totalRefunded, order.currency)}</span>
                  </div>
                  <div style={{ display: 'flex', gap: 32, fontSize: 14.5, fontWeight: 700, color: 'var(--ink)' }}>
                    <span>Netto</span><span>{kr(order.total - order.totalRefunded, order.currency)}</span>
                  </div>
                </>
              )}
            </div>
          </Card>

    </>
  )

  const lAnalyses = (
    <>
          {/* Remiss-checklista */}
          {snapshotGroups && Object.keys(snapshotGroups).length > 0 && (
            <Card>
              <div className="nv-head" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 16 }}>
                <h2>Analyser i remissen</h2>
                <Button
                  variant="ghost" size="sm" icon="copy"
                  onClick={() => {
                    const text = order.packageSnapshot!.map(a => (a.visningsnamn || a.namn) + ' (' + a.kod + ')').join('\n')
                    navigator.clipboard.writeText(text)
                    flash('Analysslist kopierad')
                  }}
                >
                  Kopiera lista
                </Button>
              </div>
              {Object.entries(snapshotGroups).map(([kategori, analyser]) => (
                <div key={kategori} style={{ marginBottom: 16 }}>
                  <div style={{ fontSize: 12, fontWeight: 700, color: 'var(--ink-faint)', textTransform: 'uppercase', letterSpacing: '.04em', marginBottom: 8 }}>
                    {kategori}
                  </div>
                  {(analyser as AnalysisEntry[]).map((a: AnalysisEntry) => (
                    <div key={a.kod} style={{
                      display: 'flex', alignItems: 'center', gap: 10,
                      padding: '7px 0', borderBottom: '1px solid var(--line)',
                    }}>
                      <span style={{
                        fontSize: 12, fontFamily: 'var(--font-mono)', fontWeight: 600,
                        padding: '2px 7px', borderRadius: 6,
                        background: 'var(--surface-2)', color: 'var(--ink-soft)',
                        flexShrink: 0,
                      }}>
                        {a.kod}
                      </span>
                      <span style={{ flex: 1, fontSize: 13.5 }}>{a.visningsnamn || a.namn}</span>
                      {a.material && (
                        <span style={{
                          fontSize: 11, padding: '2px 7px', borderRadius: 999,
                          background: 'var(--teal-50)', color: 'var(--teal-700)', flexShrink: 0,
                        }}>
                          {a.material}
                        </span>
                      )}
                    </div>
                  ))}
                </div>
              ))}
            </Card>
          )}

    </>
  )

  const lMessages = (
    <>
          {/* Meddelanden (endast NIPT) – direkt under Analyser i remissen */}
          {isNiptOrder && <div ref={messagesAnchorRef} style={{ scrollMarginTop: 16 }} />}
          {isNiptOrder && (
            <Card>
              {autoDoctorMsg && autoDoctorMsg.state !== 'off' && (
                <div style={{
                  display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, flexWrap: 'wrap',
                  marginBottom: 14, paddingBottom: 12, borderBottom: '1px solid var(--line)',
                }}>
                  <span style={{ fontSize: 12.5, color: 'var(--ink-soft)' }}>
                    {autoDoctorMsg.state === 'sent'
                      ? `Det automatiska läkarmeddelandet skickades ${(autoDoctorMsg.at ?? '').slice(0, 16)}`
                      : autoDoctorMsg.state === 'blocked'
                        ? 'Det automatiska läkarmeddelandet är blockerat. Inget skickas till patienten.'
                        : autoDoctorMsg.at
                          ? `Det automatiska läkarmeddelandet skickas ${autoDoctorMsg.at}`
                          : 'Det automatiska läkarmeddelandet skickas dagen efter att provkitet skickats'}
                  </span>
                  {autoDoctorMsg.state === 'blocked' ? (
                    <Button size="sm" variant="secondary" loading={autoDoctorMsgBusy} disabled={autoDoctorMsgBusy}
                      onClick={() => handleAutoDoctorMsg(false)}>
                      Ångra blockering
                    </Button>
                  ) : (
                    <Button size="sm" variant="secondary" icon="lock"
                      loading={autoDoctorMsgBusy}
                      disabled={autoDoctorMsg.state === 'sent' || autoDoctorMsgBusy}
                      title={autoDoctorMsg.state === 'sent' ? 'Meddelandet har redan skickats och kan inte blockeras' : 'Hindrar att läkarmeddelandet skickas automatiskt för den här ordern'}
                      style={autoDoctorMsg.state === 'sent'
                        ? { background: 'var(--slate-bg)', color: 'var(--ink-faint)', cursor: 'not-allowed', opacity: .75 }
                        : undefined}
                      onClick={() => handleAutoDoctorMsg(true)}>
                      Blockera automatiskt läkarmeddelande
                    </Button>
                  )}
                </div>
              )}
              <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 14 }}>
                <h2>Meddelanden</h2>
                <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
                  {order.unseenEventTypes.includes('message_unread') ? (
                    <span style={{ fontSize: 12, color: 'var(--ink-faint)' }}>Markerad som oläst</span>
                  ) : (
                    <button
                      onClick={handleMarkUnread}
                      disabled={markUnreadLoading}
                      title="Ordern visas som oläst i listan tills någon öppnar den igen"
                      style={{
                        background: 'none', border: 'none', color: 'var(--ink-faint)', fontSize: 12.5, fontWeight: 600,
                        cursor: markUnreadLoading ? 'default' : 'pointer', padding: 0, textDecoration: 'underline',
                        opacity: markUnreadLoading ? .6 : 1,
                      }}
                    >
                      Markera som oläst
                    </button>
                  )}
                  <span style={{
                    fontSize: 11.5, fontWeight: 700, padding: '3px 10px', borderRadius: 999,
                    background: messagesStatus === 'open' ? 'var(--teal-50)' : 'var(--slate-bg)',
                    color: messagesStatus === 'open' ? 'var(--teal-700)' : 'var(--slate-fg)',
                  }}>
                    {messagesStatus === 'open' ? 'Öppen' : 'Stängd'}
                  </span>
                </div>
              </div>

              {messagesLoading ? (
                <p style={{ fontSize: 13, color: 'var(--ink-faint)' }}>Laddar…</p>
              ) : messages.length === 0 ? (
                <p style={{ fontSize: 13, color: 'var(--ink-faint)', marginBottom: 14 }}>Inga meddelanden än.</p>
              ) : (
                <div
                  ref={messagesListRef}
                  onScroll={e => {
                    const el = e.currentTarget
                    messagesStickRef.current = el.scrollHeight - el.scrollTop - el.clientHeight < 60
                  }}
                  style={{ display: 'flex', flexDirection: 'column', gap: 10, maxHeight: 340, overflowY: 'auto', marginBottom: 14 }}
                >
                  {messages.map(m => (
                    <div key={m.id} style={{ display: 'flex', flexDirection: 'column', alignItems: m.sender === 'staff' ? 'flex-end' : 'flex-start' }}>
                      <div style={{
                        maxWidth: '80%', padding: '9px 13px', borderRadius: 13, fontSize: 13.5, lineHeight: 1.5,
                        whiteSpace: 'pre-wrap', overflowWrap: 'anywhere',
                        background: m.sender === 'staff' ? 'var(--teal)' : 'var(--surface-2)',
                        color: m.sender === 'staff' ? '#fff' : 'var(--ink)',
                        borderBottomRightRadius: m.sender === 'staff' ? 4 : 13,
                        borderBottomLeftRadius: m.sender === 'staff' ? 13 : 4,
                      }}>
                        {m.text}
                      </div>
                      <div style={{ fontSize: 11, color: 'var(--ink-faint)', marginTop: 3, padding: '0 4px' }}>
                        {m.sender === 'staff' ? 'Personal' : 'Patient'} · {fmtDateTime(m.createdAt)}
                        {m.sender === 'staff' && (m.readAt ? ` · Läst ${fmtDateTime(m.readAt)}` : ' · Ej läst')}
                      </div>
                    </div>
                  ))}
                </div>
              )}

              <ScheduledList orderId={order.id} items={scheduledMsgs} onResult={applyThread} flash={flash} />

              <textarea
                value={messageText}
                onChange={e => setMessageText(e.target.value)}
                placeholder="Skriv ett svar till patienten…"
                rows={3}
                style={{
                  width: '100%', boxSizing: 'border-box', border: '1.5px solid var(--line)', borderRadius: 10,
                  padding: '10px 12px', fontSize: 13.5, fontFamily: 'inherit', resize: 'vertical',
                }}
              />
              <ScheduleBar
                orderId={order.id}
                text={messageText}
                onResult={applyThread}
                onSent={() => setMessageText('')}
                flash={flash}
                left={messagesStatus === 'open' ? (
                  <button
                    onClick={handleCloseMessageThread}
                    disabled={messageCloseLoading}
                    style={{
                      background: 'none', border: 'none', color: 'var(--ink-faint)', fontSize: 12.5, fontWeight: 600,
                      cursor: 'pointer', padding: 0, textDecoration: 'underline',
                    }}
                  >
                    Stäng ärendet
                  </button>
                ) : (
                  <span style={{ fontSize: 12, color: 'var(--ink-faint)' }}>Ett svar öppnar tråden igen</span>
                )}
              >
                <Button variant="primary" onClick={handleSendStaffMessage} loading={messageSending} disabled={!messageText.trim()}>
                  Skicka
                </Button>
              </ScheduleBar>
            </Card>
          )}

    </>
  )

  const lPostnord = (
    <>
          {pnApiEligible && pnState?.enabled && pnState.booked && <PostNordCard key={`pn-${order.id}`} orderId={order.id} state={pnState} />}
          {pnApiEligible && pnState?.enabled && <LinkedShipments key={`ls-${order.id}`} orderId={order.id} />}
    </>
  )

  const lClinics = (
    <>
          {isNiptBrand && <NearestClinicsCard key={order.id} orderId={order.id} />}
          {isNiptBrand && isNoOrder(order) && <OrderClinicCard key={`clinic-${order.id}`} order={order} />}
    </>
  )

  const lOldKits = (
    <>
          {/* Tidigare provkit (ersatta kit). Medvetet långt från det aktuella Provkit-ID:t och gråmarkerade. */}
          {isNiptBrand && kitHistory.length > 0 && (
            <CollapsibleCard title="Tidigare provkit" count={kitHistory.length}>
              {kitHistory.map((h, i) => (
                <div key={h.id + i} style={{
                  padding: '10px 14px', borderRadius: 11, marginBottom: 10,
                  background: 'var(--surface-2)', border: '1px solid var(--line)', color: 'var(--ink-faint)',
                }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                    <span style={{ fontFamily: 'var(--font-mono)', fontSize: 14, fontWeight: 600, textDecoration: 'line-through', letterSpacing: '.03em' }}>{h.id}</span>
                    <CopyButton value={h.id} />
                    <span style={{ fontSize: 11, fontWeight: 700, padding: '2px 8px', borderRadius: 999, background: 'var(--surface)', border: '1px solid var(--line)' }}>Ersatt</span>
                  </div>
                  {h.note && <div style={{ fontSize: 13, marginTop: 6, color: 'var(--ink-soft)' }}>{h.note}</div>}
                  <div style={{ fontSize: 11.5, marginTop: 4 }}>
                    Ersatt {fmtDateTime(h.replacedAt)}{h.replacedBy ? ` · ${h.replacedBy}` : ''}
                    {h.samplingDate ? ` · Provtagning ${h.samplingDate}${h.samplingTime ? ` kl ${h.samplingTime}` : ''}` : ''}
                  </div>
                </div>
              ))}
            </CollapsibleCard>
          )}
    </>
  )

  const lNotes = (
    <>
          {/* Anteckningar */}
          <CollapsibleCard title="Anteckningar" count={order.notes.length}>
            {order.notes.length === 0 && (
              <p style={{ fontSize: 13.5, color: 'var(--ink-faint)', marginBottom: 16 }}>Inga anteckningar ännu.</p>
            )}
            {order.notes.map(note => (
              <div key={note.id} style={{
                padding: '12px 14px', borderRadius: 11, marginBottom: 10,
                background: note.kind === 'kund' ? 'var(--amber-bg)' : 'var(--surface-2)',
                border: '1px solid ' + (note.kind === 'kund' ? 'rgba(153,104,15,.15)' : 'var(--line)'),
              }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 6 }}>
                  <span style={{ fontSize: 12.5, fontWeight: 700, color: 'var(--ink)' }}>{note.author}</span>
                  {note.kind === 'kund' && (
                    <span style={{
                      fontSize: 11, fontWeight: 600, padding: '1px 7px', borderRadius: 999,
                      background: 'rgba(153,104,15,.12)', color: 'var(--amber-fg)',
                    }}>kundnotering</span>
                  )}
                  <span style={{ fontSize: 12, color: 'var(--ink-faint)', marginLeft: 'auto' }}>
                    {fmtDateTime(note.t)}
                  </span>
                </div>
                <p style={{ fontSize: 13.5, color: 'var(--ink)', lineHeight: 1.55 }} dangerouslySetInnerHTML={{ __html: note.text }} />
              </div>
            ))}

            {/* Kompositor */}
            <div style={{ marginTop: 16 }}>
              <div style={{ display: 'flex', gap: 8, marginBottom: 10 }}>
                {(['intern', 'kund'] as const).map(k => (
                  <button
                    key={k}
                    onClick={() => setNoteKind(k)}
                    style={{
                      padding: '6px 14px', borderRadius: 999, border: '1.5px solid',
                      borderColor: noteKind === k ? 'var(--teal)' : 'var(--line)',
                      background: noteKind === k ? 'var(--teal-50)' : 'transparent',
                      color: noteKind === k ? 'var(--teal-700)' : 'var(--ink-soft)',
                      fontSize: 13, fontWeight: 600, cursor: 'pointer',
                    }}
                  >
                    {k === 'intern' ? 'Intern notering' : 'Synlig för kund'}
                  </button>
                ))}
              </div>
              <textarea
                value={noteText}
                onChange={e => setNoteText(e.target.value)}
                placeholder="Skriv en anteckning…"
                rows={3}
                style={{ width: '100%', padding: 12, resize: 'vertical', marginBottom: 10 }}
              />
              <Button
                variant="primary" size="sm" icon="plus"
                onClick={handleAddNote}
                disabled={!noteText.trim()}
                loading={noteLoading}
              >
                Lägg till
              </Button>
            </div>
          </CollapsibleCard>
    </>
  )

  const rCust = (
    <>
            {pv?.patientDeletedAt && (
              <div style={{ fontSize: 12.5, color: 'var(--green-fg)', background: 'var(--green-bg)', borderRadius: 10, padding: '9px 12px', marginBottom: 12, lineHeight: 1.5 }}>
                Patientuppgifterna raderades {fmtDateTime(pv.patientDeletedAt)}{pv.patientDeletedBy ? ` (${pv.patientDeletedBy})` : ''}.
              </div>
            )}
            <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
              <InfoRow icon="user"  label="Förnamn"  value={firstName} copy />
              <InfoRow icon="user"  label="Efternamn" value={lastName} copy />
              <InfoRow icon="mail"  label="E-post"   value={order.customer.email}  copy />
              <InfoRow icon="phone" label="Telefon"  value={order.customer.phone}  copy />
              <InfoRow icon="pin"   label="Adress"   value={order.customer.address} copy wrap />
            </div>

            {order.brand === 'niptonline' && !order.giddir && !order.redacted && order.customer.name && order.customer.address && (
              <div style={{ marginTop: 14 }}>
                <Button variant="secondary" size="sm" icon="printer"
                  onClick={() => printShippingLabel(order.customer.name, order.customer.address)}>
                  Etikett
                </Button>
              </div>
            )}
    </>
  )

  const rPnr = (
    <>
            {/* Personnummer */}
            <div style={{ marginTop: 16, paddingTop: 16, borderTop: '1px solid var(--line)' }}>
              <div style={{ fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)', marginBottom: 8 }}>
                PERSONNUMMER
              </div>
              {order.giddir || pv?.patientDeletedAt ? (
                <div style={{
                  display: 'flex', alignItems: 'center', gap: 8,
                  padding: '10px 12px', borderRadius: 10,
                  background: 'var(--green-bg)', color: 'var(--green-fg)',
                  fontSize: 13, fontWeight: 600,
                }}>
                  <Icon name="shield" size={15} />
                  Personnummer raderat
                </div>
              ) : pnr ? (
                <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                  <span style={{ fontFamily: 'var(--font-mono)', fontSize: 15, fontWeight: 600, letterSpacing: '.04em' }}>
                    {pnr}
                  </span>
                  <CopyButton value={pnr} />
                </div>
              ) : (
                <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
                  <span style={{ fontFamily: 'var(--font-mono)', fontSize: 14, color: 'var(--ink-soft)' }}>
                    {order.pnrMasked || '—'}
                  </span>
                  {order.hasPnr && (
                    <button
                      onClick={revealPnr}
                      disabled={pnrLoading}
                      style={{
                        background: 'var(--teal-50)', border: 'none', borderRadius: 8,
                        color: 'var(--teal-700)', fontSize: 12.5, fontWeight: 600,
                        cursor: 'pointer', padding: '5px 10px', display: 'flex', alignItems: 'center', gap: 5,
                      }}
                    >
                      {pnrLoading
                        ? <><Icon name="loader" size={12} style={{ animation: 'spin .8s linear infinite' }} /> Dekrypterar…</>
                        : <><Icon name="eye" size={13} /> Visa &amp; dekryptera</>
                      }
                    </button>
                  )}
                </div>
              )}
            </div>
    </>
  )

  const rFromOrder = (
    <>
            {/* Från beställningen (endast NIPT) */}
            {isNiptOrder && (
              <div style={{ marginTop: 16, paddingTop: 16, borderTop: '1px solid var(--line)' }}>
                <div style={{ fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)', marginBottom: 8 }}>
                  FRÅN BESTÄLLNINGEN
                </div>
                <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                  <div style={{
                    display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12,
                    padding: '10px 12px', borderRadius: 10,
                    background: order.niptRevealSex === 'yes' ? 'var(--green-bg)'
                      : order.niptRevealSex === 'no' ? 'var(--danger-bg)' : 'var(--surface-2)',
                    color: order.niptRevealSex === 'yes' ? 'var(--green-fg)'
                      : order.niptRevealSex === 'no' ? 'var(--danger)' : 'var(--ink-faint)',
                  }}>
                    <span style={{ fontSize: 13, fontWeight: 700 }}>Vill veta fostrets kön</span>
                    <span style={{ fontSize: 13.5, fontWeight: 700 }}>
                      {order.niptRevealSex === 'yes' ? 'Ja' : order.niptRevealSex === 'no' ? 'Nej' : '—'}
                    </span>
                  </div>
                  {reportLangLabel(order.niptReportLang) && (
                    <div style={{
                      display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12,
                      padding: '10px 12px', borderRadius: 10, background: 'var(--surface-2)', color: 'var(--ink)',
                    }}>
                      <span style={{ fontSize: 13, fontWeight: 700 }}>Språk på provsvaret</span>
                      <span style={{ fontSize: 13.5, fontWeight: 700 }}>{reportLangLabel(order.niptReportLang)}</span>
                    </div>
                  )}
                  <div>
                    <div style={{ fontSize: 13, color: 'var(--ink-faint)', marginBottom: 4 }}>Annan viktig information</div>
                    <div style={{
                      fontSize: 13, whiteSpace: 'pre-wrap', lineHeight: 1.5,
                      color: order.niptExtraInfo ? 'var(--ink)' : 'var(--ink-faint)',
                    }}>
                      {order.niptExtraInfo || '— (inget angivet)'}
                    </div>
                  </div>
                </div>
              </div>
            )}

    </>
  )

  const rProc = (
    <>
            {/* Kronologisk ordning: processlänk, provtagningstid, provsvar, ärende */}
            {/* NIPT-processlänk (endast NIPT) */}
            {isNiptOrder && (
              <div style={{ marginTop: 16, paddingTop: 16, borderTop: '1px solid var(--line)' }}>
                <div style={{ fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)', marginBottom: 8 }}>
                  NIPT-PROCESSLÄNK (PATIENTPORTAL)
                </div>
                <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
                  {niptProcessSentAt ? (
                    <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                      <Icon name="checkCircle" size={15} style={{ color: 'var(--green-fg)' }} />
                      <span style={{ fontSize: 13, color: 'var(--ink-soft)' }}>Skickad {fmtDateTime(niptProcessSentAt)}</span>
                    </div>
                  ) : (
                    <span style={{ fontSize: 13, color: 'var(--ink-faint)' }}>Ingen länk skickad ännu</span>
                  )}
                  {!isNiptBrand && (
                    <button
                    onClick={() => setNiptSendOpen(true)}
                    style={{
                      background: 'var(--teal-50)', border: 'none', borderRadius: 8,
                      color: 'var(--teal-700)', fontSize: 12.5, fontWeight: 600,
                      cursor: 'pointer', padding: '5px 10px', display: 'flex', alignItems: 'center', gap: 5,
                    }}
                  >
                    <Icon name="send" size={13} /> {niptProcessSentAt ? 'Skicka ny länk' : 'Skicka länk'}
                  </button>
                  )}
                </div>
                {niptProcessSentAt && (
                  <div style={{ fontSize: 13, color: 'var(--ink-soft)', paddingLeft: 23, marginTop: 4 }}>
                    {order.niptLastSeenAt
                      ? <>Patienten senast inne {fmtDateTime(order.niptLastSeenAt)} · {daysAgoLabel(order.niptLastSeenAt)}</>
                      : <span style={{ color: 'var(--ink-faint)' }}>Inget besök registrerat (mäts sedan 28 okt 2026)</span>}
                  </div>
                )}
              </div>
            )}

    </>
  )

  const rSampling = (
    <>
            {/* Provtagningstid (endast NIPT) */}
            {isNiptOrder && (
              <div style={{ marginTop: 16, paddingTop: 16, borderTop: '1px solid var(--line)' }}>
                <div style={{ fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)', marginBottom: 8 }}>
                  PROVTAGNINGSTID
                </div>
                {samplingStatus === 'submitted' && order.samplingDate ? (
                  <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                      <Icon name="checkCircle" size={15} style={{ color: 'var(--green-fg)' }} />
                      <span style={{ fontSize: 14, fontWeight: 600 }}>
                        {order.samplingDate} kl {order.samplingTime}
                      </span>
                    </div>
                    <button
                      onClick={() => setSamplingDeleteOpen(true)}
                      title="Radera patientens rapporterade provtagning (t.ex. fel datum eller tid)"
                      style={{
                        background: 'var(--danger-bg)', border: 'none', borderRadius: 8,
                        color: 'var(--danger)', fontSize: 12.5, fontWeight: 600,
                        cursor: 'pointer', padding: '5px 10px', display: 'flex', alignItems: 'center', gap: 5,
                      }}
                    >
                      <Icon name="trash" size={13} /> Radera
                    </button>
                    {!isNiptBrand && (
                      <button
                      onClick={() => setSamplingSendOpen(true)}
                      style={{
                        background: 'var(--teal-50)', border: 'none', borderRadius: 8,
                        color: 'var(--teal-700)', fontSize: 12.5, fontWeight: 600,
                        cursor: 'pointer', padding: '5px 10px', display: 'flex', alignItems: 'center', gap: 5,
                      }}
                    >
                      <Icon name="send" size={13} /> Skicka igen
                    </button>
                    )}
                  </div>
                ) : samplingStatus === 'sent' ? (
                  <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
                    <div style={{
                      display: 'flex', alignItems: 'center', gap: 8,
                      padding: '6px 10px', borderRadius: 8,
                      background: 'var(--amber-bg)', color: 'var(--amber-fg)',
                      fontSize: 12.5, fontWeight: 600,
                    }}>
                      <Icon name="clock" size={13} /> Väntar på svar
                    </div>
                    {samplingSentAt && (
                      <span style={{ fontSize: 12, color: 'var(--ink-faint)' }}>Skickad {fmtDateTime(samplingSentAt)}</span>
                    )}
                    {!isNiptBrand && (
                      <button
                      onClick={() => setSamplingSendOpen(true)}
                      style={{
                        background: 'var(--teal-50)', border: 'none', borderRadius: 8,
                        color: 'var(--teal-700)', fontSize: 12.5, fontWeight: 600,
                        cursor: 'pointer', padding: '5px 10px', display: 'flex', alignItems: 'center', gap: 5,
                      }}
                    >
                      <Icon name="send" size={13} /> Skicka igen
                    </button>
                    )}
                  </div>
                ) : (
                  <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
                    <span style={{ fontSize: 13, color: 'var(--ink-faint)' }}>{isNiptBrand ? 'Inväntar provtagning' : 'Ingen förfrågan skickad'}</span>
                    {!isNiptBrand && (
                      <button
                      onClick={() => setSamplingSendOpen(true)}
                      style={{
                        background: 'var(--teal-50)', border: 'none', borderRadius: 8,
                        color: 'var(--teal-700)', fontSize: 12.5, fontWeight: 600,
                        cursor: 'pointer', padding: '5px 10px', display: 'flex', alignItems: 'center', gap: 5,
                      }}
                    >
                      <Icon name="send" size={13} /> Skicka förfrågan
                    </button>
                    )}
                  </div>
                )}
                {samplingStatus === 'submitted' && order.samplingComment && (
                  <div style={{ marginTop: 10 }}>
                    <div style={{ fontSize: 13, color: 'var(--ink-faint)', marginBottom: 4 }}>Kommentar från patienten</div>
                    <div style={{ fontSize: 13, whiteSpace: 'pre-wrap', lineHeight: 1.5, color: 'var(--ink)' }}>
                      {order.samplingComment}
                    </div>
                  </div>
                )}
              </div>
            )}

    </>
  )

  const rResult = (
    <>
            {/* Provsvar (endast NIPT) */}
            {isNiptOrder && (
              <div style={{ marginTop: 16, paddingTop: 16, borderTop: '1px solid var(--line)' }}>
                <div style={{ fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)', marginBottom: 8 }}>
                  PROVSVAR
                </div>
                {niptResultDeliveredAt ? (
                  <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                    <Icon name="checkCircle" size={15} style={{ color: 'var(--green-fg)' }} />
                    <span style={{ fontSize: 13, color: 'var(--ink-soft)' }}>
                      Rapporterat {fmtDateTime(niptResultDeliveredAt)} · {daysAgoLabel(niptResultDeliveredAt)}
                    </span>
                  </div>
                ) : (
                  <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
                    <span style={{ fontSize: 13, color: 'var(--ink-faint)' }}>Inte rapporterat ännu</span>
                    <button
                      onClick={() => setNiptResultOpen(true)}
                      style={{
                        background: 'var(--teal-50)', border: 'none', borderRadius: 8,
                        color: 'var(--teal-700)', fontSize: 12.5, fontWeight: 600,
                        cursor: 'pointer', padding: '5px 10px', display: 'flex', alignItems: 'center', gap: 5,
                      }}
                    >
                      <Icon name="checkCircle" size={13} /> Markera som rapporterat
                    </button>
                  </div>
                )}
              </div>
            )}

    </>
  )

  const rSurvey = (
    <>
            {/* Enkät (endast NIPT, niptonline) */}
            {isNiptOrder && isNiptBrand && (
              <div style={{ marginTop: 16, paddingTop: 16, borderTop: '1px solid var(--line)' }}>
                <div style={{ fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)', marginBottom: 8 }}>
                  ENKÄT
                </div>
                {niptSurveyDone ? (
                  <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                    <Icon name="checkCircle" size={15} style={{ color: 'var(--green-fg)' }} />
                    <span style={{ fontSize: 13, color: 'var(--ink-soft)' }}>
                      Besvarad{niptSurveySentAt ? ` · skickades ${fmtDateTime(niptSurveySentAt)}` : ''}
                    </span>
                  </div>
                ) : !niptResultDeliveredAt ? (
                  <span style={{ fontSize: 13, color: 'var(--ink-faint)' }}>Kan skickas när provsvaret är rapporterat</span>
                ) : niptClosedAt ? (
                  <span style={{ fontSize: 13, color: 'var(--ink-faint)' }}>
                    {niptSurveySentAt ? `Skickad ${fmtDateTime(niptSurveySentAt)}, ej besvarad · ` : 'Ej skickad · '}
                    ärendet är avslutat, så patientens länk är inte längre aktiv
                  </span>
                ) : (
                  <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
                    <span style={{ fontSize: 13, color: (niptSurveySentAt || niptSurveyShownAt) ? 'var(--amber-fg)' : 'var(--ink-faint)', fontWeight: (niptSurveySentAt || niptSurveyShownAt) ? 600 : 400 }}>
                      {niptSurveySentAt
                        ? `Skickad ${fmtDateTime(niptSurveySentAt)} (${daysAgoLabel(niptSurveySentAt)}) · ej besvarad`
                        : niptSurveyShownAt
                          ? `Visas på patientens sida sedan ${fmtDateTime(niptSurveyShownAt)} (${daysAgoLabel(niptSurveyShownAt)}), inget mejl skickat · ej besvarad`
                          : 'Inte skickad ännu'}
                    </span>
                    <button
                      onClick={() => setNiptSurveyOpen(true)}
                      style={{
                        background: 'var(--teal-50)', border: 'none', borderRadius: 8,
                        color: 'var(--teal-700)', fontSize: 12.5, fontWeight: 600,
                        cursor: 'pointer', padding: '5px 10px', display: 'flex', alignItems: 'center', gap: 5,
                      }}
                    >
                      <Icon name="send" size={13} /> {niptSurveySentAt ? 'Skicka igen' : 'Skicka enkät'}
                    </button>
                    {!niptSurveySentAt && !niptSurveyShownAt && (
                      <button
                        onClick={() => setNiptSurveyShowOpen(true)}
                        title="Visar enkäten på patientens sida utan att skicka något mejl"
                        style={{
                          background: 'transparent', border: '1px solid var(--line)', borderRadius: 8,
                          color: 'var(--ink-soft)', fontSize: 12.5, fontWeight: 600,
                          cursor: 'pointer', padding: '5px 10px', display: 'flex', alignItems: 'center', gap: 5,
                        }}
                      >
                        <Icon name="eye" size={13} /> Visa enkät
                      </button>
                    )}
                  </div>
                )}
              </div>
            )}

    </>
  )

  const rCase = (
    <>
            {/* Ärende (endast NIPT) */}
            {isNiptOrder && (
              <div style={{ marginTop: 16, paddingTop: 16, borderTop: '1px solid var(--line)' }}>
                <div style={{ fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)', marginBottom: 8 }}>
                  ÄRENDE
                </div>
                {niptClosedAt ? (
                  <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                    <Icon name="shield" size={15} style={{ color: 'var(--ink-faint)' }} />
                    <span style={{ fontSize: 13, color: 'var(--ink-soft)' }}>Avslutat {fmtDateTime(niptClosedAt)}</span>
                  </div>
                ) : (
                  <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
                    <span style={{ fontSize: 13, color: 'var(--ink-faint)' }}>Aktivt</span>
                    <button
                      onClick={startClose}
                      style={{
                        background: 'var(--danger-bg)', border: 'none', borderRadius: 8,
                        color: 'var(--danger)', fontSize: 12.5, fontWeight: 600,
                        cursor: 'pointer', padding: '5px 10px', display: 'flex', alignItems: 'center', gap: 5,
                      }}
                    >
                      <Icon name="shield" size={13} /> {journalBeforeClose ? 'Journalför och avsluta ärende' : 'Avsluta ärende'}
                    </button>
                  </div>
                )}
              </div>
            )}
    </>
  )

  const rHd = (
    <>
          {/* Hälsodeklaration – bara NIPT-ordrar, eller ordrar som redan har en deklaration (så den går att läsa/radera) */}
          {(isNiptOrder || hdStatus !== 'none') && (
          <Card>
            <h2 style={{ marginBottom: 14 }}>Hälsodeklaration</h2>

            {hdStatus === 'none' && (
              <div>
                <p style={{ fontSize: 13, color: 'var(--ink-faint)', marginBottom: 12 }}>
                  Ingen hälsodeklaration skickad ännu.
                </p>
                {!isNiptBrand && (
                  <Button variant="secondary" size="sm" icon="send" onClick={() => setHdSendOpen(true)}>
                  Skicka hälsodeklaration till patient
                </Button>
                )}
              </div>
            )}

            {hdStatus === 'sent' && (
              <div>
                <div style={{
                  display: 'flex', alignItems: 'center', gap: 8,
                  padding: '10px 12px', borderRadius: 10, marginBottom: 10,
                  background: 'var(--amber-bg)', color: 'var(--amber-fg)', fontSize: 13, fontWeight: 600,
                }}>
                  <Icon name="clock" size={15} /> Väntar på patientens svar
                </div>
                {hdSentAt && (
                  <div style={{ fontSize: 12, color: 'var(--ink-faint)', marginBottom: 12 }}>
                    Skickad {fmtDateTime(hdSentAt)}
                  </div>
                )}
                {!isNiptBrand && (
                  <Button variant="secondary" size="sm" icon="send" onClick={() => setHdSendOpen(true)}>
                  Skicka igen
                </Button>
                )}
              </div>
            )}

            {hdStatus === 'submitted' && hdReopened && (
              <div style={{
                display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap',
                padding: '10px 12px', borderRadius: 10, marginBottom: 10,
                background: 'var(--amber-bg)', color: 'var(--amber-fg)', fontSize: 13, fontWeight: 600,
              }}>
                <Icon name="clock" size={15} /> Öppen för rättelse, väntar på att patienten skickar in igen
              </div>
            )}
            {hdStatus === 'submitted' && (
              <button
                onClick={handleRevealHd}
                disabled={hdRevealLoading}
                style={{
                  background: 'var(--teal-50)', border: 'none', borderRadius: 8,
                  color: 'var(--teal-700)', fontSize: 12.5, fontWeight: 600,
                  cursor: 'pointer', padding: '8px 12px', display: 'flex', alignItems: 'center', gap: 6,
                }}
              >
                {hdRevealLoading
                  ? <><Icon name="loader" size={12} style={{ animation: 'spin .8s linear infinite' }} /> Dekrypterar…</>
                  : <><Icon name="eye" size={13} /> Visa hälsodeklaration</>
                }
              </button>
            )}
            {hdStatus === 'submitted' && isNiptBrand && (
              <div style={{ marginTop: 14 }}>
                <div style={{ fontSize: 12.5, fontWeight: 700, color: 'var(--ink)', marginBottom: 6 }}>Patientens vy av sina svar</div>
                <div role="group" aria-label="Patientens vy av sina svar" style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                  {([
                    ['none', 'Dold'],
                    ['view', 'Visa för patienten'],
                    ['edit', 'Visa och låt patienten rätta'],
                  ] as const).map(([mode, label]) => (
                    <button
                      key={mode}
                      type="button"
                      disabled={hdAccessLoading}
                      aria-pressed={hdAccess === mode}
                      onClick={() => hdAccess !== mode && handleHdAccess(mode)}
                      style={{
                        border: '1px solid ' + (hdAccess === mode ? 'var(--teal-700)' : 'var(--line)'),
                        background: hdAccess === mode ? 'var(--teal-50)' : 'transparent',
                        color: hdAccess === mode ? 'var(--teal-700)' : 'var(--ink-soft)',
                        fontWeight: hdAccess === mode ? 700 : 500,
                        borderRadius: 8, padding: '7px 11px', fontSize: 12.5, cursor: hdAccess === mode ? 'default' : 'pointer',
                      }}
                    >{label}</button>
                  ))}
                </div>
                <div style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 6, lineHeight: 1.45 }}>
                  Som standard ser patienten inte sina inskickade svar. Väljer du ett läge syns de på patientens sida, utan mejl. "Rätta" gäller en gång: efter att patienten skickat in går läget tillbaka till "Visa".
                </div>
              </div>
            )}
            {hdStatus === 'submitted' && isNiptBrand && (
              <div style={{ marginTop: 14 }}>
                {hdReopened ? (
                  <Button variant="secondary" size="sm" loading={hdReopenLoading} onClick={() => handleReopenHd(false)}>Stäng rättelsen</Button>
                ) : (
                  <Button variant="secondary" size="sm" icon="edit" loading={hdReopenLoading} onClick={() => handleReopenHd(true)}>Öppna för rättelse</Button>
                )}
                {!hdReopened && (
                  <div style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 6, lineHeight: 1.45 }}>
                    Skickar mejl till patienten och öppnar formuläret direkt med svaren ifyllda. Det nya svaret ersätter det tidigare.
                  </div>
                )}
              </div>
            )}

            {hdStatus === 'deleted' && (
              <div style={{
                display: 'flex', alignItems: 'center', gap: 8,
                padding: '10px 12px', borderRadius: 10,
                background: 'var(--green-bg)', color: 'var(--green-fg)', fontSize: 13, fontWeight: 600,
              }}>
                <Icon name="shield" size={15} /> Hälsodeklaration raderad
                {hdDeletedAt && (
                  <span style={{ marginLeft: 'auto', fontWeight: 400, fontSize: 12 }}>{fmtDateTime(hdDeletedAt)}</span>
                )}
              </div>
            )}
          </Card>)}
    </>
  )

  const rPay = (
    <>
          {/* Betalning (Provitalia faktureras i efterhand, ingen betalning i portalen) */}
          {!isProvitaliaBrand && <Card>
            <h2 style={{ marginBottom: 14 }}>Betalning</h2>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
              <InfoRow icon="card" label="Metod" value={order.payment.method || '—'} />
              <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                <div style={{ fontSize: 12, color: 'var(--ink-faint)', width: 80 }}>Status</div>
                <span style={{
                  padding: '3px 10px', borderRadius: 999, fontSize: 12.5, fontWeight: 600,
                  background: order.payment.status === 'betald' ? 'var(--green-bg)' : 'var(--amber-bg)',
                  color: order.payment.status === 'betald' ? 'var(--green-fg)' : 'var(--amber-fg)',
                }}>
                  {order.payment.status === 'betald' ? 'Betald' : 'Väntar'}
                </span>
              </div>
              <InfoRow icon="card" label="Belopp" value={kr(order.total, order.currency)} />
              {(order.totalRefunded || 0) > 0 && (
                <>
                  <InfoRow icon="card" label="Återbetalat" value={'−' + kr(order.totalRefunded, order.currency)} />
                  <InfoRow icon="card" label="Netto" value={kr(order.total - order.totalRefunded, order.currency)} />
                </>
              )}
            </div>
          </Card>}
    </>
  )

  const rProv = (
    <>
          {/* Provtagning */}
          {order.ort && (
            <Card>
              <h2 style={{ marginBottom: 14 }}>Provtagning</h2>
              <InfoRow icon="pin" label="Vald ort" value={order.ort} />
            </Card>
          )}

    </>
  )

  const rHist = (
    <>
          {/* Historik */}
          <CollapsibleCard title="Historik" count={order.notes.length}>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 0 }}>
              {order.notes.slice().reverse().map((n, i, arr) => (
                <div key={n.id} style={{ display: 'flex', gap: 12, paddingBottom: i < arr.length - 1 ? 16 : 0 }}>
                  <div style={{ display: 'flex', flexDirection: 'column', alignItems: 'center' }}>
                    <div style={{
                      width: 28, height: 28, borderRadius: '50%', flexShrink: 0,
                      background: 'var(--teal-50)', color: 'var(--teal)',
                      display: 'flex', alignItems: 'center', justifyContent: 'center',
                    }}>
                      <Icon name={n.kind === 'kund' ? 'mail' : 'file'} size={13} />
                    </div>
                    {i < arr.length - 1 && (
                      <div style={{ width: 1, flex: 1, background: 'var(--line)', margin: '4px 0' }} />
                    )}
                  </div>
                  <div style={{ paddingTop: 4, paddingBottom: i < arr.length - 1 ? 0 : 0 }}>
                    <div style={{ fontSize: 13, fontWeight: 600 }}>{n.author}</div>
                    <div style={{ fontSize: 12.5, color: 'var(--ink-soft)', lineHeight: 1.5 }}>{(() => { const plain = n.text.replace(/<[^>]*>/g, ''); return plain.length > 80 ? plain.slice(0, 80) + '…' : plain })()}</div>
                    <div style={{ fontSize: 11.5, color: 'var(--ink-faint)', marginTop: 2 }}>{fmtDateTime(n.t)}</div>
                  </div>
                </div>
              ))}
            </div>
          </CollapsibleCard>
    </>
  )

  const deliveryEl = (
    <>
      {/* niptonline: provsvars-PDF och reveal-kuvert (allra längst ner) */}
      {isNiptBrand && <NiptDeliveryCard key={order.id} orderId={order.id} initial={order.niptDelivery} flash={flash} writeSignal={remissSignal} />}
    </>
  )

  const tailEl = (
    <>
      {undoBar && (
        <div role="status" style={{
          position: 'fixed', bottom: 24, left: '50%', transform: 'translateX(-50%)', zIndex: 9999,
          background: 'var(--ink)', color: '#fff', padding: '10px 10px 10px 18px', borderRadius: 13,
          fontSize: 14, fontWeight: 600, display: 'flex', alignItems: 'center', gap: 14,
          boxShadow: '0 20px 50px -16px rgba(0,0,0,.5)', whiteSpace: 'nowrap',
        }}>
          <span style={{ width: 22, height: 22, borderRadius: '50%', background: 'var(--green-fg)', display: 'flex', alignItems: 'center', justifyContent: 'center', flexShrink: 0 }}>
            <Icon name="check" size={13} />
          </span>
          {undoBar.msg}
          <button
            onClick={() => { const u = undoBar.undo; setUndoBar(null); u() }}
            style={{ background: 'rgba(255,255,255,.16)', color: '#fff', border: 'none', borderRadius: 9, padding: '7px 13px', fontSize: 13, fontWeight: 700, cursor: 'pointer' }}
          >
            Ångra
          </button>
        </div>
      )}

      {/* Giddir-bekräftelsemodal */}
      <ConfirmModal
        open={giddirOpen}
        onClose={() => setGiddirOpen(false)}
        onConfirm={handleGiddir}
        title="Flytta till Giddir"
        confirmLabel="Bekräfta och radera"
        danger
        loading={giddirLoading}
        body={
          <div>
            <p style={{ fontSize: 14, color: 'var(--ink)', marginBottom: 16, lineHeight: 1.6 }}>
              Du håller på att permanent radera känslig data för order <strong>{orderNo(order)}</strong>. Det här kan <strong>inte ångras</strong>.
            </p>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
              {[
                'Personnumret raderas permanent från portalen',
                'Åtgärden loggas med din identitet och IP-adress',
                'Ordern märks som "Flyttad till journal"',
                'Det finns ingen ångra-funktion',
              ].map((item, i) => (
                <div key={i} style={{
                  display: 'flex', alignItems: 'flex-start', gap: 10,
                  padding: '9px 12px', borderRadius: 9,
                  background: 'var(--danger-bg)', color: 'var(--danger)', fontSize: 13.5,
                }}>
                  <Icon name="alert" size={15} style={{ flexShrink: 0, marginTop: 1 }} />
                  {item}
                </div>
              ))}
            </div>
          </div>
        }
      />

      {isNiptBrand && (
        <>
          <SmsModal open={smsOpen} onClose={() => setSmsOpen(false)} target={telTarget} flash={flash} />
          <CallModal open={callOpen} onClose={() => setCallOpen(false)} target={telTarget} flash={flash} />
        </>
      )}

      {isNiptBrand && (
        <PackageChangeModal open={pkgOpen} onClose={() => setPkgOpen(false)} orderId={order.id} orderNumber={orderNo(order)}
          canSms={!!telPhone} flash={flash} onChanged={() => onStatusChange(order.id, order.status)} />
      )}

      {/* Hälsodeklaration – visningsmodal */}
      <Modal
        open={kitNewOpen}
        onClose={() => !kitNewSaving && setKitNewOpen(false)}
        title="Nytt provkit"
        maxWidth={500}
        footer={
          <>
            <Button variant="secondary" onClick={() => setKitNewOpen(false)} disabled={kitNewSaving}>Avbryt</Button>
            <Button variant="primary" loading={kitNewSaving} disabled={!kitNewId.trim() || (!!kitShip && !kitShipEffective)} onClick={handleReplaceKit}>Registrera nytt kit</Button>
          </>
        }
      >
        <p style={{ fontSize: 14, color: 'var(--ink-soft)', marginBottom: 14 }}>
          Det nuvarande ID:t <strong style={{ fontFamily: 'var(--font-mono)' }}>{kitId}</strong> sparas som tidigare provkit (gråmarkerat längre ner på ordern).
        </p>
        <form onSubmit={e => { e.preventDefault(); if (!kitNewSaving) handleReplaceKit() }}>
          <label style={{ display: 'block', fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', marginBottom: 6 }}>Nytt Provkit-ID</label>
          <KitIdInput autoFocus value={kitNewId} onChange={setKitNewId} placeholder="Ange nummer" height={40} fontSize={15} />
          <label style={{ display: 'block', fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', margin: '14px 0 6px' }}>Kommentar om det gamla kitet (valfritt)</label>
          <input
            value={kitNewNote}
            maxLength={140}
            onChange={e => setKitNewNote(e.target.value.replace(/[\r\n]+/g, ' '))}
            placeholder="T.ex. Förbrukat, nytt kit skickat"
            style={{ width: '100%', height: 40, padding: '0 12px' }}
          />
          <div style={{ fontSize: 11.5, color: 'var(--ink-faint)', marginTop: 5 }}>En rad. Syns bara här på ordern. Skriv inte personnummer eller hälsouppgifter.</div>
        </form>
        {kitShip && (
          <div style={{
            marginTop: 16, padding: '12px 14px', borderRadius: 11, fontSize: 13, lineHeight: 1.5,
            background: kitShipRecent ? '#FBE4E1' : 'var(--surface-2)', color: kitShipRecent ? '#8A1F14' : 'var(--ink)',
            border: kitShipEffective ? '1.5px solid transparent' : '1.5px solid #B3261E',
          }}>
            <strong>{kitShipRecent ? 'Det finns en nybokad fraktsedel. Vilket kit hör den till?' : 'Det finns en fraktsedel på ordern. Vilket kit hör den till?'}</strong>
            <div style={{ marginTop: 4, fontFamily: 'var(--font-mono)', fontSize: 12 }}>
              {kitShip.out ? `Utgående ${kitShip.out}` : ''}{kitShip.out && kitShip.ret ? ' · ' : ''}{kitShip.ret ? `Retur ${kitShip.ret}` : ''}
            </div>
            {kitShip.at && <div style={{ fontSize: 12, opacity: 0.85 }}>Bokad {fmtDateTime(kitShip.at)}</div>}
            {([
              ['keep', 'Det nya kitet. Behåll fraktsedeln', 'Inget händer med fraktsedeln.'],
              ['archive', 'Det gamla kitet. Arkivera den', 'Flyttas till historiken (etiketterna sparas) så att en ny fraktsedel kan skapas.'],
            ] as const).map(([val, label, hint]) => (
              <label key={val} style={{ display: 'flex', gap: 8, alignItems: 'flex-start', marginTop: 8, cursor: 'pointer' }}>
                <input type="radio" name="kitShip" checked={kitShipEffective === val} onChange={() => setKitShipChoice(val)} style={{ marginTop: 3 }} />
                <span><strong>{label}</strong><br /><span style={{ opacity: 0.85 }}>{hint}</span></span>
              </label>
            ))}
          </div>
        )}
        <div style={{
          marginTop: 16, padding: '12px 14px', borderRadius: 11, background: 'var(--amber-bg)', color: 'var(--amber-fg)',
          fontSize: 13, lineHeight: 1.5,
        }}>
          <strong>Det här nollställs på ordern:</strong>
          <ul style={{ margin: '6px 0 0', paddingLeft: 18 }}>
            {!(kitShip && kitShipEffective === 'keep') && <li>Fraktsedel skapad (PostNord)</li>}
            <li>Remiss skickad i Giddir och LabPortalen, samt Överförd till Dr.Portal. Ordern hamnar i "Remisser att skicka" igen</li>
            {samplingStatus === 'submitted' && <li>Patientens rapporterade provtagning. Patienten är tillbaka på steget Provtagning</li>}
          </ul>
          <div style={{ marginTop: 6 }}>Hälsodeklarationen gäller fortfarande. Ingen avisering skickas till patienten.</div>
        </div>
      </Modal>

      <Modal
        open={flagOpen}
        onClose={() => !flagSaving && setFlagOpen(false)}
        title={`Flagga order ${orderNo(order)}`}
        maxWidth={460}
        footer={
          <>
            <Button variant="secondary" onClick={() => setFlagOpen(false)} disabled={flagSaving}>Avbryt</Button>
            <Button variant="primary" icon="flag" loading={flagSaving} onClick={() => handleFlag(true, flagNote)}>Flagga order</Button>
          </>
        }
      >
        <p style={{ fontSize: 14, color: 'var(--ink-soft)', marginBottom: 14 }}>
          Flaggade ordrar syns för hela personalen och går att filtrera fram under "Flaggade" i orderlistan.
        </p>
        <form onSubmit={e => { e.preventDefault(); if (!flagSaving) handleFlag(true, flagNote) }}>
          <label style={{ display: 'block', fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', marginBottom: 6 }}>Anledning (valfritt)</label>
          <input
            autoFocus
            value={flagNote}
            maxLength={140}
            onChange={e => setFlagNote(e.target.value.replace(/[\r\n]+/g, ' '))}
            placeholder="T.ex. Väntar på svar från labbet"
            style={{ width: '100%', height: 40, padding: '0 12px' }}
          />
          <div style={{ fontSize: 11.5, color: 'var(--ink-faint)', marginTop: 5 }}>
            En rad. Skriv inte personnummer eller hälsouppgifter här.
          </div>
        </form>
      </Modal>

      <Modal
        open={kitGuardOpen}
        onClose={() => setKitGuardOpen(false)}
        title="Provkit-ID saknas"
        maxWidth={460}
        footer={
          <>
            <Button variant="secondary" onClick={() => setKitGuardOpen(false)}>Avbryt</Button>
            <Button variant="primary" loading={kitGuardSaving} disabled={!kitGuardInput.trim()} onClick={handleKitGuardSave}>
              Spara ID och markera som skickat
            </Button>
          </>
        }
      >
        <p style={{ fontSize: 14, color: 'var(--ink-soft)', marginBottom: 14 }}>
          {order && isClinicTrack(order)
            ? '"Provtaget på kliniken" färdigbehandlar ordern utan mejl till patienten. Provkit-ID måste vara registrerat först, annars vet vi inte vilket kit som användes. Fyll i numret på kitet som användes på kliniken.'
            : '"Provkit skickat" mejlar patienten att provkitet är på väg. Ordern får inte markeras som skickad innan Provkit-ID är registrerat, annars vet vi inte vilket kit patienten fått. Fyll i numret på kitet som skickas.'}
        </p>
        <form onSubmit={e => { e.preventDefault(); handleKitGuardSave() }}>
          <KitIdInput autoFocus value={kitGuardInput} onChange={setKitGuardInput} placeholder="Ange Provkit-ID" height={40} fontSize={15} />
        </form>
      </Modal>

      <Modal
        open={hdModalOpen}
        onClose={() => setHdModalOpen(false)}
        title={`Hälsodeklaration – ${orderNo(order)}`}
        maxWidth={760}
        footer={
          <>
            <Button variant="secondary" onClick={() => setHdModalOpen(false)}>Stäng</Button>
            <Button
              variant="secondary" icon="external"
              onClick={handleFillDoctorsPortal}
              title="Öppnar Doctors Portal och fyller i patientens uppgifter (kräver Tampermonkey-skriptet). Ja/nej-frågorna fyller du i själv."
            >
              Fyll i Doctors Portal
            </Button>
            <Button
              variant="danger" icon="trash"
              onClick={() => { setHdModalOpen(false); setHdDeleteOpen(true) }}
            >
              Radera (inlagt i journal)
            </Button>
          </>
        }
      >
        {hdAnswers && (
          <>
            <div style={{ display: 'flex', justifyContent: 'flex-end', marginBottom: 12 }}>
              <CopyButton value={formatHdAnswersText(hdAnswers.schema, hdAnswers.answers)} />
            </div>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 18 }}>
              {Object.values(hdAnswers.schema).map((section: any) => (
                <div key={section.title}>
                  <div style={{
                    fontSize: 11.5, fontWeight: 700, color: 'var(--ink-faint)',
                    textTransform: 'uppercase', letterSpacing: '.04em', marginBottom: 8,
                  }}>
                    {section.title}
                  </div>
                  {section.fields.map((f: any) => {
                    const isJa = f.type === 'yesno' && hdAnswers.answers[f.key] === 'ja'
                    // "Vill du veta fostrets kön?": Ja = grönt, Nej = rött (samma färgkodning som i orderkortet).
                    const sexAns = f.key === 'reveal_fetal_sex' ? String(hdAnswers.answers[f.key] ?? '').trim().toLowerCase() : ''
                    const tone: 'red' | 'green' | null = isJa || sexAns === 'nej' ? 'red' : sexAns === 'ja' ? 'green' : null
                    const toneFg = tone === 'green' ? 'var(--green-fg)' : 'var(--danger)'
                    return (
                      <div key={f.key} style={{
                        padding: '7px 10px', borderBottom: '1px solid var(--line)',
                        background: tone === 'green' ? 'var(--green-bg)' : tone === 'red' ? 'var(--danger-bg)' : 'transparent',
                        borderRadius: tone ? 8 : 0,
                        margin: tone ? '2px 0' : 0,
                      }}>
                        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, fontSize: 14 }}>
                          <span style={{ color: tone ? toneFg : 'var(--ink-soft)' }}>{f.label}</span>
                          <div style={{ display: 'flex', alignItems: 'center', gap: 6, flexShrink: 0 }}>
                            {f.key === 'edd' && <HdGaBadge answers={hdAnswers.answers} submittedAt={hdAnswers.submittedAt} />}
                            <span style={{ fontWeight: 700, textAlign: 'right', color: tone ? toneFg : 'var(--ink)' }}>
                              {formatHdValue(f, hdAnswers.answers[f.key])}
                            </span>
                            <CopyButton value={formatHdValue(f, hdAnswers.answers[f.key])} size={13} />
                          </div>
                        </div>
                        {f.type === 'yesno' && f.yes_followup && hdAnswers.answers[f.yes_followup.key] && (
                          <div style={{ fontSize: 12.5, color: 'var(--ink-soft)', marginTop: 4 }}>
                            {f.yes_followup.label}: <strong>{hdAnswers.answers[f.yes_followup.key]}</strong>
                          </div>
                        )}
                        {f.type === 'radio' && f.value_followup && hdAnswers.answers[f.value_followup.key] && (
                          <div style={{ fontSize: 12.5, color: 'var(--ink-soft)', marginTop: 4 }}>
                            {f.value_followup.label}: <strong>{hdAnswers.answers[f.value_followup.key]}</strong>
                          </div>
                        )}
                        {f.type === 'yesno' && hdAnswers.answers[f.key + '_info'] && (
                          <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', fontStyle: 'italic', marginTop: 4 }}>
                            {hdAnswers.answers[f.key + '_info']}
                          </div>
                        )}
                      </div>
                    )
                  })}
                </div>
              ))}
            </div>

            {/* Paket och Provkit-ID: egen sektion längst ner, precis ovanför knapparna */}
            <div style={{ marginTop: 22, paddingTop: 16, borderTop: '2px solid var(--line)' }}>
              <div style={{
                fontSize: 11.5, fontWeight: 700, color: 'var(--ink-faint)',
                textTransform: 'uppercase', letterSpacing: '.04em', marginBottom: 8,
              }}>
                Paket och provkit
              </div>
              <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, padding: '8px 10px', borderBottom: '1px solid var(--line)', fontSize: 14 }}>
                <span style={{ color: 'var(--ink-soft)' }}>Paket</span>
                <span style={{ fontWeight: 700, fontSize: 15 }}>{pkgLabel ?? 'Okänt'}</span>
              </div>
              <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, padding: '8px 10px', fontSize: 14 }}>
                <span style={{ color: 'var(--ink-soft)' }}>Provkit ID</span>
                {kitId ? (
                  <div style={{ display: 'flex', alignItems: 'center', gap: 6 }}>
                    <span style={{ fontFamily: 'var(--font-mono)', fontWeight: 700, fontSize: 15, letterSpacing: '.03em' }}>{kitId}</span>
                    <CopyButton value={kitId} size={13} />
                  </div>
                ) : (
                  <span style={{ fontWeight: 600, color: 'var(--danger)' }}>Saknas</span>
                )}
              </div>
            </div>
          </>
        )}
      </Modal>

      {/* Provtagningstid – skicka-modal */}
      <ConfirmModal
        open={samplingSendOpen}
        onClose={() => setSamplingSendOpen(false)}
        onConfirm={handleSendSampling}
        title={samplingStatus === 'none' ? 'Skicka provtagningstid-förfrågan' : 'Skicka igen'}
        confirmLabel="Skicka"
        loading={samplingSendLoading}
        body={
          <p style={{ fontSize: 14, lineHeight: 1.6 }}>
            Ett mejl med en länk skickas till <strong>{order.customer.email}</strong> där patienten kan ange (eller ändra) datum och tid för provtagningen. Länken är giltig i 7 dagar och kan användas flera gånger.
          </p>
        }
      />

      {/* Provtagning – radera-modal */}
      <ConfirmModal
        open={samplingDeleteOpen}
        onClose={() => setSamplingDeleteOpen(false)}
        onConfirm={handleDeleteSampling}
        title="Radera rapporterad provtagning?"
        confirmLabel="Radera"
        danger
        loading={samplingDeleteLoading}
        body={
          <div style={{ fontSize: 14, lineHeight: 1.6 }}>
            <p style={{ margin: '0 0 8px' }}>
              Patientens provtagning <strong>{order.samplingDate} kl {order.samplingTime}</strong>{order.samplingComment ? ' och kommentaren' : ''} tas bort.
              Patienten hamnar på steget Provtagning igen och kan rapportera rätt tid via sin vanliga länk.
            </p>
            <p style={{ margin: 0, color: 'var(--ink-soft)' }}>
              De gamla uppgifterna sparas i en intern ordernotering. Inget meddelande skickas till patienten.
            </p>
          </div>
        }
      />

      {/* NIPT-processlänk – skicka-modal */}
      <ConfirmModal
        open={niptSendOpen}
        onClose={() => setNiptSendOpen(false)}
        onConfirm={handleSendNiptProcess}
        title={niptProcessSentAt ? 'Skicka ny NIPT-processlänk' : 'Skicka NIPT-processlänk'}
        confirmLabel="Skicka"
        loading={niptSendLoading}
        body={
          <p style={{ fontSize: 14, lineHeight: 1.6 }}>
            Ett mejl med en personlig länk skickas till <strong>{order.customer.email}</strong>. Patienten använder samma länk genom hela processen – hälsodeklaration, provtagning och statusuppdateringar. En ny länk gör den gamla länken ogiltig.
          </p>
        }
      />

      {/* Provsvar – markera rapporterat-modal */}
      <ConfirmModal
        open={niptResultOpen}
        onClose={() => setNiptResultOpen(false)}
        onConfirm={handleMarkResultDelivered}
        title="Markera provsvar som rapporterat"
        confirmLabel="Markera som rapporterat"
        loading={niptResultLoading}
        body={
          <>
          <p style={{ fontSize: 14, lineHeight: 1.6 }}>
            Provsvaret rapporteras via det externa journalsystemet, inte härifrån. Bekräfta bara när du har rapporterat svaret till patienten där, så uppdateras patientens processida till att visa att provsvaret är klart.
          </p>
          {isNiptBrand && (
            <div style={{ marginTop: 14, padding: 12, borderRadius: 10, background: 'var(--teal-50)' }}>
              {!resultSms ? (
                <span style={{ fontSize: 13, color: 'var(--ink-faint)' }}>Hämtar SMS-förhandsvisning…</span>
              ) : resultSms.canSend ? (
                <>
                  <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 14, fontWeight: 600, cursor: 'pointer' }}>
                    <input type="checkbox" checked={resultSmsSend} onChange={e => setResultSmsSend(e.target.checked)} />
                    Skicka SMS till patienten ({resultSms.number})
                  </label>
                  {resultSmsSend && (
                    <div style={{ marginTop: 8, fontSize: 13, lineHeight: 1.55, color: 'var(--ink-soft)', whiteSpace: 'pre-line', background: 'var(--card)', borderRadius: 8, padding: '8px 10px' }}>
                      {resultSms.text}
                    </div>
                  )}
                </>
              ) : (
                <span style={{ fontSize: 13, color: 'var(--ink-soft)' }}>Inget SMS skickas: {resultSms.reason}</span>
              )}
            </div>
          )}
          </>
        }
      />

      {/* Enkät – skicka-modal */}
      <ConfirmModal
        open={niptSurveyOpen}
        onClose={() => setNiptSurveyOpen(false)}
        onConfirm={handleSendSurvey}
        title={niptSurveySentAt ? 'Skicka enkäten igen' : 'Skicka enkät till patienten'}
        confirmLabel="Skicka"
        loading={niptSurveyLoading}
        body={
          <div>
            <p style={{ fontSize: 14, lineHeight: 1.6, marginBottom: 12 }}>
              Ett mejl med en knapp till enkäten skickas till <strong>{order.customer.email}</strong>. Knappen går till patientens egen sida och öppnar enkäten direkt. Svaren är anonyma och kopplas inte till ordern.
            </p>
            <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6 }}>
              Bedöm själv om det är lämpligt att skicka just nu, till exempel efter ett avvikande svar.
            </p>
          </div>
        }
      />

      {/* Enkät – visa utan mejl */}
      <ConfirmModal
        open={niptSurveyShowOpen}
        onClose={() => setNiptSurveyShowOpen(false)}
        onConfirm={handleShowSurvey}
        title="Visa enkäten för patienten"
        confirmLabel="Visa enkät"
        loading={niptSurveyShowLoading}
        body={
          <div>
            <p style={{ fontSize: 14, lineHeight: 1.6, marginBottom: 12 }}>
              Enkäten (steg 5) blir synlig på patientens egen sida. <strong>Inget mejl skickas.</strong> Använd det här när du själv vill be patienten besvara enkäten, till exempel i ett meddelande.
            </p>
            <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6 }}>
              Patienten ser enkäten överst på sidan nästa gång hen öppnar den. Vill du hellre skicka ett mejl väljer du Skicka enkät.
            </p>
          </div>
        }
      />

      {viviOpen && <ViviJournalModal orderId={order.id} onClose={() => { setViviOpen(false); setViviPreset(''); setViviThenClose(false) }} onDone={viviThenClose ? () => setNiptCloseOpen(true) : undefined} flash={flash} defaultAssessment={viviPreset === 'low' ? VIVI_LOW_RISK_TEXT : viviPreset === 'high' ? VIVI_HIGH_RISK_TEXT : ''} />}

      {/* Avsluta ärende-modal */}
      <ConfirmModal
        open={niptCloseOpen}
        onClose={() => setNiptCloseOpen(false)}
        onConfirm={handleCloseNiptProcess}
        title="Avsluta NIPT-ärendet"
        confirmLabel="Avsluta ärendet"
        danger
        loading={niptCloseLoading}
        body={
          <div>
            <p style={{ fontSize: 14, color: 'var(--ink)', marginBottom: 16, lineHeight: 1.6 }}>
              Patientens processlänk för order <strong>{orderNo(order)}</strong> spärras permanent och meddelandetråden stängs. Patienten kan inte längre nå sin sida eller skicka meddelanden — de hänvisas till kundtjänst om de behöver hjälp.
            </p>
            <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6 }}>
              Använd det här efter att provsvaret är rapporterat och enkäten är besvarad (eller inte ska skickas). Går inte att ångra, men en ny länk kan skickas manuellt igen om det behövs.
            </p>
          </div>
        }
      />

      {/* Hälsodeklaration – skicka-modal */}
      <ConfirmModal
        open={hdSendOpen}
        onClose={() => setHdSendOpen(false)}
        onConfirm={handleSendHd}
        title={hdStatus === 'sent' ? 'Skicka hälsodeklaration igen' : 'Skicka hälsodeklaration'}
        confirmLabel="Skicka"
        loading={hdSendLoading}
        body={
          <p style={{ fontSize: 14, lineHeight: 1.6 }}>
            Ett mejl med en säker engångslänk skickas till <strong>{order.customer.email}</strong>. Länken är giltig i 7 dagar och kan bara användas en gång.
          </p>
        }
      />

      {/* Hälsodeklaration – raderingsmodal */}
      <ConfirmModal
        open={hdDeleteOpen}
        onClose={() => setHdDeleteOpen(false)}
        onConfirm={handleDeleteHd}
        title="Radera hälsodeklaration"
        confirmLabel="Bekräfta och radera"
        danger
        loading={hdDeleteLoading}
        body={
          <div>
            <p style={{ fontSize: 14, color: 'var(--ink)', marginBottom: 16, lineHeight: 1.6 }}>
              Du håller på att permanent radera hälsodeklarationen för order <strong>{orderNo(order)}</strong>. Bekräfta bara efter att uppgifterna förts in i journalsystemet. Det här kan <strong>inte ångras</strong>.
            </p>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
              {[
                'Hälsodeklarationen raderas permanent från portalen',
                'Åtgärden loggas med din identitet och IP-adress',
                'Det finns ingen ångra-funktion',
              ].map((item, i) => (
                <div key={i} style={{
                  display: 'flex', alignItems: 'flex-start', gap: 10,
                  padding: '9px 12px', borderRadius: 9,
                  background: 'var(--danger-bg)', color: 'var(--danger)', fontSize: 13.5,
                }}>
                  <Icon name="alert" size={15} style={{ flexShrink: 0, marginTop: 1 }} />
                  {item}
                </div>
              ))}
            </div>
          </div>
        }
      />

      {/* Provitalia: bekräfta radering */}
      <ConfirmModal
        open={pvConfirm !== null}
        onClose={() => !pvDeleting && setPvConfirm(null)}
        onConfirm={handleDeleteOne}
        title={pvConfirm === 'pdf' ? 'Radera provsvarets PDF' : 'Radera patientuppgifter'}
        confirmLabel="Radera permanent"
        danger
        loading={pvDeleting}
        body={pvConfirm === 'pdf'
          ? <>PDF:en raderas från servern. Provitalia kan då inte hämta den igen. Det går inte att ångra.</>
          : <>Namn, e-post, telefon, adress och personnummer raderas permanent. Ordernummer, paket och belopp finns kvar. Det går inte att ångra.</>}
      />

      {/* Provitalia: bekräfta rättelse (ny fil efter kvittens) */}
      <ConfirmModal
        open={pvCorrFile !== null}
        onClose={() => !pvUploading && setPvCorrFile(null)}
        onConfirm={handleConfirmCorrection}
        title="Ladda upp rättat provsvar"
        confirmLabel="Ladda upp rättelse"
        loading={pvUploading}
        body={<>
          <p style={{ margin: '0 0 8px' }}>Provitalia har redan hämtat och kvitterat det första provsvaret. Den nya filen <strong>{pvCorrFile?.name}</strong> blir version {(pv?.result?.version ?? 1) + 1}.</p>
          <ul style={{ margin: 0, paddingLeft: 18, lineHeight: 1.6 }}>
            <li>Den gamla filen raderas från servern. Bara uppgift om version, tid och kontrollsumma sparas.</li>
            <li>Provitalia får notisen <span className="mono">result_corrected</span> och ska hämta och kvittera på nytt.</li>
            <li>Ingen ny remiss skickas, patienten kontaktas inte och rättelsen debiteras inte.</li>
            <li>Patientuppgifter och PDF kan inte raderas förrän Provitalia kvitterat den nya filen.</li>
          </ul>
          {pv?.correction?.state === 'open' && pv.correction.reason === 'wrong_patient' && (
            <p style={{ margin: '10px 0 0', color: 'var(--red-fg)', fontWeight: 600 }}>Orsak: fel patient. Rapportera en avvikelse och be Provitalia spärra den felaktiga filen.</p>
          )}
        </>}
      />

      {/* Provitalia: avslå begäran om rättelse */}
      <ConfirmModal
        open={pvDeclineOpen}
        onClose={() => !pvDeclining && setPvDeclineOpen(false)}
        onConfirm={handleDeclineCorrection}
        title="Avslå begäran om rättelse"
        confirmLabel="Avslå begäran"
        loading={pvDeclining}
        body={<>Du bedömer att provsvaret som redan skickats är rätt. Provitalia får notisen <span className="mono">correction_declined</span>. Provsvaret ligger kvar oförändrat och radering går att göra igen.</>}
      />

      {/* Provitalia: avbryt order */}
      <ConfirmModal
        open={pvCancelOpen}
        onClose={() => !pvCancelling && setPvCancelOpen(false)}
        onConfirm={() => { if (pvCancelReason) void handleCancelOrder(); else flash('Välj en anledning först') }}
        title="Avbryt order"
        confirmLabel="Avbryt ordern"
        danger
        loading={pvCancelling}
        body={<>
          <p style={{ margin: '0 0 10px' }}>Provitalia ser ordern som avbruten (<span className="mono">cancelled</span>) när de frågar om den. Ordern faktureras inte. Patienten kontaktas inte från oss.</p>
          {pv?.remissSent && <p style={{ margin: '0 0 10px', color: 'var(--red-fg)', fontWeight: 600 }}>Remissen är redan skickad. Dra tillbaka den i Giddir och LabPortalen om provet inte ska tas. En remiss som inte används kostar inget.</p>}
          <label style={{ display: 'block', fontSize: 13, fontWeight: 600, marginBottom: 6 }} htmlFor="pv-cancel-reason">Anledning</label>
          <select id="pv-cancel-reason" value={pvCancelReason} onChange={e => setPvCancelReason(e.target.value as CancelReason | '')}
            style={{ width: '100%', padding: '9px 10px', borderRadius: 8, border: '1px solid var(--line)', background: 'var(--surface)', color: 'var(--ink)', fontSize: 14 }}>
            <option value="">Välj anledning…</option>
            <option value="duplicate">Dubblett (samma patient lagd två gånger)</option>
            <option value="wrong_order">Felaktig order</option>
            <option value="patient_declined">Patienten ska inte provtas</option>
            <option value="test">Testorder</option>
            <option value="other">Annan anledning</option>
          </select>
          <p style={{ margin: '10px 0 0', fontSize: 12.5, color: 'var(--ink-faint)' }}>Du kan ångra avbrytandet så länge ordern inte raderats.</p>
        </>}
      />

      {/* Provitalia: radera hela ordern */}
      <ConfirmModal
        open={pvDestroyOpen}
        onClose={() => !pvDestroying && setPvDestroyOpen(false)}
        onConfirm={() => { if ((t => t === String(order.number) || t === orderNo(order))(pvDestroyText.replace(/[\s#]/g, '').toUpperCase())) void handleDestroyOrder(); else flash('Ordernumret stämmer inte') }}
        title="Radera hela ordern"
        confirmLabel="Radera ordern permanent"
        danger
        loading={pvDestroying}
        body={<>
          <p style={{ margin: '0 0 8px' }}>Order <strong>{orderNo(order)}</strong> raderas permanent, med patientens uppgifter, personnummer, PDF, händelser och meddelanden. Det går inte att ångra.</p>
          <ul style={{ margin: '0 0 10px', paddingLeft: 18, lineHeight: 1.6 }}>
            <li>Provitalia ser fortsatt ordern som <span className="mono">cancelled</span> (bara deras eget order-id och tidpunkter sparas, inga personuppgifter).</li>
            <li>Samma order-id kan inte användas för en ny order.</li>
            <li>Åtkomstloggen sparas.</li>
            {pv?.remissSent && <li><strong>Remissen är skickad.</strong> Dra tillbaka den i Giddir och LabPortalen.</li>}
          </ul>
          <label style={{ display: 'block', fontSize: 13, fontWeight: 600, marginBottom: 6 }} htmlFor="pv-destroy-confirm">Skriv ordernumret ({orderNo(order)}) för att bekräfta</label>
          <input id="pv-destroy-confirm" value={pvDestroyText} onChange={e => setPvDestroyText(e.target.value)} autoComplete="off" inputMode="numeric"
            style={{ width: '100%', padding: '9px 10px', borderRadius: 8, border: '1px solid var(--line)', background: 'var(--surface)', color: 'var(--ink)', fontSize: 14 }} />
        </>}
      />

      {/* Återbetalnings-modal */}
      <Modal
        open={refundOpen}
        onClose={() => setRefundOpen(false)}
        title="Återbetala"
        maxWidth={440}
        footer={
          <>
            <Button variant="secondary" onClick={() => setRefundOpen(false)}>Avbryt</Button>
            <Button variant="primary" icon="refund" onClick={handleRefund} loading={refundLoading}>
              Återbetala {refundAmount ? kr(parseFloat(refundAmount.replace(',', '.')) || 0, order?.currency) : ''}
            </Button>
          </>
        }
      >
        <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
          <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', margin: 0 }}>
            Återstår att återbetala: <strong>{kr(refundRemaining, order?.currency)}</strong> av {kr(order?.total ?? 0, order?.currency)}.
            Beloppet återbetalas direkt till kundens kort via Stripe.
          </p>

          <div style={{ display: 'flex', gap: 6 }}>
            <button
              onClick={() => { setRefundFull(true); setRefundAmount(refundRemaining.toFixed(2)) }}
              style={{
                flex: 1, padding: '8px 12px', borderRadius: 999, fontSize: 12.5, fontWeight: 600,
                border: '1.5px solid ' + (refundFull ? 'var(--teal)' : 'var(--line)'),
                background: refundFull ? 'var(--teal-50)' : 'transparent',
                color: refundFull ? 'var(--teal-700)' : 'var(--ink-soft)',
                cursor: 'pointer',
              }}
            >
              Full återbetalning
            </button>
            <button
              onClick={() => setRefundFull(false)}
              style={{
                flex: 1, padding: '8px 12px', borderRadius: 999, fontSize: 12.5, fontWeight: 600,
                border: '1.5px solid ' + (!refundFull ? 'var(--teal)' : 'var(--line)'),
                background: !refundFull ? 'var(--teal-50)' : 'transparent',
                color: !refundFull ? 'var(--teal-700)' : 'var(--ink-soft)',
                cursor: 'pointer',
              }}
            >
              Delvis återbetalning
            </button>
          </div>

          <div>
            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Belopp att återbetala</label>
            <input
              type="number"
              min={0.01}
              max={refundRemaining}
              step="0.01"
              value={refundAmount}
              disabled={refundFull}
              onChange={e => setRefundAmount(e.target.value)}
              style={{ width: '100%', height: 42, padding: '0 12px' }}
            />
          </div>

          <div>
            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Anledning (valfritt)</label>
            <textarea
              value={refundReason}
              onChange={e => setRefundReason(e.target.value)}
              rows={3}
              placeholder="T.ex. kundens skäl för återbetalningen"
              style={{ width: '100%', padding: 12, resize: 'vertical' }}
            />
          </div>
        </div>
      </Modal>

      {/* E-postmodal */}
      <Modal
        open={emailOpen}
        onClose={() => setEmailOpen(false)}
        title={isNiptBrand ? 'Mejla patient' : 'Mejla kund'}
        maxWidth={540}
        footer={
          <>
            <Button variant="secondary" onClick={() => setEmailOpen(false)}>Avbryt</Button>
            <Button variant="primary" icon="send" onClick={handleSendEmail} loading={emailLoading}>
              Skicka mejl
            </Button>
          </>
        }
      >
        <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
          {/* Mallväljare (bara Mina Blodprover – niptonline väljer i menyn) */}
          {!isNiptBrand && <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
            {EMAIL_TEMPLATES.map(t => (
              <button
                key={t.id}
                onClick={() => {
                  setEmailTemplate(t)
                  setEmailSubject(t.subject)
                  setEmailBody(t.body)
                }}
                style={{
                  padding: '5px 12px', borderRadius: 999, fontSize: 12.5, fontWeight: 600,
                  border: '1.5px solid ' + (emailTemplate.id === t.id ? 'var(--teal)' : 'var(--line)'),
                  background: emailTemplate.id === t.id ? 'var(--teal-50)' : 'transparent',
                  color: emailTemplate.id === t.id ? 'var(--teal-700)' : 'var(--ink-soft)',
                  cursor: 'pointer',
                }}
              >
                {t.label}
              </button>
            ))}
          </div>}
          <div>
            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Ämne</label>
            <input
              value={emailSubject}
              onChange={e => setEmailSubject(e.target.value)}
              style={{ width: '100%', height: 42, padding: '0 12px' }}
            />
          </div>
          <div>
            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Meddelande</label>
            <textarea
              value={emailBody}
              onChange={e => setEmailBody(e.target.value)}
              rows={6}
              style={{ width: '100%', padding: 12, resize: 'vertical' }}
            />
          </div>
          <p style={{ fontSize: 12, color: 'var(--ink-faint)' }}>Skickas till: {order.customer.email}</p>
        </div>
      </Modal>
    </>
  )

  const useNewView = usesNewOrderView(order.brand, oldView)
  // ── Ny arbetsvy (flikar). Använder samma delblock och modaler som gamla vyn. ──
  if (useNewView) {
    const clinicTrack = isClinicTrack(order)
    const otherTrack  = isOtherTrack(order)
    const kitMissing = !kitId && order.payment.status === 'betald' && !clinicTrack
      && (order.status === 'behandlas' || order.status === 'fardighbehandlad') && !order.giddir && !niptClosedAt
    const kitUrgent  = kitMissing && (order.status === 'fardighbehandlad' || samplingStatus === 'submitted')
    const canNewKit  = !!kitId && !niptClosedAt && !niptResultDeliveredAt
    let unansweredN = 0
    for (let i = messages.length - 1; i >= 0 && messages[i].sender === 'patient'; i--) unansweredN++
    const lastPatientMsg = unansweredN > 0 ? messages[messages.length - 1] : null
    let unreadN = 0
    for (let i = messages.length - 1; i >= 0 && messages[i].sender === 'patient' && messages[i].id > seenMsgId; i--) unreadN++
    const lab: React.CSSProperties = { fontSize: 11, fontWeight: 700, letterSpacing: '.04em', textTransform: 'uppercase', color: 'var(--teal-700)', marginBottom: 6 }
    const orderOpen = order.status !== 'aterbetald' && order.status !== 'avbruten'
    const nvTabs: NvTab[] = [
      { key: 'oversikt', label: 'Översikt', icon: 'checkCircle' },
      { key: 'kontakt',  label: 'Kontakt',  icon: 'sms', badge: unreadN },
      { key: 'paket', label: 'Paket', icon: 'package' } as NvTab,
      { key: 'patient',  label: 'Patient',  icon: 'user' },
      { key: 'order',    label: 'Order',    icon: 'receipt' },
    ]
    const mono: React.CSSProperties = { fontFamily: 'var(--font-mono)', fontWeight: 600 }

    // Ändra status: exakt som tidigare (Behandlas, Provkit skickat, Återbetala)
    const statusMenu = (
      <Menu width={300} align="left" trigger={
        <Button variant="primary" size="lg" iconRight="chevDown" loading={statusLoading} style={{ width: '100%', justifyContent: 'center', minHeight: 52, fontSize: 16 }}>
          Ändra status
        </Button>
      }>
        {(['behandlas', 'fardighbehandlad'] as OrderStatus[]).map(s => (
          <MenuItem key={s} icon={order.status === s ? 'check' : undefined} onClick={() => handleStatusChange(s)}>
            {statusLabel(s, order.brand, STATUSES[s].label, isClinicTrack(order))}
          </MenuItem>
        ))}
        <MenuDivider />
        <MenuItem icon="refund" danger onClick={openRefundModal} disabled={refundRemaining <= 0}>
          {refundRemaining <= 0 ? 'Fullt återbetald' : 'Återbetala'}
        </MenuItem>
      </Menu>
    )

    // Att göra nu: det som är aktuellt just nu, i den ordning det brukar hända
    const todoItems: React.ReactNode[] = []
    const todoText = (key: string, text: React.ReactNode, btn?: React.ReactNode) => (
      <div key={key} style={{ fontSize: 13.5, lineHeight: 1.5, color: 'var(--ink-soft)' }}>
        {text}
        {btn && <div style={{ marginTop: 8, display: 'flex', gap: 8, flexWrap: 'wrap' }}>{btn}</div>}
      </div>
    )
    if (isNiptOrder && !niptClosedAt && orderOpen) {
      if (unansweredN > 0) todoItems.push(
        <div key="reply" style={{ background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 10, padding: '10px 12px', display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center' }}>
          <div style={{ flex: '1 1 200px', minWidth: 0 }}>
            <span style={{ display: 'inline-block', fontSize: 12, fontWeight: 700, padding: '2px 9px', borderRadius: 999,
              background: unreadN > 0 ? 'var(--danger-bg)' : 'var(--surface-2)', color: unreadN > 0 ? 'var(--danger)' : 'var(--ink-soft)' }}>
              {unreadN > 0
                ? (unreadN === 1 ? '1 oläst meddelande' : `${unreadN} olästa meddelanden`)
                : (unansweredN === 1 ? 'Obesvarat meddelande' : `${unansweredN} obesvarade meddelanden`)}
            </span>
            {lastPatientMsg && (
              <div style={{ fontSize: 13, lineHeight: 1.45, color: 'var(--ink-soft)', marginTop: 5, overflow: 'hidden', display: '-webkit-box', WebkitLineClamp: 2, WebkitBoxOrient: 'vertical' }}>
                {String((lastPatientMsg as { body?: string; text?: string }).body ?? (lastPatientMsg as { text?: string }).text ?? '')}
              </div>
            )}
          </div>
          <Button variant="primary" icon="sms" onClick={() => setNvTab('kontakt')}>Svara patienten</Button>
        </div>
      )
      // Nästa steg i processen, i den ordning det brukar ske. Bara det första som är aktuellt visas (se lib/todoPlan.ts).
      // Remissen spärrar bara kedjan för hemskickade kit som väntar på "Provkit skickat". Annars (klinikorder, eller ordern har
      // gått vidare) visas den som egen rad vid sidan av nästa steg, så att t.ex. Dr.Portal inte döljs bakom den.
      const plan = todoPlan({
        kitId, paid: order.payment.status === 'betald', remissAt, lpAt, status: order.status, clinicOrder: !!order.clinicId,
        hdSubmitted: hdStatus === 'submitted', samplingSubmitted: samplingStatus === 'submitted', drAt, resultDelivered: !!niptResultDeliveredAt,
        noTrack: clinicTrack ? 'clinic' : otherTrack ? 'other' : null,
        bookingOpen: !!order.noClinic?.bookingHelp && !order.clinicBookedAt && samplingStatus !== 'submitted' && !order.clinicSampledAt,
      })
      if (plan.booking) todoItems.push(todoText('booking',
        `Patienten vill ha hjälp med tidbokning${noClinicLabel(order) ? ` hos ${noClinicLabel(order)}` : ''}${order.noClinic?.bookingWishes ? `. Önskemål: ${order.noClinic.bookingWishes}` : ''}. Boka tiden och ange den under Patient > Bokad tid, så får patienten ett mejl med klinik, adress, datum och tid.`,
        <Button variant="primary" icon="clock" onClick={() => setNvTab('patient')}>Ange bokad tid</Button>))
      if (plan.remiss) todoItems.push(todoText('remiss', `Skicka remissen i ${plan.remiss === 'both' ? 'Giddir och LabPortalen' : plan.remiss === 'giddir' ? 'Giddir' : 'LabPortalen'} och markera den i åtgärdskortet.`))
      if (plan.step === 'kit') {
        todoItems.push(todoText('kit', 'Skanna eller skriv in Provkit-ID i åtgärdskortet och utfärda fraktetiketten.'))
      } else if (plan.step === 'remiss') {
        // redan tillagd ovan
      } else if (plan.step === 'kitsent') {
        todoItems.push(todoText('kitsent', 'Provkitet är klart att skickas. Markera Provkit skickat när fraktetiketten är gjord.',
          <Button variant="primary" loading={statusLoading} onClick={() => handleStatusChange('fardighbehandlad')}>Provkit skickat</Button>))
      } else if (plan.step === 'wait') {
        const waitHd = hdStatus !== 'submitted'
        todoItems.push(todoText('wait',
          clinicTrack
            ? (waitHd
                ? (hdStatus === 'sent' ? 'Väntar på att patienten fyller i hälsodeklarationen och att kliniken registrerar provtagning.' : 'Hälsodeklarationen är inte skickad. Patienten behöver den, och kliniken registrerar provtagningen.')
                : 'Väntar på att kliniken registrerar provtagning. Efter det för du över hälsodeklarationen till Dr.Portal.')
            : waitHd
            ? (hdStatus === 'sent' ? 'Väntar på att patienten fyller i hälsodeklarationen och registrerar provtagning.' : 'Hälsodeklarationen är inte skickad. Patienten behöver den och registrera provtagning.')
            : 'Väntar på att patienten registrerar provtagning. Efter det för du över hälsodeklarationen till Dr.Portal.',
          <>
            {waitHd && hdStatus === 'none' && <Button variant="secondary" icon="file" onClick={() => setHdSendOpen(true)}>Skicka hälsodeklaration</Button>}
            {!clinicTrack && samplingStatus === 'none' && <Button variant="secondary" icon="clock" onClick={() => setSamplingSendOpen(true)}>Skicka förfrågan om provtagningstid</Button>}
          </>))
      } else if (plan.step === 'dr') {
        todoItems.push(todoText('dr', <>
          {clinicTrack
            ? `Provtagningen är registrerad på kliniken. Läs hälsodeklarationen, för över den till Dr.Portal och markera Dr.Portal i åtgärdskortet. Ordern markeras då också som färdigbehandlad, utan mejl till patienten.`
            : 'Provtagningen är rapporterad. Läs hälsodeklarationen, för över den till Dr.Portal och markera Dr.Portal i åtgärdskortet.'}
          {reportLangLabel(order.niptReportLang) && <> Språk på provsvaret: <strong style={{ color: 'var(--ink)' }}>{reportLangLabel(order.niptReportLang)}</strong>.</>}
        </>,
          <Button variant="primary" icon="eye" loading={hdRevealLoading} onClick={handleRevealHd}>Visa hälsodeklarationen</Button>))
      } else if (plan.step === 'res') {
        todoItems.push(todoText('res', 'Hälsodeklarationen är överförd. När provsvaret kommit från Life Genomics och du rapporterat det, bekräfta här.',
          <Button variant="primary" icon="sms" onClick={() => setNiptResultOpen(true)}>Markera provsvar rapporterat</Button>))
      } else {
        // Provsvar rapporterat: flera val som kan göras i valfri ordning. "Skicka till journal" (Vivi Care) läggs till här senare.
        const surveyDone = !!(niptSurveySentAt || niptSurveyShownAt)
        const choice = (key: string, text: string, btn: React.ReactNode) => (
          <div key={key} style={{ background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 10, padding: '10px 12px', display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center' }}>
            <div style={{ flex: '1 1 200px', minWidth: 0, fontSize: 13.5, lineHeight: 1.45, color: 'var(--ink-soft)' }}>{text}</div>
            {btn}
          </div>
        )
        todoItems.push(<div key="intro" style={{ fontSize: 13.5, lineHeight: 1.5, color: 'var(--ink-soft)' }}>Provsvaret är rapporterat. Välj vad som ska göras härnäst, i valfri ordning.</div>)
        todoItems.push(choice('svy', surveyDone ? 'Enkäten är skickad.' : 'Skicka enkäten till patienten.',
          surveyDone ? <Button variant="secondary" icon="check" disabled>Enkät skickad</Button> : <Button variant="primary" icon="mail" onClick={() => setNiptSurveyOpen(true)}>Skicka enkät</Button>))
        todoItems.push(choice('remiss', 'Behöver patienten en remiss, till exempel vid inkonklusivt eller högrisk? Skriv den här.',
          <Button variant="secondary" icon="file" onClick={() => setRemissSignal(n => n + 1)}>Skriv remiss</Button>))
        if (isNiptBrand && viviStatus?.enabled && viviStatus.canJournal) {
          todoItems.push(choice('vivi',
            order.viviHdSentAt ? `Hälsodeklarationen är journalförd i Vivi Care (${order.viviHdSentAt.slice(0, 10)}).` : 'Journalför hälsodeklarationen i Vivi Care med standardbedömning. Vid högrisk: skriv remissen först så följer den med.',
            order.viviHdSentAt
              ? <Button variant="secondary" icon="check" disabled>Journalförd</Button>
              : <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                  <Button variant="primary" icon="send" onClick={() => { setViviPreset('low'); setViviOpen(true) }}>Journalför (låg risk)</Button>
                  <Button variant="secondary" icon="send" onClick={() => { setViviPreset('high'); setViviOpen(true) }}>Journalför (hög risk)</Button>
                </div>))
        }
        todoItems.push(choice('close', 'Avsluta ärendet när allt är klart. Patientens länk spärras och tråden stängs.',
          <Button variant={surveyDone ? 'primary' : 'secondary'} icon="shield" onClick={startClose}>{journalBeforeClose ? 'Journalför och avsluta ärende' : 'Avsluta ärende'}</Button>))
      }
    }

    // Litet patientkort (utfällt som standard, går att fälla in) med kopiera-knappar
    const patientMini = (
      <NvSection title="Patient">
        <div style={{ display: 'flex', alignItems: 'center', gap: 2 }}>
          <button type="button" onClick={() => setNvPatOpen(o => !o)} aria-expanded={nvPatOpen}
            style={{ flex: 1, minWidth: 0, minHeight: 44, border: 'none', background: 'transparent', padding: 0, display: 'flex', alignItems: 'center', gap: 10, textAlign: 'left', font: 'inherit', cursor: 'pointer' }}>
            <span style={{ flex: 1, minWidth: 0 }}>
              <span style={{ display: 'block', fontSize: 15, fontWeight: 700, color: 'var(--ink)' }}>{displayName}</span>
              <span style={{ display: 'block', fontSize: 12.5, color: 'var(--ink-soft)' }}>Adress och kontaktuppgifter</span>
            </span>
            <span style={{ display: 'inline-flex', color: 'var(--teal-700)', transform: nvPatOpen ? 'rotate(180deg)' : 'none', transition: 'transform .15s' }}><Icon name="chevDown" size={20} /></span>
          </button>
          <CopyButton value={displayName} />
        </div>
        {nvPatOpen && (
          <div style={{ display: 'flex', flexDirection: 'column', gap: 10, paddingTop: 12, marginTop: 10, borderTop: '1px solid var(--line)' }}>
            {([['pin', order.customer.address], ['phone', order.customer.phone], ['mail', order.customer.email]] as const).map(([ic, v]) => v ? (
              <div key={ic} style={{ display: 'flex', alignItems: 'flex-start', gap: 8, fontSize: 13.5 }}>
                <span style={{ color: 'var(--ink-faint)', marginTop: 1 }}><Icon name={ic} size={15} /></span>
                <span style={{ flex: 1, minWidth: 0, wordBreak: 'break-word' }}>{v}</span>
                <CopyButton value={v} />
              </div>
            ) : null)}
            {isNiptOrder && (
              <div style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13.5 }}>
                <span>Vill veta fostrets kön:</span>
                <span style={{ fontWeight: 700, padding: '2px 10px', borderRadius: 999,
                  background: order.niptRevealSex === 'yes' ? 'var(--green-bg)' : order.niptRevealSex === 'no' ? 'var(--danger-bg)' : 'var(--surface-2)',
                  color: order.niptRevealSex === 'yes' ? 'var(--green-fg)' : order.niptRevealSex === 'no' ? 'var(--danger)' : 'var(--ink-faint)' }}>
                  {order.niptRevealSex === 'yes' ? 'Ja' : order.niptRevealSex === 'no' ? 'Nej' : '—'}
                </span>
              </div>
            )}
            {isNiptOrder && reportLangLabel(order.niptReportLang) && (
              <div style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13.5 }}>
                <span>Språk på provsvaret:</span>
                <span style={{ fontWeight: 700, padding: '2px 10px', borderRadius: 999, background: 'var(--surface-2)', color: 'var(--ink)' }}>
                  {reportLangLabel(order.niptReportLang)}
                </span>
              </div>
            )}
          </div>
        )}
      </NvSection>
    )

    // Åtgärdskort: ansvarig läkare, Provkit-ID och de fyra knapparna (Giddir, LabPortalen, PostNord, Dr.Portal)
    const actionCard = (
      <NvSection title="Åtgärder" tone="solid" mint flat={false}>
        <div className="order-panel-doc" style={{ marginBottom: 14 }}>
          <div style={lab}>Ansvarig läkare</div>
          <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
            {assignee && <Avatar name={assignee.name} size={32} />}
            {assignee
              ? <span title={userTitle(assignee)} style={{ fontSize: 14.5, fontWeight: 600 }}>{assignee.name}</span>
              : <span style={{ fontSize: 14, color: 'var(--ink-faint)' }}>Ej tilldelad</span>}
            <Menu align="left" trigger={<EditIconButton label="Ändra ansvarig läkare" />}>
              <MenuItem onClick={() => onAssign(order.id, null)}>Ej tilldelad</MenuItem>
              <MenuDivider />
              {users.filter(u => u.status === 'active').map(u => (
                <MenuItem key={u.id} icon={order.assignee === u.id ? 'check' : undefined} onClick={() => onAssign(order.id, u.id)}>{u.name}</MenuItem>
              ))}
            </Menu>
          </div>
        </div>
        <div style={{ marginBottom: 16 }}>
          <div style={{ ...lab, color: kitUrgent ? 'var(--danger)' : 'var(--teal-700)' }}>Provkit ID</div>
          {kitId && !kitIdEditing ? (
            <div style={{ display: 'flex', alignItems: 'center', gap: 2, flexWrap: 'wrap', minHeight: 32 }}>
              <span style={{ ...mono, fontSize: 15.5, letterSpacing: '.03em', marginRight: 4 }}>{kitId}</span>
              <CopyButton value={kitId} />
              <EditIconButton label="Ändra Provkit-ID" onClick={() => { setKitIdInput(kitId); setKitIdEditing(true) }} />
              {canNewKit && (
                <Button variant="secondary" size="sm" icon="package" style={{ marginLeft: 8 }}
                  onClick={() => { setKitNewId(''); setKitNewNote(''); setKitShipChoice(null); setKitNewOpen(true) }}>Nytt kit</Button>
              )}
            </div>
          ) : (
            <form onSubmit={e => { e.preventDefault(); handleSaveKitId() }} style={{ display: 'flex', alignItems: 'flex-start', gap: 8, flexWrap: 'wrap' }}>
              <KitIdInput value={kitIdInput} onChange={setKitIdInput} onScanned={code => { void handleSaveKitId(code) }} placeholder="Ange nummer" width={190} />
              <Button type="submit" variant="primary" size="sm" loading={kitIdSaving} disabled={!kitIdInput.trim() && !kitId}>Spara</Button>
              {kitIdEditing && <Button type="button" variant="ghost" size="sm" onClick={() => setKitIdEditing(false)}>Avbryt</Button>}
            </form>
          )}
          {kitUrgent && <div style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--danger)', marginTop: 4 }}>Saknas fast kitet är skickat eller provet lämnat. Fyll i nu.</div>}
          {kitMissing && !kitUrgent && <div style={{ fontSize: 12.5, color: 'var(--amber-fg)', marginTop: 4 }}>Provkit-ID saknas. Fyll i det innan du väljer Provkit skickat.</div>}
          {clinicTrack && !kitId && <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 4 }}>Sköterskan sätter Provkit-ID när provet tas. Fyll i det här om det krånglar i klinikportalen.</div>}
        </div>
        <div style={{ ...lab, marginTop: 4 }}>Handläggning</div>
        {statusTiles}
      </NvSection>
    )

    const mejlaMenu = (
      <Menu width={290} align="left" trigger={<Button variant="secondary" icon="mail" iconRight="chevDown">Mejla patient</Button>}>
        <MenuItem icon="send" onClick={() => setNiptSendOpen(true)}>{niptProcessSentAt ? 'Skicka ny NIPT-processlänk' : 'Skicka NIPT-processlänk'}</MenuItem>
        {!clinicTrack && <MenuItem icon="clock" onClick={() => setSamplingSendOpen(true)}>Skicka förfrågan om provtagningstid</MenuItem>}
        {(hdStatus === 'none' || hdStatus === 'sent') && (
          <MenuItem icon="file" onClick={() => setHdSendOpen(true)}>{hdStatus === 'sent' ? 'Skicka hälsodeklaration igen' : 'Skicka hälsodeklaration'}</MenuItem>
        )}
        <MenuDivider />
        <MenuItem icon="edit" onClick={() => {
          setEmailTemplate(EMAIL_TEMPLATES[EMAIL_TEMPLATES.length - 1]); setEmailSubject(''); setEmailBody(NIPT_EMAIL_SIGNATURE); setEmailOpen(true)
        }}>Eget meddelande</MenuItem>
      </Menu>
    )

    const toolBtn = (icon: IconName, label: string, onClick: () => void, danger?: boolean) => (
      <Button variant={danger ? 'danger' : 'secondary'} size="sm" icon={icon} onClick={onClick}>{label}</Button>
    )

    const tabContent: Record<NvTabKey, React.ReactNode> = {
      oversikt: (
        <div className="nv-cols">
          <div className="nv-stack">
            {bCancelled}{bGiddir}{bClosed}{bRefund}
            {todoItems.length > 0 && (
              <NvSection title="Att göra nu" tone="solid" mint flat={false}>
                <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>{todoItems}</div>
              </NvSection>
            )}
            {order.status === 'behandlas' && !order.giddir && orderOpen && statusMenu}
            {actionCard}
            {isNiptOrder && (
              <>
                <div className="nv-stack hide-desktop">{stepperCard}</div>
                {deliveryEl}
                <NvSection title="Processlänk" tone={niptProcessSentAt ? 'done' : 'todo'}>{rProc}</NvSection>
                {rHd}
                <NvSection title="Provtagning" tone={samplingStatus === 'submitted' ? 'done' : 'todo'}>{rSampling}</NvSection>
                <NvSection title="Provsvar" tone={niptResultDeliveredAt ? 'done' : (samplingStatus === 'submitted' ? 'now' : 'todo')}>{rResult}</NvSection>
                <NvSection title="Enkät" tone={niptSurveySentAt ? 'done' : (niptResultDeliveredAt ? 'now' : 'lock')}>{rSurvey}</NvSection>
                <NvSection title="Avsluta ärende" tone={niptClosedAt ? 'done' : 'todo'}>{rCase}</NvSection>
              </>
            )}
          </div>
          <div className="nv-side nv-stack hide-mobile">
            {patientMini}
            {stepperCard}
          </div>
        </div>
      ),
      kontakt: (
        <div className="nv-stack">
          <NvSection title="Kontakta patienten" flat={false}>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              {telPhone && !order.redacted && (
                <>
                  <Button variant="secondary" icon="phoneCall" onClick={() => setCallOpen(true)}>Ring upp</Button>
                  <Button variant="secondary" icon="sms" onClick={() => setSmsOpen(true)}>SMS</Button>
                </>
              )}
              {mejlaMenu}
            </div>
          </NvSection>
          {lMessages}
          <div ref={messagesBottomRef} style={{ scrollMarginBottom: 100 }} />
        </div>
      ),
      paket: (
        <div className="nv-stack">
          {pnApiEligible && pnState?.enabled ? lPostnord : (
            <NvSection title="Paketspårning" tone="todo" right={<span />}>
              <div style={{ fontSize: 13, color: 'var(--ink-soft)', lineHeight: 1.5 }}>
                Ingen försändelse att följa än. Utfärda fraktetikett under Översikt, så visas spårningen här.
              </div>
            </NvSection>
          )}
        </div>
      ),
      patient: (
        <div className="nv-stack">
          <NvSection title="Patientuppgifter">
            {rCust}
            {rPnr}
            {rFromOrder}
          </NvSection>
          {lClinics}
          {lOldKits}
        </div>
      ),
      order: (
        <div className="nv-stack">
          {lProducts}
          {lAnalyses}
          {rPay}
          <NvSection title="Återbetalning och verktyg" flat={false}>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              {!isProvitaliaBrand && toolBtn('refund', refundRemaining <= 0 ? 'Fullt återbetald' : 'Återbetala', openRefundModal, true)}
              {isNiptBrand && (pkgState?.eligible || pkgState?.pending) && toolBtn('package', 'Byt paket', () => setPkgOpen(true))}
              {toolBtn('external', 'Öppna i WooCommerce', () => window.open(`${SITE_BASE}/wp-admin/post.php?post=${order.id}&action=edit`, '_blank'))}
              {toolBtn('copy', 'Kopiera ordernr', () => { navigator.clipboard.writeText(orderNo(order)); flash('Ordernummer kopierat') })}
              {toolBtn('flag', flagOn ? 'Ta bort flagga' : 'Flagga order', () => { if (flagOn) handleFlag(false); else { setFlagNote(''); setFlagOpen(true) } })}
              {isNiptBrand && toolBtn('receipt', 'Öppna info-blankett (PDF)', handleOpenInfoBlankett)}
              {isNiptBrand && viviStatus?.enabled && viviStatus.canJournal && toolBtn('send', 'Skicka till Vivi Care', () => setViviOpen(true))}
              {!order.giddir && orderOpen && toolBtn('journal', 'Markera som flyttad till journal', () => setGiddirOpen(true))}
              {currentUser.role === 'agare' && toolBtn('trend', order.financeExcluded ? 'Räkna i ekonomin igen' : 'Räkna inte i ekonomin (test)', () => handleFinanceExclude(!order.financeExcluded))}
            </div>
            <div style={{ marginTop: 14, paddingTop: 12, borderTop: '1px solid var(--line)', fontSize: 12.5, color: 'var(--ink-faint)' }}>
              Något som saknas eller känns fel i nya vyn?{' '}
              <button type="button" onClick={() => onSetOldView(true)} style={{ background: 'none', border: 'none', padding: 0, color: 'var(--teal-700)', fontWeight: 600, cursor: 'pointer', font: 'inherit', textDecoration: 'underline' }}>Byt till gamla orderytan</button>
            </div>
          </NvSection>
          {rProv}
          {lNotes}
          {rHist}
        </div>
      ),
    }

    const nvPnrEl = order.giddir || pv?.patientDeletedAt ? (
      <span className="nv-mono" title="Personnummer raderat">Personnummer raderat</span>
    ) : pnr ? (
      <span style={{ display: 'inline-flex', alignItems: 'center', gap: 2 }}>
        <span className="nv-mono" title="Personnummer">{pnr}</span>
        <CopyButton value={pnr} size={13} />
      </span>
    ) : (
      <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6 }}>
        <span className="nv-mono" title="Personnummer">{order.pnrMasked || '—'}</span>
        {order.hasPnr && (
          <button type="button" onClick={revealPnr} disabled={pnrLoading} aria-label="Visa och dekryptera personnummer"
            style={{ background: 'var(--teal-50)', border: 'none', borderRadius: 8, color: 'var(--teal-700)', fontSize: 12, fontWeight: 600, cursor: 'pointer', padding: '3px 9px', display: 'inline-flex', alignItems: 'center', gap: 4 }}>
            {pnrLoading
              ? <><Icon name="loader" size={12} style={{ animation: 'spin .8s linear infinite' }} /> Dekrypterar…</>
              : <><Icon name="eye" size={13} /> Visa</>}
          </button>
        )}
      </span>
    )
    const nvStatusEl = <StatusChip status={order.status} closed={!!niptClosedAt} brand={order.brand} progress={{ hdStatus, samplingStatus, niptResultDeliveredAt }} provStage={provStageKey(pv)} />
    const nvPkgEl = pkgLabel ? <span style={{ fontSize: 13, fontWeight: 700, padding: '3px 11px', borderRadius: 999, background: 'var(--teal)', color: '#fff' }}>{pkgLabel}</span> : null
    const nvExtraEl = (
      <>
        {flagOn && (
          <span title={['Flaggad', flagBy ? `av ${flagBy}` : '', flagAtTs ? fmtDateTime(flagAtTs) : ''].filter(Boolean).join(' ')}
            style={{ display: 'inline-flex', alignItems: 'center', gap: 5, fontSize: 12, fontWeight: 600, padding: '3px 10px', borderRadius: 999, background: 'var(--danger-bg)', color: 'var(--danger)' }}>
            <Icon name="flag" size={12} /> Flaggad{flagNoteTxt ? `: ${flagNoteTxt}` : ''}
          </span>
        )}
        {order.giddir && (
          <span style={{ display: 'inline-flex', alignItems: 'center', gap: 5, fontSize: 12, fontWeight: 600, padding: '3px 10px', borderRadius: 999, background: 'var(--green-bg)', color: 'var(--green-fg)' }}>
            <Icon name="journal" size={12} /> I Giddir
          </span>
        )}
      </>
    )
    const nvChipsEl = <>{nvStatusEl}{nvPkgEl}{nvExtraEl}</>

    return (
      <div className="nv-root" style={{ animation: 'fadeUp .3s ease' }}>
        <header className="nv-header">
          <div className="nv-header-row">
            <button type="button" className="nv-iconbtn" aria-label="Tillbaka till beställningar" onClick={onBack}><Icon name="arrowLeft" size={20} /></button>
            <div className="nv-title">
              <div className="nv-name"><span style={{ overflow: 'hidden', textOverflow: 'ellipsis' }}>{displayName}</span><CopyButton value={displayName} size={14} /></div>
              <div className="nv-sub hide-mobile">
                <span className="nv-mono">{orderNo(order)}</span>
                {nvPnrEl}
              </div>
            </div>
            <div className="nv-actions hide-desktop">
              <span style={{ display: 'inline-flex' }}>{bell}</span>
              <button type="button" className="nv-iconbtn" aria-label="Öppna huvudmenyn" onClick={() => setNvMenu(true)}><Icon name="menu" size={22} /></button>
            </div>
          </div>
          <div className="nv-chips hide-mobile">
            {nvChipsEl}
            <span style={{ fontSize: 12, color: 'var(--ink-faint)' }}>Skapad {fmtDateTime(order.created)}</span>
          </div>
          <div className="nv-mob hide-desktop">
            {nvHeadOpen && (
              <div className="nv-idcard">
                <div className="nv-idrow">
                  <span className="nv-mono">{orderNo(order)}</span>
                  {nvPnrEl}
                </div>
                <div className="nv-idchips">{nvPkgEl}{nvStatusEl}{nvExtraEl}</div>
              </div>
            )}
            <button type="button" className="nv-fold" aria-expanded={nvHeadOpen} aria-label={nvHeadOpen ? 'Fäll in detaljer' : 'Visa detaljer'} onClick={() => setNvHeadOpen(o => !o)}>
              <Icon name="chevDown" size={18} style={{ transform: nvHeadOpen ? 'rotate(180deg)' : 'none', transition: 'transform .2s' }} />
            </button>
          </div>
          <NvTabBar tabs={nvTabs} active={nvTab} onChange={setNvTab} where="top" />
        </header>

        {order.unseenEventTypes.length > 0 && (
          <div style={{ display: 'flex', alignItems: 'center', gap: 9, flexWrap: 'wrap', padding: '10px 14px', borderRadius: 11, marginBottom: 14, background: 'var(--teal-50)', border: '1px solid var(--teal-100)', fontSize: 13, fontWeight: 600, color: 'var(--teal-700)' }}>
            <Icon name="info" size={15} />
            Ny aktivitet: {order.unseenEventTypes.map(t => EVENT_TYPE_LABELS[t]).join(', ')}
          </div>
        )}

        <div className="nv-content">{tabContent[nvTab]}</div>

        <NvTabBar tabs={nvTabs} active={nvTab} onChange={setNvTab} where="bottom" />
        <NvDrawer open={nvMenu} onClose={() => setNvMenu(false)}>{mobileMenu}</NvDrawer>
        {tailEl}
      </div>
    )
  }

  return (
    <div style={{ animation: 'fadeUp .3s ease' }}>
      {/* Tillbaka */}
      <button
        className="hide-mobile"
        onClick={onBack}
        style={{
          display: 'flex', alignItems: 'center', gap: 7,
          background: 'none', border: 'none', cursor: 'pointer',
          fontSize: 13.5, fontWeight: 600, color: 'var(--ink-soft)',
          marginBottom: 20, padding: 0,
        }}
      >
        <Icon name="arrowLeft" size={16} /> Alla beställningar
      </button>
      {isNiptBrand && (
        <div style={{ marginBottom: 14, fontSize: 12.5, color: 'var(--ink-faint)' }}>
          Du ser den gamla orderytan.{' '}
          <button type="button" onClick={() => onSetOldView(false)} style={{ background: 'none', border: 'none', padding: 0, color: 'var(--teal-700)', fontWeight: 600, cursor: 'pointer', font: 'inherit', textDecoration: 'underline' }}>Prova nya arbetsvyn</button>
        </div>
      )}

      {/* Ny aktivitet */}
      {order.unseenEventTypes.length > 0 && (
        <div style={{
          display: 'flex', alignItems: 'center', gap: 9, flexWrap: 'wrap',
          padding: '10px 14px', borderRadius: 11, marginBottom: 16,
          background: 'var(--teal-50)', border: '1px solid var(--teal-100)',
          fontSize: 13, fontWeight: 600, color: 'var(--teal-700)',
        }}>
          <Icon name="info" size={15} />
          Ny aktivitet: {order.unseenEventTypes.map(t => EVENT_TYPE_LABELS[t]).join(', ')}
        </div>
      )}

      {/* Header */}
      <div style={{
        display: 'flex', alignItems: 'flex-start', flexWrap: 'wrap', gap: 16,
        marginBottom: 24, justifyContent: 'space-between',
      }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 16, flexWrap: 'wrap' }}>
          <Avatar name={displayName} size={52} />
          <div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
              <h1 style={{ fontSize: 22 }}>{displayName}</h1>
              <span style={{
                fontFamily: 'var(--font-mono)', fontSize: 12.5, fontWeight: 600,
                padding: '3px 10px', borderRadius: 999,
                background: 'var(--surface-2)', color: 'var(--ink-soft)',
              }}>{orderNo(order)}</span>
              {pkgLabel && (
                <span style={{
                  fontSize: 14, fontWeight: 700, letterSpacing: '.01em',
                  padding: '4px 13px', borderRadius: 999,
                  background: 'var(--teal)', color: '#fff',
                }}>{pkgLabel}</span>
              )}
              <StatusChip status={order.status} closed={!!niptClosedAt} brand={order.brand} progress={{ hdStatus, samplingStatus, niptResultDeliveredAt }} provStage={provStageKey(pv)} />
              {flagOn && (
                <span
                  title={['Flaggad', flagBy ? `av ${flagBy}` : '', flagAtTs ? fmtDateTime(flagAtTs) : ''].filter(Boolean).join(' ')}
                  style={{
                    display: 'inline-flex', alignItems: 'center', gap: 5,
                    fontSize: 12, fontWeight: 600, padding: '3px 10px', borderRadius: 999,
                    background: 'var(--danger-bg)', color: 'var(--danger)',
                  }}
                >
                  <Icon name="flag" size={12} /> Flaggad{flagNoteTxt ? `: ${flagNoteTxt}` : ''}
                </span>
              )}
              {order.giddir && (
                <span style={{
                  display: 'inline-flex', alignItems: 'center', gap: 5,
                  fontSize: 12, fontWeight: 600, padding: '3px 10px', borderRadius: 999,
                  background: 'var(--green-bg)', color: 'var(--green-fg)',
                }}>
                  <Icon name="journal" size={12} /> I Giddir
                </span>
              )}
            </div>
            <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 4 }}>
              Skapad {fmtDateTime(order.created)}
            </div>
          </div>
        </div>

      </div>

      {/* Åtgärdskort: ansvarig läkare, Provkit-ID, knappar och statusbrickor samlade i ett kort */}
      {(() => {
        // niptonline: betald order som inte är avslutad men saknar Provkit-ID. Rött om kitet redan är skickat / prov lämnat.
        const kitMissing = isNiptBrand && !kitId && order.payment.status === 'betald' && !isClinicTrack(order)
          && (order.status === 'behandlas' || order.status === 'fardighbehandlad') && !order.giddir && !niptClosedAt
        const kitUrgent  = kitMissing && (order.status === 'fardighbehandlad' || samplingStatus === 'submitted')
        const canNewKit  = isNiptBrand && !!kitId && !niptClosedAt && !niptResultDeliveredAt
        // Meddelanden från patienten sedan personalens senaste svar
        let unanswered = 0
        for (let i = messages.length - 1; i >= 0 && messages[i].sender === 'patient'; i--) unanswered++
        const messagesClosed = messagesStatus === 'closed'
        const jumpToMessages = () => messagesAnchorRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })
        const lab: React.CSSProperties = { fontSize: 11, fontWeight: 700, letterSpacing: '.04em', textTransform: 'uppercase', color: 'var(--ink-faint)', marginBottom: 2 }
        return (
          <Card padding={0} style={{ marginBottom: 24, ...(kitUrgent ? { border: '1.5px solid var(--danger)' } : {}) }}>
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: '14px 28px', alignItems: 'center', justifyContent: 'space-between', padding: '16px 20px 14px' }}>
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: '14px 36px', alignItems: 'center', minWidth: 0 }}>
                {/* Ansvarig läkare */}
                <div className="order-panel-doc" style={{ display: 'flex', alignItems: 'center', gap: 10, minWidth: 0 }}>
                  {assignee && <Avatar name={assignee.name} size={34} />}
                  <div style={{ lineHeight: 1.25, minWidth: 0 }}>
                    <div style={lab}>Ansvarig läkare</div>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 2 }}>
                      {assignee
                        ? <span title={userTitle(assignee)} style={{ fontSize: 14.5, fontWeight: 600 }}>{assignee.name}</span>
                        : <span style={{ fontSize: 14, color: 'var(--ink-faint)' }}>Ej tilldelad</span>}
                      <Menu align="left" trigger={<EditIconButton label="Ändra ansvarig läkare" />}>
                        <MenuItem onClick={() => onAssign(order.id, null)}>Ej tilldelad</MenuItem>
                        <MenuDivider />
                        {users.filter(u => u.status === 'active').map(u => (
                          <MenuItem key={u.id} icon={order.assignee === u.id ? 'check' : undefined} onClick={() => onAssign(order.id, u.id)}>
                            {u.name}
                          </MenuItem>
                        ))}
                      </Menu>
                    </div>
                  </div>
                  {isNiptOrder && (
                    <span className="hide-desktop" style={{ marginLeft: 'auto', display: 'inline-flex' }}>
                      <MessageJumpButton count={unanswered} closed={messagesClosed} onClick={jumpToMessages} />
                    </span>
                  )}
                </div>

                {/* Provkit-ID – numret på kitet som skickats hem till patienten (identifierar patienten hos labbet) */}
                {isNiptOrder && (
                  <div style={{ minWidth: 0 }}>
                    <div style={{ ...lab, color: kitUrgent ? 'var(--danger)' : 'var(--ink-faint)' }}>Provkit ID</div>
                    {kitId && !kitIdEditing ? (
                      <div style={{ display: 'flex', alignItems: 'center', gap: 2, minHeight: 28 }}>
                        <span style={{ fontFamily: 'var(--font-mono)', fontSize: 15, fontWeight: 600, letterSpacing: '.03em', marginRight: 4 }}>{kitId}</span>
                        <CopyButton value={kitId} />
                        <EditIconButton label="Ändra Provkit-ID" onClick={() => { setKitIdInput(kitId); setKitIdEditing(true) }} />
                      </div>
                    ) : (
                      <form
                        onSubmit={e => { e.preventDefault(); handleSaveKitId() }}
                        style={{ display: 'flex', alignItems: 'flex-start', gap: 8 }}
                      >
                        <KitIdInput value={kitIdInput} onChange={setKitIdInput} onScanned={code => { void handleSaveKitId(code) }} placeholder="Ange nummer" width={190} />
                        <Button type="submit" variant="primary" size="sm" loading={kitIdSaving} disabled={!kitIdInput.trim() && !kitId}>
                          Spara
                        </Button>
                        {kitIdEditing && (
                          <Button type="button" variant="ghost" size="sm" onClick={() => setKitIdEditing(false)}>Avbryt</Button>
                        )}
                      </form>
                    )}
                    {kitUrgent && (
                      <div style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--danger)', marginTop: 4 }}>
                        Saknas fast kitet är skickat eller provet lämnat. Fyll i nu.
                      </div>
                    )}
                    {kitMissing && !kitUrgent && (
                      <div style={{ fontSize: 12.5, color: 'var(--amber-fg)', marginTop: 4 }}>
                        Fyll i Provkit-ID innan provkitet skickas.
                      </div>
                    )}
                  </div>
                )}
              </div>

              {/* Knappar */}
              <div className="order-panel-actions" style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
                {isNiptBrand ? (
                  <Menu
                    width={290}
                    align="left"
                    trigger={
                      <Button variant="secondary" icon="mail" iconRight="chevDown">
                        <span>Mejla<span className="hide-mobile"> patient</span></span>
                      </Button>
                    }
                  >
                    <MenuItem icon="send" onClick={() => setNiptSendOpen(true)}>
                      {niptProcessSentAt ? 'Skicka ny NIPT-processlänk' : 'Skicka NIPT-processlänk'}
                    </MenuItem>
                    <MenuItem icon="clock" onClick={() => setSamplingSendOpen(true)}>
                      Skicka förfrågan om provtagningstid
                    </MenuItem>
                    {isNiptOrder && (hdStatus === 'none' || hdStatus === 'sent') && (
                      <MenuItem icon="file" onClick={() => setHdSendOpen(true)}>
                        {hdStatus === 'sent' ? 'Skicka hälsodeklaration igen' : 'Skicka hälsodeklaration'}
                      </MenuItem>
                    )}
                    <MenuDivider />
                    <MenuItem icon="edit" onClick={() => {
                      setEmailTemplate(EMAIL_TEMPLATES[EMAIL_TEMPLATES.length - 1])
                      setEmailSubject('')
                      setEmailBody(NIPT_EMAIL_SIGNATURE)
                      setEmailOpen(true)
                    }}>
                      Eget meddelande
                    </MenuItem>
                  </Menu>
                ) : isProvitaliaBrand ? null : (
                  <Button variant="secondary" icon="mail" onClick={() => setEmailOpen(true)}>
                    Mejla kund
                  </Button>
                )}

                {isNiptOrder && (
                  <MessageJumpButton className="hide-mobile" count={unanswered} closed={messagesClosed} onClick={jumpToMessages} />
                )}

                {!isProvitaliaBrand && <Menu trigger={
                  <Button variant="primary" iconRight="chevDown" loading={statusLoading}>
                    Ändra status
                  </Button>
                }>
                  {(['behandlas', 'fardighbehandlad'] as OrderStatus[]).map(s => (
                    <MenuItem
                      key={s}
                      icon={order.status === s ? 'check' : undefined}
                      onClick={() => handleStatusChange(s)}
                    >
                      {statusLabel(s, order.brand, STATUSES[s].label, isClinicTrack(order))}
                    </MenuItem>
                  ))}
                  <MenuDivider />
                  {isNiptBrand && (pkgState?.eligible || pkgState?.pending) && (
                    <MenuItem icon="package" onClick={() => setPkgOpen(true)}>Byt paket</MenuItem>
                  )}
                  <MenuItem icon="refund" danger onClick={openRefundModal} disabled={refundRemaining <= 0}>
                    {refundRemaining <= 0 ? 'Fullt återbetald' : 'Återbetala'}
                  </MenuItem>
                </Menu>}

                <Menu
                  trigger={
                    <button className="dots-btn" aria-label="Fler åtgärder" style={{
                      width: 42, height: 42, borderRadius: 'var(--r-btn)',
                      background: 'var(--surface)', border: '1.5px solid var(--line)',
                      display: 'flex', alignItems: 'center', justifyContent: 'center',
                      cursor: 'pointer', color: 'var(--ink-soft)',
                    }}>
                      <Icon name="dots" size={18} />
                    </button>
                  }
                >
                  {isNiptBrand && !order.redacted && telPhone && (
                    <>
                      <MenuItem icon="phoneCall" onClick={() => setCallOpen(true)}>
                        Ring upp patient
                      </MenuItem>
                      <MenuItem icon="sms" onClick={() => setSmsOpen(true)}>
                        Skicka SMS
                      </MenuItem>
                      <MenuDivider />
                    </>
                  )}
                  {canNewKit && (
                    <MenuItem icon="package" onClick={() => { setKitNewId(''); setKitNewNote(''); setKitNewOpen(true) }}>
                      Nytt kit (patienten får nytt Provkit-ID)
                    </MenuItem>
                  )}
                  {isNiptBrand && (
                    <MenuItem icon="receipt" onClick={handleOpenInfoBlankett}>
                      Öppna info-blankett (PDF)
                    </MenuItem>
                  )}
                  {isNiptBrand && viviStatus?.enabled && viviStatus.canJournal && (
                    <MenuItem icon="send" onClick={() => setViviOpen(true)}>
                      Skicka till Vivi Care
                    </MenuItem>
                  )}
                  {!isProvitaliaBrand && !order.giddir && order.status !== 'aterbetald' && order.status !== 'avbruten' && (
                    <MenuItem icon="journal" onClick={() => setGiddirOpen(true)}>
                      Markera som flyttad till journal
                    </MenuItem>
                  )}
                  {isNiptOrder && !isNiptBrand && !isProvitaliaBrand && (
                    <MenuItem icon="clock" onClick={() => setSamplingSendOpen(true)}>
                      Skicka provtagningstid-förfrågan
                    </MenuItem>
                  )}
                  <MenuItem icon="external" onClick={() => window.open(`${SITE_BASE}/wp-admin/post.php?post=${order.id}&action=edit`, '_blank')}>
                    Öppna i WooCommerce
                  </MenuItem>
                  <MenuItem icon="copy" onClick={() => { navigator.clipboard.writeText(orderNo(order)); flash('Ordernummer kopierat') }}>
                    Kopiera ordernr
                  </MenuItem>
                  <MenuItem icon="flag" onClick={() => { if (flagOn) handleFlag(false); else { setFlagNote(''); setFlagOpen(true) } }}>
                    {flagOn ? 'Ta bort flagga' : 'Flagga order'}
                  </MenuItem>
                  {currentUser.role === 'agare' && (
                    <MenuItem icon="trend" onClick={() => handleFinanceExclude(!order.financeExcluded)}>
                      {order.financeExcluded ? 'Räkna i ekonomin igen' : 'Räkna inte i ekonomin (test)'}
                    </MenuItem>
                  )}
                </Menu>
              </div>
            </div>

            {statusTiles}
          </Card>
        )
      })()}

      {bRefund}
      {bCancelled}
      {bGiddir}
      {bClosed}
      {stepperCard}
      {/* Provitalia-ärendet: steg och notis till Provitalia */}
      {isProvitaliaBrand && pv && (
        <ProvitaliaCard pv={pv} orderId={order.id} createdAt={order.created} remissAt={remissAt} remissBy={remissBy} lpAt={lpAt} lpBy={lpBy} doneAt={doneAt} doneBy={doneBy}
          resending={pvResending} onResend={handleResendPartnerEvent} uploading={pvUploading} onUpload={f => { void handleUploadResult(f) }}
          onPickCorrection={setPvCorrFile} onDecline={() => setPvDeclineOpen(true)}
          onDelete={setPvConfirm} flash={flash}
          isOwner={currentUser.role === 'agare'} restoring={pvRestoring}
          onCancel={() => { setPvCancelReason(''); setPvCancelOpen(true) }} onRestore={handleRestoreOrder} onDestroy={() => { setPvDestroyText(''); setPvDestroyOpen(true) }} />
      )}

      {/* Tvåkolumns-layout */}
      <div className="detail-grid">
        {/* Vänsterkolumn */}
        <div style={{ display: 'flex', flexDirection: 'column', gap: 20 }}>
          {lProducts}
          {lAnalyses}
          {lMessages}
          {/* Närmaste provtagningsställen (niptonline), samma uppgifter som patienten ser */}
          {lPostnord}

          {lClinics}

          {lOldKits}

          {lNotes}
        </div>

        {/* Högerkolumn (sidebar) */}
        <div className="detail-grid-sidebar" style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
          {/* Kunduppgifter */}
          <Card>
            <h2 style={{ marginBottom: 14 }}>Kunduppgifter</h2>
            {rCust}

            {rPnr}

            {rFromOrder}
            {rProc}
            {rSampling}
            {rResult}
            {rSurvey}
            {rCase}
          </Card>

          {rHd}

          {rPay}

          {rProv}
          {rHist}
        </div>
      </div>

      {deliveryEl}

      {tailEl}
    </div>
  )
}

// Adressetikett att klistra på paketet. Skrivs ut på stående A4 med etiketten längst
// upp i vänstra hörnet. Storlek 5x8 cm (80x50 mm, liggande) – ändra LABEL_W/LABEL_H
// för annat format.
const LABEL_W = '80mm'
const LABEL_H = '50mm'

function printShippingLabel(name: string, address: string) {
  const esc = (t: string) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
  // Adressen kommer som "gata, postnr ort[, land]" – en rad per del.
  const lines = address.split(',').map(l => l.trim()).filter(Boolean)
  const html = `<!DOCTYPE html><html lang="sv"><head><meta charset="UTF-8"><title>Etikett</title><style>
* { box-sizing: border-box; }
@page { size: A4 portrait; margin: 0; }
html, body { margin: 0; padding: 0; font-family: -apple-system, 'Helvetica Neue', Arial, sans-serif; color: #000; }
.label { position: absolute; top: 10mm; left: 10mm; width: ${LABEL_W}; height: ${LABEL_H}; padding: 3mm 3.5mm; overflow-wrap: anywhere; border: 0.3mm solid #999; display: flex; flex-direction: column; justify-content: center; }
.name { font-size: 24pt; font-weight: 700; line-height: 1.12; margin-bottom: 2mm; }
.addr { font-size: 19pt; line-height: 1.2; }
@media screen { body { background: #eee; } .label { background: #fff; } }
@media print { html, body { width: 210mm; height: 297mm; } }
</style></head><body>
<div class="label">
  <div class="name">${esc(name)}</div>
  <div class="addr">${lines.map(esc).join('<br>')}</div>
</div>
<script>
// Fyll etiketten: börja stort och krymp texten tills den ryms utan att gå utanför ramen.
(function () {
  var label = document.querySelector('.label');
  var name = document.querySelector('.name');
  var addr = document.querySelector('.addr');
  var n = 24, a = 19;
  function fits() { return label.scrollHeight <= label.clientHeight && label.scrollWidth <= label.clientWidth; }
  while (!fits() && n > 6) {
    n -= 0.5; a -= 0.4;
    name.style.fontSize = n + 'pt';
    addr.style.fontSize = a + 'pt';
  }
})();
</script>
</body></html>`

  const win = window.open('', '_blank')
  if (!win) return
  win.document.write(html)
  win.document.close()
  win.focus()
  setTimeout(() => win.print(), 300)
}

const NIPT_EMAIL_SIGNATURE = '\n\nMed vänliga hälsningar,\nNiptonline.se'

// Samma fil och samma URL som patienten ser (niptonline.se), oberoende av SITE_BASE.
const INFO_BLANKETT_URL = 'https://niptonline.se/wp-content/uploads/2026/10/Information-till-provtagare-niptonline.pdf?v=20261125'

/** Graviditetsvecka bredvid beräknat förlossningsdatum i hälsodeklarationsvyn (bara för personalen, följer inte med till
 *  Doctors Portal eller kopieringstexten). Nya deklarationer: grön bock + veckan datumet ger den dag patienten skickade in
 *  (patienten har klickat Ja på "Stämmer det?", servern kräver det). Äldre: veckan patienten själv angav (ga_weeks/ga_days). */
function HdGaBadge({ answers, submittedAt }: { answers: Record<string, string>; submittedAt?: string }) {
  const pill = (bg: string, fg: string): React.CSSProperties => ({
    display: 'inline-flex', alignItems: 'center', gap: 4, fontSize: 12.5, fontWeight: 700,
    padding: '2px 9px', borderRadius: 999, background: bg, color: fg, whiteSpace: 'nowrap',
  })
  if (answers.edd_confirmed === 'ja' && answers.edd && submittedAt) {
    const day = submittedAt.slice(0, 10)
    const diff = Math.round((Date.parse(answers.edd + 'T00:00:00Z') - Date.parse(day + 'T00:00:00Z')) / 86400000)
    const ga = 280 - diff
    if (Number.isFinite(ga)) {
      return (
        <span style={pill('var(--green-bg)', 'var(--green-fg)')}
          title={`Patienten klickade Ja på att veckan stämmer (vecka ${Math.floor(ga / 7)}+${ga % 7} den ${day})`}>
          <Icon name="check" size={13} /> Vecka {Math.floor(ga / 7)}+{ga % 7}
        </span>
      )
    }
  }
  if (answers.ga_weeks !== undefined && answers.ga_weeks !== '') {
    return (
      <span style={pill('var(--slate-bg)', 'var(--slate-fg)')} title="Äldre hälsodeklaration: patienten skrev veckan själv, ingen bekräftelse">
        Angav vecka {answers.ga_weeks}+{answers.ga_days ?? 0}
      </span>
    )
  }
  return null
}

const HD_YESNO_LABELS: Record<string, string> = { ja: 'Ja', nej: 'Nej', vet_ej: 'Vet ej' }

function formatHdValue(field: any, raw: string | undefined): string {
  if (raw === undefined || raw === '') return '—'
  if (field.type === 'yesno') return HD_YESNO_LABELS[raw] ?? raw
  return raw
}

function formatHdAnswersText(schema: Record<string, any>, answers: Record<string, string>): string {
  const lines: string[] = []
  Object.values(schema).forEach((section: any) => {
    lines.push(section.title.toUpperCase())
    section.fields.forEach((f: any) => {
      lines.push(`${f.label}: ${formatHdValue(f, answers[f.key])}`)
      if (f.type === 'yesno' && f.yes_followup && answers[f.yes_followup.key]) {
        lines.push(`  ${f.yes_followup.label}: ${answers[f.yes_followup.key]}`)
      }
      if (f.type === 'radio' && f.value_followup && answers[f.value_followup.key]) {
        lines.push(`  ${f.value_followup.label}: ${answers[f.value_followup.key]}`)
      }
      if (f.type === 'yesno' && answers[f.key + '_info']) {
        lines.push(`  Mer info: ${answers[f.key + '_info']}`)
      }
    })
    lines.push('')
  })
  return lines.join('\n').trim()
}

const EV_LABEL: Record<string, string> = {
  referral_sent: 'Notis till Provitalia: remiss skickad',
  result_ready:  'Notis till Provitalia: provsvar klart',
  result_corrected: 'Notis till Provitalia: rättat provsvar klart',
  correction_declined: 'Notis till Provitalia: begäran om rättelse avslagen',
}

/** Provitalia-ärendets steg: remiss, provsvar (PDF), kvittens från Provitalia och radering. */
function ProvitaliaCard({ pv, orderId, createdAt, remissAt, remissBy, lpAt, lpBy, doneAt, doneBy, resending, onResend, uploading, onUpload, onPickCorrection, onDecline, onDelete, flash, isOwner, restoring, onCancel, onRestore, onDestroy }: {
  pv: ProvitaliaInfo; orderId: number; createdAt: string; remissAt: string | null; remissBy: string | null
  lpAt: string | null; lpBy: string | null; doneAt: string | null; doneBy: string | null
  resending: boolean; onResend: (eventId: string) => void
  uploading: boolean; onUpload: (file: File) => void; onDelete: (what: 'patient' | 'pdf') => void
  onPickCorrection: (file: File) => void; onDecline: () => void
  flash: (m: string) => void
  isOwner: boolean; restoring: boolean; onCancel: () => void; onRestore: () => void; onDestroy: () => void
}) {
  const fileRef = useRef<HTMLInputElement>(null)
  const corrRef = useRef<HTMLInputElement>(null)
  const r = pv.result
  const corr = pv.correction ?? null
  const corrOpen = corr?.state === 'open'
  const ackedAt = r?.ackedAt ?? null

  const step = (done: boolean, title: string, sub?: React.ReactNode, right?: React.ReactNode, warn?: boolean) => (
    <div style={{ display: 'flex', alignItems: 'flex-start', flexWrap: 'wrap', gap: 12, padding: '10px 0' }}>
      <div style={{
        width: 22, height: 22, borderRadius: '50%', flexShrink: 0, marginTop: 1,
        display: 'flex', alignItems: 'center', justifyContent: 'center',
        background: done ? 'var(--green-bg)' : warn ? 'var(--amber-bg)' : 'var(--surface-2)',
        color: done ? 'var(--green-fg)' : warn ? 'var(--amber-fg)' : 'var(--ink-faint)',
        border: '1.5px solid ' + (done ? 'var(--green-fg)' : warn ? 'var(--amber-fg)' : 'var(--line)'),
      }}>
        {done ? <Icon name="check" size={12} /> : warn ? <Icon name="alert" size={12} /> : null}
      </div>
      {/* Basis 200 px: på smal skärm får texten aldrig pressas ihop av knappen, knappen hamnar i stället under texten. */}
      <div style={{ flex: '1 1 200px', minWidth: 0 }}>
        <div style={{ fontSize: 14, fontWeight: 600, color: done || warn ? 'var(--ink)' : 'var(--ink-soft)' }}>{title}</div>
        {sub && <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 2, lineHeight: 1.5 }}>{sub}</div>}
      </div>
      {right && <div style={{ display: 'flex', gap: 8, flexShrink: 0, flexWrap: 'wrap', justifyContent: 'flex-end', marginLeft: 34 }}>{right}</div>}
    </div>
  )

  // Webhook-raden för en händelse (referral_sent / result_ready)
  const eventStep = (name: string) => {
    const ev: PartnerEvent | undefined = [...pv.events].reverse().find(e => e.event === name)
    if (!ev) return null
    const text = ev.status === 'delivered' ? `Levererad ${fmtDateTime(ev.deliveredAt ?? '')}`
      : ev.status === 'waiting' ? 'Väntar: webhook-adress eller hemlighet är inte inlagd (Inställningar, Partner-API). Skickas automatiskt när den är inlagd.'
      : ev.status === 'pending' ? `Kom inte fram (${ev.lastError || 'fel'}). Försök ${ev.attempts} av 7 gjorda, nytt försök görs automatiskt.`
      : `Kom inte fram efter ${ev.attempts} försök (${ev.lastError || 'fel'}). Kontrollera med Provitalia och skicka igen.`
    const bad = ev.status === 'pending' || ev.status === 'failed' || ev.status === 'waiting'
    return step(ev.status === 'delivered', EV_LABEL[name] ?? name, text,
      ev.status === 'pending' || ev.status === 'failed'
        ? <Button variant="secondary" size="sm" loading={resending} onClick={() => onResend(ev.id)}>Skicka igen</Button> : undefined, bad)
  }

  const kb = (n: number) => n >= 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} kB`
  const pdfThere = !!r && !r.purgedAt
  const canReplace = !!r && !ackedAt && !pv.patientDeletedAt
  // Efter Provitalias kvittens: bara som rättelse, och bara om ägaren slagit på rättelser (Inställningar, Partner-API).
  const canCorrect = !!r && !!ackedAt && !pv.patientDeletedAt && !!pv.correctionsEnabled

  return (
    <Card style={{ marginBottom: 20 }}>
      <div style={{ display: 'flex', alignItems: 'baseline', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginBottom: 6 }}>
        <h2>Provitalia-ärende</h2>
        <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', display: 'flex', gap: 14, flexWrap: 'wrap' }}>
          <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, whiteSpace: 'nowrap' }}>Order-id hos Provitalia: <span className="mono" style={{ color: 'var(--ink-soft)' }}>{pv.partnerOrderId}</span>
            <CopyButton value={pv.partnerOrderId} /></span>
          <span>Paket: <span className="mono" style={{ color: 'var(--ink-soft)' }}>{pv.packageKey}</span></span>
        </div>
      </div>

      {r?.noAckWarning && (
        <div style={{ display: 'flex', gap: 10, alignItems: 'flex-start', padding: '10px 14px', borderRadius: 10, marginBottom: 6, background: 'var(--amber-bg)', color: 'var(--amber-fg)', fontSize: 13, lineHeight: 1.5 }}>
          <Icon name="alert" size={16} style={{ flexShrink: 0, marginTop: 1 }} />
          <span>Provsvaret laddades upp {fmtDateTime(r.uploadedAt ?? '')} men Provitalia har inte kvitterat att de hämtat det. Kontrollera med Provitalia. Inget raderas automatiskt.</span>
        </div>
      )}

      {pv.cancelled && (
        <div style={{ padding: '12px 14px', borderRadius: 10, marginBottom: 8, background: 'var(--red-bg)', color: 'var(--red-fg)', fontSize: 13, lineHeight: 1.5 }}>
          <div style={{ display: 'flex', gap: 10, alignItems: 'flex-start' }}>
            <Icon name="x" size={16} style={{ flexShrink: 0, marginTop: 1 }} />
            <div style={{ minWidth: 0, flex: 1 }}>
              <strong>Ordern är avbruten.</strong>{' '}
              {pv.cancel
                ? <>{pv.cancel.reasonLabel ?? 'Ingen anledning angiven'} · {fmtDateTime(pv.cancel.cancelledAt)}{pv.cancel.cancelledBy ? ` av ${pv.cancel.cancelledBy}` : ''}.</>
                : <>Den avbröts utanför portalen.</>}
              {' '}Provitalia ser status <span className="mono">cancelled</span> när de frågar om ordern. Ingen fakturering. Patienten kontaktas inte från oss.
              {pv.remissSent && <div style={{ marginTop: 6, fontWeight: 600 }}>Remissen var redan skickad. Dra tillbaka den i Giddir och LabPortalen om provet inte ska tas.</div>}
              {pv.canDestroy && <div style={{ marginTop: 6 }}>Ordern behöver inte sparas hos oss. Du kan radera den helt eller radera bara patientuppgifter och PDF nedan.</div>}
              {!pv.canDestroy && pv.destroyBlocked && isOwner && <div style={{ marginTop: 6 }}>Kan inte raderas helt: {pv.destroyBlocked}</div>}
            </div>
          </div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 10, marginLeft: 26 }}>
            {pv.canRestore && <Button variant="secondary" size="sm" loading={restoring} onClick={onRestore}>Ångra avbrytandet</Button>}
            {pv.canDestroy && isOwner && <Button variant="danger" size="sm" icon="trash" onClick={onDestroy}>Radera hela ordern</Button>}
          </div>
        </div>
      )}

      <input ref={fileRef} type="file" accept="application/pdf,.pdf" style={{ display: 'none' }}
        onChange={e => { const f = e.target.files?.[0]; e.target.value = ''; if (f) onUpload(f) }} />
      <input ref={corrRef} type="file" accept="application/pdf,.pdf" style={{ display: 'none' }}
        onChange={e => { const f = e.target.files?.[0]; e.target.value = ''; if (f) onPickCorrection(f) }} />

      {corrOpen && corr && (
        <div style={{ display: 'flex', gap: 10, alignItems: 'flex-start', padding: '12px 14px', borderRadius: 10, marginBottom: 8, background: 'var(--amber-bg)', color: 'var(--amber-fg)', fontSize: 13, lineHeight: 1.5 }}>
          <Icon name="alert" size={16} style={{ flexShrink: 0, marginTop: 1 }} />
          <div style={{ minWidth: 0 }}>
            <strong>Provitalia har begärt rättelse av provsvaret</strong> ({fmtDateTime(corr.requestedAt ?? '')}). Orsak: <strong>{corr.reasonLabel}</strong>.
            <div style={{ marginTop: 4 }}>Ladda upp en rättad PDF eller avslå begäran om filen var rätt. Ingen ny remiss ska skickas och patienten kontaktas inte. Inget raderas medan begäran är öppen.</div>
            {corr.reason === 'wrong_patient' && (
              <div style={{ marginTop: 6, fontWeight: 700 }}>Fel patient: det kan betyda att en annan patients provsvar har skickats. Rapportera en avvikelse och be Provitalia spärra den felaktiga filen.</div>
            )}
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 10 }}>
              {canCorrect && (
                <Button variant="primary" size="sm" icon="file" loading={uploading} onClick={() => corrRef.current?.click()}>Ladda upp rättad PDF</Button>
              )}
              <Button variant="secondary" size="sm" onClick={onDecline}>Avslå begäran</Button>
            </div>
          </div>
        </div>
      )}

      <div style={{ borderTop: '1px solid var(--line)' }}>
        {step(true, 'Beställning mottagen', fmtDateTime(createdAt))}
        {step(!!remissAt, 'Remiss skickad i Giddir',
          remissAt ? `${fmtDateTime(remissAt)}${remissBy ? ` av ${remissBy}` : ''}` : 'Skicka remissen i Giddir och tryck sedan på "Markera: Remiss skickad" vid Giddir-knappen ovan.')}
        {step(!!lpAt, 'Remiss skickad i LabPortalen',
          lpAt ? `${fmtDateTime(lpAt)}${lpBy ? ` av ${lpBy}` : ''}` : 'Skicka remissen i LabPortalen (Synlab och Unilabs) och tryck sedan på "Markera: Remiss skickad" vid LabPortalen-knappen ovan.')}
        {step(!!doneAt, 'Remisser skickade',
          doneAt ? `${fmtDateTime(doneAt)}${doneBy ? ` av ${doneBy}` : ''}` : 'När remissen är skickad i både Giddir och LabPortalen: tryck på "Remisser skickade" ovan. Då får Provitalia besked att patienten kan gå och provta.')}
        {doneAt && eventStep('referral_sent')}

        {doneAt && step(!!r, 'Provsvar uppladdat',
          r ? <>
              {`${fmtDateTime(r.uploadedAt ?? '')}${r.uploadedBy ? ` av ${r.uploadedBy}` : ''} · ${kb(r.size)}${r.version > 1 ? ` · version ${r.version}` : ''}${r.purgedAt ? ' · PDF raderad' : ''}`}
              {r.history.length > 0 && (
                <div style={{ marginTop: 2 }}>
                  Tidigare versioner (filerna är raderade): {r.history.map(h => `v${h.version} ${fmtDateTime(h.uploadedAt ?? '')}${h.ackedAt ? ', kvitterad' : ''}`).join('; ')}
                </div>
              )}
            </>
            : 'När svaret kommit i Giddir: ladda ner PDF:en där och ladda upp den här. Då får Provitalia besked att hämta den.',
          <>
            {pdfThere && <Button variant="secondary" size="sm" icon="eye" onClick={() => window.open(provitaliaApi.resultUrl(orderId), '_blank', 'noopener')}>Visa PDF</Button>}
            {(!r || canReplace) && !pv.patientDeletedAt && !pv.cancelled && (
              <Button variant={r ? 'secondary' : 'primary'} size="sm" icon="file" loading={uploading} onClick={() => fileRef.current?.click()}>
                {r ? 'Byt fil' : 'Ladda upp provsvar (PDF)'}
              </Button>
            )}
            {canCorrect && !corrOpen && (
              <Button variant="secondary" size="sm" icon="file" loading={uploading} onClick={() => corrRef.current?.click()}>
                Ladda upp rättad PDF
              </Button>
            )}
          </>)}
        {r && eventStep('result_ready')}
        {r && eventStep('result_corrected')}
        {r && eventStep('correction_declined')}

        {r && step(!!ackedAt, 'Hämtat av Provitalia',
          ackedAt ? `Kvitterat ${fmtDateTime(ackedAt)}`
            : r.fetchedAt ? `Hämtad ${fmtDateTime(r.fetchedAt)}, väntar på kvittens från Provitalia`
            : 'Väntar på att Provitalia hämtar filen', undefined, r.noAckWarning)}

        {(ackedAt || pv.cancelled) && step(!!pv.patientDeletedAt, pv.patientDeletedAt ? 'Patientuppgifter raderade' : 'Patientuppgifter kan raderas',
          pv.patientDeletedAt ? `${fmtDateTime(pv.patientDeletedAt)}${pv.patientDeletedBy ? ` (${pv.patientDeletedBy})` : ''}`
            : 'Namn, e-post, telefon, adress och personnummer finns kvar tills du raderar dem. Ordernummer, paket och belopp finns kvar efter radering.',
          !pv.patientDeletedAt && (r?.canDeletePatient ?? pv.canDeletePatient) ? <Button variant="danger" size="sm" icon="trash" onClick={() => onDelete('patient')}>Radera patientuppgifter</Button> : undefined,
          !pv.patientDeletedAt)}

        {(ackedAt || pv.cancelled) && r && step(!!r.purgedAt, r.purgedAt ? 'PDF raderad' : 'PDF finns kvar på servern',
          r.purgedAt ? fmtDateTime(r.purgedAt) : `Provitalia kan hämta den igen. Raderas tidigast ${fmtDate(r.deleteAfter ?? '')} om du vill ge dem tid.`,
          !r.purgedAt && r.canDeletePdf ? <Button variant="secondary" size="sm" icon="trash" onClick={() => onDelete('pdf')}>Radera PDF</Button> : undefined)}

        {step(!!pv.invoicedAt, pv.invoicedAt ? 'Fakturerad' : 'Inte fakturerad än',
          pv.invoicedAt ? `${fmtDateTime(pv.invoicedAt)}${pv.invoiceRef ? ` · ${pv.invoiceRef}` : ''}` : 'Faktureras till Provitalia i efterhand (se Fakturering i menyn).')}
      </div>
      {!pv.cancelled && (pv.canCancel || pv.cancelBlocked) && (
        <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginTop: 10, paddingTop: 10, borderTop: '1px solid var(--line)' }}>
          <Button variant="secondary" size="sm" icon="x" disabled={!pv.canCancel} onClick={onCancel}>Avbryt order</Button>
          <span style={{ fontSize: 12, color: 'var(--ink-faint)', flex: '1 1 220px', lineHeight: 1.5 }}>
            {pv.canCancel ? 'Om ordern inte ska finnas kvar, till exempel dubblett eller felaktig order. Går att ångra.' : pv.cancelBlocked}
          </span>
        </div>
      )}
      <div style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 8, lineHeight: 1.5 }}>
        Patienten kontaktas aldrig från portalen. All kommunikation går via Provitalia. Inget raderas innan Provitalia har kvitterat, och raderingen gör du själv (eller flera ordrar åt gången i orderlistan).
      </div>
    </Card>
  )
}

function InfoRow({ icon, label, value, copy, wrap }: { icon: any; label: string; value: string; copy?: boolean; wrap?: boolean }) {
  return (
    <div style={{ display: 'flex', alignItems: wrap ? 'flex-start' : 'center', gap: 10 }}>
      <Icon name={icon} size={15} style={{ color: 'var(--ink-faint)', flexShrink: 0, marginTop: wrap ? 2 : 0 }} />
      <span style={{ fontSize: 12, color: 'var(--ink-faint)', width: 64, flexShrink: 0, paddingTop: wrap ? 1 : 0 }}>{label}</span>
      <span style={{
        fontSize: 13.5, flex: 1,
        overflow: wrap ? 'visible' : 'hidden',
        textOverflow: wrap ? 'clip' : 'ellipsis',
        whiteSpace: wrap ? 'normal' : 'nowrap',
        wordBreak: wrap ? 'break-word' : 'normal',
        lineHeight: wrap ? 1.4 : 'normal',
      }}>{value || '—'}</span>
      {copy && value && <CopyButton value={value} />}
    </div>
  )
}
