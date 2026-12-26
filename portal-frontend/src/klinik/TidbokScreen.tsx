import { useEffect, useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ChevronLeft, ChevronRight } from 'lucide-react'
import { clinicApi, type PatientRow } from './api'
import { BookingEditor } from './BookingEditor'
import { SlotBooker } from './SlotBooker'
import { SLOT_MIN } from './bookedSlots'

/** Tidbok: veckokalender mån–sön. Klick på en ledig tid bokar en patient dit. På mobil: en dag i taget som lista. */

const DAYS = ['Mån', 'Tis', 'Ons', 'Tors', 'Fre', 'Lör', 'Sön']
const MONTHS = ['jan', 'feb', 'mar', 'apr', 'maj', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec']
const MONTHS_LONG = ['januari', 'februari', 'mars', 'april', 'maj', 'juni', 'juli', 'augusti', 'september', 'oktober', 'november', 'december']
const DAYS_LONG = ['Måndag', 'Tisdag', 'Onsdag', 'Torsdag', 'Fredag', 'Lördag', 'Söndag']

const pad = (n: number) => String(n).padStart(2, '0')
const iso = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const addDays = (d: Date, n: number) => { const x = new Date(d.getFullYear(), d.getMonth(), d.getDate() + n); return x }
/** Måndagen i veckan som d tillhör (lokal tid). */
const mondayOf = (d: Date) => addDays(d, -((d.getDay() + 6) % 7))
const parseIso = (s: string) => { const [y, m, dd] = s.split('-').map(Number); return new Date(y, m - 1, dd) }
function isoWeek(d: Date): number {
  const t = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()))
  const day = t.getUTCDay() || 7
  t.setUTCDate(t.getUTCDate() + 4 - day)
  return Math.ceil(((t.getTime() - Date.UTC(t.getUTCFullYear(), 0, 1)) / 86400000 + 1) / 7)
}

interface Booking { row: PatientRow; date: string; minutes: number; time: string; done: boolean }

function toBooking(row: PatientRow, done: boolean): Booking | null {
  const m = /^(\d{4}-\d{2}-\d{2}) (\d{2}):(\d{2})/.exec(row.bookedAt ?? '')
  return m ? { row, date: m[1], minutes: Number(m[2]) * 60 + Number(m[3]), time: `${m[2]}:${m[3]}`, done } : null
}

const KIND = {
  ok:   { bg: 'var(--green-bg)', bd: '#1E7A4C', fg: '#14573A', label: 'Hälsodeklaration ifylld' },
  no:   { bg: 'var(--amber-bg)', bd: '#99680F', fg: '#6B470A', label: 'Hälsodeklaration saknas' },
  done: { bg: 'var(--teal-50)',  bd: '#158A9A', fg: 'var(--teal-700)', label: 'Prov taget' },
}
const kindOf = (b: Booking) => (b.done ? KIND.done : b.row.hd === 'submitted' ? KIND.ok : KIND.no)

/** Under 1000 px (mobil och stående surfplatta, där sidomenyn tar plats) visas en dag i taget; veckorutnätet kräver bredd för namnen. */
function useIsMobile() {
  const q = '(max-width: 1000px)'
  const [m, setM] = useState(() => typeof matchMedia !== 'undefined' && matchMedia(q).matches)
  useEffect(() => {
    const mq = matchMedia(q); const f = () => setM(mq.matches)
    mq.addEventListener('change', f); return () => mq.removeEventListener('change', f)
  }, [])
  return m
}

/** Lägger bokningar som överlappar varandra i samma dag sida vid sida. */
function layoutDay(list: Booking[]): { b: Booking; col: number; cols: number }[] {
  const sorted = [...list].sort((a, b) => a.minutes - b.minutes || a.row.name.localeCompare(b.row.name, 'sv'))
  const out: { b: Booking; col: number; cols: number; end: number }[] = []
  let group: typeof out = []
  let groupEnd = -1
  const flush = () => { const cols = Math.max(1, ...group.map(g => g.col + 1)); group.forEach(g => { g.cols = cols }) }
  for (const b of sorted) {
    if (group.length && b.minutes >= groupEnd) { flush(); group = []; groupEnd = -1 }
    const used = new Set(group.filter(g => g.end > b.minutes).map(g => g.col))
    let col = 0; while (used.has(col)) col++
    const item = { b, col, cols: 1, end: b.minutes + SLOT_MIN }
    group.push(item); out.push(item); groupEnd = Math.max(groupEnd, item.end)
  }
  flush()
  return out
}

