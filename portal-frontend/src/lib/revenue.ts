import { Order, Segment } from '../types'
import { segmentOf } from './brands'
import { DayRange, countsAsSale, netCents, orderDay } from './period'

/** Intäkter (exkl. moms, i öre, omräknade till kronor) per del (verksamhet; niptonline delat i svenska och norska ordrar). */
export type BrandCents = Record<Segment, number>
const BRAND_KEYS: Segment[] = ['minablodprover', 'niptonline', 'niptonline_no', 'provitalia']
const zero = (): BrandCents => ({ minablodprover: 0, niptonline: 0, niptonline_no: 0, provitalia: 0 })

export interface MonthPoint {
  month: string          // 'ÅÅÅÅ-MM'
  byBrand: BrandCents
  total: number
}

export function shiftMonthKey(month: string, delta: number): string {
  const [y, m] = month.split('-').map(Number)
  const t = new Date(Date.UTC(y, m - 1 + delta, 1))
  return `${t.getUTCFullYear()}-${String(t.getUTCMonth() + 1).padStart(2, '0')}`
}

/** De `n` månaderna som slutar på `endMonth`, äldst först. Månader utan ordrar får nollor. */
export function monthlySeries(orders: Order[], endMonth: string, n = 12): MonthPoint[] {
  const points: MonthPoint[] = []
  const idx = new Map<string, MonthPoint>()
  for (let i = n - 1; i >= 0; i--) {
    const p: MonthPoint = { month: shiftMonthKey(endMonth, -i), byBrand: zero(), total: 0 }
    points.push(p); idx.set(p.month, p)
  }
  for (const o of orders) {
    if (!countsAsSale(o)) continue
    const p = idx.get(orderDay(o.created).slice(0, 7))
    if (!p) continue
    const c = netCents(o)
    p.byBrand[segmentOf(o)] += c
    p.total += c
  }
  return points
}

export interface BrandSales { cents: number; orders: number }

/** Intäkt och antal ordrar per del för ett dagintervall. */
export function brandSales(orders: Order[], range: DayRange): Record<Segment, BrandSales> {
  const out: Record<Segment, BrandSales> = {
    minablodprover: { cents: 0, orders: 0 }, niptonline: { cents: 0, orders: 0 }, niptonline_no: { cents: 0, orders: 0 }, provitalia: { cents: 0, orders: 0 },
  }
  for (const o of orders) {
    if (!countsAsSale(o)) continue
    const day = orderDay(o.created)
    if (!day) continue
    if (range.from && day < range.from) continue
    if (range.to && day > range.to) continue
    const b = out[segmentOf(o)]
    b.cents += netCents(o); b.orders += 1
  }
  return out
}

/** Slutmånad för månadsdiagrammet: periodens sista månad, men aldrig efter idag. */
export function chartEndMonth(range: DayRange, today: string): string {
  const cur = today.slice(0, 7)
  const to = range.to ? range.to.slice(0, 7) : cur
  return to > cur ? cur : to
}

/** Runda upp till ett "snyggt" max för y-axeln (1, 2, 2,5, 5 × 10^n). */
export function niceMax(v: number): number {
  if (v <= 0) return 1
  const exp = Math.pow(10, Math.floor(Math.log10(v)))
  const f = v / exp
  const step = f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10
  return step * exp
}

export { BRAND_KEYS }
