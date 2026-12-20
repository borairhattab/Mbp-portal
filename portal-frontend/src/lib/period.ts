import { Order } from '../types'
import { TZ, parseTs } from './utils'

/**
 * Periodval för försäljningsöversikten. Alla datum är svenska kalenderdagar ('ÅÅÅÅ-MM-DD'), så en order
 * skapad 23:30 den 31:e hamnar i rätt månad oavsett webbläsarens tidszon.
 */
export type PeriodMode = 'month' | 'year' | 'last30' | 'all' | 'custom'
export interface Period {
  mode: PeriodMode
  month: string   // 'ÅÅÅÅ-MM' (mode month)
  year: number    // (mode year)
  from: string    // 'ÅÅÅÅ-MM-DD' (mode custom)
  to: string      // 'ÅÅÅÅ-MM-DD' (mode custom)
}
export interface DayRange { from: string | null; to: string | null }   // inklusivt, null = obegränsat

const pad = (n: number) => String(n).padStart(2, '0')

/** Svensk kalenderdag för ett ögonblick: 'ÅÅÅÅ-MM-DD'. */
export function stockholmDay(d: Date): string {
  return d.toLocaleDateString('sv-SE', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit' })
}

/** Svensk kalenderdag för en tidsstämpel från servern, eller '' om den inte går att tolka. */
export function orderDay(iso: string): string {
  const d = parseTs(iso)
  return isNaN(d.getTime()) ? '' : stockholmDay(d)
}

export function addDays(day: string, n: number): string {
  const [y, m, d] = day.split('-').map(Number)
  const t = new Date(Date.UTC(y, m - 1, d + n))
  return `${t.getUTCFullYear()}-${pad(t.getUTCMonth() + 1)}-${pad(t.getUTCDate())}`
}

export function lastDayOfMonth(month: string): string {
  const [y, m] = month.split('-').map(Number)
  return `${month}-${pad(new Date(Date.UTC(y, m, 0)).getUTCDate())}`
}

export function defaultPeriod(today: string): Period {
  return { mode: 'month', month: today.slice(0, 7), year: Number(today.slice(0, 4)), from: today.slice(0, 7) + '-01', to: today }
}

/** Dagintervallet för en period. today = svensk dag idag ('ÅÅÅÅ-MM-DD'). */
export function periodRange(p: Period, today: string): DayRange {
  switch (p.mode) {
    case 'month':  return { from: `${p.month}-01`, to: lastDayOfMonth(p.month) }
    case 'year':   return { from: `${p.year}-01-01`, to: `${p.year}-12-31` }
    case 'last30': return { from: addDays(today, -29), to: today }
    case 'all':    return { from: null, to: null }
    case 'custom': {
      // Omvänd ordning (från efter till) byts i stället för att ge tomt resultat.
      const a = p.from || null, b = p.to || null
      return a && b && a > b ? { from: b, to: a } : { from: a, to: b }
    }
  }
}

const MONTHS = ['januari', 'februari', 'mars', 'april', 'maj', 'juni', 'juli', 'augusti', 'september', 'oktober', 'november', 'december']

export function periodLabel(p: Period, today: string): string {
  switch (p.mode) {
    case 'month':  { const [y, m] = p.month.split('-').map(Number); return `${MONTHS[m - 1]} ${y}` }
    case 'year':   return String(p.year)
    case 'last30': return 'senaste 30 dagarna'
    case 'all':    return 'hela tiden'
    case 'custom': { const r = periodRange(p, today); return `${r.from ?? '…'} – ${r.to ?? '…'}` }
  }
}

export interface ProductLine { name: string; quantity: number; cents: number }
export interface SalesSummary {
  orders: number
  /** Omsättning i öre exklusive moms: ordertotal minus moms minus återbetalt (inkl. frakt, efter rabatter). */
  revenueCents: number
  /** Antal sålda produkter (summan av radernas antal). */
  units: number
  byProduct: ProductLine[]
  /** Skillnad mellan omsättningen och summan av produktraderna (rabatter, frakt, delåterbetalningar), i öre. */
  otherCents: number
}

const cents = (x: number) => Math.round((x || 0) * 100)

/** Beställningen räknas som försäljning (inte återbetald eller avbruten). */
export const countsAsSale = (o: Order): boolean => o.status !== 'aterbetald' && o.status !== 'avbruten'

/**
 * Intäkt för en order i öre, EXKLUSIVE moms: ordertotal minus moms, minus återbetalt (delåterbetalning dras av
 * i samma proportion, eftersom återbetalningens moms inte är känd). Saknas moms på ordern (momsfritt) är det totalen.
 */
export function netCents(o: Order): number {
  const total = cents(o.total), tax = cents(o.totalTax), refunded = cents(o.totalRefunded)
  const exTax = total - tax
  const net = refunded <= 0 || total <= 0 ? exTax : exTax - Math.round((refunded * exTax) / total)
  return Math.round(net * sekFactor(o))
}

/** Summorna är i SEK. Norska ordrar räknas om med Stripes kurs; tills den är hämtad räknas de inte med. */
export const sekFactor = (o: Order): number => (!o.currency || o.currency === 'SEK' ? 1 : (o.sekRatio ?? 0))

/**
 * Försäljning för ett dagintervall. Räknar ordrar efter skapad-datum (svensk dag). Återbetalda och avbrutna
 * ordrar (status aterbetald/avbruten) räknas inte; delåterbetalningar dras från omsättningen. Produktrader summeras på namn med belopp före rabatt.
 */
export function salesSummary(orders: Order[], range: DayRange): SalesSummary {
  let revenue = 0, units = 0, n = 0, lineSum = 0
  const by = new Map<string, ProductLine>()
  for (const o of orders) {
    if (!countsAsSale(o)) continue
    const day = orderDay(o.created)
    if (!day) continue
    if (range.from && day < range.from) continue
    if (range.to && day > range.to) continue
    n++
    revenue += netCents(o)
    for (const it of o.items ?? []) {
      const q = Number(it.quantity) || 0
      const c = Math.round(cents(it.subtotal) * sekFactor(o))
      units += q; lineSum += c
      const cur = by.get(it.name) ?? { name: it.name, quantity: 0, cents: 0 }
      cur.quantity += q; cur.cents += c
      by.set(it.name, cur)
    }
  }
  const byProduct = [...by.values()].sort((a, b) => b.quantity - a.quantity || b.cents - a.cents || a.name.localeCompare(b.name, 'sv'))
  return { orders: n, revenueCents: revenue, units, byProduct, otherCents: revenue - lineSum }
}