export function TidbokScreen({ onOpen }: { onOpen: (id: number) => void }) {
  const mobile = useIsMobile()
  const [weekStart, setWeekStart] = useState(() => mondayOf(new Date()))
  const [selDay, setSelDay] = useState<string | null>(null)
  const [openUnbooked, setOpenUnbooked] = useState(false)
  const [editId, setEditId] = useState<number | null>(null)
  const [slot, setSlot] = useState<{ date: string; time: string } | null>(null)
  const wait = useQuery({ queryKey: ['patients', 'wait', ''], queryFn: () => clinicApi.patients('wait', ''), refetchInterval: 30000 })
  const done = useQuery({ queryKey: ['patients', 'done', ''], queryFn: () => clinicApi.patients('done', ''), refetchInterval: 30000 })

  const todayIso = iso(new Date())
  const nowMin = new Date().getHours() * 60 + new Date().getMinutes()

  const { bookings, unbooked, overdue } = useMemo(() => {
    const all: Booking[] = []
    const ub: PatientRow[] = []
    const od: Booking[] = []
    for (const r of wait.data?.patients ?? []) {
      const b = toBooking(r, false)
      if (!b) { ub.push(r); continue }
      all.push(b)
      if (b.date < todayIso || (b.date === todayIso && b.minutes + SLOT_MIN < nowMin)) od.push(b)
    }
    for (const r of done.data?.patients ?? []) { const b = toBooking(r, true); if (b) all.push(b) }
    od.sort((a, b) => (a.date + a.time).localeCompare(b.date + b.time))
    return { bookings: all, unbooked: ub, overdue: od }
  }, [wait.data, done.data, todayIso, nowMin])

  const weekDates = useMemo(() => Array.from({ length: 7 }, (_, i) => addDays(weekStart, i)), [weekStart])
  const byDay = useMemo(() => {
    const m = new Map<string, Booking[]>()
    for (const b of bookings) { if (!m.has(b.date)) m.set(b.date, []); m.get(b.date)!.push(b) }
    return m
  }, [bookings])
  // Hela veckan, mån–sön. Lör och sön är röda men lika bokningsbara som vardagar.
  const days = weekDates
  const isWeekend = (d: Date) => d.getDay() === 0 || d.getDay() === 6

  const weekBookings = days.flatMap(d => byDay.get(iso(d)) ?? [])
  const startH = Math.min(8, ...weekBookings.map(b => Math.floor(b.minutes / 60)))
  const endH = Math.max(17, ...weekBookings.map(b => Math.floor(b.minutes / 60) + 1))
  const hours = endH - startH
  const pos = (minutes: number) => `${((minutes - startH * 60) / (hours * 60)) * 100}%`

  const thisMonday = iso(mondayOf(new Date()))
  const label = `Vecka ${isoWeek(weekStart)} · ${weekStart.getDate()}–${addDays(weekStart, 6).getDate()} ${MONTHS_LONG[addDays(weekStart, 6).getMonth()]} ${addDays(weekStart, 6).getFullYear()}`
  const shortLabel = `Vecka ${isoWeek(weekStart)} · ${weekStart.getDate()} ${MONTHS[weekStart.getMonth()]}–${addDays(weekStart, 6).getDate()} ${MONTHS[addDays(weekStart, 6).getMonth()]}`

  // Vald dag på mobil: vald om den ligger i veckan, annars idag, annars första dagen med bokning, annars måndag.
  const dayIsos = days.map(iso)
  const activeDay = selDay && dayIsos.includes(selDay) ? selDay
    : dayIsos.includes(todayIso) ? todayIso
    : dayIsos.find(d => (byDay.get(d)?.length ?? 0) > 0) ?? dayIsos[0]

  const nav = (
    <div className="kl-tb-nav">
      <button className="kl-tb-btn" aria-label="Föregående vecka" onClick={() => setWeekStart(addDays(weekStart, -7))}><ChevronLeft size={18} aria-hidden /></button>
      <strong className="kl-tb-week">{mobile ? shortLabel : label}</strong>
      <button className="kl-tb-btn" aria-label="Nästa vecka" onClick={() => setWeekStart(addDays(weekStart, 7))}><ChevronRight size={18} aria-hidden /></button>
      {iso(weekStart) !== thisMonday && <button className="kl-seg" onClick={() => { setWeekStart(mondayOf(new Date())); setSelDay(null) }}>Idag</button>}
      {!mobile && unbooked.length > 0 && <span className="kl-tb-pill">{unbooked.length} saknar bokad tid</span>}
    </div>
  )

  const loading = wait.isLoading || done.isLoading
  const error = (wait.error ?? done.error) as Error | null

  /** Klick på en tom plats i en dags kolumn: avrundar nedåt till närmaste halvtimme och öppnar bokningsrutan. Bokningsblock hanterar sina egna klick. */
  const clickEmpty = (key: string) => (e: React.MouseEvent<HTMLDivElement>) => {
    if ((e.target as HTMLElement).closest('.kl-tb-block')) return
    const r = e.currentTarget.getBoundingClientRect()
    const frac = Math.min(0.999, Math.max(0, (e.clientY - r.top) / r.height))
    const m = startH * 60 + Math.floor((frac * hours * 60) / SLOT_MIN) * SLOT_MIN
    setSlot({ date: key, time: `${pad(Math.floor(m / 60))}:${pad(m % 60)}` })
  }

  const blockContent = (b: Booking) => (<><b className="mono">{b.time}</b>{' '}<span style={{ fontWeight: 700 }}>{b.row.name}</span></>)

  const grid = (
    <section className="kl-card kl-tb-grid" aria-label="Veckokalender" style={{ ['--kl-hours' as string]: hours }}>
      <div style={{ display: 'flex' }}>
        <div style={{ flex: '0 0 48px' }}>
          <div className="kl-tb-head" />
          <div className="kl-tb-body" style={{ ['--kl-hours' as string]: hours }}>
            {Array.from({ length: hours + 1 }, (_, i) => (
              <div key={i} className="mono kl-tb-hour" style={{ top: `${(i / hours) * 100}%` }}>{pad(startH + i)}:00</div>
            ))}
          </div>
        </div>
        {days.map(d => {
          const key = iso(d); const isToday = key === todayIso
          const dayList = layoutDay(byDay.get(key) ?? [])
          return (
            <div key={key} className={`kl-tb-day${isWeekend(d) ? ' we' : ''}`}>
              <div className={`kl-tb-head${isToday ? ' today' : ''}${isWeekend(d) ? ' we' : ''}`}><b>{DAYS[(d.getDay() + 6) % 7]}</b><span>{d.getDate()} {MONTHS[d.getMonth()]}</span></div>
              <div className={`kl-tb-body${key >= todayIso ? ' free' : ''}`} style={{ ['--kl-hours' as string]: hours }} onClick={key >= todayIso ? clickEmpty(key) : undefined} title={key >= todayIso ? 'Klicka på en ledig tid för att boka en patient' : undefined}>
                {Array.from({ length: hours + 1 }, (_, i) => <div key={i} className="kl-tb-line" style={{ top: `${(i / hours) * 100}%` }} />)}
                {isToday && nowMin >= startH * 60 && nowMin <= endH * 60 && <div className="kl-tb-now" style={{ top: pos(nowMin) }} aria-hidden />}
                {dayList.map(({ b, col, cols }) => {
                  const k = kindOf(b)
                  return (
                    <button key={b.row.id} className={`kl-tb-block${cols > 1 ? ' dbl' : ''}`} onClick={() => onOpen(b.row.id)}
                      title={`${b.time} ${b.row.name} (${k.label})${cols > 1 ? ', flera patienter samtidigt' : ''}`}
                      style={{ top: pos(b.minutes), height: `calc(${(SLOT_MIN / (hours * 60)) * 100}% - 3px)`, left: `calc(${(col / cols) * 100}% + 3px)`, width: `calc(${100 / cols}% - 6px)`, background: k.bg, borderLeftColor: k.bd, color: k.fg }}>
                      {blockContent(b)}
                    </button>
                  )
                })}
              </div>
            </div>
          )
        })}
      </div>
    </section>
  )

  const dayList = (
    <section className="kl-card" style={{ overflow: 'hidden' }} aria-label="Dagens tider">
      {(() => {
        const d = parseIso(activeDay); const list = [...(byDay.get(activeDay) ?? [])].sort((a, b) => a.minutes - b.minutes)
        return (<>
          <div className={`kl-tb-dayhead${isWeekend(d) ? ' we' : ''}`}><h2>{DAYS_LONG[(d.getDay() + 6) % 7]} {d.getDate()} {MONTHS_LONG[d.getMonth()]}</h2><span>{list.length} {list.length === 1 ? 'patient' : 'patienter'}</span></div>
          {list.map(b => { const k = kindOf(b); return (
            <button key={b.row.id} className="kl-tb-li" onClick={() => onOpen(b.row.id)}>
              <span className="mono" style={{ flex: '0 0 48px', fontWeight: 700 }}>{b.time}</span>
              <span style={{ flex: 1, minWidth: 0 }}><b style={{ display: 'block' }}>{b.row.name}</b><span className="kl-sub" style={{ display: 'block' }}>{b.row.week ? `v. ${b.row.week}` : ''}</span></span>
              <span className="kl-chip" style={{ background: k.bg, color: k.fg }}>{b.done ? 'Prov taget' : b.row.hd === 'submitted' ? 'Ifylld' : 'Saknas'}</span>
            </button>) })}
          {list.length === 0 && <div className="kl-empty">Inga bokade tider den här dagen.</div>}
          {activeDay >= todayIso && <div style={{ padding: '12px 18px' }}><button className="kl-sec" style={{ width: '100%' }} onClick={() => setSlot({ date: activeDay, time: '10:00' })}>Boka en patient den här dagen</button></div>}
        </>)
      })()}
    </section>
  )

  const strip = (
    <div className="kl-tb-strip" role="tablist" aria-label="Välj dag">
      {days.map(d => {
        const key = iso(d); const n = byDay.get(key)?.length ?? 0; const on = key === activeDay
        return (
          <button key={key} role="tab" aria-selected={on} className={`kl-tb-pill-day${on ? ' on' : ''}${isWeekend(d) ? ' we' : ''}`} onClick={() => setSelDay(key)}>
            <span>{DAYS[(d.getDay() + 6) % 7]}</span><b>{d.getDate()}</b><small>{n ? `${n} st` : '–'}</small>
          </button>)
      })}
    </div>
  )

  const patientLink = (r: PatientRow, extra?: string, btn = 'Boka tid') => (
    <div key={r.id} style={{ borderBottom: '1px solid var(--line)' }}>
      <div className="kl-tb-li" style={{ borderBottom: 'none' }}>
        <button className="kl-tb-open" onClick={() => onOpen(r.id)}>
          <b style={{ display: 'block' }}>{r.name}</b><span className="kl-sub mono" style={{ display: 'block' }}>{r.pnrMasked}{r.week ? ` · v. ${r.week}` : ''}{extra ? ` · ${extra}` : ''}</span>
        </button>
        <button className="kl-sec" style={{ minHeight: 44 }} aria-expanded={editId === r.id} onClick={() => setEditId(editId === r.id ? null : r.id)}>{btn}</button>
      </div>
      {editId === r.id && <div style={{ padding: '0 18px 14px' }}><BookingEditor id={r.id} current={r.bookedAt} onDone={() => setEditId(null)} /></div>}
    </div>
  )

  const attention = (unbooked.length > 0 || overdue.length > 0) && (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
      {unbooked.length > 0 && (
        <section className="kl-card" style={{ overflow: 'hidden' }}>
          <button className="kl-tb-toggle" aria-expanded={!mobile || openUnbooked} onClick={() => setOpenUnbooked(v => !v)} disabled={!mobile}>
            <span>Saknar bokad tid ({unbooked.length})</span>{mobile && <ChevronRight size={18} aria-hidden style={{ transform: openUnbooked ? 'rotate(90deg)' : undefined }} />}
          </button>
          {(!mobile || openUnbooked) && unbooked.map(r => patientLink(r))}
        </section>
      )}
      {overdue.length > 0 && (
        <section className="kl-card" style={{ overflow: 'hidden' }}>
          <div className="kl-tb-toggle" style={{ cursor: 'default' }}><span>Bokad tid har passerat, inget prov taget ({overdue.length})</span></div>
          {overdue.map(b => patientLink(b.row, `${parseIso(b.date).getDate()} ${MONTHS[parseIso(b.date).getMonth()]} kl. ${b.time}`, 'Ny tid'))}
        </section>
      )}
    </div>
  )

  return (
    <>
      <h1 className="kl-h1">Tidbok</h1>
      {nav}
      {loading && <div className="kl-empty">Laddar…</div>}
      {error && <div className="kl-empty" role="alert">Kunde inte hämta tiderna. {error.message}</div>}
      {slot && <SlotBooker date={slot.date} time={slot.time} candidates={[...unbooked, ...overdue.map(o => o.row)]} onClose={() => setSlot(null)} />}
      {!loading && !error && (<>
        {mobile ? <>{strip}{dayList}</> : grid}
        {!mobile && (
          <div className="kl-tb-legend">
            {[KIND.ok, KIND.no, KIND.done].map(k => <span key={k.label}><i style={{ background: k.bg, borderLeftColor: k.bd }} />{k.label}</span>)}
            <span><i className="dbl-key" />Flera samtidigt</span>
            <span>Klicka på en tid för att öppna patienten, på en ledig tid för att boka</span>
          </div>
        )}
        {attention}
        {bookings.length === 0 && unbooked.length === 0 && <div className="kl-empty">Inga patienter att boka eller visa just nu.</div>}
      </>)}
    </>
  )
}
