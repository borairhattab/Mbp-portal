import { Order } from '../types'
import { parseTs } from './utils'
import { brandOf, niptProgressStage, noClinicLabel } from './brands'

/** Sortering av beställningslistan: vilken kolumn och åt vilket håll. */
export type SortKey = 'number' | 'name' | 'product' | 'date' | 'total' | 'sampling' | 'delivered' | 'status' | 'clinic'
export type SortDir = 'asc' | 'desc'
export interface SortState { key: SortKey; dir: SortDir }

export const DEFAULT_SORT: SortState = { key: 'date', dir: 'desc' }

/** Riktning vid första klicket på en kolumn (nyast/högst/rapporterat först, text A–Ö). Provsvar levererat: senast levererat överst. */
export const FIRST_DIR: Record<SortKey, SortDir> = {
  number: 'desc', name: 'asc', product: 'asc',
  date: 'desc', total: 'desc', sampling: 'desc', delivered: 'desc', status: 'asc', clinic: 'asc',
}

const collator = new Intl.Collator('sv', { sensitivity: 'base', numeric: true })
const time = (o: Order) => parseTs(o.created).getTime() || 0

/** Ordning i processen: Behandlas → provkit skickat (niptonline: hälsodeklaration → provtagning → provsvar → levererat) → avslutad → journal → återbetald → avbruten. */
function statusRank(o: Order): number {
  if (o.niptClosedAt) return 15
  if (o.giddir) return 20
  switch (o.status) {
    case 'behandlas': return 0
    case 'fardighbehandlad':
      return brandOf(o) === 'niptonline'
        ? 10 + ['hd', 'sampling', 'result', 'done'].indexOf(niptProgressStage(o))
        : 10
    case 'journal': return 20
    case 'aterbetald': return 30
    case 'avbruten': return 40
    default: return 50
  }
}

/** Värdet en kolumn sorteras på. null = tomt (hamnar alltid sist, oavsett riktning). */
function valueOf(o: Order, key: SortKey): number | string | null {
  switch (key) {
    case 'number':   return Number(o.number) || o.id
    case 'name':     return o.customer.name || null
    case 'product':  return o.items[0]?.name || null
    case 'date':     return time(o)
    case 'total':    return o.total
    case 'sampling': return o.samplingStatus === 'submitted' ? 1 : 0
    case 'delivered': {
      const t = o.niptResultDeliveredAt ? parseTs(o.niptResultDeliveredAt).getTime() : NaN
      return isNaN(t) ? null : t
    }
    case 'status':   return statusRank(o)
    case 'clinic':   return noClinicLabel(o) || null
  }
}

export function compareOrders(a: Order, b: Order, { key, dir }: SortState): number {
  const va = valueOf(a, key)
  const vb = valueOf(b, key)
  if (va === null && vb !== null) return 1
  if (vb === null && va !== null) return -1
  let c = 0
  if (va !== null && vb !== null) {
    c = typeof va === 'string' && typeof vb === 'string' ? collator.compare(va, vb) : (va as number) - (vb as number)
    if (dir === 'desc') c = -c
  }
  // Lika värden: nyaste först, sedan högsta id, så att ordningen alltid är stabil
  return c || time(b) - time(a) || b.id - a.id
}
