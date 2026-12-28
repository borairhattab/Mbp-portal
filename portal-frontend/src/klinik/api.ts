/** API-klient för klinikportalen. Egen cookie (mbp_clinic_session), skild från personalportalens inloggning. */
// På minablodprover.se (med eller utan www, http eller https) anropas samma adress som sidan visas från. Annars blockerar
// webbläsaren (CORS) inloggningen om någon skriver www.minablodprover.se/klinik. Annars används adressen som byggdes in.
import type { ClinicReport } from '../lib/clinicReport'
const ENV_BASE = (import.meta.env.VITE_API_BASE as string) || ''
const BASE = (typeof location !== 'undefined' && /(^|\.)minablodprover\.se$/.test(location.hostname)) ? location.origin : ENV_BASE
const API = `${BASE}/wp-json/mbp/v1/clinic`

export class ApiError extends Error {
  constructor(message: string, public status: number, public code?: string) { super(message) }
}

let unauthorizedHandler: (() => void) | null = null
export const setUnauthorizedHandler = (fn: (() => void) | null) => { unauthorizedHandler = fn }

async function req<T>(method: string, path: string, body?: unknown): Promise<T> {
  const res = await fetch(`${API}${path}`, {
    method,
    credentials: 'include',
    headers: body !== undefined ? { 'Content-Type': 'application/json' } : {},
    body: body !== undefined ? JSON.stringify(body) : undefined,
  })
  const data = await res.json().catch(() => ({})) as { message?: string; code?: string }
  if (res.status === 401 && !path.startsWith('/login') && !path.startsWith('/verify')) unauthorizedHandler?.()
  if (!res.ok) throw new ApiError(data.message ?? `Något gick fel (${res.status})`, res.status, data.code)
  return data as T
}

export interface Me {
  name: string; title: string; staff?: boolean; username: string
  clinic: { id: number; name: string }
  mustChange: boolean; totpEnrolled: boolean; hasMobile: boolean
}
export type HdStatus = 'none' | 'sent' | 'submitted'
export interface PatientRow {
  id: number; orderNumber: string; name: string; pnrMasked: string; week: string | null
  hd: HdStatus; kit: string | null; /** Kit sparat i förväg (reserverat), ännu inte registrerat. */ prekit: string | null; sampledAt: string | null; hdSentAt: string | null
  /** Bokad tid ("ÅÅÅÅ-MM-DD TT:MM"), satt av personalen, annars null. */
  bookedAt: string | null
}
export interface Patient extends PatientRow { pnr: string; phone: string; canUndo: boolean }
export interface KitRow { kitId: string; status: 'assigned' | 'used'; usedAt: string | null; patient: string | null; reservedOrderId: number | null; reservedFor: string | null }
export type Method = 'sms' | 'app'
/** Ett avtal mellan Galenius Health AB och kliniken. Texten är fryst vid utskick. */
export interface Agreement {
  id: number; title: string; body: string; hash: string; status: 'sent' | 'signed' | 'withdrawn'
  company: string; counterpartyName: string; counterpartyOrg: string; counterpartyAddress: string
  signerName: string; sentAt: string; sentBy: string
  signedAt: string | null; signedUsername: string; signedMobile: string
  canSign: boolean
}

export interface DeviationBusiness { key: string; label: string }
export interface DeviationOrder { id: number; orderNumber: string; name: string; business: string }
export interface DeviationInput {
  business: string; orderId?: number | null; patientRef?: string; eventDate?: string
  whatHappened: string; probableCause?: string; howDiscovered?: string; consequence?: string; preventable?: string
}

