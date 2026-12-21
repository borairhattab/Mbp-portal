import { useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Button } from '../ui/Button'
import { Icon } from '../ui/Icon'
import { Modal } from '../ui/Modal'
import { Card } from '../ui/Card'
import { NvSection } from './OrderWorkView'
import { shipmentsApi, Shipment, ShipFlag } from '../../lib/api'
import { openShipmentLabels } from '../../lib/postnordLabels'
import { fmtDateTime, parseTs } from '../../lib/utils'
import { NewShipmentModal } from './NewShipmentModal'
import { ReserveLabelsModal } from './ReserveLabelsModal'

/**
 * Paket på väg: alla PostNord-försändelser (kit ut till patienter, retur in till Life Genomics),
 * både från ordrar och manuella fraktsedlar. Status hämtas i bakgrunden av servern (var 15:e minut).
 */

type Dir = 'out' | 'in'
type Scope = 'active' | 'delivered'
type SortKey = 'name' | 'booked' | 'handed' | 'last' | 'eta' | 'status'

const DIR_KEY = 'mbp_ships_dir'

/* ---------------------------------------------------------------- hjälpare */

const ms = (s: string | null): number => (s ? parseTs(s).getTime() : 0)

/** Kort datum för listan: "2 dec 08:59" (med år bara om det inte är i år). */
function fmtShort(s: string | null): string {
  if (!s) return ''
  const d = parseTs(s)
  if (isNaN(d.getTime())) return s
  const sameYear = d.getFullYear() === new Date().getFullYear()
  return d.toLocaleString('sv-SE', { timeZone: 'Europe/Stockholm', day: 'numeric', month: 'short', ...(sameYear ? {} : { year: 'numeric' }), hour: '2-digit', minute: '2-digit' }).replace(/\./g, '')
}

function daysSince(s: string | null): number | null {
  if (!s) return null
  const d = Math.floor((Date.now() - ms(s)) / 86_400_000)
  return d < 0 ? 0 : d
}

function dayText(n: number | null): string {
  if (n === null) return ''
  if (n === 0) return 'idag'
  if (n === 1) return '1 dag sedan'
  return `${n} dagar sedan`
}

function statusTone(r: Shipment): { bg: string; fg: string } {
  const s = r.status.toUpperCase()
  if (s === 'DELIVERED') return { bg: 'var(--green-bg)', fg: 'var(--green-fg)' }
  if (r.flags.includes('problem')) return { bg: 'var(--danger-bg, #fde8e8)', fg: 'var(--danger)' }
  if (s === '' || s === 'INFORMED') return { bg: 'var(--surface-2)', fg: 'var(--ink-soft)' }
  return { bg: 'var(--teal-50, var(--surface-2))', fg: 'var(--teal-700)' }
}

const FLAG_TEXT: Record<ShipFlag, (r: Shipment, th: { out: number; in: number }) => string> = {
  problem:  () => 'Problem hos PostNord',
  late_out: (_r, th) => `Ej inlämnat efter ${th.out} dagar`,
  late_in:  (_r, th) => `Retur ej inlämnad efter ${th.in} dagar`,
  stalled:  () => 'Ingen rörelse på flera dagar',
}

function FlagPills({ r, th }: { r: Shipment; th: { out: number; in: number } }) {
  if (!r.flags.length) return null
  return (
    <>
      {r.flags.map(f => (
        <span key={f} style={{
          fontSize: 11.5, fontWeight: 700, padding: '2px 9px', borderRadius: 999, whiteSpace: 'nowrap',
          background: f === 'problem' ? 'var(--danger-bg, #fde8e8)' : 'var(--amber-bg)',
          color: f === 'problem' ? 'var(--danger)' : 'var(--amber-fg)',
        }}>{FLAG_TEXT[f](r, th)}</span>
      ))}
    </>
  )
}

function StatusChip({ r }: { r: Shipment }) {
  const tone = statusTone(r)
  const text = r.statusHeader || (r.status ? r.status : (r.syncedAt ? 'Inväntar försändelse' : 'Hämtar…'))
  return <span style={{ fontSize: 12, fontWeight: 700, padding: '2px 10px', borderRadius: 999, background: tone.bg, color: tone.fg, whiteSpace: 'nowrap' }}>{text}</span>
}

