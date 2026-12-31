import { useState, useMemo, useRef, useEffect } from 'react'
import { Card } from '../ui/Card'
import { Icon } from '../ui/Icon'
import { StatusChip } from '../ui/StatusChip'
import { AdsBadge } from '../ui/AdsBadge'
import { Avatar } from '../ui/Avatar'
import { Menu, MenuItem } from '../ui/Menu'
import { Button } from '../ui/Button'
import { ConfirmModal } from '../ui/Modal'
import { LastSeenModal } from './LastSeenModal'
import { Order, OrderStatus, OrderEventType, PortalUser, STATUSES, EVENT_TYPE_LABELS, Brand } from '../../types'
import { kr, fmtDate, daysAgoLabel, surveyState } from '../../lib/utils'
import { BRANDS, brandOf, isNewOrder, hasOpenCorrection, provStageKey, orderNo, isNoOrder, noClinicLabel } from '../../lib/brands'
import { provitaliaApi } from '../../lib/api'
import geneplanetIcon from '../../assets/geneplanet-icon.svg'
import { SortKey, SortState, DEFAULT_SORT, FIRST_DIR, compareOrders } from '../../lib/orderSort'

function loadBrand(): Brand {
  try {
    const v = localStorage.getItem('mbp_orders_brand')
    if (v === 'minablodprover' || v === 'niptonline' || v === 'provitalia') return v
  } catch { /* private mode m.m. */ }
  return 'minablodprover'
}

interface Props {
  orders: Order[]
  users: PortalUser[]
  currentUser: PortalUser
  onOpen: (id: number) => void
  onAssign: (orderId: number, userId: number | null) => void
  density?: 'luftigt' | 'kompakt'
  loading?: boolean
  /** Hämtar om orderlistan (efter radering). */
  onRefresh?: () => void
  flash?: (msg: string) => void
}

const FILTERS: { key: string; label: string }[] = [
  { key: 'all',              label: 'Alla' },
  { key: 'flaggade',         label: 'Flaggade' }, // manuellt flaggade ordrar (alla varumärken, oavsett status)
  { key: 'remisser',         label: 'Remisser att skicka' }, // saknar bock i Giddir och/eller LabPortalen, och är inte klar med steget
  { key: 'drportal',         label: 'Till Dr.Portal' }, // bara niptonline: provtagning rapporterad men inte markerad som överförd till Dr.Portal
  { key: 'nokit',            label: 'Saknar Provkit-ID' }, // bara niptonline: betald order utan registrerat Provkit-ID
  { key: 'unread',           label: 'Olästa meddelanden' }, // bara niptonline: osedda patientmeddelanden/SMS-svar eller manuellt markerad som oläst
  { key: 'behandlas',        label: 'Behandlas' },
  { key: 'fardighbehandlad', label: 'Färdigbehandlad' },
  { key: 'sampled',          label: 'Lämnat prov' },        // bara niptonline: provtagning rapporterad, provsvar inte levererat än
  { key: 'delivered',        label: 'Provsvar levererat' }, // bara niptonline: provsvaret är markerat som levererat
  { key: 'aterbetald',       label: 'Återbetald' },
  { key: 'avbruten',         label: 'Avbrutna' },
]

/** Osedda meddelanden från patienten (chatt eller SMS-svar) eller tråd som personalen själv markerat som oläst. */
const UNREAD_TYPES: OrderEventType[] = ['message_received', 'sms_received', 'message_unread']
const hasUnreadMessage = (o: Order) => o.unseenEventTypes.some(t => UNREAD_TYPES.includes(t))
/** Etiketten på raden: meddelande/SMS/oläst-markering går före hälsodeklaration m.m. */
const primaryEvent = (o: Order): OrderEventType => UNREAD_TYPES.find(t => o.unseenEventTypes.includes(t)) ?? o.unseenEventTypes[0]

/** Tooltip på flaggikonen: vem som flaggade och när. Anledningen visas bara i orderdetaljen. */
const flagTitle = (o: Order) =>
  ['Flaggad', o.flaggadAv ? `av ${o.flaggadAv}` : '', o.flaggadAt ? fmtDate(o.flaggadAt) : ''].filter(Boolean).join(' ')

// Provitalia-flikens egna filter: efter ärendets steg (inte WooCommerce-status).
const PV_FILTERS: { key: string; label: string }[] = [
  { key: 'all',        label: 'Alla' },
  { key: 'flaggade',   label: 'Flaggade' },
  { key: 'remisser',   label: 'Remisser att skicka' },
  { key: 'pv_rattelse', label: 'Rättelse begärd' },
  { key: 'pv_ny',      label: 'Nya' },
  { key: 'pv_remiss',  label: 'Väntar provsvar' }, // remisserna skickade, provsvaret inte uppladdat än
  { key: 'pv_svar',    label: 'Svar uppladdat' },
  { key: 'pv_ready',   label: 'Redo att raderas' },
  { key: 'pv_deleted', label: 'Raderade' },
]
const PV_STAGE_OF: Record<string, string> = { pv_ny: 'ny', pv_remiss: 'remiss_skickad', pv_svar: 'svar_uppladdat', pv_ready: 'hamtat', pv_deleted: 'raderad' }
/** Rader som går att markera för radering: kvitterade ordrar med patientuppgifter eller PDF kvar. */
const canSelect = (o: Order) => !!(o.provitalia?.result?.canDeletePatient || o.provitalia?.result?.canDeletePdf)
const nameOf = (o: Order) => o.customer.name || (o.provitalia?.patientDeletedAt ? 'Patientuppgifter raderade' : '—')

// Snabbval i "Sortera"-menyn (kolumnrubrikerna ger resten). Delar samma sorteringsläge som rubrikerna.
const SORT_OPTIONS: { label: string; state: SortState }[] = [
  { label: 'Nyast',        state: { key: 'date',  dir: 'desc' } },
  { label: 'Äldst',        state: { key: 'date',  dir: 'asc' } },
  { label: 'Högst belopp', state: { key: 'total', dir: 'desc' } },
  { label: 'Namn A–Ö',     state: { key: 'name',  dir: 'asc' } },
]

/**
 * Listans läge (filter, sortering, sökning) sparas när man öppnar en order och återställs en gång
 * när man kommer tillbaka till listan, så att man hamnar i samma filtrerade lista som man kom ifrån.
 * App.tsx rensar det när man går till en annan del av portalen (då börjar listan om på "Alla").
 */
