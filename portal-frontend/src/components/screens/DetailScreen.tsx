import { useState, useCallback, useEffect, useRef, Fragment } from 'react'
import { Card } from '../ui/Card'
import { AttributionCard } from '../ui/AttributionCard'
import { Icon } from '../ui/Icon'
import { Button } from '../ui/Button'
import { StatusChip } from '../ui/StatusChip'
import { AdsBadge } from '../ui/AdsBadge'
import { Avatar } from '../ui/Avatar'
import { CopyButton } from '../ui/CopyButton'
import { Modal, ConfirmModal } from '../ui/Modal'
import { Menu, MenuItem, MenuDivider } from '../ui/Menu'
import { userTitle } from '../../lib/userLabel'
import { statusLabel, provStageKey } from '../../lib/brands'
import { Order, PortalUser, STATUSES, EMAIL_TEMPLATES, OrderStatus, AnalysisEntry, Message, EVENT_TYPE_LABELS, ProvitaliaInfo, PartnerEvent } from '../../types'
import { pnrApi, ordersApi, healthDeclarationApi, samplingTimeApi, niptProcessApi, messagesApi, provitaliaApi, SITE_BASE } from '../../lib/api'
import { kr, fmtDate, fmtDateTime, groupBy, daysAgoLabel } from '../../lib/utils'
import { splitAddress } from '../../lib/address'
import giddirLogo from '../../assets/giddir-logo.svg'
import geneplanetIcon from '../../assets/geneplanet-icon.svg'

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

/** Liten grön bock i övre högra hörnet på en knapp: markerar att något är registrerat. */
function CornerCheck({ on, label, children }: { on: boolean; label: string; children: React.ReactNode }) {
  return (
    <span style={{ position: 'relative', display: 'inline-flex' }}>
      {children}
      {on && (
        <span
          role="img"
          aria-label={label}
          title={label}
          style={{
            position: 'absolute', top: -7, right: -7, width: 20, height: 20, borderRadius: '50%',
            background: 'var(--green-fg)', color: '#fff', boxShadow: '0 0 0 2px var(--bg, #fff)',
            display: 'flex', alignItems: 'center', justifyContent: 'center', pointerEvents: 'none',
          }}
        >
          <Icon name="check" size={13} />
        </span>
      )}
    </span>
  )
}

/**
 * Länkknapp med inbyggd registrering: logotypen öppnar länken (som förut), den smala pilen öppnar en meny där
 * man markerar/tar bort markeringen. Den gröna bocken i hörnet visar att det är registrerat.
 */
function SplitLink({ logo, logoHeight, linkTitle, linkLabel, href, markText, doneText, at, by, saving, onMark, onUnmark }: {
  logo: string; logoHeight: number; linkTitle: string; linkLabel: string; href: string
  markText: string; doneText: string; at: string | null; by: string | null; saving: boolean
  onMark: () => void; onUnmark: () => void
}) {
  const info = at ? `${doneText} ${fmtDateTime(at)}${by ? ` · ${by}` : ''}` : ''
  return (
    <CornerCheck on={!!at} label={info}>
      <span style={{ display: 'inline-flex' }}>
        <Button
          variant="secondary"
          title={at ? `${linkTitle} · ${info}` : linkTitle}
          aria-label={at ? `${linkLabel} (${doneText.toLowerCase()})` : linkLabel}
          onClick={() => window.open(href, '_blank', 'noopener,noreferrer')}
          style={{ borderTopRightRadius: 0, borderBottomRightRadius: 0, borderRight: 'none' }}
        >
          <img src={logo} alt="" style={{ height: logoHeight, width: 'auto' }} />
        </Button>
        <Menu
          align="left"
          width={270}
          trigger={
            <Button
              variant="secondary"
              loading={saving}
              title="Registrera"
              aria-label={`${linkLabel} – registrera`}
              style={{ borderTopLeftRadius: 0, borderBottomLeftRadius: 0, padding: '0 8px', borderLeft: '1px solid var(--line)' }}
            >
              {!saving && <Icon name="chevDown" size={14} />}
            </Button>
          }
        >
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
      </span>
    </CornerCheck>
  )
}