function whoLine(r: Shipment): string {
  return r.name || (r.purged ? 'Raderad (kunduppgifter borttagna)' : '—')
}

/* --------------------------------------------------------------- skärmen */

export function ShipmentsScreen({ flash, onOpenOrder }: { flash: (m: string) => void; onOpenOrder: (id: number) => void }) {
  const qc = useQueryClient()
  const [dir, setDirState] = useState<Dir>(() => { try { return sessionStorage.getItem(DIR_KEY) === 'in' ? 'in' : 'out' } catch { return 'out' } })
  const setDir = (d: Dir) => { setDirState(d); try { sessionStorage.setItem(DIR_KEY, d) } catch { /* ignore */ } }
  const [scope, setScope] = useState<Scope>('active')
  const [onlyFlagged, setOnlyFlagged] = useState(false)
  const [sort, setSort] = useState<{ key: SortKey; desc: boolean }>({ key: 'booked', desc: true })
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const [newOpen, setNewOpen] = useState(false)
  const [reserveOpen, setReserveOpen] = useState(false)
  const [refreshing, setRefreshing] = useState(false)

  const { data: summary } = useQuery({ queryKey: ['shipSummary'], queryFn: shipmentsApi.summary, refetchInterval: 60_000 })
  const { data, isLoading, error } = useQuery({
    queryKey: ['shipments', dir, scope], queryFn: () => shipmentsApi.list({ dir, scope }), refetchInterval: 60_000,
  })
  const th = data?.thresholds ?? { out: 2, in: 7 }

  const rows = useMemo(() => {
    let list = (data?.rows ?? []).filter(r => !onlyFlagged || r.flags.length > 0)
    const val = (r: Shipment): string | number => {
      switch (sort.key) {
        case 'name':   return (r.name || '~').toLowerCase()
        case 'booked': return ms(r.bookedAt)
        case 'handed': return r.handedInAt ? ms(r.handedInAt) : (sort.desc ? -1 : Number.MAX_SAFE_INTEGER)
        case 'last':   return r.lastEventAt ? ms(r.lastEventAt) : (sort.desc ? -1 : Number.MAX_SAFE_INTEGER)
        case 'eta':    return r.eta ? ms(r.eta) : (sort.desc ? -1 : Number.MAX_SAFE_INTEGER)
        case 'status': return (r.statusHeader || r.status || '~').toLowerCase()
      }
    }
    list = [...list].sort((a, b) => {
      const x = val(a), y = val(b)
      const c = x < y ? -1 : x > y ? 1 : 0
      return sort.desc ? -c : c
    })
    return list
  }, [data, onlyFlagged, sort])

  const toggleSort = (key: SortKey) => setSort(s => s.key === key ? { key, desc: !s.desc } : { key, desc: key === 'booked' || key === 'last' || key === 'handed' })

  const refreshAll = async () => {
    setRefreshing(true)
    try {
      const r = await shipmentsApi.refresh()
      await Promise.all([qc.invalidateQueries({ queryKey: ['shipments'] }), qc.invalidateQueries({ queryKey: ['shipSummary'] })])
      flash(r.skipped ? 'Uppdaterades nyss, vänta en stund' : `Status uppdaterad (${r.updated} paket)`)
    } catch (e: any) { flash(e.message ?? 'Kunde inte uppdatera') } finally { setRefreshing(false) }
  }

  const sel = rows.find(r => r.id === selectedId) ?? (data?.rows ?? []).find(r => r.id === selectedId) ?? null
  const flaggedHere = (data?.rows ?? []).filter(r => r.flags.length > 0).length
  const lastSyncText = data?.lastSync ? new Date(data.lastSync * 1000).toLocaleTimeString('sv-SE', { hour: '2-digit', minute: '2-digit' }) : null

  const tab = (k: Dir, label: string, n: number | undefined, flagged: number | undefined) => (
    <button
      key={k}
      onClick={() => setDir(k)}
      style={{
        padding: '10px 18px', background: 'none', border: 'none', fontFamily: 'inherit', fontSize: 14.5, fontWeight: 650, cursor: 'pointer',
        borderBottom: '2px solid ' + (dir === k ? 'var(--teal)' : 'transparent'), marginBottom: -1,
        color: dir === k ? 'var(--teal-700)' : 'var(--ink-soft)', minHeight: 44,
      }}
    >
      {label}
      {n !== undefined && <span style={{ marginLeft: 8, fontSize: 12, fontWeight: 700, color: 'var(--ink-faint)' }}>{n}</span>}
      {!!flagged && <span style={{ marginLeft: 6, fontSize: 11.5, fontWeight: 700, padding: '1px 8px', borderRadius: 999, background: 'var(--amber-bg)', color: 'var(--amber-fg)' }}>{flagged}</span>}
    </button>
  )

  const chip = (active: boolean): React.CSSProperties => ({
    padding: '8px 14px', borderRadius: 999, fontSize: 13, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', minHeight: 36,
    border: '1.5px solid ' + (active ? 'var(--teal)' : 'var(--line)'), background: active ? 'var(--teal-50)' : 'var(--surface)', color: active ? 'var(--teal-700)' : 'var(--ink-soft)',
  })

  const sortOptions: { key: SortKey; label: string }[] = [
    { key: 'booked', label: 'Skapad' }, { key: 'handed', label: 'Inlämnad' }, { key: 'last', label: 'Senaste händelse' },
    { key: 'eta', label: 'Förväntad leverans' }, { key: 'name', label: dir === 'out' ? 'Mottagare' : 'Avsändare' }, { key: 'status', label: 'Status' },
  ]

  const head = (k: SortKey, label: string) => (
    <th key={k} style={{ textAlign: 'left', padding: '10px 12px', whiteSpace: 'nowrap', fontSize: 12, fontWeight: 700, color: 'var(--ink-faint)', textTransform: 'uppercase', letterSpacing: '.04em', borderBottom: '1px solid var(--line)' }}>
      <button onClick={() => toggleSort(k)} style={{ all: 'unset', cursor: 'pointer', display: 'inline-flex', alignItems: 'center', gap: 4, color: sort.key === k ? 'var(--teal-700)' : 'inherit' }} aria-label={`Sortera på ${label}`}>
        {label}{sort.key === k ? (sort.desc ? ' ↓' : ' ↑') : ''}
      </button>
    </th>
  )

  return (
    <div style={{ animation: 'fadeUp .35s ease' }}>
      <div style={{ display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginBottom: 6 }}>
        <div>
          <h1 style={{ margin: 0 }}>Paket på väg</h1>
          <div style={{ fontSize: 13, color: 'var(--ink-faint)', marginTop: 4 }}>
            {lastSyncText ? `Status hämtad ${lastSyncText}. ` : ''}Uppdateras automatiskt var 15:e minut.
          </div>
        </div>
        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
          <Button variant="secondary" icon="refund" loading={refreshing} onClick={refreshAll}>Uppdatera</Button>
          <Button variant="secondary" icon="package" onClick={() => setReserveOpen(true)}>Reservetiketter</Button>
          <Button variant="primary" icon="plus" onClick={() => setNewOpen(true)}>Ny fraktsedel</Button>
        </div>
      </div>

      <div style={{ display: 'flex', borderBottom: '1px solid var(--line)', margin: '14px 0 14px', overflowX: 'auto' }}>
        {tab('out', 'Ut till patient', summary?.out, summary?.flaggedOut)}
        {tab('in', 'In till labbet', summary?.in, summary?.flaggedIn)}
      </div>

      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center', marginBottom: 14 }}>
        <button style={chip(scope === 'active')} onClick={() => setScope('active')}>På väg</button>
        <button style={chip(scope === 'delivered')} onClick={() => setScope('delivered')}>Levererade (14 dagar)</button>
        <button style={chip(onlyFlagged)} onClick={() => setOnlyFlagged(v => !v)} aria-pressed={onlyFlagged}>
          Kräver åtgärd{flaggedHere ? ` (${flaggedHere})` : ''}
        </button>
        <label style={{ marginLeft: 'auto', display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, color: 'var(--ink-soft)' }}>
          Sortera
          <select value={sort.key} onChange={e => setSort({ key: e.target.value as SortKey, desc: e.target.value === 'booked' || e.target.value === 'last' || e.target.value === 'handed' })} style={{ height: 36, padding: '0 10px' }}>
            {sortOptions.map(o => <option key={o.key} value={o.key}>{o.label}</option>)}
          </select>
          <button onClick={() => setSort(s => ({ ...s, desc: !s.desc }))} style={chip(false)} aria-label="Växla sorteringsriktning">{sort.desc ? '↓ Nyast först' : '↑ Äldst först'}</button>
        </label>
      </div>

      {isLoading && <Card>Laddar paket…</Card>}
      {error && <Card>Kunde inte hämta paketlistan.</Card>}
      {!isLoading && !error && rows.length === 0 && (
        <Card style={{ textAlign: 'center', color: 'var(--ink-soft)' }}>
          {onlyFlagged ? 'Inget kräver åtgärd just nu.' : scope === 'active' ? 'Inga paket på väg. Försändelser som skapas via portalen dyker upp här.' : 'Inga levererade paket de senaste 14 dagarna.'}
        </Card>
      )}

      {rows.length > 0 && (
        <>
          {/* Dator: tabell */}
          <div className="hide-mobile">
            <Card padding={0} style={{ overflowX: 'auto' }}>
              <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: 13.5 }}>
                <thead>
                  <tr>
                    {head('name', dir === 'out' ? 'Mottagare' : 'Avsändare')}
                    {head('status', 'Status')}
                    {head('booked', 'Skapad')}
                    {head('handed', 'Inlämnad')}
                    {head('last', 'Senaste händelse')}
                    {head('eta', 'Förväntad')}
                  </tr>
                </thead>
                <tbody>
                  {rows.map(r => (
                    <tr key={r.id} onClick={() => setSelectedId(r.id)} className="nav-item" style={{ cursor: 'pointer', borderTop: '1px solid var(--line)' }} tabIndex={0}
                        onKeyDown={e => { if (e.key === 'Enter') setSelectedId(r.id) }}>
                      <td style={{ padding: '12px', verticalAlign: 'top', minWidth: 180 }}>
                        <div style={{ fontWeight: 650 }}>{whoLine(r)}</div>
                        <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 2 }}>
                          {r.orderNumber ? `Order #${r.orderNumber}` : 'Utan order'}{r.source === 'manual' ? ' · manuell' : ''}{r.kind === 'qr' ? ' · QR' : ''}{r.reserve ? ' · reserv' : ''}{r.reserve && r.expiresAt ? ` (giltig till ${r.expiresAt})` : ''}
                        </div>
                        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginTop: r.flags.length ? 6 : 0 }}><FlagPills r={r} th={th} /></div>
                      </td>
                      <td style={{ padding: '12px', verticalAlign: 'top' }}><StatusChip r={r} /></td>
                      <td style={{ padding: '12px', verticalAlign: 'top', whiteSpace: 'nowrap' }}>{fmtShort(r.bookedAt)}</td>
                      <td style={{ padding: '12px', verticalAlign: 'top', whiteSpace: 'nowrap' }}>
                        {r.handedInAt ? <>{fmtShort(r.handedInAt)}<div style={{ fontSize: 12, color: 'var(--ink-faint)' }}>{dayText(daysSince(r.handedInAt))}</div></> : <span style={{ color: 'var(--ink-faint)' }}>Ej inlämnat</span>}
                      </td>
                      <td style={{ padding: '12px', verticalAlign: 'top', minWidth: 160 }}>
                        {r.lastEventAt ? <>{fmtShort(r.lastEventAt)}<div style={{ fontSize: 12, color: 'var(--ink-faint)' }}>{r.lastEventPlace}</div></> : <span style={{ color: 'var(--ink-faint)' }}>–</span>}
                      </td>
                      <td style={{ padding: '12px', verticalAlign: 'top', whiteSpace: 'nowrap' }}>{r.eta ? fmtShort(r.eta) : <span style={{ color: 'var(--ink-faint)' }}>–</span>}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </Card>
          </div>

          {/* Mobil: kort */}
          <div className="hide-desktop" style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
            {rows.map(r => (
              <button key={r.id} onClick={() => setSelectedId(r.id)} style={{
                all: 'unset', boxSizing: 'border-box', cursor: 'pointer', display: 'block', background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 14, padding: '14px 14px', boxShadow: 'var(--shadow-card)',
              }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', gap: 10, alignItems: 'flex-start' }}>
                  <div style={{ minWidth: 0 }}>
                    <div style={{ fontWeight: 700, fontSize: 15.5, overflowWrap: 'anywhere' }}>{whoLine(r)}</div>
                    <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 2 }}>
                      {r.orderNumber ? `Order #${r.orderNumber}` : 'Utan order'}{r.source === 'manual' ? ' · manuell' : ''}{r.kind === 'qr' ? ' · QR' : ''}{r.reserve ? ' · reserv' : ''}{r.reserve && r.expiresAt ? ` (giltig till ${r.expiresAt})` : ''}
                    </div>
                  </div>
                  <StatusChip r={r} />
                </div>
                {r.flags.length > 0 && <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginTop: 8 }}><FlagPills r={r} th={th} /></div>}
                <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '6px 12px', marginTop: 10, fontSize: 13 }}>
                  <div><div style={{ fontSize: 11.5, color: 'var(--ink-faint)' }}>Inlämnad</div>{r.handedInAt ? fmtShort(r.handedInAt) : 'Ej inlämnat'}</div>
                  <div><div style={{ fontSize: 11.5, color: 'var(--ink-faint)' }}>Förväntad</div>{r.eta ? fmtShort(r.eta) : '–'}</div>
                  <div style={{ gridColumn: '1 / -1' }}><div style={{ fontSize: 11.5, color: 'var(--ink-faint)' }}>Senaste händelse</div>{r.lastEventAt ? `${fmtShort(r.lastEventAt)}${r.lastEventPlace ? ' · ' + r.lastEventPlace : ''}` : '–'}</div>
                </div>
              </button>
            ))}
          </div>
        </>
      )}

      <ShipmentDetail
        row={sel} onClose={() => setSelectedId(null)} flash={flash} th={th}
        onOpenOrder={(id) => { setSelectedId(null); onOpenOrder(id) }}
        onChanged={() => { qc.invalidateQueries({ queryKey: ['shipments'] }); qc.invalidateQueries({ queryKey: ['shipSummary'] }); qc.invalidateQueries({ queryKey: ['shipment', selectedId] }) }}
      />
      <ReserveLabelsModal
        open={reserveOpen} onClose={() => setReserveOpen(false)} flash={flash}
        onCreated={() => { qc.invalidateQueries({ queryKey: ['shipments'] }); qc.invalidateQueries({ queryKey: ['shipSummary'] }); setScope('active'); setDir('in') }}
      />
      <NewShipmentModal
        open={newOpen} onClose={() => setNewOpen(false)} flash={flash}
        onCreated={(dirOfNew) => {
          qc.invalidateQueries({ queryKey: ['shipments'] }); qc.invalidateQueries({ queryKey: ['shipSummary'] })
          setScope('active'); if (dirOfNew) setDir(dirOfNew)
        }}
      />
    </div>
  )
}

