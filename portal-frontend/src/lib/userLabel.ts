import type { Role } from '../types'

/** Vad som visas som användarens titel i portalen: egen titel om satt, annars rollen. */
export function userTitle(u: { role: Role | string; title?: string | null }): string {
  const t = (u.title ?? '').trim()
  if (t) return t
  return u.role === 'agare' ? 'Ägare' : 'Läkare'
}
