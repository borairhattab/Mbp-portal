import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { NvSection } from './OrderWorkView'
import { Button } from '../ui/Button'
import { Icon } from '../ui/Icon'
import { Modal } from '../ui/Modal'
import { Menu, MenuItem, MenuDivider } from '../ui/Menu'
import { StatusTile, TileMenuButton, TileKind } from './StatusTile'
import { postnordApi, PnState, PnTrack, PnClinicReturn } from '../../lib/api'
import { openLabelSheet, openShipmentLabels } from '../../lib/postnordLabels'
import { fmtDateTime } from '../../lib/utils'
import type { Order } from '../../types'

/**
 * Fraktsedel via PostNord-API (utgående Home Small Prio + retur Life Genomics) och spårning.
 * Visas bara när API-vägen är påslagen i Inställningar → PostNord; annars används den gamla mallknappen.
 */

export function PostNordApiButton({ order, state, manualAt, onChanged, flash, legacy }: {
  order: Order
  state: PnState
  /** Tidpunkt om fraktsedeln redan markerats som skapad (manuellt/mallen). */
  manualAt: string | null
  onChanged: () => void
  flash: (m: string) => void
  /** Den gamla mallknappen, visas som reservväg när personalen väljer det i menyn. */
  legacy: React.ReactNode
}) {
  const [confirmOpen, setConfirmOpen] = useState(false)
  const [booking, setBooking] = useState(false)
  const [printing, setPrinting] = useState(false)
  const [showLegacy, setShowLegacy] = useState(false)
  const shipTo = order.customer.shipTo

  // Samma fråga och cache som PostNord-kortet längre ner, så brickan kan visa spårningsstatusen utan extra anrop.
  const { data: trk } = useQuery({
    queryKey: ['pnTrack', order.id], queryFn: () => postnordApi.tracking(order.id),
    enabled: state.booked, staleTime: 2 * 60 * 1000, refetchOnWindowFocus: false,
  })

  const print = async (mode: 'open' | 'download') => {
    setPrinting(true)
    try { await openLabelSheet(order.id, mode) } catch (e: any) { flash(e.message ?? 'Kunde inte hämta etiketterna') } finally { setPrinting(false) }
  }

  const book = async () => {
    setBooking(true)
    try {
      await postnordApi.book(order.id)
      setConfirmOpen(false)
      onChanged()
      flash('Fraktsedel skapad. Etiketterna öppnas för utskrift.')
      await print('open')
    } catch (e: any) {
      onChanged()   // kan ha hunnit skapa en del hos PostNord: läs om läget
      flash(e.message ?? 'Kunde inte skapa fraktsedeln')
      setConfirmOpen(false)
    } finally {
      setBooking(false)
    }
  }

  const open = (url: string | null) => { if (url) window.open(url, '_blank', 'noopener,noreferrer') }
  const main = () => (state.booked ? print('open') : state.canBook ? setConfirmOpen(true) : flash(state.reason ?? 'Fraktsedel kan inte skapas'))

  // Läget som brickan visar: ej skapad / skapad (spårningsstatus) / levererad / delvis skapad (fel)
  let kind: TileKind = 'todo'
  let text = 'Ej skapad'
  let hint: string | undefined
  if (state.partial) {
    kind = 'error'; text = 'Delvis skapad'; hint = 'Kontrollera i PostNords portal'
  } else if (state.booked) {
    kind = 'done'
    const t = trk?.out
    text = (t?.status ?? '').toUpperCase() === 'DELIVERED' ? 'Kit levererat' : (t?.found ? (t.header || t.status || 'Fraktsedel skapad') : 'Fraktsedel skapad')
    hint = 'Klicka för att skriva ut etiketterna'
  } else if (manualAt) {
    kind = 'done'; text = 'Fraktsedel skapad (manuellt)'
    hint = state.canBook ? 'Klicka för att skapa en ny via PostNord' : undefined
  } else {
    hint = state.canBook ? 'Klicka för att skapa fraktsedel' : (state.reason ?? undefined)
  }

  return (
    <>
      <StatusTile
        brand={<>
          <Icon name="package" size={16} style={{ color: '#0E5A8A' }} />
          <span style={{ color: kind === 'error' ? 'var(--danger)' : '#0E5A8A', fontWeight: 700, letterSpacing: '-.01em', fontSize: 15 }}>PostNord</span>
          {state.env === 'sandbox' && (
            <span style={{ fontSize: 10.5, fontWeight: 700, padding: '1px 7px', borderRadius: 999, background: 'var(--amber-bg)', color: 'var(--amber-fg)' }}>TEST</span>
          )}
        </>}
        kind={kind} text={text} hint={hint} loading={booking || printing}
        title={state.booked ? 'Skriv ut etiketterna (retur + utgående)' : (state.reason ?? 'Skapa fraktsedel via PostNord')}
        ariaLabel={state.booked ? 'PostNord: skriv ut etiketterna' : 'PostNord: skapa fraktsedel'}
        onMain={main}
        chevron={
          <Menu width={290} trigger={<TileMenuButton label="PostNord – fler val" />}>
            {state.booked ? (
              <>
                <MenuItem icon="printer" onClick={() => print('open')}>Skriv ut etiketterna</MenuItem>
                <MenuItem icon="download" onClick={() => print('download')}>Ladda ner PDF</MenuItem>
                <MenuItem icon="external" disabled={!state.outUrl} onClick={() => open(state.outUrl)}>Spåra utgående hos PostNord</MenuItem>
                <MenuItem icon="external" disabled={!state.retUrl} onClick={() => open(state.retUrl)}>Spåra retur hos PostNord</MenuItem>
              </>
            ) : (
              <MenuItem icon="package" disabled={!state.canBook} onClick={() => setConfirmOpen(true)}>Skapa fraktsedel via PostNord</MenuItem>
            )}
            <MenuDivider />
            <MenuItem icon="edit" onClick={() => setShowLegacy(v => !v)}>
              {showLegacy ? 'Dölj reservvägen (PostNord-mallen)' : 'Reservväg: PostNord-mallen'}
            </MenuItem>
          </Menu>
        }
      />
      {showLegacy && legacy}

      <Modal
        open={confirmOpen} onClose={() => !booking && setConfirmOpen(false)} title="Skapa fraktsedel via PostNord"
        footer={
          <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end' }}>
            <Button variant="secondary" onClick={() => setConfirmOpen(false)} disabled={booking}>Avbryt</Button>
            <Button variant="primary" icon="package" loading={booking} onClick={book}>Skapa fraktsedel</Button>
          </div>
        }
      >
        <div style={{ fontSize: 14, lineHeight: 1.6, color: 'var(--ink-soft)' }}>
          {state.env === 'sandbox' && (
            <div style={{ padding: '8px 12px', borderRadius: 10, background: 'var(--amber-bg)', color: 'var(--amber-fg)', fontWeight: 600, marginBottom: 12 }}>
              TESTLÄGE: ingen riktig försändelse skapas.
            </div>
          )}
          <div style={{ marginBottom: 12 }}>
            Mottagare: <strong style={{ color: 'var(--ink)' }}>{shipTo?.name}</strong><br />
            {[shipTo?.address1, shipTo?.address2].filter(Boolean).join(', ')}<br />
            {[shipTo?.postcode, shipTo?.city].filter(Boolean).join(' ')}
          </div>
          <ul style={{ margin: '0 0 12px', paddingLeft: 20 }}>
            <li><strong style={{ color: 'var(--ink)' }}>Utgående:</strong> PostNord Home Small Prio till patienten (leverans vid dörr).</li>
            <li><strong style={{ color: 'var(--ink)' }}>Retur:</strong> PostNord Return från patienten till Life Genomics AB.</li>
            <li>Referens på etiketterna: {state.reference}. Kostnaden faktureras Life Genomics.</li>
            <li>PostNord skickar egna aviseringar till patienten (SMS och e-post).</li>
          </ul>
          {manualAt && (
            <div style={{ padding: '8px 12px', borderRadius: 10, background: 'var(--amber-bg)', color: 'var(--amber-fg)', fontWeight: 600 }}>
              Ordern är redan markerad som "Fraktsedel skapad" ({fmtDateTime(manualAt)}). Skapa en ny bara om det behövs, annars blir det en dubblett.
            </div>
          )}
        </div>
      </Modal>
    </>
  )
}

