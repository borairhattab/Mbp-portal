export function kr(amount: number, currency = 'SEK'): string {
  return new Intl.NumberFormat('sv-SE', { style: 'currency', currency: currency || 'SEK', maximumFractionDigits: 0 }).format(amount)
}

/** Portalen visar alltid svensk tid, oavsett var webbläsaren står. */
export const TZ = 'Europe/Stockholm'

const NAIVE = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/

const tzParts = new Intl.DateTimeFormat('en-US', {
  timeZone: TZ, hourCycle: 'h23',
  year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit',
})

/** Skillnaden mellan svensk tid och UTC (ms) vid tidpunkten ts. */
function stockholmOffset(ts: number): number {
  const p: Record<string, number> = {}
  for (const x of tzParts.formatToParts(new Date(ts))) if (x.type !== 'literal') p[x.type] = Number(x.value)
  return Date.UTC(p.year, p.month - 1, p.day, p.hour, p.minute, p.second) - Math.floor(ts / 1000) * 1000
}

/**
 * Tolkar en tidsstämpel från servern. Värden med tidszon (2026-11-06T09:12:10+01:00, ...Z) tolkas som de är.
 * Värden UTAN tidszon (2026-11-06 09:24:53, så sparar WordPress sina tider) är svensk väggklocka och tolkas så,
 * inte som webbläsarens tid (och inte som UTC, vilket gav 1-2 timmars fel).
 */
export function parseTs(s: string): Date {
  const m = NAIVE.exec((s || '').trim())
  if (!m) return new Date(s)
  const wall = Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +(m[6] ?? 0))
  let ts = wall - stockholmOffset(wall)
  const off2 = stockholmOffset(ts)            // sommartidsgräns: räkna om med rätt förskjutning
  if (ts + off2 !== wall) ts = wall - off2
  return new Date(ts)
}

/** Månad (0–11) i svensk tid. */
export const monthOf = (d: Date): number => Number(d.toLocaleDateString('sv-SE', { timeZone: TZ, month: 'numeric' })) - 1

export function fmtDate(iso: string): string {
  if (!iso) return ''
  const d = parseTs(iso)
  return isNaN(d.getTime()) ? iso : d.toLocaleDateString('sv-SE', { timeZone: TZ, year: 'numeric', month: 'short', day: 'numeric' })
}

export function fmtDateTime(iso: string): string {
  if (!iso) return ''
  const d = parseTs(iso)
  return isNaN(d.getTime()) ? iso : d.toLocaleString('sv-SE', {
    timeZone: TZ,
    year: 'numeric', month: 'short', day: 'numeric',
    hour: '2-digit', minute: '2-digit',
  })
}

export function fmtDateLong(iso: string): string {
  if (!iso) return ''
  const d = parseTs(iso)
  return isNaN(d.getTime()) ? iso : d.toLocaleDateString('sv-SE', {
    timeZone: TZ, weekday: 'long', year: 'numeric', month: 'long', day: 'numeric',
  })
}

export function initials(name: string): string {
  return name.split(' ').map(p => p[0]).filter(Boolean).slice(0, 2).join('').toUpperCase()
}

export function avatarColor(name: string): string {
  const colors = [
    '#0F6E7B', '#137E8C', '#158A9A', '#1F8A5B',
    '#6D5AE0', '#2A6FDB', '#E09A2A', '#B4362F',
  ]
  let hash = 0
  for (const ch of name) hash = ch.charCodeAt(0) + ((hash << 5) - hash)
  return colors[Math.abs(hash) % colors.length]
}

export function groupBy<T>(arr: T[], key: (item: T) => string): Record<string, T[]> {
  return arr.reduce((acc, item) => {
    const k = key(item)
    if (!acc[k]) acc[k] = []
    acc[k].push(item)
    return acc
  }, {} as Record<string, T[]>)
}

export function timeAgo(iso: string): string {
  const diff = Date.now() - parseTs(iso).getTime()
  const min = Math.floor(diff / 60000)
  if (min < 1)  return 'just nu'
  if (min < 60) return `${min} min sedan`
  const h = Math.floor(min / 60)
  if (h < 24)   return `${h} tim sedan`
  const d = Math.floor(h / 24)
  if (d < 7)    return `${d} dag${d > 1 ? 'ar' : ''} sedan`
  return fmtDate(iso)
}

export const KATEGORIER = [
  'Ämnesomsättning',
  'Leverprover',
  'Blodstatus',
  'Immunförsvar',
  'Hormoner',
  'Njurfunktion & Elektrolyter',
  'Blodsocker & Diabetes',
  'Blodfetter, Hjärta & Kärl',
  'Vitaminer & Mineraler',
  'Övrigt',
]

export const MATERIAL_OPTIONS = ['Serum', 'Plasma', 'Blod', 'Urin', 'Feces', 'Likvor']

/** Servern skickar lokal tid utan zon ("2026-10-14 14:00:00"); mellanslaget byts så att Safari också kan tolka den. */
function parseServerDate(iso: string): Date {
  return new Date(iso.includes('T') ? iso : iso.replace(' ', 'T'))
}

/** Hela kalenderdygn sedan datumet (0 = idag). null om datumet saknas/är ogiltigt. */
export function daysSince(iso: string | null | undefined): number | null {
  if (!iso) return null
  const d = parseServerDate(iso)
  if (isNaN(d.getTime())) return null
  const startOf = (x: Date) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime()
  return Math.max(0, Math.round((startOf(new Date()) - startOf(d)) / 86_400_000))
}

/** "idag", "igår", "5 dagar sedan". */
export function daysAgoLabel(iso: string | null | undefined): string {
  const n = daysSince(iso)
  if (n === null) return ''
  if (n === 0) return 'idag'
  if (n === 1) return 'igår'
  return `${n} dagar sedan`
}

export type SurveyState = 'answered' | 'sent' | 'not_sent'

/** Enkätens läge för en levererad niptonline-order: besvarad, skickad eller inte skickad. */
export function surveyState(o: { niptSurveyDone?: boolean; niptSurveySentAt?: string | null; niptSurveyShownAt?: string | null }): SurveyState {
  if (o.niptSurveyDone) return 'answered'
  return o.niptSurveySentAt || o.niptSurveyShownAt ? 'sent' : 'not_sent'
}

/** Nuvarande svensk väggklocka som { date: 'ÅÅÅÅ-MM-DD', time: 'TT:MM' }. */
export function stockholmNow(): { date: string; time: string } {
  const p: Record<string, string> = {}
  for (const x of tzParts.formatToParts(new Date())) if (x.type !== 'literal') p[x.type] = x.value
  return { date: `${p.year}-${p.month}-${p.day}`, time: `${p.hour}:${p.minute}` }
}

/** Nästa förekomst av kl. hh:00 i svensk tid: idag om klockan inte passerat, annars imorgon. Används som förslag vid schemaläggning. */
export function nextAt(hour: number): { date: string; time: string } {
  const now = stockholmNow()
  const time = `${String(hour).padStart(2, '0')}:00`
  if (now.time < time) return { date: now.date, time }
  const [y, m, d] = now.date.split('-').map(Number)
  const t = new Date(Date.UTC(y, m - 1, d + 1))
  return { date: `${t.getUTCFullYear()}-${String(t.getUTCMonth() + 1).padStart(2, '0')}-${String(t.getUTCDate()).padStart(2, '0')}`, time }
}
