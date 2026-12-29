/**
 * "Att göra nu" på en niptonline-order: vilket steg som är aktuellt, och om remissen ska visas vid sidan av.
 *
 * Hemskickat kit: remissen (Giddir + LabPortalen) ska göras INNAN kitet skickas, så den spärrar kedjan så länge ordern
 * väntar på "Provkit skickat". Efter det (ordern har gått vidare) är remissen bara en sak som återstår och visas vid sidan
 * av nästa steg, annars döljer den steg som redan är aktuella (t.ex. Dr.Portal).
 *
 * Klinikorder (patienten provtas på kliniken, inget kit hem): det finns inget "Provkit skickat" och ordern står kvar som
 * "Behandlas". Remissen spärrar inte, och steget "Provkit klart att skickas" visas aldrig.
 *
 * Norska ordrar (beslut 2026-12-29), två spår:
 *   clinic = Strömstad: sköterskan sätter Provkit-ID och registrerar provtagningen, så inget kit-steg, ingen remiss (Giddir/LabPortalen
 *            behövs inte) och inget "Provkit skickat". "Överförd till Dr.Portal" färdigbehandlar ordern i samma svep.
 *   other  = annan klinik, kit hem: som svensk hemskickad order (remiss först, Provkit-ID, Provkit skickat, patienten rapporterar provtagning).
 * Båda: "Hjälp med bokning" visas som egen rad tills en tid är satt (bookingOpen).
 */
export type TodoStep = 'kit' | 'remiss' | 'kitsent' | 'wait' | 'dr' | 'res' | 'choices'
export type RemissLeft = 'both' | 'giddir' | 'lp'
export type NoTrack = 'clinic' | 'other' | null

export interface TodoInput {
  kitId: string | null | undefined
  paid: boolean
  /** Tidpunkt när remissen markerades i Giddir / LabPortalen (null = inte gjort). */
  remissAt: string | null
  lpAt: string | null
  status: string
  /** Klinikorder: provtagning på kliniken, inget kit hemskickat. */
  clinicOrder: boolean
  hdSubmitted: boolean
  samplingSubmitted: boolean
  drAt: string | null
  resultDelivered: boolean
  /** Norsk order: spår (se ovan). Utelämnad/null för svenska ordrar. */
  noTrack?: NoTrack
  /** Patienten vill ha hjälp med tidbokning och ingen tid är satt än. */
  bookingOpen?: boolean
}

export interface TodoPlan {
  step: TodoStep
  /** Vilken del av remissen som återstår och ska visas som egen rad (null = inget). */
  remiss: RemissLeft | null
  /** Visa raden "Hjälp med bokning". */
  booking: boolean
}

export function todoPlan(i: TodoInput): TodoPlan {
  const clinicNo = i.noTrack === 'clinic'
  const booking = !!i.bookingOpen
  const left: RemissLeft | null = clinicNo || (i.remissAt && i.lpAt) ? null : !i.remissAt && !i.lpAt ? 'both' : !i.remissAt ? 'giddir' : 'lp'
  if (!i.kitId && i.paid && !clinicNo) return { step: 'kit', remiss: null, booking }
  const homeKit = !i.clinicOrder
  if (left && homeKit && i.status === 'behandlas') return { step: 'remiss', remiss: left, booking }
  const step: TodoStep =
    homeKit && i.status === 'behandlas' ? 'kitsent'
    : !i.hdSubmitted || !i.samplingSubmitted ? 'wait'
    : !i.drAt ? 'dr'
    : !i.resultDelivered ? 'res'
    : 'choices'
  return { step, remiss: left, booking }
}
