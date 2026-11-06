import { useState, useMemo } from 'react'
import { Card } from '../ui/Card'
import { Icon } from '../ui/Icon'
import { StatusChip } from '../ui/StatusChip'
import { AdsBadge } from '../ui/AdsBadge'
import { Avatar } from '../ui/Avatar'
import { Menu, MenuItem } from '../ui/Menu'
import { Button } from '../ui/Button'
import { ConfirmModal } from '../ui/Modal'
import { Order, OrderStatus, PortalUser, STATUSES, EVENT_TYPE_LABELS, Brand } from '../../types'
import { kr, fmtDate, daysAgoLabel, surveyState } from '../../lib/utils'
import { BRANDS, brandOf, provStageKey } from '../../lib/brands'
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
  { key: 'behandlas',        label: 'Behandlas' },
  { key: 'fardighbehandlad', label: 'Färdigbehandlad' },
  { key: 'sampled',          label: 'Lämnat prov' },        // bara niptonline: provtagning rapporterad, provsvar inte levererat än
  { key: 'delivered',        label: 'Provsvar levererat' }, // bara niptonline: provsvaret är markerat som levererat
  { key: 'journal',          label: 'Flyttad till journal' },
  { key: 'aterbetald',       label: 'Återbetald' },
  { key: 'avbruten',         label: 'Avbrutna' },
]