/* ------------------------------------------------------------- detaljvy */

function ShipmentDetail({ row, onClose, flash, th, onOpenOrder, onChanged }: {
  row: Shipment | null; onClose: () => void; flash: (m: string) => void; th: { out: number; in: number }
  onOpenOrder: (id: number) => void; onChanged: () => void
}) {
  const id = row?.id ?? null
  const { data: full } = useQuery({ queryKey: ['shipment', id], queryFn: () => shipmentsApi.get(id!), enabled: id !== null, staleTime: 30_000 })
  const r = full ?? row
  const [busy, setBusy] = useState<string | null>(null)
  const [linkValue, setLinkValue] = useState('')
  const [qr, setQr] = useState<{ png: string; code: string } | null>(null)

  if (!row || !r) return null

  const run = async (k: string, fn: () => Promise<unknown>, ok?: string) => {
    setBusy(k)
    try { await fn(); if (ok) flash(ok); onChanged() } catch (e: any) { flash(e.message ?? 'Något gick fel') } finally { setBusy(null) }
  }
  const events = r.events ?? []
  const row2 = (label: string, v: React.ReactNode) => (
    <div style={{ display: 'grid', gridTemplateColumns: '130px 1fr', gap: 10, padding: '7px 0', borderTop: '1px solid var(--line)', fontSize: 13.5 }}>
      <div style={{ color: 'var(--ink-faint)' }}>{label}</div><div style={{ minWidth: 0, overflowWrap: 'anywhere' }}>{v}</div>
    </div>
  )

  return (
    <Modal open onClose={() => { setQr(null); onClose() }} title={r.dir === 'out' ? 'Kit till patient' : 'Retur till Life Genomics'} wide>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
          <div style={{ fontSize: 17, fontWeight: 700 }}>{whoLine(r)}</div>
          <StatusChip r={r} />
          <FlagPills r={r} th={th} />
        </div>

        <div>
          {row2('Försändelse', <><span style={{ fontVariantNumeric: 'tabular-nums' }}>{r.trackingId}</span>{' '}<a href={r.trackUrl} target="_blank" rel="noopener noreferrer" style={{ color: 'var(--teal-700)', fontWeight: 600 }}>Öppna hos PostNord</a></>)}
          {row2('Order', r.orderId ? <button onClick={() => onOpenOrder(r.orderId!)} style={{ all: 'unset', cursor: 'pointer', color: 'var(--teal-700)', fontWeight: 650, textDecoration: 'underline' }}>Order #{r.orderNumber}</button> : 'Ingen order')}
          {row2('Skapad', `${fmtDateTime(r.bookedAt)}${r.bookedBy ? ' av ' + r.bookedBy : ''}${r.source === 'manual' ? ' (manuell)' : ''}`)}
          {row2('Inlämnad', r.handedInAt ? fmtDateTime(r.handedInAt) : 'Ej inlämnat')}
          {row2('Förväntad leverans', r.eta ? fmtDateTime(r.eta) : '–')}
          {r.deliveredAt && row2('Levererad', fmtDateTime(r.deliveredAt))}
          {r.note && row2('Anteckning', r.note)}
          {r.syncedAt && row2('Status hämtad', `${fmtDateTime(r.syncedAt)}${r.syncError ? ' (fel vid senaste försök)' : ''}`)}
        </div>

        {r.statusHeader && <div style={{ fontSize: 13.5, color: 'var(--ink-soft)' }}>{r.statusHeader}</div>}
        {events.length > 0 && (
          <div>
            <div style={{ fontWeight: 700, fontSize: 13.5, marginBottom: 6 }}>Händelser</div>
            <div style={{ maxHeight: 220, overflowY: 'auto' }}>
              {events.map((e, i) => (
                <div key={i} style={{ display: 'grid', gridTemplateColumns: '120px 1fr', gap: 10, padding: '5px 0', borderTop: i ? '1px solid var(--line)' : 'none', fontSize: 13 }}>
                  <span style={{ color: 'var(--ink-faint)' }}>{e.t ? fmtDateTime(e.t) : ''}</span>
                  <span style={{ minWidth: 0, overflowWrap: 'anywhere' }}>{e.text}{e.place ? <span style={{ color: 'var(--ink-faint)' }}> · {e.place}</span> : null}</span>
                </div>
              ))}
            </div>
          </div>
        )}

        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
          <Button variant="secondary" size="sm" icon="refund" loading={busy === 'refresh'} onClick={() => run('refresh', () => shipmentsApi.refresh(r.id), 'Status uppdaterad')}>Uppdatera status</Button>
          {r.source === 'manual' && r.hasLabels && (
            <Button variant="secondary" size="sm" icon="printer" loading={busy === 'print'} onClick={() => run('print', () => openShipmentLabels(r.id, 'open'))}>Skriv ut etiketter</Button>
          )}
          {r.source === 'manual' && r.hasQr && (
            <Button variant="secondary" size="sm" icon="package" loading={busy === 'qr'} onClick={() => run('qr', async () => { const l = await shipmentsApi.labels(r.id); setQr(l.qr) })}>Visa QR-kod</Button>
          )}
        </div>

        {qr && (
          <div style={{ textAlign: 'center', padding: 14, border: '1px solid var(--line)', borderRadius: 14 }}>
            <img alt="QR-kod för retur" src={`data:image/png;base64,${qr.png}`} style={{ width: 240, maxWidth: '100%', imageRendering: 'pixelated', background: '#fff' }} />
            <div style={{ fontSize: 13, marginTop: 6, color: 'var(--ink-soft)' }}>Kod: <strong>{qr.code}</strong></div>
            <div style={{ fontSize: 12.5, marginTop: 4, color: 'var(--ink-faint)' }}>
              {r.qrSent.length ? `PostNord har skickat koden som ${r.qrSent.map(x => x === 'sms' ? 'SMS' : 'e-post').join(' och ')} till kunden.` : ''}
            </div>
          </div>
        )}

        {r.source === 'manual' && (
          <div style={{ borderTop: '1px solid var(--line)', paddingTop: 12 }}>
            <div style={{ fontWeight: 700, fontSize: 13.5, marginBottom: 6 }}>Koppla till order</div>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
              <input inputMode="numeric" placeholder="Ordernummer" value={linkValue} onChange={e => setLinkValue(e.target.value.replace(/\D/g, ''))} style={{ height: 38, padding: '0 12px', width: 170 }} aria-label="Ordernummer att koppla till" />
              <Button variant="primary" size="sm" disabled={!linkValue} loading={busy === 'link'} onClick={() => run('link', async () => { await shipmentsApi.link(r.id, linkValue); setLinkValue('') }, 'Kopplad till ordern')}>Koppla</Button>
              {r.orderId && <Button variant="secondary" size="sm" loading={busy === 'unlink'} onClick={() => run('unlink', () => shipmentsApi.link(r.id, null), 'Kopplingen borttagen')}>Ta bort koppling</Button>}
            </div>
            <div style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 6 }}>Hela fraktsedeln (kit och retur) kopplas tillsammans. En anteckning skrivs på ordern.</div>
          </div>
        )}
        <div style={{ display: 'flex', justifyContent: 'flex-end' }}><Button variant="secondary" onClick={() => { setQr(null); onClose() }}><Icon name="x" size={15} /> Stäng</Button></div>
      </div>
    </Modal>
  )
}