/** Adressen till din sparade fraktmall hos PostNord (kräver inloggning hos PostNord). Kan åsidosättas vid bygge. */
const DOCTORS_PORTAL_ADD_URL = 'https://doctors.geneplanet.com/patients/add'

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
  const ref = useRef<HTMLSpanElement>(null)
  useEffect(() => {
    const h = (e: MouseEvent) => { if (ref.current && !ref.current.contains(e.target as Node)) setOpen(false) }
    document.addEventListener('mousedown', h)
    return () => document.removeEventListener('mousedown', h)
  }, [])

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
    <CornerCheck on={!!at} label={info}>
      <span ref={ref} style={{ display: 'inline-flex', position: 'relative' }}>
        <Button
          variant="secondary"
          title={at ? `Öppna PostNord · ${info}` : 'Öppna PostNord'}
          aria-label={at ? 'PostNord (fraktsedel skapad)' : 'PostNord'}
          onClick={openTemplate}
          style={{ borderTopRightRadius: 0, borderBottomRightRadius: 0, borderRight: 'none' }}
        >
          <Icon name="package" size={16} />
          <span style={{ color: '#0E5A8A', fontWeight: 700, letterSpacing: '-.01em' }}>PostNord</span>
        </Button>
        <Button
          variant="secondary" title="Uppgifter att kopiera" aria-label="PostNord – uppgifter att kopiera"
          aria-expanded={open} onClick={() => setOpen(v => !v)}
          style={{ borderTopLeftRadius: 0, borderBottomLeftRadius: 0, padding: '0 8px', borderLeft: '1px solid var(--line)' }}
        >
          <Icon name="chevDown" size={14} />
        </Button>
        {open && (
          <div role="dialog" aria-label="Uppgifter till PostNord" style={{
            position: 'absolute', top: 'calc(100% + 6px)', left: 0, width: 420, zIndex: 200,
            background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 12, padding: 6,
            boxShadow: '0 8px 24px -8px rgba(20,40,45,.18)',
          }}>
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
        )}
      </span>
    </CornerCheck>
  )
}