export const ORDERS_VIEW_KEY = 'mbp_orders_view'
interface SavedView { filter: string; sort: SortState; search: string }
export function peekSavedView(): SavedView | null {
  try {
    const raw = sessionStorage.getItem(ORDERS_VIEW_KEY)
    if (!raw) return null
    const v = JSON.parse(raw)
    if (typeof v?.filter !== 'string' || typeof v?.sort?.key !== 'string' || (v.sort.dir !== 'asc' && v.sort.dir !== 'desc')) return null
    return { filter: v.filter, sort: v.sort, search: typeof v.search === 'string' ? v.search : '' }
  } catch { return null }
}

/** Patientens klinikval på en norsk order, med en liten markering om hen vill ha hjälp med tidbokning. */
function NoClinicCell({ o }: { o: Order }) {
  const label = noClinicLabel(o)
  const c = o.noClinic
  if (!label) return <span style={{ color: 'var(--ink-faint)', fontSize: 13 }} title="Inget klinikval sparat på ordern">—</span>
  return (
    <div style={{ minWidth: 0 }}>
      <div style={{ fontSize: 13, fontWeight: 600, color: 'var(--ink)', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={label}>{label}</div>
      <div style={{ fontSize: 12, color: 'var(--ink-faint)' }}>
        {c?.mode === 'other' ? 'Kit hem, tar prov hos vald klinik' : c?.mode === 'clinic' ? 'Provtagning på kliniken' : ''}
      </div>
      {c?.bookingHelp && !o.clinicBookedAt && (
        <div title={c.bookingWishes ? `Önskemål: ${c.bookingWishes}` : 'Patienten vill ha hjälp med tidbokning'} style={{
          display: 'inline-flex', alignItems: 'center', gap: 6, marginTop: 4, fontSize: 11.5, fontWeight: 700,
          padding: '2px 9px 2px 7px', borderRadius: 999, background: 'var(--amber-bg)', color: 'var(--amber-fg)',
        }}>
          <Icon name="clock" size={11} />Hjälp med bokning
        </div>
      )}
    </div>
  )
}

export function OrdersScreen({ orders, users, onOpen, onAssign, density = 'luftigt', loading, onRefresh, flash }: Props) {
  const restored = useRef<SavedView | null | undefined>(undefined)
  if (restored.current === undefined) restored.current = peekSavedView()
  const r0 = restored.current
  // Används en gång: nästa gång listan öppnas utan att man kommer från en order börjar den på "Alla".
  useEffect(() => { try { sessionStorage.removeItem(ORDERS_VIEW_KEY) } catch { /* ignore */ } }, [])
  const [search, setSearch]   = useState(r0?.search ?? '')
  const [filter, setFilter]   = useState(r0?.filter ?? 'all')
  const [sortState, setSort] = useState<SortState>(r0?.sort ?? DEFAULT_SORT)
  const [lastSeenOpen, setLastSeenOpen] = useState(false)
  const [brand, setBrandState] = useState<Brand>(loadBrand)
  const [marketState, setMarketState] = useState<'SE' | 'NO'>(() => { try { return localStorage.getItem('mbp_orders_market') === 'NO' ? 'NO' : 'SE' } catch { return 'SE' } })

  const [selected, setSelected] = useState<Set<number>>(new Set())
  const [confirm, setConfirm] = useState<'patient' | 'pdf' | null>(null)
  const [deleting, setDeleting] = useState(false)

  const setBrand = (b: Brand, m: 'SE' | 'NO' = 'SE') => {
    setSelected(new Set())
    setBrandState(b)
    setMarketState(m)
    try { localStorage.setItem('mbp_orders_brand', b); localStorage.setItem('mbp_orders_market', m) } catch { /* ignore */ }
  }
  // Fliken för Norge finns först när det finns en norsk order.
  const noCount = useMemo(() => orders.filter(isNoOrder).length, [orders])
  const market: 'SE' | 'NO' = brand === 'niptonline' ? marketState : 'SE'

  const brandCounts = useMemo(() => ({
    minablodprover: orders.filter(o => brandOf(o) === 'minablodprover').length,
    niptonline:     orders.filter(o => brandOf(o) === 'niptonline' && !isNoOrder(o)).length,
    provitalia:     orders.filter(o => brandOf(o) === 'provitalia').length,
  }), [orders])

  const brandOrders = useMemo(
    () => orders.filter(o => brandOf(o) === brand && (brand !== 'niptonline' || isNoOrder(o) === (market === 'NO'))),
    [orders, brand, market],
  )
  // Kolumnen "Provtagning" (har patienten rapporterat sin provtagning?) finns bara på niptonline-fliken.
  const showSampling = brand === 'niptonline'
  // Kolumnen "Vald klinik" (patientens val i kassan, och om hen vill ha hjälp med tidbokning) finns bara på niptonline.no-fliken.
  const showClinic = brand === 'niptonline' && market === 'NO'
  // "Lämnat prov"-filtret finns bara på niptonline-fliken; byter du flik faller listan tillbaka till "Alla".
  const isPv = brand === 'provitalia'
  const activeFilter = isPv
    ? (PV_FILTERS.some(f => f.key === filter) ? filter : 'all')
    : (filter.startsWith('pv_') || filter === 'journal' || ((filter === 'sampled' || filter === 'delivered' || filter === 'unread' || filter === 'nokit' || filter === 'drportal') && !showSampling) ? 'all' : filter)
  const visibleFilters = isPv ? PV_FILTERS : FILTERS.filter(f => (f.key !== 'sampled' && f.key !== 'delivered' && f.key !== 'unread' && f.key !== 'nokit' && f.key !== 'drportal') || showSampling)
  // Kolumnen "Provsvar levererat" (dagar sedan + enkätstatus) visas bara när det filtret är valt.
  const showDelivered = showSampling && activeFilter === 'delivered'
  // Beloppskolumnen visas bara under "Alla" (annars blir tabellen för bred).
  const showTotal = activeFilter === 'all'
  // Sorterar du på en kolumn som saknas på den här fliken (Provtagning/Provsvar levererat) används standardläget.
  const sort: SortState =
    (sortState.key === 'sampling' && !showSampling) ||
    (sortState.key === 'clinic' && !showClinic) ||
    (sortState.key === 'delivered' && !showDelivered) ||
    (sortState.key === 'total' && !showTotal) ? DEFAULT_SORT : sortState
  /** Öppna en order från listan och kom ihåg hur listan såg ut. */
  const openFromList = (id: number) => {
    try { sessionStorage.setItem(ORDERS_VIEW_KEY, JSON.stringify({ filter: activeFilter, sort: sortState, search })) } catch { /* ignore */ }
    onOpen(id)
  }
  const toggleSort = (key: SortKey) =>
    setSort(sort.key === key ? { key, dir: sort.dir === 'asc' ? 'desc' : 'asc' } : { key, dir: FIRST_DIR[key] })

  const filtered = useMemo(() => {
    let list = brandOrders

    if (activeFilter !== 'all') {
      if (activeFilter === 'pv_rattelse') {
        list = list.filter(hasOpenCorrection)
      } else if (activeFilter.startsWith('pv_')) {
        list = list.filter(o => o.provitalia?.stage === PV_STAGE_OF[activeFilter])
      } else if (activeFilter === 'flaggade') {
        list = list.filter(o => o.flaggad)
      } else if (activeFilter === 'remisser') {
        list = list.filter(needsRemiss)
      } else if (activeFilter === 'drportal') {
        list = list.filter(needsDrPortal)
      } else if (activeFilter === 'nokit') {
        list = list.filter(needsKitId)
      } else if (activeFilter === 'sampled') {
        list = list.filter(isAwaitingResult)
      } else if (activeFilter === 'delivered') {
        list = list.filter(o => !!o.niptResultDeliveredAt)
      } else if (activeFilter === 'unread') {
        list = list.filter(hasUnreadMessage)
      } else {
        list = list.filter(o => activeFilter === 'behandlas' ? isNewOrder(o) : o.status === activeFilter && !o.giddir)
      }
    }

    if (search) {
      const q = search.toLowerCase()
      list = list.filter(o =>
        o.customer.name.toLowerCase().includes(q) ||
        o.customer.email.toLowerCase().includes(q) ||
        String(o.number).includes(q) ||
        orderNo(o).toLowerCase().includes(q.replace(/[\s#]+/g, '')) ||
        (o.kitId ?? '').toLowerCase().includes(q) ||
        (o.kitIdHistory ?? []).some(h => h.id.toLowerCase().includes(q)) ||
        matchesSamplingDate(o, q) ||
        (o.customer.shipTo?.city ?? '').toLowerCase().includes(q) ||
        noClinicLabel(o).toLowerCase().includes(q) ||
        o.items.some(i => i.name.toLowerCase().includes(q))
      )
    }

    // "Saknar Provkit-ID": brådskande (kitet redan skickat / prov lämnat) överst, vald sortering gäller inom respektive grupp.
    if (activeFilter === 'nokit') {
      return [...list].sort((a, b) => (kitIdUrgent(b) ? 1 : 0) - (kitIdUrgent(a) ? 1 : 0) || compareOrders(a, b, sort))
    }
    // "Lämnat prov": ordrar som ännu inte överförts till Dr.Portal ligger alltid överst, vald sortering gäller inom respektive grupp.
    if (activeFilter === 'sampled') {
      return [...list].sort((a, b) => (a.drPortalAt ? 1 : 0) - (b.drPortalAt ? 1 : 0) || compareOrders(a, b, sort))
    }
    // "Alla": avbrutna ordrar ligger alltid längst ner, vald sortering gäller inom respektive grupp.
    if (activeFilter === 'all') {
      return [...list].sort((a, b) => (a.status === 'avbruten' ? 1 : 0) - (b.status === 'avbruten' ? 1 : 0) || compareOrders(a, b, sort))
    }
    return [...list].sort((a, b) => compareOrders(a, b, sort))
  }, [brandOrders, activeFilter, search, sort.key, sort.dir])

  const counts = useMemo(() => {
    const c: Record<string, number> = { all: brandOrders.length }
    c.pv_rattelse = brandOrders.filter(hasOpenCorrection).length
    for (const k of Object.keys(PV_STAGE_OF)) c[k] = brandOrders.filter(o => o.provitalia?.stage === PV_STAGE_OF[k]).length
    for (const f of FILTERS.slice(1)) {
      if (f.key === 'flaggade') c[f.key] = brandOrders.filter(o => o.flaggad).length
      else if (f.key === 'remisser') c[f.key] = brandOrders.filter(needsRemiss).length
      else if (f.key === 'drportal') c[f.key] = brandOrders.filter(needsDrPortal).length
      else if (f.key === 'nokit') c[f.key] = brandOrders.filter(needsKitId).length
      else if (f.key === 'sampled') c[f.key] = brandOrders.filter(isAwaitingResult).length
      else if (f.key === 'delivered') c[f.key] = brandOrders.filter(o => !!o.niptResultDeliveredAt).length
      else if (f.key === 'unread') c[f.key] = brandOrders.filter(hasUnreadMessage).length
      else c[f.key] = brandOrders.filter(o => f.key === 'behandlas' ? isNewOrder(o) : o.status === f.key && !o.giddir).length
    }
    return c
  }, [brandOrders])

  // Ordrar där kitet redan är skickat (Färdigbehandlad) eller patienten lämnat prov men Provkit-ID saknas.
  const urgentKit = useMemo(() => (showSampling ? brandOrders.filter(kitIdUrgent) : []), [brandOrders, showSampling])

  const rowPad = density === 'kompakt' ? '10px 16px' : '15px 16px'
  const avatarSize = density === 'kompakt' ? 28 : 34

  const activeBrand = BRANDS.find(b => b.key === brand)!

  // Flerval (bara Provitalia-fliken): markera kvitterade ordrar och radera flera åt gången.
  const selectable = isPv ? filtered.filter(canSelect) : []
  const allChecked = selectable.length > 0 && selectable.every(o => selected.has(o.id))
  const selectedOrders = filtered.filter(o => selected.has(o.id))
  const nPatient = selectedOrders.filter(o => o.provitalia?.result?.canDeletePatient).length
  const nPdf = selectedOrders.filter(o => o.provitalia?.result?.canDeletePdf).length
  const readyCount = isPv ? filtered.filter(o => o.provitalia?.result?.canDeletePatient).length : 0
  const toggleOne = (id: number) => setSelected(prev => { const n = new Set(prev); if (n.has(id)) n.delete(id); else n.add(id); return n })
  const toggleAll = () => setSelected(allChecked ? new Set() : new Set(selectable.map(o => o.id)))
  const selectReady = () => setSelected(new Set(filtered.filter(o => o.provitalia?.result?.canDeletePatient).map(o => o.id)))

  const runDelete = async () => {
    if (!confirm) return
    const eligible = selectedOrders.filter(o => confirm === 'patient' ? o.provitalia?.result?.canDeletePatient : o.provitalia?.result?.canDeletePdf)
    setDeleting(true)
    try {
      const r = await provitaliaApi.deleteBulk(eligible.map(o => o.id), confirm)
      flash?.(`${r.deleted} ${confirm === 'patient' ? 'ordrar: patientuppgifter raderade' : 'PDF-filer raderade'}${r.skipped ? `, ${r.skipped} hoppades över` : ''}`)
      setSelected(new Set()); setConfirm(null); onRefresh?.()
    } catch (e: any) { flash?.(e.message ?? 'Kunde inte radera') } finally { setDeleting(false) }
  }

  return (
    <div style={{ animation: 'fadeUp .35s ease' }}>
      {/* Varumärkesflikar */}
      <div style={{
        display: 'flex', gap: 4, marginBottom: 18, padding: 4,
        background: 'var(--surface-2)', borderRadius: 'var(--r-btn)', width: 'fit-content', maxWidth: '100%',
        flexWrap: 'wrap',
      }}>
        {BRANDS.flatMap(b => {
          const se = { ...b, tab: b.key as string, market: 'SE' as 'SE' | 'NO', count: brandCounts[b.key], label: b.key === 'niptonline' ? '🇸🇪 niptonline.se' : b.label }
          return b.key === 'niptonline'
            ? [se, { ...se, tab: 'niptonline_no', market: 'NO' as const, label: '🇳🇴 niptonline.no', count: noCount }]
            : [se]
        }).map(b => {
          const on = b.key === brand && b.market === market
          return (
            <button
              key={b.tab}
              onClick={() => setBrand(b.key, b.market)}
              style={{
                display: 'flex', alignItems: 'center', gap: 9,
                padding: '9px 16px', borderRadius: 'calc(var(--r-btn) - 3px)', border: 'none',
                background: on ? 'var(--surface)' : 'transparent',
                boxShadow: on ? '0 1px 3px rgba(15,23,42,.10)' : 'none',
                color: on ? 'var(--ink)' : 'var(--ink-faint)',
                fontSize: 13.5, fontWeight: 700, cursor: 'pointer', transition: 'all .12s',
              }}
            >
              <span style={{ width: 8, height: 8, borderRadius: 999, background: b.accent, flexShrink: 0 }} />
              {b.label}
              <span style={{
                fontSize: 11, fontWeight: 700, padding: '1px 7px', borderRadius: 999,
                background: on ? b.soft : 'var(--surface)',
                color: on ? b.softText : 'var(--ink-faint)',
              }}>
                {b.count}
              </span>
            </button>
          )
        })}
      </div>

      {/* Header */}
      <div style={{
        display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between',
        flexWrap: 'wrap', gap: 12, marginBottom: 20,
      }}>
        <div>
          <h1>Beställningar</h1>
          <p style={{ fontSize: 13, color: 'var(--ink-faint)', marginTop: 3 }}>
            {brandOrders.length} {market === 'NO' ? 'niptonline.no' : activeBrand.label}-ordrar synkade från WooCommerce
          </p>
        </div>
        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
          <button
            onClick={() => setLastSeenOpen(true)}
            style={{
              display: 'flex', alignItems: 'center', gap: 7,
              padding: '9px 14px', borderRadius: 'var(--r-btn)', border: '1.5px solid var(--line)',
              background: 'var(--surface)', color: 'var(--ink-soft)',
              fontSize: 13.5, fontWeight: 600, cursor: 'pointer',
            }}
          >
            <Icon name="clock" size={15} />
            Senast inloggad
          </button>
          <Menu
            trigger={
              <button style={{
                display: 'flex', alignItems: 'center', gap: 7,
                padding: '9px 14px', borderRadius: 'var(--r-btn)',
                border: '1.5px solid var(--line)', background: 'var(--surface)',
                fontSize: 13.5, fontWeight: 600, color: 'var(--ink-soft)', cursor: 'pointer',
              }}>
                <Icon name="chevDown" size={14} />
                Sortera
              </button>
            }
          >
            {SORT_OPTIONS.map(o => (
              <MenuItem key={o.label} icon={sort.key === o.state.key && sort.dir === o.state.dir ? 'check' : undefined} onClick={() => setSort(o.state)}>
                {o.label}
              </MenuItem>
            ))}
          </Menu>
        </div>
      </div>

      {/* Varning: Provkit-ID saknas på order där kitet redan är på väg / prov är lämnat */}
      {urgentKit.length > 0 && (
        <button
          onClick={() => { setSelected(new Set()); setFilter('nokit') }}
          style={{
            display: 'flex', alignItems: 'center', gap: 12, width: '100%', textAlign: 'left', marginBottom: 14,
            padding: '12px 16px', borderRadius: 12, cursor: 'pointer',
            background: 'var(--danger-bg)', border: '1.5px solid var(--danger)', color: 'var(--danger)',
          }}
        >
          <Icon name="alert" size={18} />
          <span style={{ fontSize: 13.5, fontWeight: 600, flex: 1 }}>
            {urgentKit.length === 1 ? '1 order saknar' : `${urgentKit.length} ordrar saknar`} Provkit-ID trots att provkitet är skickat eller provet lämnat
            {' '}({urgentKit.slice(0, 8).map(o => orderNo(o)).join(', ')}{urgentKit.length > 8 ? ' …' : ''}). Klicka för att visa.
          </span>
        </button>
      )}

      {/* Sökruta */}
      <div style={{ position: 'relative', marginBottom: 16 }}>
        <span style={{ position: 'absolute', left: 14, top: '50%', transform: 'translateY(-50%)', color: 'var(--ink-faint)', display: 'flex', pointerEvents: 'none' }}>
          <Icon name="search" size={17} />
        </span>
        <input
          placeholder="Sök på namn, e-post, ordernummer, Provkit-ID, provtagningsdatum, stad eller produkt…"
          value={search}
          onChange={e => setSearch(e.target.value)}
          style={{ width: '100%', height: 44, padding: '0 16px 0 44px' }}
        />
      </div>

      {/* Filtertabbar */}
      <div style={{ display: 'flex', gap: 6, marginBottom: 16, overflowX: 'auto', paddingBottom: 4 }}>
        {visibleFilters.map(f => (
          <button
            key={f.key}
            onClick={() => {
              setSelected(new Set())
              setFilter(f.key)
              // Senast levererat överst (klicka på rubriken för att vända på ordningen).
              if (f.key === 'delivered') setSort({ key: 'delivered', dir: FIRST_DIR.delivered })
            }}
            style={{
              display: 'flex', alignItems: 'center', gap: 6,
              padding: '7px 14px', borderRadius: 999,
              border: '1.5px solid ' + ((f.key === 'nokit' || f.key === 'flaggade' || f.key === 'pv_rattelse' || ACTION_FILTERS.includes(f.key)) && (counts[f.key] ?? 0) > 0 ? 'var(--danger)' : activeFilter === f.key ? 'var(--teal)' : 'var(--line)'),
              background: activeFilter === f.key ? 'var(--teal-50)' : 'var(--surface)',
              color: (f.key === 'nokit' || f.key === 'flaggade' || f.key === 'pv_rattelse' || ACTION_FILTERS.includes(f.key)) && (counts[f.key] ?? 0) > 0 ? 'var(--danger)' : activeFilter === f.key ? 'var(--teal-700)' : 'var(--ink-soft)',
              fontSize: 13, fontWeight: 600, cursor: 'pointer', whiteSpace: 'nowrap',
              transition: 'all .12s',
            }}
          >
            {f.key === 'flaggade' && <Icon name="flag" size={13} />}
            {f.key === 'fardighbehandlad' && brand === 'niptonline' ? 'Provkit skickat' : f.label}
            <span style={ACTION_FILTERS.includes(f.key) && (counts[f.key] ?? 0) > 0 ? {
              fontSize: 12.5, fontWeight: 800, padding: '1px 8px', borderRadius: 999, minWidth: 22, textAlign: 'center',
              background: 'var(--danger)', color: '#fff',
            } : {
              fontSize: 11, fontWeight: 700, padding: '1px 7px', borderRadius: 999,
              background: (f.key === 'nokit' || f.key === 'flaggade' || f.key === 'pv_rattelse') && (counts[f.key] ?? 0) > 0 ? 'var(--danger-bg)' : activeFilter === f.key ? 'var(--teal-100)' : 'var(--surface-2)',
              color: (f.key === 'nokit' || f.key === 'flaggade' || f.key === 'pv_rattelse') && (counts[f.key] ?? 0) > 0 ? 'var(--danger)' : activeFilter === f.key ? 'var(--teal-700)' : 'var(--ink-faint)',
            }}>
              {counts[f.key] ?? 0}
            </span>
          </button>
        ))}
      </div>

      {/* Provitalia: radering av flera ordrar åt gången */}
      {isPv && (readyCount > 0 || selected.size > 0) && (
        <div style={{
          display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 14,
          padding: '12px 16px', borderRadius: 12,
          background: selected.size > 0 ? 'var(--teal-50)' : 'var(--amber-bg)',
          border: '1px solid ' + (selected.size > 0 ? 'var(--teal-100)' : 'transparent'),
        }}>
          {selected.size === 0 ? (
            <>
              <span style={{ fontSize: 13.5, fontWeight: 600, color: 'var(--amber-fg)' }}>
                {readyCount} {readyCount === 1 ? 'order är' : 'ordrar är'} redo att raderas (Provitalia har hämtat provsvaret)
              </span>
              <Button variant="secondary" size="sm" onClick={selectReady}>Markera alla</Button>
            </>
          ) : (
            <>
              <span style={{ fontSize: 13.5, fontWeight: 700, color: 'var(--teal-700)' }}>{selected.size} markerade</span>
              <Button variant="danger" size="sm" icon="trash" disabled={nPatient === 0} onClick={() => setConfirm('patient')}>
                Radera patientuppgifter ({nPatient})
              </Button>
              <Button variant="secondary" size="sm" icon="trash" disabled={nPdf === 0} onClick={() => setConfirm('pdf')}>
                Radera PDF ({nPdf})
              </Button>
              <Button variant="secondary" size="sm" onClick={() => setSelected(new Set())}>Avmarkera</Button>
            </>
          )}
        </div>
      )}

      {/* Tabell (desktop) / Kort (mobil) */}
      <Card padding={0}>
        {loading ? (
          <div style={{ padding: 40, textAlign: 'center', color: 'var(--ink-faint)', display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 10 }}>
            <Icon name="loader" size={20} style={{ animation: 'spin .8s linear infinite' }} />
            Hämtar beställningar…
          </div>
        ) : filtered.length === 0 ? (
          <div style={{ padding: 48, textAlign: 'center', color: 'var(--ink-faint)' }}>
            <Icon name="search" size={32} style={{ display: 'block', margin: '0 auto 12px', opacity: .3 }} />
            <p style={{ fontSize: 15, fontWeight: 600, color: 'var(--ink-soft)', marginBottom: 4 }}>Inga beställningar hittades</p>
            <p style={{ fontSize: 13.5 }}>Prova att ändra sökord eller filter.</p>
          </div>
        ) : (
          <>
            {/* Desktop-tabell */}
            <div className="hide-mobile" style={{ overflowX: 'auto' }}>
              <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                <thead>
                  <tr style={{ borderBottom: '1px solid var(--line)' }}>
                    {isPv && (
                      <th style={{ width: 36, padding: '12px 0 12px 16px' }}>
                        <input type="checkbox" aria-label="Markera alla som går att radera" checked={allChecked} disabled={selectable.length === 0} onChange={toggleAll}
                          title={selectable.length === 0 ? 'Inga ordrar är redo att raderas' : 'Markera alla som går att radera'} />
                      </th>
                    )}
                    {([
                      { label: 'Order',   key: 'number' },
                      { label: 'Kund',    key: 'name' },
                      { label: 'Produkt', key: 'product' },
                      ...(showClinic ? [{ label: 'Vald klinik', key: 'clinic' }] : []),
                      { label: 'Datum',   key: 'date' },
                      ...(showTotal ? [{ label: 'Belopp', key: 'total' }] : []),
                      ...(showSampling ? [{ label: 'Provtagning', key: 'sampling' }] : []),
                      ...(showDelivered ? [{ label: 'Provsvar levererat', key: 'delivered' }] : []),
                      { label: 'Status',  key: 'status' },
                      { label: '',        key: null },
                    ] as { label: string; key: SortKey | null }[]).map((c, i) => {
                      const active = c.key !== null && sort.key === c.key
                      return (
                        <th
                          key={c.label || i}
                          aria-sort={active ? (sort.dir === 'asc' ? 'ascending' : 'descending') : undefined}
                          style={{ textAlign: 'left', padding: '12px 16px', fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)' }}
                        >
                          {c.key ? (
                            <button
                              type="button"
                              onClick={() => toggleSort(c.key as SortKey)}
                              title={`Sortera på ${c.label.toLowerCase()}${active ? (sort.dir === 'asc' ? ' (stigande, klicka för fallande)' : ' (fallande, klicka för stigande)') : ''}`}
                              style={{
                                display: 'inline-flex', alignItems: 'center', gap: 4, padding: 0, border: 'none', background: 'none',
                                font: 'inherit', fontWeight: 600, textAlign: 'left', cursor: 'pointer',
                                color: active ? 'var(--ink)' : 'inherit',
                              }}
                            >
                              {c.label}
                              <Icon
                                name="chevDown" size={13}
                                style={{ opacity: active ? 1 : 0.3, transform: active && sort.dir === 'asc' ? 'rotate(180deg)' : undefined, flexShrink: 0 }}
                              />
                            </button>
                          ) : c.label}
                        </th>
                      )
                    })}
                  </tr>
                </thead>
                <tbody>
                  {filtered.map(o => (
                    <tr
                      key={o.id}
                      onClick={() => openFromList(o.id)}
                      style={{ cursor: 'pointer', borderBottom: '1px solid var(--line)', transition: 'background .1s' }}
                      onMouseEnter={e => (e.currentTarget.style.background = 'var(--surface-2)')}
                      onMouseLeave={e => (e.currentTarget.style.background = 'transparent')}
                    >
                      {isPv && (
                        <td style={{ width: 36, padding: rowPad, paddingRight: 0 }} onClick={e => e.stopPropagation()}>
                          <input type="checkbox" aria-label={`Markera order ${orderNo(o)}`} checked={selected.has(o.id)} disabled={!canSelect(o)} onChange={() => toggleOne(o.id)}
                            title={canSelect(o) ? undefined : 'Kan raderas när Provitalia har kvitterat hämtat provsvar'} />
                        </td>
                      )}
                      <td style={{ padding: rowPad }}>
                        <span style={{ fontFamily: 'var(--font-mono)', fontSize: 13, color: 'var(--teal-700)', fontWeight: 600 }}>
                          {orderNo(o)}
                        </span>
                        {o.flaggad && <span title={flagTitle(o)} style={{ display: 'inline-flex', verticalAlign: '-2px' }}><Icon name="flag" size={13} style={{ color: 'var(--danger)', marginLeft: 6 }} /></span>}
                        {kitIdUrgent(o) && <div style={{ marginTop: 4 }}><KitMissingChip /></div>}
                        {o.fromAds && <div style={{ marginTop: 4 }}><AdsBadge show small /></div>}
                      </td>
                      <td style={{ padding: rowPad }}>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
                          <div style={{ position: 'relative', flexShrink: 0 }}>
                            <Avatar name={nameOf(o)} size={avatarSize} />
                            {o.unseenEventTypes.length > 0 && (
                              <span style={{
                                position: 'absolute', top: -2, right: -2, width: 11, height: 11,
                                borderRadius: 999, background: 'var(--teal)', border: '2px solid var(--surface)',
                              }} />
                            )}
                          </div>
                          <div>
                            <div style={{ fontSize: 13.5, fontWeight: 600 }}>{nameOf(o)}</div>
                            <div style={{ fontSize: 12, color: 'var(--ink-faint)' }}>{o.customer.email}</div>
                            {o.unseenEventTypes.length > 0 && (
                              <div style={{
                                display: 'inline-flex', alignItems: 'center', gap: 6, marginTop: 5,
                                fontSize: 11.5, fontWeight: 700, padding: '3px 10px 3px 8px', borderRadius: 999,
                                background: 'var(--teal-50)', color: 'var(--teal-700)',
                              }}>
                                <span style={{ width: 6, height: 6, borderRadius: 999, background: 'var(--teal)' }} />
                                {EVENT_TYPE_LABELS[primaryEvent(o)]}
                              </div>
                            )}
                          </div>
                        </div>
                      </td>
                      <td style={{ padding: rowPad, maxWidth: showDelivered ? 120 : 200 }}>
                        <div style={{ fontSize: 13, color: 'var(--ink-soft)', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                          {o.items[0]?.name ?? '—'}
                        </div>
                      </td>
                      {showClinic && (
                        <td style={{ padding: rowPad, maxWidth: 230 }}>
                          <NoClinicCell o={o} />
                        </td>
                      )}
                      <td style={{ padding: rowPad, fontSize: 13, color: 'var(--ink-faint)', whiteSpace: 'nowrap' }}>
                        {fmtDate(o.created)}
                      </td>
                      {showTotal && (
                        <td style={{ padding: rowPad, fontSize: 13.5, fontWeight: 600, whiteSpace: 'nowrap' }}>
                          {kr(o.total, o.currency)}
                        </td>
                      )}
                      {showSampling && (
                        <td style={{ padding: rowPad, whiteSpace: 'nowrap' }}>
                          {o.samplingStatus === 'submitted' ? (
                            <>
                            <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: 13, fontWeight: 600, color: 'var(--green-fg)' }}
                              title={o.samplingSubmittedAt ? `Rapporterad ${fmtDate(o.samplingSubmittedAt)}` : 'Provtagning rapporterad'}>
                              Lämnat prov
                              <span aria-hidden="true" style={{
                                width: 18, height: 18, borderRadius: '50%', background: 'var(--green-bg)', color: 'var(--green-fg)',
                                display: 'inline-flex', alignItems: 'center', justifyContent: 'center',
                              }}><Icon name="check" size={12} /></span>
                            </span>
                            {o.samplingDate && (
                              <div style={{ marginTop: 3, fontSize: 12, color: 'var(--ink-faint)' }}>
                                {o.samplingDate}{o.samplingTime ? ` kl ${o.samplingTime}` : ''}
                              </div>
                            )}
                            <div style={{ marginTop: 5 }}><DrPortalMark o={o} /></div>
                            </>
                          ) : (
                            <span style={{ color: 'var(--ink-faint)' }} aria-label="Provtagning inte rapporterad" title="Provtagning inte rapporterad">—</span>
                          )}
                        </td>
                      )}
                      {showDelivered && (
                        <td style={{ padding: rowPad, whiteSpace: 'nowrap' }}>
                          <div style={{ fontSize: 13, fontWeight: 600, color: 'var(--ink)' }}
                            title={o.niptResultDeliveredAt ? `Levererat ${fmtDate(o.niptResultDeliveredAt)}` : undefined}>
                            {daysAgoLabel(o.niptResultDeliveredAt)}
                          </div>
                          <div style={{ marginTop: 4 }}><SurveyBadge o={o} /></div>
                        </td>
                      )}
                      <td style={{ padding: rowPad }}>
                        <StatusChip status={o.status} small closed={!!o.niptClosedAt} brand={brandOf(o)} progress={o} provStage={provStageKey(o.provitalia)} />
                      </td>
                      <td style={{ padding: rowPad }}>
                        <Icon name="chevRight" size={16} style={{ color: 'var(--ink-faint)' }} />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            {/* Mobilkort */}
            <div className="hide-desktop" style={{ display: 'flex', flexDirection: 'column' }}>
              {filtered.map((o, i) => (
                <button
                  key={o.id}
                  onClick={() => openFromList(o.id)}
                  style={{
                    display: 'block', width: '100%', textAlign: 'left',
                    padding: '14px 16px', background: 'none', border: 'none', cursor: 'pointer',
                    borderBottom: i < filtered.length - 1 ? '1px solid var(--line)' : 'none',
                    transition: 'background .1s',
                  }}
                  onMouseEnter={e => (e.currentTarget.style.background = 'var(--surface-2)')}
                  onMouseLeave={e => (e.currentTarget.style.background = 'transparent')}
                >
                  <div style={{ display: 'flex', alignItems: o.fromAds ? 'flex-start' : 'center', gap: 12, marginBottom: 8 }}>
                    <div style={{ flexShrink: 0, width: 38, display: 'flex', flexDirection: 'column', alignItems: 'center' }}>
                      <div style={{ position: 'relative' }}>
                        <Avatar name={nameOf(o)} size={38} />
                        {o.unseenEventTypes.length > 0 && (
                          <span style={{
                            position: 'absolute', top: -2, right: -2, width: 11, height: 11,
                            borderRadius: 999, background: 'var(--teal)', border: '2px solid var(--surface)',
                          }} />
                        )}
                      </div>
                      {o.fromAds && <div style={{ marginTop: 5 }}><AdsBadge show small /></div>}
                    </div>
                    <div style={{ flex: 1, minWidth: 0 }}>
                      <div style={{ fontSize: 14, fontWeight: 700 }}>{nameOf(o)}</div>
                      <div style={{ fontSize: 12, color: 'var(--ink-faint)' }}>
                        {orderNo(o)} · {fmtDate(o.created)}
                        {o.flaggad && <Icon name="flag" size={12} style={{ color: 'var(--danger)', marginLeft: 6, verticalAlign: '-1px' }} />}
                      </div>
                      {kitIdUrgent(o) && <div style={{ marginTop: 4 }}><KitMissingChip /></div>}
                    </div>
                    <div style={{ fontSize: 14, fontWeight: 700, whiteSpace: 'nowrap' }}>{kr(o.total, o.currency)}</div>
                  </div>
                  <div style={showDelivered
                    ? { display: 'flex', flexDirection: 'column', alignItems: 'flex-start', paddingLeft: 50, gap: 6 }
                    : { display: 'flex', alignItems: 'center', justifyContent: 'space-between', paddingLeft: 50, gap: 8 }}>
                    <span style={{ fontSize: 12.5, color: 'var(--ink-soft)', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', maxWidth: showDelivered ? '100%' : 140 }}>
                      {o.unseenEventTypes.length > 0 ? EVENT_TYPE_LABELS[primaryEvent(o)] : (o.items[0]?.name ?? '—')}
                    </span>
                    {showDelivered && (
                      <span style={{ display: 'inline-flex', alignItems: 'center', flexWrap: 'wrap', gap: '4px 8px', fontSize: 12, color: 'var(--ink-soft)' }}>
                        Levererat {daysAgoLabel(o.niptResultDeliveredAt)} <SurveyBadge o={o} />
                      </span>
                    )}
                    {showSampling && !showDelivered && o.samplingStatus === 'submitted' && (
                      <span style={{ display: 'inline-flex', alignItems: 'center', gap: 4, fontSize: 12, fontWeight: 600, color: 'var(--green-fg)', whiteSpace: 'nowrap' }}>
                        <Icon name="check" size={13} />Lämnat prov <DrPortalMark o={o} />
                      </span>
                    )}
                    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6 }}><StatusChip status={o.status} small closed={!!o.niptClosedAt} brand={brandOf(o)} progress={o} provStage={provStageKey(o.provitalia)} /></span>
                  </div>
                  {showClinic && (
                    <div style={{ paddingLeft: 50, marginTop: 8 }}><NoClinicCell o={o} /></div>
                  )}
                </button>
              ))}
            </div>
          </>
        )}
      </Card>

      <ConfirmModal
        open={confirm !== null}
        onClose={() => !deleting && setConfirm(null)}
        onConfirm={runDelete}
        title={confirm === 'pdf' ? `Radera ${nPdf} PDF-filer` : `Radera patientuppgifter för ${nPatient} ordrar`}
        confirmLabel="Radera permanent"
        danger
        loading={deleting}
        body={confirm === 'pdf' ? (
          <>PDF-filerna för {nPdf} {nPdf === 1 ? 'order' : 'ordrar'} raderas från servern. Provitalia kan då inte hämta dem igen. Det går inte att ångra.
            {nPdf < selected.size && <p style={{ marginTop: 10, fontSize: 13, color: 'var(--ink-soft)' }}>{selected.size - nPdf} markerade ordrar saknar PDF eller är redan raderade och hoppas över.</p>}</>
        ) : (
          <>Namn, e-post, telefon, adress och personnummer raderas permanent för {nPatient} {nPatient === 1 ? 'order' : 'ordrar'}
            {' '}({selectedOrders.filter(o => o.provitalia?.result?.canDeletePatient).slice(0, 12).map(o => orderNo(o)).join(', ')}{nPatient > 12 ? ' …' : ''}).
            Ordernummer, paket och belopp finns kvar. Det går inte att ångra.
            {nPatient < selected.size && <p style={{ marginTop: 10, fontSize: 13, color: 'var(--ink-soft)' }}>{selected.size - nPatient} markerade ordrar hoppas över (redan raderade).</p>}</>
        )}
      />

      <LastSeenModal open={lastSeenOpen} onClose={() => setLastSeenOpen(false)} orders={orders} onOpen={onOpen} onRefresh={onRefresh} />
    </div>
  )
}

/**
 * "Remisser att skicka": ordrar där remissen ännu inte är markerad som skickad i Giddir och/eller LabPortalen (båda
 * systemen ska ha den). Ordrar som kommit längre faller bort: patienten har lämnat prov, provsvaret är levererat eller
 * ärendet är avslutat. Avbrutna och återbetalda ordrar behöver ingen remiss. Provitalia: bara ärenden som är nya
 * (inte "Remisser skickade" och inte längre fram).
 */
function needsRemiss(o: Order): boolean {
  if (o.status === 'avbruten' || o.status === 'aterbetald') return false
  if (o.samplingStatus === 'submitted' || o.niptResultDeliveredAt || o.niptClosedAt) return false
  if (o.provitalia && (o.provitalia.stage !== 'ny' || o.remisserDoneAt)) return false
  return !o.remissGiddirAt || !o.remissLpAt
}

/**
 * Provtagningsdatum som patienten rapporterat (ÅÅÅÅ-MM-DD) matchar söktexten?
 * Godtar helt datum (2026-11-25), delar (11-25) och svensk dag/månad (25/11 eller 25.11).
 */
function matchesSamplingDate(o: Order, q: string): boolean {
  if (o.samplingStatus !== 'submitted' || !o.samplingDate) return false
  const dm = q.match(/^(\d{1,2})[/.](\d{1,2})$/)
  const needle = dm ? `${dm[2].padStart(2, '0')}-${dm[1].padStart(2, '0')}` : q.replace(/[/.]/g, '-')
  return /\d/.test(needle) && o.samplingDate.includes(needle)
}

/**
 * niptonline: betald order som ännu inte är avslutad/journalförd men saknar Provkit-ID.
 * Obetalda, avbrutna och återbetalda ordrar räknas inte.
 */
function needsKitId(o: Order): boolean {
  return brandOf(o) === 'niptonline'
    && (o.status === 'behandlas' || o.status === 'fardighbehandlad')
    && o.payment.status === 'betald'
    && !o.giddir && !o.niptClosedAt
    && !(o.kitId ?? '').trim()
}

/** Provkit-ID saknas fast kitet redan är skickat (Färdigbehandlad) eller patienten har lämnat prov: måste registreras nu. */
function kitIdUrgent(o: Order): boolean {
  return needsKitId(o) && (o.status === 'fardighbehandlad' || o.samplingStatus === 'submitted')
}

function KitMissingChip() {
  return (
    <span title="Provkit-ID är inte registrerat. Öppna ordern och fyll i det." style={{
      display: 'inline-flex', alignItems: 'center', gap: 4, padding: '2px 8px', borderRadius: 999,
      background: 'var(--danger-bg)', color: 'var(--danger)', fontSize: 11, fontWeight: 700, whiteSpace: 'nowrap',
    }}>
      <Icon name="alert" size={11} /> Saknar Provkit-ID
    </span>
  )
}

/** "Till Dr.Portal": patienten har rapporterat provtagning men ordern är inte markerad som överförd till Dr.Portal. Avbrutna/återbetalda ordrar räknas inte. */
function needsDrPortal(o: Order): boolean {
  if (o.status === 'avbruten' || o.status === 'aterbetald') return false
  return o.samplingStatus === 'submitted' && !o.drPortalAt
}

/** Filter som kräver åtgärd: siffran visas som en tydlig röd bricka så länge den är över 0. */
const ACTION_FILTERS = ['remisser', 'drportal']

/** Lämnat prov men provsvaret är inte levererat än (det som "Lämnat prov"-filtret visar). */
function isAwaitingResult(o: Order): boolean {
  return o.samplingStatus === 'submitted' && !o.niptResultDeliveredAt
}

/** Geneplanet-loggan: full färg om patienten är överförd till Dr.Portal, annars nedtonad och grå. */
function DrPortalMark({ o }: { o: Order }) {
  const done = !!o.drPortalAt
  const title = done
    ? `Överförd till Dr.Portal ${fmtDate(o.drPortalAt!)}${o.drPortalBy ? ' av ' + o.drPortalBy : ''}`
    : 'Inte överförd till Dr.Portal'
  return (
    <img
      src={geneplanetIcon} alt={title} title={title} height={14}
      style={{ display: 'block', height: 14, width: 'auto', opacity: done ? 1 : 0.3, filter: done ? 'none' : 'grayscale(1)' }}
    />
  )
}

/** Enkätens läge för en order med levererat provsvar. */
function SurveyBadge({ o }: { o: Order }) {
  const st = surveyState(o)
  const base = { display: 'inline-flex', alignItems: 'center', gap: 5, fontSize: 11.5, fontWeight: 700, padding: '2px 9px', borderRadius: 999 } as const
  if (st === 'answered') {
    return <span style={{ ...base, background: 'var(--green-bg)', color: 'var(--green-fg)' }}><Icon name="check" size={12} />Enkät besvarad</span>
  }
  if (o.niptClosedAt) {
    return <span style={{ ...base, background: 'var(--surface-2)', color: 'var(--ink-faint)' }}>Ärendet avslutat</span>
  }
  if (st === 'sent') {
    if (!o.niptSurveySentAt && o.niptSurveyShownAt) {
      return <span style={{ ...base, background: 'var(--amber-bg)', color: 'var(--amber-fg)' }} title={`Visas för patienten sedan ${fmtDate(o.niptSurveyShownAt)} (inget mejl)`}>Enkät visad {daysAgoLabel(o.niptSurveyShownAt)}</span>
    }
    return <span style={{ ...base, background: 'var(--amber-bg)', color: 'var(--amber-fg)' }} title={o.niptSurveySentAt ? `Skickad ${fmtDate(o.niptSurveySentAt)}` : undefined}>Enkät skickad {daysAgoLabel(o.niptSurveySentAt)}</span>
  }
  return <span style={{ ...base, background: 'var(--surface-2)', color: 'var(--ink-soft)' }}>Enkät ej skickad</span>
}
