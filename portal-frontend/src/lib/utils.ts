export function kr(amount: number): string {
  return new Intl.NumberFormat('sv-SE', { style: 'currency', currency: 'SEK', maximumFractionDigits: 0 }).format(amount)
}

export function fmtDate(iso: string): string {
  if (!iso) return ''
  return new Date(iso).toLocaleDateString('sv-SE', { year: 'numeric', month: 'short', day: 'numeric' })
}

export function fmtDateTime(iso: string): string {
  if (!iso) return ''
  return new Date(iso).toLocaleString('sv-SE', {
    year: 'numeric', month: 'short', day: 'numeric',
    hour: '2-digit', minute: '2-digit',
  })
}

export function fmtDateLong(iso: string): string {
  if (!iso) return ''
  return new Date(iso).toLocaleDateString('sv-SE', {
    weekday: 'long', year: 'numeric', month: 'long', day: 'numeric',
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
  const diff = Date.now() - new Date(iso).getTime()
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
