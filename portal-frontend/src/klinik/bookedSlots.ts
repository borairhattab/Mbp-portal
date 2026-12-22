import { useQuery } from '@tanstack/react-query'
import { clinicApi } from './api'

/** Längden på en tid i Tidbok (minuter). Två bokningar närmare varandra än så räknas som samma tid. */
export const SLOT_MIN = 30

export interface Slot { id: number; name: string; date: string; minutes: number }

/**
 * Alla bokade tider (väntande och klara) för kliniken. Samma frågor och nycklar som Tidbok använder,
 * så React Query delar svaret och ingen extra begäran behövs.
 */
export function useBookedSlots(): Slot[] {
  const wait = useQuery({ queryKey: ['patients', 'wait', ''], queryFn: () => clinicApi.patients('wait', ''), refetchInterval: 30000 })
  const done = useQuery({ queryKey: ['patients', 'done', ''], queryFn: () => clinicApi.patients('done', ''), refetchInterval: 30000 })
  const out: Slot[] = []
  for (const r of [...(wait.data?.patients ?? []), ...(done.data?.patients ?? [])]) {
    const m = /^(\d{4}-\d{2}-\d{2}) (\d{2}):(\d{2})/.exec(r.bookedAt ?? '')
    if (m) out.push({ id: r.id, name: r.name, date: m[1], minutes: Number(m[2]) * 60 + Number(m[3]) })
  }
  return out
}

/** Andra patienter som redan har en tid som ligger närmare än en tidslucka från den önskade. Tom lista = ledigt. */
export function conflictsFor(slots: Slot[], date: string, time: string, exceptId?: number): Slot[] {
  const m = /^(\d{2}):(\d{2})$/.exec(time)
  if (!date || !m) return []
  const minutes = Number(m[1]) * 60 + Number(m[2])
  return slots.filter(s => s.id !== exceptId && s.date === date && Math.abs(s.minutes - minutes) < SLOT_MIN)
}

/** "Anna Svensson", "Anna Svensson och Kalle Karlsson" eller "Anna Svensson, Kalle Karlsson och 2 till". */
export function conflictText(list: Slot[]): string {
  const names = list.map(s => s.name)
  if (names.length <= 2) return names.join(' och ')
  return `${names.slice(0, 2).join(', ')} och ${names.length - 2} till`
}

/** "13.30" (så som klockslag skrivs i resten av portalen). */
export const slotClock = (s: Slot): string => `${String(Math.floor(s.minutes / 60)).padStart(2, '0')}.${String(s.minutes % 60).padStart(2, '0')}`

/** Hela varningstexten, t.ex. "Anna Svensson har redan en tid kl. 13.30." Samma text i alla vyer. */
export function conflictMessage(list: Slot[]): string {
  const times = [...new Set(list.map(slotClock))].join(' och ')
  return `${conflictText(list)} har redan en tid kl. ${times}.`
}