/* ------------------------------------------------------------------ spårning */

function statusStyle(status?: string): { bg: string; fg: string } {
  const s = (status ?? '').toUpperCase()
  if (s === 'DELIVERED') return { bg: 'var(--green-bg)', fg: 'var(--green-fg)' }
  if (['STOPPED', 'RETURNED', 'DELIVERY_REFUSED', 'DELIVERY_FAILED', 'EXCEPTION'].includes(s)) return { bg: 'var(--amber-bg)', fg: 'var(--amber-fg)' }
  if (s === '' || s === 'INFORMED') return { bg: 'var(--surface-2)', fg: 'var(--ink-soft)' }
  return { bg: 'var(--teal-50, var(--surface-2))', fg: 'var(--teal-700)' }
}

function ShipmentRow({ title, id, url, t, all }: { title: string; id: string | null; url: string | null; t: PnTrack | null; all: boolean }) {
  if (!id) return null
  const st = statusStyle(t?.status)
  const events = t?.events ?? []
  const shown = all ? events : events.slice(0, 1)
  return (
    <div style={{ marginTop: 12, border: '1px solid var(--line)', borderRadius: 10, overflow: 'hidden' }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, alignItems: 'center', flexWrap: 'wrap', padding: '8px 12px', background: st.bg, color: st.fg }}>
        <div style={{ fontWeight: 700, fontSize: 14 }}>{title}</div>
        {t?.found
          ? <span style={{ fontSize: 12, fontWeight: 700 }}>{t.header || t.status}</span>
          : <span style={{ fontSize: 12, fontWeight: 600, opacity: .8 }}>{t ? 'Ingen status än' : 'Hämtar…'}</span>}
      </div>
      <div style={{ padding: '10px 12px' }}>
      <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', margin: '2px 0 6px', fontVariantNumeric: 'tabular-nums' }}>
        {id}{t?.service ? ` · ${t.service}` : ''}
      </div>
      {t?.found && t.body && <div style={{ fontSize: 13, color: 'var(--ink-soft)', lineHeight: 1.5, marginBottom: shown.length ? 6 : 0 }}>{t.body}</div>}
      {shown.map((e, i) => (
        <div key={i} style={{ fontSize: 13, display: 'flex', gap: 10, padding: '2px 0' }}>
          <span style={{ color: 'var(--ink-faint)', whiteSpace: 'nowrap', fontVariantNumeric: 'tabular-nums' }}>{e.t ? fmtDateTime(e.t) : ''}</span>
          <span style={{ minWidth: 0, overflowWrap: 'anywhere' }}>{e.text}{e.place ? <span style={{ color: 'var(--ink-faint)' }}> · {e.place}</span> : null}</span>
        </div>
      ))}
      {url && (
        <a href={url} target="_blank" rel="noopener noreferrer" style={{ display: 'inline-block', marginTop: 6, fontSize: 13, color: 'var(--teal-700)', fontWeight: 600, textDecoration: 'underline', textUnderlineOffset: 2 }}>
          Öppna hos PostNord
        </a>
      )}
      </div>
    </div>
  )
}