/* ----------------------------------------------- på ordern: kopplade manuella fraktsedlar */

/** Visas i orderdetaljen: manuella fraktsedlar som kopplats till ordern (t.ex. ersättningskit eller extra retur). */
export function LinkedShipments({ orderId }: { orderId: number }) {
  const { data } = useQuery({ queryKey: ['shipments', 'order', orderId], queryFn: () => shipmentsApi.list({ orderId, scope: 'all' }), staleTime: 60_000, refetchOnWindowFocus: false })
  const rows = (data?.rows ?? []).filter(r => r.source === 'manual')
  if (!rows.length) return null
  return (
    <NvSection title="Manuella PostNord-fraktsedlar" tone="solid" flat={false}>
      {rows.map(r => (
        <div key={r.id} style={{ display: 'flex', justifyContent: 'space-between', gap: 12, alignItems: 'center', flexWrap: 'wrap', padding: '10px 0', borderTop: '1px solid var(--line)' }}>
          <div style={{ minWidth: 0 }}>
            <div style={{ fontWeight: 650, fontSize: 14 }}>{r.dir === 'out' ? 'Kit till kunden' : r.kind === 'qr' ? 'Retur med QR-kod' : 'Retur till Life Genomics'}</div>
            <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', fontVariantNumeric: 'tabular-nums' }}>
              {r.trackingId} · skapad {fmtDateTime(r.bookedAt)}{r.bookedBy ? ` av ${r.bookedBy}` : ''}
              {r.lastEventAt ? ` · senast ${fmtDateTime(r.lastEventAt)}${r.lastEventPlace ? ', ' + r.lastEventPlace : ''}` : ''}
            </div>
          </div>
          <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
            <StatusChip r={r} />
            <a href={r.trackUrl} target="_blank" rel="noopener noreferrer" style={{ fontSize: 13, color: 'var(--teal-700)', fontWeight: 600, textDecoration: 'underline', textUnderlineOffset: 2 }}>Öppna hos PostNord</a>
          </div>
        </div>
      ))}
    </NvSection>
  )
}