export const clinicApi = {
  login:  (username: string, password: string, method: Method) =>
    req<{ stepToken: string; method: Method; mobileMasked: string | null }>('POST', '/login', { username, password, method }),
  verify: (stepToken: string, code: string) => req<Me>('POST', '/verify', { stepToken, code }),
  logout: () => req<{ ok: true }>('POST', '/logout'),
  me:     () => req<Me>('GET', '/me'),
  staffClinics: () => req<{ name: string; clinics: { id: number; name: string }[] }>('GET', '/staff-clinics'),
  staffLogin:   (clinicId: number) => req<Me>('POST', '/staff-login', { clinicId }),
  changePassword: (current: string, next: string) => req<{ ok: true }>('POST', '/change-password', { current, new: next }),
  totpSetup:   () => req<{ secret: string; uri: string }>('GET', '/totp-setup'),
  totpConfirm: (code: string) => req<{ ok: true }>('POST', '/totp-setup/confirm', { code }),
  patients: (seg: 'wait' | 'done', q: string) =>
    req<{ patients: PatientRow[]; counts: { wait: number; done: number } }>('GET', `/patients?seg=${seg}&q=${encodeURIComponent(q)}`),
  patient: (id: number) => req<Patient>('GET', `/patients/${id}`),
  hdSend:  (id: number) => req<{ ok: true; sentAt: string; sms: boolean; mail: boolean }>('POST', `/patients/${id}/hd-send`),
  sample:  (id: number, kitId: string, idChecked: boolean) => req<Patient>('POST', `/patients/${id}/sample`, { kitId, idChecked }),
  /** Sparar ett provkit i förväg för patienten (reserverar det) utan att registrera provtagningen. Tom sträng tar bort förvalet. */
  prekit:  (id: number, kitId: string) => req<Patient>('POST', `/patients/${id}/prekit`, { kitId }),
  undo:    (id: number) => req<Patient>('POST', `/patients/${id}/undo`),
  /** Rättar patientens personnummer (bara före registrerad provtagning). Svaret är den uppdaterade patienten. */
  setPnr:  (id: number, pnr: string) => req<Patient>('POST', `/patients/${id}/pnr`, { pnr }),
  setBooking: (id: number, body: { date: string; time: string } | { clear: true }) => req<{ bookedAt: string | null }>('POST', `/patients/${id}/booking`, body),
  kits:    () => req<{ kits: KitRow[]; inStock: number }>('GET', '/kits'),
  report:  (month: string) => req<ClinicReport>('GET', `/report?month=${encodeURIComponent(month)}`),
  /** Avvikelser: verksamheterna kliniken får rapportera för (styrs av ägaren), kliniken egna ordrar och själva rapporten. */
  deviationOptions: () => req<{ clinic: { id: number; name: string }; businesses: DeviationBusiness[] }>('GET', '/deviations/options'),
  deviationOrders:  (q: string) => req<{ orders: DeviationOrder[] }>('GET', `/deviations/orders?q=${encodeURIComponent(q)}`),
  deviationSubmit:  (body: DeviationInput) => req<{ ok: true; id: number }>('POST', '/deviations', body),
  agreements:    () => req<{ agreements: Agreement[]; pending: number }>('GET', '/agreements'),
  agreementCode: (id: number) => req<{ ok: true; mobileMasked: string }>('POST', `/agreements/${id}/code`),
  /** Loggar vad personen fick se (länk öppnad, text visad, läst till slutet, utskrift). Får aldrig stoppa något: fel sväljs. */
  agreementEvent: (id: number, event: 'link_opened' | 'viewed' | 'read_to_end' | 'printed') =>
    req<{ logged: boolean }>('POST', `/agreements/${id}/event`, { event }).catch(() => null),
  agreementSign: (id: number, code: string, accept: boolean) => req<{ agreement: Agreement; mailedTo: number }>('POST', `/agreements/${id}/sign`, { code, accept }),
}

const MONTHS = ['jan', 'feb', 'mar', 'apr', 'maj', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec']
/** "2026-12-21 10:15:00" → "21 dec kl. 10.15" */
export function fmtWhen(mysql: string | null | undefined): string {
  const m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/.exec(mysql ?? '')
  return m ? `${Number(m[3])} ${MONTHS[Number(m[2]) - 1]} kl. ${m[4]}.${m[5]}` : ''
}
const WEEKDAYS_SHORT = ['sön', 'mån', 'tis', 'ons', 'tors', 'fre', 'lör']
/** "2027-01-04 10:30" → "mån 4 jan kl. 10.30" (tom sträng om ingen tid) */
export function fmtBooked(at: string | null | undefined): string {
  const m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/.exec(at ?? '')
  if (!m) return ''
  const wd = WEEKDAYS_SHORT[new Date(Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3]))).getUTCDay()]
  return `${wd} ${Number(m[3])} ${MONTHS[Number(m[2]) - 1]} kl. ${m[4]}.${m[5]}`
}
export function fmtClock(mysql: string | null | undefined): string {
  const m = /(\d{2}):(\d{2})/.exec(mysql ?? '')
  return m ? `${m[1]}.${m[2]}` : ''
}