export function PostNordCard({ orderId, state }: { orderId: number; state: PnState }) {
  const qc = useQueryClient()
  const [all, setAll] = useState(false)
  const [refreshing, setRefreshing] = useState(false)
  const { data, isLoading, error } = useQuery({
    queryKey: ['pnTrack', orderId], queryFn: () => postnordApi.tracking(orderId),
    staleTime: 2 * 60 * 1000, refetchOnWindowFocus: false,
  })
  const refresh = async () => {
    setRefreshing(true)
    try { qc.setQueryData(['pnTrack', orderId], await postnordApi.tracking(orderId, true)) } catch { /* behåll gamla */ } finally { setRefreshing(false) }
  }
  const hasMore = (data?.out?.events?.length ?? 0) > 1 || (data?.ret?.events?.length ?? 0) > 1
  const at = Math.max(data?.out?.at ?? 0, data?.ret?.at ?? 0)
  const atText = at ? new Date(at * 1000).toLocaleTimeString('sv-SE', { hour: '2-digit', minute: '2-digit' }) : ''

  return (
    <NvSection title="PostNord" tone="solid" flat={false} right={
      <span style={{ fontSize: 12, fontWeight: 500 }}>
        {state.bookedAt ? `Fraktsedel skapad ${fmtDateTime(state.bookedAt)}${state.bookedBy ? ` · ${state.bookedBy}` : ''}` : ''}
        {state.env === 'sandbox' ? ' · TEST' : ''}
      </span>
    }>
      {state.partial && (
        <div style={{ margin: '8px 0', padding: '8px 12px', borderRadius: 10, background: 'var(--danger-bg, #fde8e8)', color: 'var(--danger)', fontSize: 13, fontWeight: 600 }}>
          {state.partial} Kontrollera i PostNords portal.
        </div>
      )}
      {isLoading && <div style={{ fontSize: 13.5, color: 'var(--ink-faint)', marginTop: 10 }}>Hämtar status…</div>}
      {!isLoading && (error || (data?.error && !data.out && !data.ret)) && (
        <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', marginTop: 10 }}>Kunde inte hämta status från PostNord just nu. Försök igen om en stund.</div>
      )}
      <ShipmentRow title="Kit till patienten" id={state.outId} url={state.outUrl} t={data?.out ?? null} all={all} />
      <ShipmentRow title="Retur till Life Genomics" id={state.retId} url={state.retUrl} t={data?.ret ?? null} all={all} />
      <div style={{ display: 'flex', gap: 8, marginTop: 4, flexWrap: 'wrap' }}>
        <Button variant="secondary" size="sm" icon="refund" loading={refreshing} onClick={refresh}>Uppdatera</Button>
        {hasMore && <Button variant="secondary" size="sm" onClick={() => setAll(a => !a)}>{all ? 'Visa senaste' : 'Visa alla händelser'}</Button>}
        {atText && <span style={{ alignSelf: 'center', fontSize: 12, color: 'var(--ink-faint)' }}>Uppdaterad kl {atText}</span>}
      </div>
      {state.warning && (
        <div style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 10, lineHeight: 1.5 }}>
          PostNord noterade vid bokningen: {state.warning} (påverkade inte bokningen).
        </div>
      )}
    </NvSection>
  )
}