// Provitalia-flikens egna filter: efter ärendets steg (inte WooCommerce-status).
const PV_FILTERS: { key: string; label: string }[] = [
  { key: 'all',        label: 'Alla' },
  { key: 'pv_ny',      label: 'Nya' },
  { key: 'pv_remiss',  label: 'Remiss skickad' },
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

export function OrdersScreen({ orders, users, currentUser, onOpen, onAssign, density = 'luftigt', loading, onRefresh, flash }: Props) {
  const [search, setSearch]   = useState('')
  const [filter, setFilter]   = useState('all')
  const [sortState, setSort] = useState<SortState>(DEFAULT_SORT)
  const [myOrders, setMyOrders] = useState(false)
  const [brand, setBrandState] = useState<Brand>(loadBrand)

  const [selected, setSelected] = useState<Set<number>>(new Set())
  const [confirm, setConfirm] = useState<'patient' | 'pdf' | null>(null)
  const [deleting, setDeleting] = useState(false)

  const setBrand = (b: Brand) => {
    setSelected(new Set())
    setBrandState(b)
    try { localStorage.setItem('mbp_orders_brand', b) } catch { /* ignore */ }
  }

  const brandCounts = useMemo(() => ({
    minablodprover: orders.filter(o => brandOf(o) === 'minablodprover').length,
    niptonline:     orders.filter(o => brandOf(o) === 'niptonline').length,
    provitalia:     orders.filter(o => brandOf(o) === 'provitalia').length,
  }), [orders])

  const brandOrders = useMemo(() => orders.filter(o => brandOf(o) === brand), [orders, brand])
  // Kolumnen "Provtagning" (har patienten rapporterat sin provtagning?) finns bara på niptonline-fliken.
  const showSampling = brand === 'niptonline'
  // "Lämnat prov"-filtret finns bara på niptonline-fliken; byter du flik faller listan tillbaka till "Alla".
  const isPv = brand === 'provitalia'
  const activeFilter = isPv
    ? (PV_FILTERS.some(f => f.key === filter) ? filter : 'all')
    : (filter.startsWith('pv_') || ((filter === 'sampled' || filter === 'delivered') && !showSampling) ? 'all' : filter)
  const visibleFilters = isPv ? PV_FILTERS : FILTERS.filter(f => (f.key !== 'sampled' && f.key !== 'delivered') || showSampling)
  // Kolumnen "Provsvar levererat" (dagar sedan + enkätstatus) visas bara när det filtret är valt.
  const showDelivered = showSampling && activeFilter === 'delivered'
  // Beloppskolumnen visas bara under "Alla" (annars blir tabellen för bred).
  const showTotal = activeFilter === 'all'
  // Sorterar du på en kolumn som saknas på den här fliken (Provtagning/Provsvar levererat) används standardläget.
  const sort: SortState =
    (sortState.key === 'sampling' && !showSampling) ||
    (sortState.key === 'delivered' && !showDelivered) ||
    (sortState.key === 'total' && !showTotal) ? DEFAULT_SORT : sortState
  const toggleSort = (key: SortKey) =>
    setSort(sort.key === key ? { key, dir: sort.dir === 'asc' ? 'desc' : 'asc' } : { key, dir: FIRST_DIR[key] })

  const filtered = useMemo(() => {
    let list = brandOrders

    if (myOrders) {
      list = list.filter(o => o.assignee === currentUser.id)
    }

    if (activeFilter !== 'all') {
      if (activeFilter.startsWith('pv_')) {
        list = list.filter(o => o.provitalia?.stage === PV_STAGE_OF[activeFilter])
      } else if (activeFilter === 'sampled') {
        list = list.filter(isAwaitingResult)
      } else if (activeFilter === 'delivered') {
        list = list.filter(o => !!o.niptResultDeliveredAt)
      } else if (activeFilter === 'journal') {
        list = list.filter(o => o.giddir)
      } else {
        list = list.filter(o => o.status === activeFilter && !o.giddir)
      }
    }

    if (search) {
      const q = search.toLowerCase()
      list = list.filter(o =>
        o.customer.name.toLowerCase().includes(q) ||
        o.customer.email.toLowerCase().includes(q) ||
        String(o.number).includes(q) ||
        (o.kitId ?? '').toLowerCase().includes(q) ||
        (o.customer.shipTo?.city ?? '').toLowerCase().includes(q) ||
        o.items.some(i => i.name.toLowerCase().includes(q))
      )
    }

    return [...list].sort((a, b) => compareOrders(a, b, sort))
  }, [brandOrders, activeFilter, search, sort.key, sort.dir, myOrders, currentUser.id])

  const counts = useMemo(() => {
    const c: Record<string, number> = { all: brandOrders.length }
    for (const k of Object.keys(PV_STAGE_OF)) c[k] = brandOrders.filter(o => o.provitalia?.stage === PV_STAGE_OF[k]).length
    for (const f of FILTERS.slice(1)) {
      if (f.key === 'sampled') c[f.key] = brandOrders.filter(isAwaitingResult).length
      else if (f.key === 'delivered') c[f.key] = brandOrders.filter(o => !!o.niptResultDeliveredAt).length
      else if (f.key === 'journal') c[f.key] = brandOrders.filter(o => o.giddir).length
      else c[f.key] = brandOrders.filter(o => o.status === f.key && !o.giddir).length
    }
    return c
  }, [brandOrders])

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
        {BRANDS.map(b => {
          const on = b.key === brand
          return (
            <button
              key={b.key}
              onClick={() => setBrand(b.key)}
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
                {brandCounts[b.key]}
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
            {brandOrders.length} {activeBrand.label}-ordrar synkade från WooCommerce
          </p>
        </div>
        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
          <button
            onClick={() => setMyOrders(v => !v)}
            style={{
              display: 'flex', alignItems: 'center', gap: 7,
              padding: '9px 14px', borderRadius: 'var(--r-btn)', border: '1.5px solid var(--line)',
              background: myOrders ? 'var(--teal-50)' : 'var(--surface)',
              color: myOrders ? 'var(--teal-700)' : 'var(--ink-soft)',
              fontSize: 13.5, fontWeight: 600, cursor: 'pointer',
            }}
          >
            <Icon name="userCheck" size={15} />
            Mina beställningar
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

      {/* Sökruta */}
      <div style={{ position: 'relative', marginBottom: 16 }}>
        <span style={{ position: 'absolute', left: 14, top: '50%', transform: 'translateY(-50%)', color: 'var(--ink-faint)', display: 'flex', pointerEvents: 'none' }}>
          <Icon name="search" size={17} />
        </span>
        <input
          placeholder="Sök på namn, e-post, ordernummer, Provkit-ID, stad eller produkt…"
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
              // Äldst levererat först: de som väntat längst på en enkät hamnar överst.
              if (f.key === 'delivered') setSort({ key: 'delivered', dir: FIRST_DIR.delivered })
            }}
            style={{
              display: 'flex', alignItems: 'center', gap: 6,
              padding: '7px 14px', borderRadius: 999,
              border: '1.5px solid ' + (activeFilter === f.key ? 'var(--teal)' : 'var(--line)'),
              background: activeFilter === f.key ? 'var(--teal-50)' : 'var(--surface)',
              color: activeFilter === f.key ? 'var(--teal-700)' : 'var(--ink-soft)',
              fontSize: 13, fontWeight: 600, cursor: 'pointer', whiteSpace: 'nowrap',
              transition: 'all .12s',
            }}
          >
            {f.key === 'fardighbehandlad' && brand === 'niptonline' ? 'Provkit skickat' : f.label}
            <span style={{
              fontSize: 11, fontWeight: 700, padding: '1px 7px', borderRadius: 999,
              background: activeFilter === f.key ? 'var(--teal-100)' : 'var(--surface-2)',
              color: activeFilter === f.key ? 'var(--teal-700)' : 'var(--ink-faint)',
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
                      onClick={() => onOpen(o.id)}
                      style={{ cursor: 'pointer', borderBottom: '1px solid var(--line)', transition: 'background .1s' }}
                      onMouseEnter={e => (e.currentTarget.style.background = 'var(--surface-2)')}
                      onMouseLeave={e => (e.currentTarget.style.background = 'transparent')}
                    >
                      {isPv && (
                        <td style={{ width: 36, padding: rowPad, paddingRight: 0 }} onClick={e => e.stopPropagation()}>
                          <input type="checkbox" aria-label={`Markera order ${o.number}`} checked={selected.has(o.id)} disabled={!canSelect(o)} onChange={() => toggleOne(o.id)}
                            title={canSelect(o) ? undefined : 'Kan raderas när Provitalia har kvitterat hämtat provsvar'} />
                        </td>
                      )}
                      <td style={{ padding: rowPad }}>
                        <span style={{ fontFamily: 'var(--font-mono)', fontSize: 13, color: 'var(--teal-700)', fontWeight: 600 }}>
                          #{o.number}
                        </span>
                        {o.flaggad && <Icon name="flag" size={13} style={{ color: 'var(--danger)', marginLeft: 6 }} />}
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
                                {EVENT_TYPE_LABELS[o.unseenEventTypes[0]]}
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
                      <td style={{ padding: rowPad, fontSize: 13, color: 'var(--ink-faint)', whiteSpace: 'nowrap' }}>
                        {fmtDate(o.created)}
                      </td>
                      {showTotal && (
                        <td style={{ padding: rowPad, fontSize: 13.5, fontWeight: 600, whiteSpace: 'nowrap' }}>
                          {kr(o.total)}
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
                  onClick={() => onOpen(o.id)}
                  style={{
                    display: 'block', width: '100%', textAlign: 'left',
                    padding: '14px 16px', background: 'none', border: 'none', cursor: 'pointer',
                    borderBottom: i < filtered.length - 1 ? '1px solid var(--line)' : 'none',
                    transition: 'background .1s',
                  }}
                  onMouseEnter={e => (e.currentTarget.style.background = 'var(--surface-2)')}
                  onMouseLeave={e => (e.currentTarget.style.background = 'transparent')}
                >
                  <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginBottom: 8 }}>
                    <div style={{ position: 'relative', flexShrink: 0 }}>
                      <Avatar name={nameOf(o)} size={38} />
                      {o.unseenEventTypes.length > 0 && (
                        <span style={{
                          position: 'absolute', top: -2, right: -2, width: 11, height: 11,
                          borderRadius: 999, background: 'var(--teal)', border: '2px solid var(--surface)',
                        }} />
                      )}
                    </div>
                    <div style={{ flex: 1, minWidth: 0 }}>
                      <div style={{ fontSize: 14, fontWeight: 700 }}>{nameOf(o)}</div>
                      <div style={{ fontSize: 12, color: 'var(--ink-faint)' }}>
                        #{o.number} · {fmtDate(o.created)}
                      </div>
                    </div>
                    <div style={{ fontSize: 14, fontWeight: 700, whiteSpace: 'nowrap' }}>{kr(o.total)}</div>
                  </div>
                  <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', paddingLeft: 50, gap: 8 }}>
                    <span style={{ fontSize: 12.5, color: 'var(--ink-soft)', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', maxWidth: 140 }}>
                      {o.unseenEventTypes.length > 0 ? EVENT_TYPE_LABELS[o.unseenEventTypes[0]] : (o.items[0]?.name ?? '—')}
                    </span>
                    {showDelivered && (
                      <span style={{ display: 'inline-flex', alignItems: 'center', gap: 8, fontSize: 12, color: 'var(--ink-soft)', whiteSpace: 'nowrap' }}>
                        Levererat {daysAgoLabel(o.niptResultDeliveredAt)} <SurveyBadge o={o} />
                      </span>
                    )}
                    {showSampling && !showDelivered && o.samplingStatus === 'submitted' && (
                      <span style={{ display: 'inline-flex', alignItems: 'center', gap: 4, fontSize: 12, fontWeight: 600, color: 'var(--green-fg)', whiteSpace: 'nowrap' }}>
                        <Icon name="check" size={13} />Lämnat prov <DrPortalMark o={o} />
                      </span>
                    )}
                    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6 }}><AdsBadge show={!!o.fromAds} small /><StatusChip status={o.status} small closed={!!o.niptClosedAt} brand={brandOf(o)} progress={o} provStage={provStageKey(o.provitalia)} /></span>
                  </div>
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
            {' '}({selectedOrders.filter(o => o.provitalia?.result?.canDeletePatient).slice(0, 12).map(o => '#' + o.number).join(', ')}{nPatient > 12 ? ' …' : ''}).
            Ordernummer, paket och belopp finns kvar. Det går inte att ångra.
            {nPatient < selected.size && <p style={{ marginTop: 10, fontSize: 13, color: 'var(--ink-soft)' }}>{selected.size - nPatient} markerade ordrar hoppas över (redan raderade).</p>}</>
        )}
      />
    </div>
  )
}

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
    return <span style={{ ...base, background: 'var(--amber-bg)', color: 'var(--amber-fg)' }} title={o.niptSurveySentAt ? `Skickad ${fmtDate(o.niptSurveySentAt)}` : undefined}>Enkät skickad {daysAgoLabel(o.niptSurveySentAt)}</span>
  }
  return <span style={{ ...base, background: 'var(--surface-2)', color: 'var(--ink-soft)' }}>Enkät ej skickad</span>
}