export function DetailScreen({ order, users, currentUser, onBack, onStatusChange, onToggleGiddir, onAddNote, onSendEmail, onAssign, flash, focusSection }: Props) {
  const [pnr, setPnr]                   = useState<string | null>(null)
  const [pnrLoading, setPnrLoading]     = useState(false)
  const [giddirOpen, setGiddirOpen]     = useState(false)
  const [giddirLoading, setGiddirLoading]= useState(false)
  const [refundOpen, setRefundOpen]     = useState(false)
  const [refundLoading, setRefundLoading]= useState(false)
  const [refundAmount, setRefundAmount] = useState('')
  const [refundReason, setRefundReason] = useState('')
  const [refundFull, setRefundFull]     = useState(true)
  const [emailOpen, setEmailOpen]       = useState(false)
  const [kitIdOverride, setKitIdOverride] = useState<string | null | undefined>(undefined)
  const [kitIdInput, setKitIdInput]       = useState('')
  const [kitIdEditing, setKitIdEditing]   = useState(false)
  const [kitIdSaving, setKitIdSaving]     = useState(false)
  // "Remiss skickad i Giddir": lokal kopia så att markeringen syns direkt (listan hämtas om i bakgrunden)
  const [remissOverride, setRemissOverride] = useState<{ at: string | null; by: string | null } | undefined>(undefined)
  const [pvOverride, setPvOverride] = useState<ProvitaliaInfo | null | undefined>(undefined)
  const [pvResending, setPvResending] = useState(false)
  const [pvUploading, setPvUploading] = useState(false)
  const [pvConfirm, setPvConfirm] = useState<'patient' | 'pdf' | null>(null)
  const [pvDeleting, setPvDeleting] = useState(false)
  const [remissSaving, setRemissSaving]     = useState(false)
  // "Överförd till Dr.Portal" (Geneplanets läkarportal) – samma slags manuella markering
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
  const [hdAnswers, setHdAnswers]           = useState<{ answers: Record<string, string>; schema: any } | null>(null)
  const [hdRevealLoading, setHdRevealLoading] = useState(false)
  const [hdDeleteOpen, setHdDeleteOpen]     = useState(false)
  const [hdDeleteLoading, setHdDeleteLoading] = useState(false)
  const [hdModalOpen, setHdModalOpen]       = useState(false)

  const [samplingSendOpen, setSamplingSendOpen]         = useState(false)
  const [samplingSendLoading, setSamplingSendLoading]   = useState(false)
  const [samplingStatusOverride, setSamplingStatusOverride] = useState<Order['samplingStatus'] | null>(null)
  const [samplingSentAtOverride, setSamplingSentAtOverride] = useState<string | null>(null)

  const [niptSendOpen, setNiptSendOpen]                 = useState(false)
  const [niptSendLoading, setNiptSendLoading]           = useState(false)
  const [niptSentAtOverride, setNiptSentAtOverride]     = useState<string | null>(null)
  const [niptResultOpen, setNiptResultOpen]             = useState(false)
  const [niptResultLoading, setNiptResultLoading]       = useState(false)
  const [niptResultDeliveredAtOverride, setNiptResultDeliveredAtOverride] = useState<string | null>(null)
  const [niptSurveyOpen, setNiptSurveyOpen]             = useState(false)
  const [niptSurveyLoading, setNiptSurveyLoading]       = useState(false)
  const [niptSurveySentAtOverride, setNiptSurveySentAtOverride] = useState<string | null>(null)
  const [niptCloseOpen, setNiptCloseOpen]               = useState(false)
  const [niptCloseLoading, setNiptCloseLoading]         = useState(false)
  const [niptClosedAtOverride, setNiptClosedAtOverride] = useState<string | null>(null)

  const [messages, setMessages]                 = useState<Message[]>([])
  const [messagesStatus, setMessagesStatus]      = useState<'open' | 'closed'>('open')
  const [messagesLoading, setMessagesLoading]    = useState(false)
  const [messageText, setMessageText]            = useState('')
  const [messageSending, setMessageSending]      = useState(false)
  const [messageCloseLoading, setMessageCloseLoading] = useState(false)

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
      flash(`${kr(amount)} återbetalades`)
    } catch (e: any) {
      flash(e.message || 'Återbetalningen misslyckades')
    } finally {
      setRefundLoading(false)
    }
  }

  const handleStatusChange = async (status: OrderStatus) => {
    if (!order || status === 'journal') return
    setStatusLoading(true)
    try {
      await ordersApi.updateStatus(order.id, status)
      onStatusChange(order.id, status)
      flash(`Status ändrad till "${statusLabel(status, order.brand, STATUSES[status].label)}"`)
    } catch {
      flash('Statusändringen misslyckades')
    } finally {
      setStatusLoading(false)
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
      setHdAnswers({ answers: res.answers, schema: res.schema })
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
        // Provtagningstiden kommer från patientens rapportering av provtagning (inte hälsodeklarationen)
        sampling_date: samplingStatus === 'submitted' ? order?.samplingDate : null,
        sampling_time: samplingStatus === 'submitted' ? order?.samplingTime : null,
      },
    }, window.location.origin)
    window.open(DOCTORS_PORTAL_ADD_URL, '_blank', 'noopener,noreferrer')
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

  const handleSaveKitId = async () => {
    if (!order) return
    const value = kitIdInput.trim()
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
      if (order.brand === 'provitalia') {
        // Provitalia-ordrar: säg tydligt hur det gick med notisen till Provitalia
        setUndoBar(null)
        if (!sent) { flash('Markeringen ångrad') } else {
          const ev = res.provitalia?.events.find(e => e.event === 'referral_sent')
          flash(ev?.status === 'delivered' ? 'Remiss markerad. Provitalia är notifierad.'
              : ev?.status === 'waiting'   ? 'Remiss markerad. Notisen skickas när webhook-adressen är inlagd (Inställningar, Partner-API).'
              : 'Remiss markerad. Notisen till Provitalia kom inte fram än, nytt försök görs automatiskt.')
        }
      } else if (sent) showUndo('Remiss markerad som skickad i Giddir', () => handleRemissGiddir(false)); else { setUndoBar(null); flash('Markeringen ångrad') }
    } catch (e: any) {
      flash(e.message ?? 'Kunde inte spara markeringen')
    } finally {
      setRemissSaving(false)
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

  const handleUploadResult = async (file: File) => {
    if (!order) return
    if (!(file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf'))) { flash('Välj en PDF-fil'); return }
    if (file.size > 10 * 1024 * 1024) { flash('Filen är för stor (högst 10 MB)'); return }
    setPvUploading(true)
    try {
      const res = await provitaliaApi.uploadResult(order.id, file)
      setPvOverride(res.provitalia)
      onStatusChange(order.id, order.status)
      const ev = [...res.provitalia.events].reverse().find(e => e.event === 'result_ready')
      flash(ev?.status === 'delivered' ? 'Provsvar uppladdat. Provitalia är notifierad.'
          : ev?.status === 'waiting'   ? 'Provsvar uppladdat. Notisen skickas när webhook-adressen är inlagd (Inställningar, Partner-API).'
          : 'Provsvar uppladdat. Notisen kom inte fram än, nytt försök görs automatiskt.')
    } catch (e: any) { flash(e.message ?? 'Kunde inte ladda upp filen') } finally { setPvUploading(false) }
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

  const handleDrPortal = async (sent: boolean) => {
    if (!order) return
    setDrSaving(true)
    try {
      const res = await ordersApi.setDrPortal(order.id, sent)
      setDrOverride({ at: res.drPortalAt, by: res.drPortalBy })
      onStatusChange(order.id, order.status)
      if (sent) showUndo('Markerad som överförd till Dr.Portal', () => handleDrPortal(false)); else { setUndoBar(null); flash('Markeringen ångrad') }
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

  const handleMarkResultDelivered = async () => {
    if (!order) return
    setNiptResultLoading(true)
    try {
      const res = await niptProcessApi.markResultDelivered(order.id)
      setNiptResultDeliveredAtOverride(res.deliveredAt)
      setNiptResultOpen(false)
      flash('Provsvar markerat som rapporterat')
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

  const handleSendStaffMessage = async () => {
    if (!order || !messageText.trim()) return
    setMessageSending(true)
    try {
      const res = await messagesApi.send(order.id, messageText.trim())
      setMessages(res.messages)
      setMessagesStatus(res.status)
      setMessageText('')
    } catch (e: any) {
      flash('Kunde inte skicka meddelandet: ' + (e.message ?? 'okänt fel'))
    } finally {
      setMessageSending(false)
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

  // Nollställ Provkit-ID-fältet när en annan order öppnas i samma vy
  useEffect(() => {
    setKitIdOverride(undefined); setKitIdInput(''); setKitIdEditing(false)
    setRemissOverride(undefined); setDrOverride(undefined); setPnOverride(undefined); setPvOverride(undefined)
  }, [order?.id])

  useEffect(() => {
    if (!order || !order.items.some(item => item.name.toLowerCase().includes('nipt'))) return
    let cancelled = false
    setMessagesLoading(true)
    messagesApi.list(order.id)
      .then(res => {
        if (cancelled) return
        setMessages(res.messages)
        setMessagesStatus(res.status)
      })
      .catch(() => {})
      .finally(() => { if (!cancelled) setMessagesLoading(false) })
    return () => { cancelled = true }
  }, [order?.id])

  // Tråden visas äldst först i en scrollbar ruta – scrolla till nyaste meddelandet
  // när den laddats eller ett svar skickats.
  const messagesListRef = useRef<HTMLDivElement>(null)
  useEffect(() => {
    const el = messagesListRef.current
    if (el) el.scrollTop = el.scrollHeight
  }, [messages, messagesLoading])

  if (!order) {
    return (
      <div style={{ padding: 40, textAlign: 'center', color: 'var(--ink-faint)' }}>
        Välj en beställning i listan.
      </div>
    )
  }

  const hdStatus    = hdStatusOverride ?? order.hdStatus
  const hdSentAt    = hdSentAtOverride ?? order.hdSentAt
  const hdDeletedAt = hdDeletedAtOverride ?? order.hdDeletedAt

  const isNiptOrder    = order.items.some(item => item.name.toLowerCase().includes('nipt'))
  // niptonline-ordrar skickar alla patientmejl från menyn "Mejla patient" i sidhuvudet
  const isNiptBrand    = order.brand === 'niptonline'
  // Provitalia-patienter kontaktas aldrig från portalen – all kommunikation går via Provitalia.
  const isProvitaliaBrand = order.brand === 'provitalia'
  // Förnamn/efternamn för kopiering. Saknar svaret de separata fälten delas hela namnet vid sista mellanslaget.
  const { firstName, lastName } = (() => {
    const c = order.customer
    if (c.firstName !== undefined || c.lastName !== undefined) return { firstName: c.firstName ?? '', lastName: c.lastName ?? '' }
    const i = c.name.lastIndexOf(' ')
    return i < 0 ? { firstName: c.name, lastName: '' } : { firstName: c.name.slice(0, i), lastName: c.name.slice(i + 1) }
  })()
  const kitId          = kitIdOverride !== undefined ? kitIdOverride : (order.kitId ?? null)
  const remissAt       = remissOverride !== undefined ? remissOverride.at : (order.remissGiddirAt ?? null)
  const remissBy       = remissOverride !== undefined ? remissOverride.by : (order.remissGiddirBy ?? null)
  const pv             = pvOverride !== undefined ? pvOverride : (order.provitalia ?? null)
  const displayName    = order.customer.name || (pv?.patientDeletedAt ? 'Patientuppgifter raderade' : '—')
  const drAt           = drOverride !== undefined ? drOverride.at : (order.drPortalAt ?? null)
  const drBy           = drOverride !== undefined ? drOverride.by : (order.drPortalBy ?? null)
  const pnAt           = pnOverride !== undefined ? pnOverride.at : (order.postnordAt ?? null)
  const pnBy           = pnOverride !== undefined ? pnOverride.by : (order.postnordBy ?? null)
  const samplingStatus = samplingStatusOverride ?? order.samplingStatus
  const samplingSentAt = samplingSentAtOverride ?? order.samplingSentAt

  const niptProcessSentAt   = niptSentAtOverride ?? order.niptProcessSentAt
  const niptResultDeliveredAt = niptResultDeliveredAtOverride ?? order.niptResultDeliveredAt
  const niptClosedAt = niptClosedAtOverride ?? order.niptClosedAt
  const niptSurveySentAt = niptSurveySentAtOverride ?? order.niptSurveySentAt ?? null
  const niptSurveyDone = !!order.niptSurveyDone

  const assignee = users.find(u => u.id === order.assignee) ?? null

  const snapshotGroups = order.packageSnapshot
    ? groupBy(order.packageSnapshot, (a: AnalysisEntry) => a.kategori)
    : null

  return (
    <div style={{ animation: 'fadeUp .3s ease' }}>
      {/* Tillbaka */}
      <button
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
              }}>#{order.number}</span>
              <StatusChip status={order.status} closed={!!niptClosedAt} brand={order.brand} progress={{ hdStatus, samplingStatus, niptResultDeliveredAt }} provStage={provStageKey(pv)} />
              <AdsBadge show={!!order.fromAds} />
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

        <div className="detail-header-actions" style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
          {isNiptBrand ? (
            <Menu
              width={290}
              align="left"
              trigger={
                <Button variant="secondary" icon="mail" iconRight="chevDown">
                  Mejla patient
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

          <SplitLink
            logo={giddirLogo} logoHeight={14}
            linkTitle="Skicka remiss (Giddir)" linkLabel="Skicka remiss – Giddir"
            href="https://clinicx.giddir.com/login"
            markText="Markera: Remiss skickad" doneText="Remiss skickad i Giddir"
            at={remissAt} by={remissBy} saving={remissSaving}
            onMark={() => handleRemissGiddir(true)} onUnmark={() => handleRemissGiddir(false)}
          />

          {isNiptBrand && (
            <SplitLink
              logo={geneplanetIcon} logoHeight={16}
              linkTitle="Geneplanet – läkarportal" linkLabel="Geneplanet – läkarportal"
              href="https://doctors.geneplanet.com/login"
              markText="Markera: Överförd till Dr.Portal" doneText="Överförd till Dr.Portal"
              at={drAt} by={drBy} saving={drSaving}
              onMark={() => handleDrPortal(true)} onUnmark={() => handleDrPortal(false)}
            />
          )}

          {isNiptBrand && !order.giddir && !order.redacted && order.customer.shipTo && (
            <PostNordButton
              shipTo={order.customer.shipTo}
              href={POSTNORD_TEMPLATE_URL}
              onOpened={(autofill) => flash(autofill ? 'PostNord-mallen öppnas och fylls i' : 'PostNord-mallen öppnas. Kopiera uppgifterna från pilen')}
              at={pnAt} by={pnBy} saving={pnSaving}
              onMark={() => handlePostnord(true)} onUnmark={() => handlePostnord(false)}
            />
          )}

          {!isProvitaliaBrand && <Menu trigger={
            <Button variant="primary" icon="edit" iconRight="chevDown" loading={statusLoading}>
              Ändra status
            </Button>
          }>
            {(['behandlas', 'fardighbehandlad'] as OrderStatus[]).map(s => (
              <MenuItem
                key={s}
                icon={order.status === s ? 'check' : undefined}
                onClick={() => handleStatusChange(s)}
              >
                {statusLabel(s, order.brand, STATUSES[s].label)}
              </MenuItem>
            ))}
            <MenuDivider />
            <MenuItem icon="refund" danger onClick={openRefundModal} disabled={refundRemaining <= 0}>
              {refundRemaining <= 0 ? 'Fullt återbetald' : 'Återbetala'}
            </MenuItem>
          </Menu>}

          <Menu
            trigger={
              <button style={{
                width: 42, height: 42, borderRadius: 'var(--r-btn)',
                background: 'var(--surface)', border: '1.5px solid var(--line)',
                display: 'flex', alignItems: 'center', justifyContent: 'center',
                cursor: 'pointer', color: 'var(--ink-soft)',
              }}>
                <Icon name="dots" size={18} />
              </button>
            }
          >
            {isNiptBrand && (
              <MenuItem icon="receipt" onClick={handleOpenInfoBlankett}>
                Öppna info-blankett (PDF)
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
            <MenuItem icon="copy" onClick={() => { navigator.clipboard.writeText('#' + order.number); flash('Ordernummer kopierat') }}>
              Kopiera ordernr
            </MenuItem>
            <MenuItem icon="flag" onClick={async () => { await ordersApi.flag(order.id); flash(order.flaggad ? 'Flagga borttagen' : 'Order flaggad') }}>
              {order.flaggad ? 'Ta bort flagga' : 'Flagga order'}
            </MenuItem>
          </Menu>
        </div>
      </div>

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

      {/* Ansvarig läkare – litet kort överst till vänster, över NIPT-processen */}
      <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'stretch', marginBottom: 16 }}>
      <Card style={{ width: 'fit-content', maxWidth: '100%', padding: '12px 16px' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
          <div style={{ fontSize: 11, fontWeight: 700, letterSpacing: '.04em', textTransform: 'uppercase', color: 'var(--ink-faint)' }}>
            Ansvarig läkare
          </div>
          {assignee ? (
            <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
              <Avatar name={assignee.name} size={26} />
              <div style={{ lineHeight: 1.25 }}>
                <div style={{ fontSize: 13, fontWeight: 600 }}>{assignee.name}</div>
                <div style={{ fontSize: 11.5, color: 'var(--ink-faint)' }}>{userTitle(assignee)}</div>
              </div>
            </div>
          ) : (
            <span style={{ fontSize: 13, color: 'var(--ink-faint)' }}>Ej tilldelad</span>
          )}
          <Menu
            align="left"
            trigger={
              <button style={{
                background: 'var(--surface-2)', border: 'none', borderRadius: 8,
                color: 'var(--teal-700)', fontSize: 12, fontWeight: 600,
                cursor: 'pointer', padding: '4px 9px',
              }}>
                Ändra
              </button>
            }
          >
            <MenuItem onClick={() => onAssign(order.id, null)}>Ej tilldelad</MenuItem>
            <MenuDivider />
            {users.filter(u => u.status === 'active').map(u => (
              <MenuItem key={u.id} icon={order.assignee === u.id ? 'check' : undefined} onClick={() => onAssign(order.id, u.id)}>
                {u.name}
              </MenuItem>
            ))}
          </Menu>
        </div>
      </Card>

      {/* Provkit-ID – numret på kitet som skickats hem till patienten (identifierar patienten hos labbet) */}
      {isNiptOrder && (
        <Card style={{ width: 'fit-content', maxWidth: '100%', padding: '12px 16px' }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap', minHeight: 36 }}>
            <div style={{ fontSize: 11, fontWeight: 700, letterSpacing: '.04em', textTransform: 'uppercase', color: 'var(--ink-faint)' }}>
              Provkit ID
            </div>
            {kitId && !kitIdEditing ? (
              <>
                <span style={{ fontFamily: 'var(--font-mono)', fontSize: 15, fontWeight: 600, letterSpacing: '.03em' }}>{kitId}</span>
                <CopyButton value={kitId} />
                <button
                  onClick={() => { setKitIdInput(kitId); setKitIdEditing(true) }}
                  style={{
                    background: 'var(--surface-2)', border: 'none', borderRadius: 8,
                    color: 'var(--teal-700)', fontSize: 12, fontWeight: 600, cursor: 'pointer', padding: '4px 9px',
                  }}
                >
                  Ändra
                </button>
              </>
            ) : (
              <form
                onSubmit={e => { e.preventDefault(); handleSaveKitId() }}
                style={{ display: 'flex', alignItems: 'center', gap: 8 }}
              >
                <input
                  value={kitIdInput}
                  onChange={e => setKitIdInput(e.target.value)}
                  placeholder="Ange nummer"
                  autoComplete="off"
                  spellCheck={false}
                  maxLength={40}
                  style={{ width: 170, height: 34, padding: '0 10px', fontFamily: 'var(--font-mono)', fontSize: 14 }}
                />
                <Button type="submit" variant="primary" size="sm" loading={kitIdSaving} disabled={!kitIdInput.trim() && !kitId}>
                  Spara
                </Button>
                {kitIdEditing && (
                  <Button type="button" variant="ghost" size="sm" onClick={() => setKitIdEditing(false)}>Avbryt</Button>
                )}
              </form>
            )}
          </div>
        </Card>
      )}

      </div>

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

      {/* Provitalia-ärendet: steg och notis till Provitalia */}
      {isProvitaliaBrand && pv && (
        <ProvitaliaCard pv={pv} orderId={order.id} createdAt={order.created} remissAt={remissAt} remissBy={remissBy}
          resending={pvResending} onResend={handleResendPartnerEvent} uploading={pvUploading} onUpload={handleUploadResult}
          onDelete={setPvConfirm} flash={flash} />
      )}

      {/* Tvåkolumns-layout */}
      <div className="detail-grid">
        {/* Vänsterkolumn */}
        <div style={{ display: 'flex', flexDirection: 'column', gap: 20 }}>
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
                  {kr(item.subtotal)}
                </div>
              </div>
            ))}

            {/* Summering */}
            <div style={{ marginTop: 16, display: 'flex', flexDirection: 'column', gap: 8, alignItems: 'flex-end' }}>
              {[
                { label: 'Delsumma', value: kr(order.subtotal) },
                { label: 'Frakt',    value: kr(order.shipping) },
                { label: order.totalTax > 0 ? 'Varav moms' : 'Moms', value: kr(order.totalTax ?? 0) },
              ].map(r => (
                <div key={r.label} style={{ display: 'flex', gap: 32, fontSize: 13.5, color: 'var(--ink-soft)' }}>
                  <span>{r.label}</span><span>{r.value}</span>
                </div>
              ))}
              <div style={{
                display: 'flex', gap: 32, fontSize: 16, fontWeight: 700, color: 'var(--ink)',
                paddingTop: 10, borderTop: '2px solid var(--line)', marginTop: 4,
              }}>
                <span>Totalt</span><span>{kr(order.total)}</span>
              </div>
            </div>
          </Card>

          {/* Remiss-checklista */}
          {snapshotGroups && Object.keys(snapshotGroups).length > 0 && (
            <Card>
              <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 16 }}>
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

          {/* Meddelanden (endast NIPT) – direkt under Analyser i remissen */}
          {isNiptOrder && <div ref={messagesAnchorRef} style={{ scrollMarginTop: 16 }} />}
          {isNiptOrder && (
            <Card>
              <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 14 }}>
                <h2>Meddelanden</h2>
                <span style={{
                  fontSize: 11.5, fontWeight: 700, padding: '3px 10px', borderRadius: 999,
                  background: messagesStatus === 'open' ? 'var(--teal-50)' : 'var(--slate-bg)',
                  color: messagesStatus === 'open' ? 'var(--teal-700)' : 'var(--slate-fg)',
                }}>
                  {messagesStatus === 'open' ? 'Öppen' : 'Stängd'}
                </span>
              </div>

              {messagesLoading ? (
                <p style={{ fontSize: 13, color: 'var(--ink-faint)' }}>Laddar…</p>
              ) : messages.length === 0 ? (
                <p style={{ fontSize: 13, color: 'var(--ink-faint)', marginBottom: 14 }}>Inga meddelanden än.</p>
              ) : (
                <div ref={messagesListRef} style={{ display: 'flex', flexDirection: 'column', gap: 10, maxHeight: 340, overflowY: 'auto', marginBottom: 14 }}>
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
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginTop: 10, gap: 10, flexWrap: 'wrap' }}>
                {messagesStatus === 'open' ? (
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
                <Button variant="primary" onClick={handleSendStaffMessage} loading={messageSending} disabled={!messageText.trim()}>
                  Skicka
                </Button>
              </div>
            </Card>
          )}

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
        </div>

        {/* Högerkolumn (sidebar) */}
        <div className="detail-grid-sidebar" style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
          {/* Kunduppgifter */}
          <Card>
            <h2 style={{ marginBottom: 14 }}>Kunduppgifter</h2>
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
                    <span style={{ fontSize: 13, color: niptSurveySentAt ? 'var(--amber-fg)' : 'var(--ink-faint)', fontWeight: niptSurveySentAt ? 600 : 400 }}>
                      {niptSurveySentAt
                        ? `Skickad ${fmtDateTime(niptSurveySentAt)} (${daysAgoLabel(niptSurveySentAt)}) · ej besvarad`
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
                  </div>
                )}
              </div>
            )}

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
                      onClick={() => setNiptCloseOpen(true)}
                      style={{
                        background: 'var(--danger-bg)', border: 'none', borderRadius: 8,
                        color: 'var(--danger)', fontSize: 12.5, fontWeight: 600,
                        cursor: 'pointer', padding: '5px 10px', display: 'flex', alignItems: 'center', gap: 5,
                      }}
                    >
                      <Icon name="shield" size={13} /> Avsluta ärende
                    </button>
                  </div>
                )}
              </div>
            )}
          </Card>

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
              <InfoRow icon="card" label="Belopp" value={kr(order.total)} />
            </div>
          </Card>}

          {/* Annonsattribution (servern skickar den bara till ägare) */}
          {order.attribution && <AttributionCard attribution={order.attribution} />}

          {/* Provtagning */}
          {order.ort && (
            <Card>
              <h2 style={{ marginBottom: 14 }}>Provtagning</h2>
              <InfoRow icon="pin" label="Vald ort" value={order.ort} />
            </Card>
          )}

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
        </div>
      </div>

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
              Du håller på att permanent radera känslig data för order <strong>#{order.number}</strong>. Det här kan <strong>inte ångras</strong>.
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

      {/* Hälsodeklaration – visningsmodal */}
      <Modal
        open={hdModalOpen}
        onClose={() => setHdModalOpen(false)}
        title={`Hälsodeklaration – #${order.number}`}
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
                    return (
                      <div key={f.key} style={{
                        padding: '7px 10px', borderBottom: '1px solid var(--line)',
                        background: isJa ? 'var(--danger-bg)' : 'transparent',
                        borderRadius: isJa ? 8 : 0,
                        margin: isJa ? '2px 0' : 0,
                      }}>
                        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, fontSize: 14 }}>
                          <span style={{ color: isJa ? 'var(--danger)' : 'var(--ink-soft)' }}>{f.label}</span>
                          <div style={{ display: 'flex', alignItems: 'center', gap: 6, flexShrink: 0 }}>
                            <span style={{ fontWeight: 700, textAlign: 'right', color: isJa ? 'var(--danger)' : 'var(--ink)' }}>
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
          <p style={{ fontSize: 14, lineHeight: 1.6 }}>
            Provsvaret rapporteras via det externa journalsystemet, inte härifrån. Bekräfta bara när du har rapporterat svaret till patienten där, så uppdateras patientens processida till att visa att provsvaret är klart.
          </p>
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
              Patientens processlänk för order <strong>#{order.number}</strong> spärras permanent och meddelandetråden stängs. Patienten kan inte längre nå sin sida eller skicka meddelanden — de hänvisas till kundtjänst om de behöver hjälp.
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
              Du håller på att permanent radera hälsodeklarationen för order <strong>#{order.number}</strong>. Bekräfta bara efter att uppgifterna förts in i journalsystemet. Det här kan <strong>inte ångras</strong>.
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
              Återbetala {refundAmount ? kr(parseFloat(refundAmount.replace(',', '.')) || 0) : ''}
            </Button>
          </>
        }
      >
        <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
          <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', margin: 0 }}>
            Återstår att återbetala: <strong>{kr(refundRemaining)}</strong> av {kr(order?.total ?? 0)}.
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
const INFO_BLANKETT_URL = 'https://niptonline.se/wp-content/uploads/2026/10/Information-till-provtagare-niptonline.pdf'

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
}

/** Provitalia-ärendets steg: remiss, provsvar (PDF), kvittens från Provitalia och radering. */
function ProvitaliaCard({ pv, orderId, createdAt, remissAt, remissBy, resending, onResend, uploading, onUpload, onDelete, flash }: {
  pv: ProvitaliaInfo; orderId: number; createdAt: string; remissAt: string | null; remissBy: string | null
  resending: boolean; onResend: (eventId: string) => void
  uploading: boolean; onUpload: (file: File) => void; onDelete: (what: 'patient' | 'pdf') => void
  flash: (m: string) => void
}) {
  const fileRef = useRef<HTMLInputElement>(null)
  const r = pv.result
  const ackedAt = r?.ackedAt ?? null

  const step = (done: boolean, title: string, sub?: React.ReactNode, right?: React.ReactNode, warn?: boolean) => (
    <div style={{ display: 'flex', alignItems: 'flex-start', gap: 12, padding: '10px 0' }}>
      <div style={{
        width: 22, height: 22, borderRadius: '50%', flexShrink: 0, marginTop: 1,
        display: 'flex', alignItems: 'center', justifyContent: 'center',
        background: done ? 'var(--green-bg)' : warn ? 'var(--amber-bg)' : 'var(--surface-2)',
        color: done ? 'var(--green-fg)' : warn ? 'var(--amber-fg)' : 'var(--ink-faint)',
        border: '1.5px solid ' + (done ? 'var(--green-fg)' : warn ? 'var(--amber-fg)' : 'var(--line)'),
      }}>
        {done ? <Icon name="check" size={12} /> : warn ? <Icon name="alert" size={12} /> : null}
      </div>
      <div style={{ flex: 1, minWidth: 0 }}>
        <div style={{ fontSize: 14, fontWeight: 600, color: done || warn ? 'var(--ink)' : 'var(--ink-soft)' }}>{title}</div>
        {sub && <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 2, lineHeight: 1.5 }}>{sub}</div>}
      </div>
      {right && <div style={{ display: 'flex', gap: 8, flexShrink: 0, flexWrap: 'wrap', justifyContent: 'flex-end' }}>{right}</div>}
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

      <input ref={fileRef} type="file" accept="application/pdf,.pdf" style={{ display: 'none' }}
        onChange={e => { const f = e.target.files?.[0]; e.target.value = ''; if (f) onUpload(f) }} />

      <div style={{ borderTop: '1px solid var(--line)' }}>
        {step(true, 'Beställning mottagen', fmtDateTime(createdAt))}
        {step(!!remissAt, 'Remiss skickad i Giddir',
          remissAt ? `${fmtDateTime(remissAt)}${remissBy ? ` av ${remissBy}` : ''}` : 'Skicka remissen i Giddir och tryck sedan på "Markera: Remiss skickad" ovan. Då får Provitalia besked att patienten kan gå och provta.')}
        {remissAt && eventStep('referral_sent')}

        {remissAt && step(!!r, 'Provsvar uppladdat',
          r ? `${fmtDateTime(r.uploadedAt ?? '')}${r.uploadedBy ? ` av ${r.uploadedBy}` : ''} · ${kb(r.size)}${r.purgedAt ? ' · PDF raderad' : ''}`
            : 'När svaret kommit i Giddir: ladda ner PDF:en där och ladda upp den här. Då får Provitalia besked att hämta den.',
          <>
            {pdfThere && <Button variant="secondary" size="sm" icon="eye" onClick={() => window.open(provitaliaApi.resultUrl(orderId), '_blank', 'noopener')}>Visa PDF</Button>}
            {(!r || canReplace) && !pv.patientDeletedAt && (
              <Button variant={r ? 'secondary' : 'primary'} size="sm" icon="file" loading={uploading} onClick={() => fileRef.current?.click()}>
                {r ? 'Byt fil' : 'Ladda upp provsvar (PDF)'}
              </Button>
            )}
          </>)}
        {r && eventStep('result_ready')}

        {r && step(!!ackedAt, 'Hämtat av Provitalia',
          ackedAt ? `Kvitterat ${fmtDateTime(ackedAt)}`
            : r.fetchedAt ? `Hämtad ${fmtDateTime(r.fetchedAt)}, väntar på kvittens från Provitalia`
            : 'Väntar på att Provitalia hämtar filen', undefined, r.noAckWarning)}

        {ackedAt && step(!!pv.patientDeletedAt, pv.patientDeletedAt ? 'Patientuppgifter raderade' : 'Patientuppgifter kan raderas',
          pv.patientDeletedAt ? `${fmtDateTime(pv.patientDeletedAt)}${pv.patientDeletedBy ? ` (${pv.patientDeletedBy})` : ''}`
            : 'Namn, e-post, telefon, adress och personnummer finns kvar tills du raderar dem. Ordernummer, paket och belopp finns kvar efter radering.',
          !pv.patientDeletedAt && r?.canDeletePatient ? <Button variant="danger" size="sm" icon="trash" onClick={() => onDelete('patient')}>Radera patientuppgifter</Button> : undefined,
          !pv.patientDeletedAt)}

        {ackedAt && r && step(!!r.purgedAt, r.purgedAt ? 'PDF raderad' : 'PDF finns kvar på servern',
          r.purgedAt ? fmtDateTime(r.purgedAt) : `Provitalia kan hämta den igen. Raderas tidigast ${fmtDate(r.deleteAfter ?? '')} om du vill ge dem tid.`,
          !r.purgedAt && r.canDeletePdf ? <Button variant="secondary" size="sm" icon="trash" onClick={() => onDelete('pdf')}>Radera PDF</Button> : undefined)}

        {step(!!pv.invoicedAt, pv.invoicedAt ? 'Fakturerad' : 'Inte fakturerad än',
          pv.invoicedAt ? `${fmtDateTime(pv.invoicedAt)}${pv.invoiceRef ? ` · ${pv.invoiceRef}` : ''}` : 'Faktureras till Provitalia i efterhand (se Fakturering i menyn).')}
      </div>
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