/* ------------------------------------------------------- returetikett, norsk patient hos klinik */

/**
 * Norska ordrar med vald egen klinik (Strömstad): kitet ligger på lager hos kliniken, så det behövs ingen utgående
 * försändelse. Knappen bokar en PostNord Return med Galenius Health AB som avsändare och Life Genomics som mottagare,
 * fakturerad Life Genomics, och öppnar etiketten för utskrift. Inga patientuppgifter skickas till PostNord.
 */
export function ClinicReturnTile({ orderId, state, onChanged, flash }: {
  orderId: number
  state: PnClinicReturn
  onChanged: () => void
  flash: (m: string) => void
}) {
  const [confirmOpen, setConfirmOpen] = useState(false)
  const [again, setAgain] = useState(false)
  const [booking, setBooking] = useState(false)
  const [printing, setPrinting] = useState(false)
  const last = state.last

  const print = async (mode: 'open' | 'download') => {
    if (!last) return
    setPrinting(true)
    try { await openShipmentLabels(last.shipmentId, mode) } catch (e: any) { flash(e.message ?? 'Kunde inte hämta etiketten') } finally { setPrinting(false) }
  }
  const book = async () => {
    setBooking(true)
    try {
      const s = await postnordApi.clinicReturnBook(orderId, again)
      setConfirmOpen(false); onChanged()
      flash('Returetikett skapad. Etiketten öppnas för utskrift.')
      if (s.last) { try { await openShipmentLabels(s.last.shipmentId, 'open') } catch (e: any) { flash(e.message ?? 'Etiketten skapades men kunde inte öppnas. Öppna den under Paket på väg.') } }
    } catch (e: any) {
      onChanged(); setConfirmOpen(false)
      flash(e.message ?? 'Kunde inte skapa returetiketten')
    } finally { setBooking(false) }
  }
  const askNew = (extra: boolean) => { setAgain(extra); setConfirmOpen(true) }

  const done = state.count > 0
  const kind: TileKind = done ? 'done' : 'todo'
  const text = done ? (state.count > 1 ? `Returetikett skapad (${state.count} st)` : 'Returetikett skapad') : 'Ingen returetikett'
  const hint = done ? 'Klicka för att skriva ut etiketten' : (state.canBook ? 'Klicka för att skapa returetikett (Galenius Health AB till Life Genomics)' : (state.reason ?? undefined))
  const main = () => (done ? print('open') : state.canBook ? askNew(false) : flash(state.reason ?? 'Returetikett kan inte skapas'))

  return (
    <>
      <StatusTile
        brand={<>
          <Icon name="package" size={16} style={{ color: '#0E5A8A' }} />
          <span style={{ color: '#0E5A8A', fontWeight: 700, letterSpacing: '-.01em', fontSize: 15 }}>PostNord retur</span>
          {state.env === 'sandbox' && (
            <span style={{ fontSize: 10.5, fontWeight: 700, padding: '1px 7px', borderRadius: 999, background: 'var(--amber-bg)', color: 'var(--amber-fg)' }}>TEST</span>
          )}
        </>}
        kind={kind} text={text} hint={hint} loading={booking || printing}
        title={done ? 'Skriv ut returetiketten' : 'Skapa returetikett via PostNord'}
        ariaLabel={done ? 'PostNord retur: skriv ut etiketten' : 'PostNord retur: skapa returetikett'}
        onMain={main}
        chevron={
          <Menu width={300} trigger={<TileMenuButton label="PostNord retur – fler val" />}>
            {done && <MenuItem icon="printer" onClick={() => print('open')}>Skriv ut etiketten</MenuItem>}
            {done && <MenuItem icon="download" onClick={() => print('download')}>Ladda ner PDF</MenuItem>}
            <MenuItem icon="package" disabled={!state.canBook} onClick={() => askNew(done)}>{done ? 'Skapa en ny returetikett' : 'Skapa returetikett'}</MenuItem>
          </Menu>
        }
      />
      <Modal
        open={confirmOpen} onClose={() => !booking && setConfirmOpen(false)} title="Skapa returetikett via PostNord"
        footer={
          <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end' }}>
            <Button variant="secondary" onClick={() => setConfirmOpen(false)} disabled={booking}>Avbryt</Button>
            <Button variant="primary" icon="package" loading={booking} onClick={book}>Skapa returetikett</Button>
          </div>
        }
      >
        <div style={{ fontSize: 14, lineHeight: 1.6, color: 'var(--ink-soft)' }}>
          {state.env === 'sandbox' && (
            <div style={{ padding: '8px 12px', borderRadius: 10, background: 'var(--amber-bg)', color: 'var(--amber-fg)', fontWeight: 600, marginBottom: 12 }}>
              TESTLÄGE: ingen riktig försändelse skapas.
            </div>
          )}
          <ul style={{ margin: '0 0 12px', paddingLeft: 20 }}>
            <li><strong style={{ color: 'var(--ink)' }}>Retur:</strong> PostNord Return från {state.sender || 'Galenius Health AB'} till Life Genomics AB.</li>
            <li>Kostnaden faktureras Life Genomics. Inga patientuppgifter skickas till PostNord.</li>
            <li>Etiketten kopplas till ordern och syns även under Paket på väg.</li>
          </ul>
          {again && last && (
            <div style={{ padding: '8px 12px', borderRadius: 10, background: 'var(--amber-bg)', color: 'var(--amber-fg)', fontWeight: 600 }}>
              Det finns redan en returetikett för ordern ({last.trackingId}, skapad {fmtDateTime(last.bookedAt)}). Skapa en ny bara om den första behövs ersättas.
            </div>
          )}
        </div>
      </Modal>
    </>
  )
}
