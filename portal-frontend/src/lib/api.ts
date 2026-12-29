import type { ClinicReport } from './clinicReport'
const BASE = (import.meta.env.VITE_API_BASE as string) || ''
/** Sajtens adress (utan avslutande snedstreck). Tom = samma domän som portalen, så länkar fungerar även om .env.local saknas vid bygget. */
export const SITE_BASE = BASE
const WP   = `${BASE}/wp-json/mbp/v1`

/** Sätts av App: anropas när servern säger att inloggningen gått ut mitt i en session (401 utanför /auth/). */
let unauthorizedHandler: (() => void) | null = null
export const setUnauthorizedHandler = (fn: (() => void) | null) => { unauthorizedHandler = fn }
function unauthorized(path: string): Error {
  if (!path.startsWith('/auth/')) unauthorizedHandler?.()   // inloggningsförsök och /auth/me ska inte räknas som utgången session
  return new Error('Unauthorized')
}

async function req<T>(method: string, path: string, body?: unknown): Promise<T> {
  const res = await fetch(`${WP}${path}`, {
    method,
    credentials: 'include',
    headers: body ? { 'Content-Type': 'application/json' } : {},
    body: body ? JSON.stringify(body) : undefined,
  })

  if (res.status === 401) throw unauthorized(path)

  const data = await res.json().catch(() => ({}))

  if (!res.ok) {
    throw new ApiError(
      (data as { message?: string }).message ?? `HTTP ${res.status}`,
      res.status,
      data
    )
  }

  return data as T
}

export class ApiError extends Error {
  constructor(message: string, public status: number, public data: unknown) {
    super(message)
  }
}

const get  = <T>(path: string)                => req<T>('GET',    path)
const post = <T>(path: string, body?: unknown) => req<T>('POST',   path, body)
const patch= <T>(path: string, body?: unknown) => req<T>('PATCH',  path, body)
const put  = <T>(path: string, body?: unknown) => req<T>('PUT',    path, body)
const del  = <T>(path: string)                => req<T>('DELETE', path)

/* ---------- Auth ---------- */
export const authApi = {
  login:          (email: string, password: string) =>
    post<{ step: 'totp'; step_token: string; email: string }>('/auth/login', { email, password }),

  verifyTotp:     (step_token: string, code: string, remember: boolean) =>
    post<{ user: import('../types').PortalUser; totp_setup: boolean }>('/auth/totp', { step_token, code, remember }),

  logout:         () => post('/auth/logout'),

  me:             () => get<import('../types').PortalUser>('/auth/me'),

  acceptInvite:   (invite_token: string, password: string) =>
    post('/auth/accept-invite', { invite_token, password }),

  totpSetupInit:  () => get<{ secret: string; uri: string }>('/auth/totp-setup'),

  totpSetupConfirm: (code: string) => post('/auth/totp-setup/confirm', { code }),

  changePassword: (current_password: string, new_password: string) =>
    post('/auth/change-password', { current_password, new_password }),
}

/* ---------- Orders ---------- */
export const ordersApi = {
  list: (params?: {
    status?: string; search?: string; page?: number;
    per_page?: number; orderby?: string; order?: string
  }) => {
    const qs = new URLSearchParams()
    if (params) Object.entries(params).forEach(([k, v]) => v !== undefined && qs.set(k, String(v)))
    const q = qs.toString()
    return get<import('../types').Order[]>(`/orders${q ? `?${q}` : ''}`)
  },

  get:       (id: number) => get<import('../types').Order>(`/orders/${id}`),

  setStatus: (id: number, status: string) =>
    post<import('../types').Order>(`/orders/${id}/status`, { status }),

  updateStatus: (id: number, status: string) =>
    post<import('../types').Order>(`/orders/${id}/status`, { status }),

  addNote: (id: number, text: string, customer_note = false) =>
    post<import('../types').OrderNote>(`/orders/${id}/notes`, { text, customer_note }),

  sendEmail: (id: number, subject: string, body: string) =>
    post(`/orders/${id}/email`, { subject, body }),

  setKitId: (id: number, kit_id: string) =>
    post<{ kitId: string | null }>(`/orders/${id}/kit-id`, { kit_id }),

  /** Nytt provkit: det aktuella ID:t arkiveras med kommentar, markeringar och provtagning nollställs. Returnerar hela ordern. */
  replaceKitId: (id: number, kit_id: string, note?: string, shipping?: 'keep' | 'archive') =>
    post<import('../types').Order>(`/orders/${id}/kit-id/replace`, { kit_id, note: note ?? '', ...(shipping ? { shipping } : {}) }),

  setRemissGiddir: (id: number, sent: boolean) =>
    post<{ remissGiddirAt: string | null; remissGiddirBy: string | null; provitalia?: import('../types').ProvitaliaInfo | null }>(`/orders/${id}/remiss-giddir`, { sent }),

  setRemissLp: (id: number, sent: boolean) =>
    post<{ remissLpAt: string | null; remissLpBy: string | null }>(`/orders/${id}/remiss-lp`, { sent }),

  /** Provitalia: "Remisser skickade" (kräver Giddir + LabPortalen markerade). Skickar webhooken referral_sent. */
  setRemisserDone: (id: number, sent: boolean) =>
    post<{ remisserDoneAt: string | null; remisserDoneBy: string | null; provitalia?: import('../types').ProvitaliaInfo | null }>(`/orders/${id}/remisser-skickade`, { sent }),

  /** Skicka en Provitalia-webhook igen (manuellt). */
  resendPartnerEvent: (id: number, eventId: string) =>
    post<import('../types').PartnerEvent>(`/orders/${id}/partner-events/${eventId}/resend`),

  setPostnord: (id: number, sent: boolean) =>
    post<{ postnordAt: string | null; postnordBy: string | null }>(`/orders/${id}/postnord`, { sent }),

  setDrPortal: (id: number, sent: boolean) =>
    post<{ drPortalAt: string | null; drPortalBy: string | null }>(`/orders/${id}/dr-portal`, { sent }),

  assign: (id: number, user_id: number | null) =>
    post<import('../types').Order>(`/orders/${id}/assign`, { user_id }),

  /** Sätter (inte växlar) flaggan. `note` är en valfri enradig anledning (max 140 tecken). */
  flag: (id: number, flagged: boolean, note?: string) =>
    post<{ flaggad: boolean; flaggadAv: string | null; flaggadAt: string | null; flaggadNot: string | null }>(`/orders/${id}/flag`, { flagged, note: note ?? '' }),

  giddir: (id: number) =>
    post<{ ok: boolean; giddirAt: string }>(`/orders/${id}/giddir`),

  refund: (id: number, amount: number, reason: string) =>
    post<import('../types').Order>(`/orders/${id}/refund`, { amount, reason }),
}

/* ---------- PNR ---------- */
export const pnrApi = {
  getMasked: (orderId: number) =>
    get<{ pnr_masked: string | null; redacted: boolean }>(`/orders/${orderId}/pnr`),

  reveal: (orderId: number) =>
    post<{ pnr: string; order_id: number; heightCm?: number; weightKg?: number }>(`/orders/${orderId}/pnr/reveal`),

  giddirMove: (orderId: number) =>
    post<{ ok: boolean; giddirAt: string }>(`/orders/${orderId}/giddir`),
}

/* ---------- Provtagningstid ---------- */
export const samplingTimeApi = {
  send: (orderId: number) =>
    post<{ ok: boolean; status: string; sentAt: string }>(`/orders/${orderId}/sampling-time/send`),
  /** Raderar patientens rapporterade provtagning. Patienten kan sedan rapportera på nytt. */
  delete: (orderId: number) =>
    post<{ ok: boolean; status: 'none' | 'sent'; sentAt?: string | null; already?: boolean }>(`/orders/${orderId}/sampling-time/delete`),
}

/* ---------- NIPT-processlänk ---------- */
export const niptProcessApi = {
  send: (orderId: number) =>
    post<{ ok: boolean; sentAt: string }>(`/orders/${orderId}/nipt-process/send`),

  revoke: (orderId: number) =>
    post<{ ok: boolean }>(`/orders/${orderId}/nipt-process/revoke`),

  markResultDelivered: (orderId: number, sendSms = false) =>
    post<{ ok: boolean; deliveredAt: string; sms: { status: 'sent' | 'skipped' | 'failed'; message: string } | null }>(`/orders/${orderId}/nipt-process/result-delivered`, { sendSms }),

  close: (orderId: number) =>
    post<{ ok: boolean; closedAt: string }>(`/orders/${orderId}/nipt-process/close`),

  sendSurvey: (orderId: number) =>
    post<{ ok: boolean; sentAt: string }>(`/orders/${orderId}/survey/send`),

  // Gör enkäten synlig på patientsidan utan att skicka mejl
  showSurvey: (orderId: number) =>
    post<{ ok: boolean; shownAt: string }>(`/orders/${orderId}/survey/show`),
}

/* ---------- Aktivitetsmärkning ---------- */
export const eventsApi = {
  unseen: () =>
    get<{ count: number; brandCounts?: Record<import('../types').Brand, number>; events: import('../types').OrderEvent[] }>('/orders/events/unseen'),

  /** Klockans "Visa fler": äldre aktiviteter (lästa och olästa), nyast först. offset = 'next' från förra svaret. */
  history: (p: { offset: number; limit?: number; brand?: import('../types').Brand }) =>
    get<{ events: import('../types').OrderEvent[]; next: number; hasMore: boolean }>(
      `/orders/events/history?offset=${p.offset}&limit=${p.limit ?? 20}${p.brand ? `&brand=${p.brand}` : ''}`,
    ),

  markSeen: (orderId: number) =>
    post<{ ok: boolean }>(`/orders/${orderId}/events/mark-seen`),

  /** Klockan: bocka av / gör oläst EN enskild händelse. */
  markEventSeen: (eventId: number) =>
    post<{ ok: boolean }>(`/orders/events/${eventId}/mark-seen`),
  markEventUnread: (eventId: number) =>
    post<{ ok: boolean }>(`/orders/events/${eventId}/mark-unread`),

  /** Markera ordern (meddelandetråden) som oläst – gemensamt för all personal. */
  markUnread: (orderId: number) =>
    post<{ ok: boolean }>(`/orders/${orderId}/events/mark-unread`),
}

/* ---------- Meddelanden ---------- */
export const messagesApi = {
  list: (orderId: number) =>
    get<import('../types').ThreadResponse & { autoDoctorMsg?: import('../types').AutoDoctorMsg }>(
      `/orders/${orderId}/messages`
    ),

  send: (orderId: number, text: string) =>
    post<import('../types').ThreadResponse>(
      `/orders/${orderId}/messages`, { text }
    ),

  close: (orderId: number) =>
    post<{ ok: boolean; status: 'closed' }>(`/orders/${orderId}/messages/close`),

  /** Schemalägg ett meddelande. sendAt = "ÅÅÅÅ-MM-DD TT:MM" i svensk tid. */
  schedule: (orderId: number, text: string, sendAt: string) =>
    post<import('../types').ThreadResponse>(`/orders/${orderId}/messages/schedule`, { text, sendAt }),
  cancelScheduled: (orderId: number, id: string) =>
    post<import('../types').ThreadResponse>(`/orders/${orderId}/messages/scheduled/${id}/cancel`),
  sendScheduledNow: (orderId: number, id: string) =>
    post<import('../types').ThreadResponse>(`/orders/${orderId}/messages/scheduled/${id}/send-now`),

  /** Spärra / släpp det automatiska läkarmeddelandet för just den här ordern. */
  blockAutoDoctorMsg: (orderId: number) =>
    post<import('../types').AutoDoctorMsg>(`/orders/${orderId}/auto-doctor-msg/block`),
  unblockAutoDoctorMsg: (orderId: number) =>
    post<import('../types').AutoDoctorMsg>(`/orders/${orderId}/auto-doctor-msg/unblock`),
}

/* ---------- Avvikelser ---------- */
export const deviationsApi = {
  submit: (data: {
    business: string; eventDate?: string; whatHappened: string; probableCause?: string; howDiscovered?: string;
    consequence?: string; preventable?: string; orderId?: number | null; patientRef?: string;
  }) => post<{ ok: boolean; id: number }>('/deviations', data),

  list: (status: import('../types').DeviationStatus, business = '') =>
    get<import('../types').Deviation[]>(`/deviations?status=${status}${business ? `&business=${business}` : ''}`),

  get: (id: number) => get<import('../types').DeviationDetail>(`/deviations/${id}`),

  assess: (id: number, data: {
    severity: import('../types').DeviationSeverity;
    lexMaria?: import('../types').DeviationLexMaria;
    lexMariaMotivation?: string; action?: string; followupNotes?: string;
  }) => post<import('../types').DeviationDetail>(`/deviations/${id}/assess`, data),

  unhandledCount: () => get<{ count: number }>('/deviations/unhandled-count'),
}

/* ---------- Patientenkät (bara ägare) ---------- */
export const surveyApi = {
  summary: () => get<import('../types').SurveySummary>('/survey/summary'),

  setReviewStatus: (id: number, status: import('../types').SurveyReviewStatus) =>
    post<{ ok: boolean; status: string }>(`/survey/${id}/review`, { status }),
}

/* ---------- Hälsodeklaration ---------- */
export const healthDeclarationApi = {
  send: (orderId: number) =>
    post<{ ok: boolean; status: string; sentAt: string }>(`/orders/${orderId}/health-declaration/send`),

  reveal: (orderId: number) =>
    post<{ order_id: number; answers: Record<string, string>; schema: Record<string, any>; submittedAt: string }>(
      `/orders/${orderId}/health-declaration/reveal`
    ),

  delete: (orderId: number) =>
    post<{ ok: boolean; deletedAt?: string; already?: boolean }>(`/orders/${orderId}/health-declaration/delete`),

  /** Styr vad patienten ser av sin inskickade deklaration: none (inget), view (läsa) eller edit (läsa och rätta själv). */
  setAccess: (orderId: number, mode: 'none' | 'view' | 'edit') =>
    post<{ ok: boolean; access: 'none' | 'view' | 'edit'; already?: boolean }>(`/orders/${orderId}/health-declaration/access`, { mode }),

  /** Öppna den inskickade deklarationen för rättelse (open=true) eller stäng den igen. Mejlar patienten när den öppnas. */
  reopen: (orderId: number, open: boolean) =>
    post<{ ok: boolean; reopened: boolean; mailed?: boolean; already?: boolean }>(`/orders/${orderId}/health-declaration/reopen`, { open }),
}

/* ---------- Users ---------- */
export const usersApi = {
  list:     () => get<import('../types').PortalUser[]>('/users'),

  invite:   (name: string, email: string, role: import('../types').Role) =>
    post<import('../types').PortalUser>('/users/invite', { name, email, role }),

  update:   (id: number, data: { role?: string; status?: string; title?: string }) =>
    patch<import('../types').PortalUser>(`/users/${id}`, data),

  delete:   (id: number) => del(`/users/${id}`),

  reset2fa: (id: number) => post(`/users/${id}/reset-2fa`),
}

/* ---------- Access log ---------- */
export const logsApi = {
  list: (filter: 'all' | 'visningar' | 'raderingar', page = 1) =>
    get<import('../types').AccessLogEntry[]>(`/logs?filter=${filter}&page=${page}`),
  exportAll: (filter: 'all' | 'visningar' | 'raderingar') =>
    get<import('../types').AccessLogEntry[]>(`/logs?filter=${filter}&export=1`),
}

/* ---------- Google Ads offline-konverteringar ---------- */
/* ---------- Närmaste provtagningsställen (samma data som patientens sida) ---------- */
export interface NearClinic {
  id: string; name: string; addr: string; zip: string; ort: string; distanceKm: number
  booking: string[]; mobile: boolean; hours: string; phone: string; tel: string; bookUrl: string; mapUrl: string
}
export interface NearestClinicsResponse {
  ok: boolean; reason?: string; mode?: string; label?: string; approx?: boolean; clinics?: NearClinic[]
}
export const nearestClinicsApi = {
  get: (orderId: number) => get<NearestClinicsResponse>(`/orders/${orderId}/nearest-clinics`),
}

/* ---------- Automatiska utskick (Inställningar) ---------- */
export interface AutoMessagesSettings {
  enabled: boolean
  kitSms: { enabled: boolean; text: string }
  doctorMsg: { enabled: boolean; day: number; time: string; text: string }
  reminderSms: { enabled: boolean; day: number; time: string; textHd: string; textSampling: string }
}
export const autoMessagesApi = {
  get: () => get<{ settings: AutoMessagesSettings; defaults: AutoMessagesSettings }>('/settings/auto-messages'),
  save: (s: AutoMessagesSettings) => put<{ settings: AutoMessagesSettings }>('/settings/auto-messages', s),
  testSms: (phone: string, text: string) => post<{ ok: boolean; to: string; length: number }>('/settings/auto-messages/test-sms', { phone, text }),
}

/* ---------- PostNord (Booking API + Track & Trace) ---------- */
export interface PnState {
  enabled: boolean; env: 'prod' | 'sandbox'; canBook: boolean; reason: string | null
  booked: boolean; outId: string | null; retId: string | null; outUrl: string | null; retUrl: string | null
  bookedAt: string | null; bookedBy: string | null; hasLabels: boolean
  partial: string | null; warning: string | null; reference: string
}
export interface PnTrackEvent { t: string; text: string; place: string; status: string }
export interface PnTrack { found: boolean; id: string; /** unix-tid då PostNord senast frågades */ at?: number; status?: string; header?: string; body?: string; service?: string; events?: PnTrackEvent[] }
export interface PnTracking { out: PnTrack | null; ret: PnTrack | null; error: string | null }
export interface PnSettings {
  enabled: boolean; env: 'prod' | 'sandbox'; applicationId: number; applicationName: string; customerNumber: string
  sender: { name: string; street: string; postcode: string; city: string; country: string; email: string }
  reference: string; serviceOut: string; serviceRet: string; weightKg: number
  warnOutDays: number; warnInDays: number; retentionDays: number
  hasKeyProd: boolean; hasKeySandbox: boolean
}
export const postnordApi = {
  state:    (id: number) => get<PnState>(`/orders/${id}/postnord/state`),
  /** Bokar utgående kit + retur. Klienten måste bekräfta (confirm) eftersom bokningen kostar. */
  book:     (id: number) => post<PnState>(`/orders/${id}/postnord/book`, { confirm: true }),
  tracking: (id: number, refresh = false) => get<PnTracking>(`/orders/${id}/postnord/tracking${refresh ? '?refresh=1' : ''}`),
  labels:   (id: number) => get<{ out: string | null; ret: string | null; orderNumber: string }>(`/orders/${id}/postnord/labels`),
  getSettings:  () => get<PnSettings>('/settings/postnord'),
  saveSettings: (s: Partial<PnSettings> & { keys?: { prod?: string; sandbox?: string } }) => put<PnSettings>('/settings/postnord', s),
  check:        (env: 'prod' | 'sandbox') => post<{ ok: boolean; env: string; message: string }>('/settings/postnord/check', { env }),
}

/* ---------- Paket på väg (alla PostNord-försändelser) + manuella fraktsedlar ---------- */
export type ShipFlag = 'problem' | 'late_out' | 'late_in' | 'stalled'
export interface ShipEvent { t: string; text: string; place: string; status: string }
export interface Shipment {
  id: number; dir: 'out' | 'in'; trackingId: string; trackUrl: string
  source: 'order' | 'manual'; kind: 'label' | 'qr'
  orderId: number | null; orderNumber: string | null; name: string; purged: boolean; note: string
  /** Reservetikett: Galenius Health AB som avsändare, bokad i förväg till en kartong med kit. Varnar aldrig för sen retur. */
  reserve?: boolean; expiresAt?: string | null
  bookedAt: string; bookedBy: string
  status: string; statusHeader: string
  lastEventAt: string | null; lastEventPlace: string; lastEventText: string
  handedInAt: string | null; eta: string | null; deliveredAt: string | null
  syncedAt: string | null; syncError: string | null
  final: boolean; flags: ShipFlag[]
  hasLabels: boolean | null; hasQr: boolean; qrSent: string[]; env: string
  events?: ShipEvent[]
}
export interface ShipmentList { rows: Shipment[]; lastSync: number; thresholds: { out: number; in: number } }
export interface ShipmentSummary { out: number; in: number; flagged: number; flaggedOut: number; flaggedIn: number; lastSync: number }
export interface ManualShipmentInput {
  mode: 'pair' | 'return'; delivery?: 'label' | 'qr'
  name: string; address1: string; address2: string; postcode: string; city: string; phone: string; email: string
  note: string; orderNumber: string; requestId: string; reserve?: boolean
}
export interface ManualShipmentResult { rows: Shipment[]; mode: 'pair' | 'return'; delivery: 'label' | 'qr'; qr: { png: string; code: string } | null; env: string }
export interface ShipmentLabels { out: string | null; ret: string | null; qr: { png: string; code: string } | null; orderNumber: string }
export const shipmentsApi = {
  list:    (p: { dir?: 'out' | 'in'; scope?: 'active' | 'delivered' | 'all'; orderId?: number }) => {
    const q = new URLSearchParams()
    if (p.dir) q.set('dir', p.dir)
    if (p.scope) q.set('scope', p.scope)
    if (p.orderId) q.set('orderId', String(p.orderId))
    return get<ShipmentList>(`/shipments?${q.toString()}`)
  },
  summary: () => get<ShipmentSummary>('/shipments/summary'),
  get:     (id: number) => get<Shipment>(`/shipments/${id}`),
  refresh: (id?: number) => post<{ skipped: boolean; updated: number; errors: number }>('/shipments/refresh', id ? { id } : {}),
  /** Skapar manuell fraktsedel. confirm krävs av servern. */
  book:    (b: ManualShipmentInput) => post<ManualShipmentResult>('/shipments/manual', { ...b, confirm: true }),
  /** En reservetikett (retur, avsändare Galenius Health AB ur inställningarna). Skapa flera genom att anropa flera gånger med olika requestId. */
  bookReserve: (note: string, requestId: string) => post<ManualShipmentResult>('/shipments/manual', {
    mode: 'return', delivery: 'label', reserve: true, name: '', address1: '', address2: '', postcode: '', city: '', phone: '', email: '', orderNumber: '', note, requestId, confirm: true,
  }),
  link:    (id: number, orderNumber: string | null) => patch<Shipment>(`/shipments/${id}`, { orderNumber: orderNumber ?? '' }),
  labels:  (id: number) => get<ShipmentLabels>(`/shipments/${id}/labels`),
}

export const adsApi = {
  preview: () => get<{ pending: number; conversionName: string; value: string }>('/ads/conversions'),
  exportCsv: () => post<{ count: number; filename: string; csv: string }>('/ads/conversions'),
}

/* ---------- Vivi Care (journalföring, niptonline) ---------- */
export interface ViviStatus { enabled: boolean; canJournal: boolean; authenticated: boolean }
export interface ViviSettings { enabled: boolean; tenantId: string; allowDoctors: boolean }
export interface ViviRecord { id: string; at: string; by: string; parts: string[]; signed?: boolean }
export interface ViviIdentity { name: string; pnr: string; source: 'halsodeklaration' | 'order'; mismatch: boolean }
export interface ViviPrefill { identity: ViviIdentity; hdText: string; hdSentAt: string | null; records: ViviRecord[]; authenticated: boolean; warnings: string[] }
export const viviApi = {
  status:       () => get<ViviStatus>('/vivi/status'),
  settings:     () => get<ViviSettings>('/vivi/settings'),
  saveSettings: (b: Partial<ViviSettings>) => post<ViviSettings>('/vivi/settings', b),
  bankidStart:  () => post<{ id: string; qr: string; autostartToken: string }>('/vivi/bankid/start'),
  bankidPoll:   (id: string) => post<{ state: 'pending' | 'authenticated' | 'failed'; qr?: string }>('/vivi/bankid/poll', { id }),
  logout:       () => post<{ ok: boolean }>('/vivi/logout'),
  prefill:      (orderId: number) => get<ViviPrefill>(`/orders/${orderId}/vivi/prefill`),
  journal:      (orderId: number, b: { includeHd: boolean; confirmResend?: boolean; confirmIdentity?: boolean; referral: string; assessment: string; sign?: boolean; hdText?: string }) =>
    post<{ ok: boolean; sent: string[]; unsigned: string[]; signed: boolean; records: ViviRecord[] }>(`/orders/${orderId}/vivi/journal`, b),
}

/* ---------- Ekonomi (bara ägare, kontrolleras på servern) ---------- */
export const financeApi = {
  summary: (p: { from: string | null; to: string | null; brand: string; endMonth: string }) => {
    const q = new URLSearchParams({ brand: p.brand, end_month: p.endMonth })
    if (p.from) q.set('from', p.from)
    if (p.to) q.set('to', p.to)
    return get<import('../types').FinanceSummary>(`/finance/summary?${q.toString()}`)
  },
  products:     () => get<{ products: import('../types').FinanceProduct[] }>('/finance/products'),
  setPrice:     (key: string, name: string, priceKr: string, validFrom: string) =>
    put<{ products: import('../types').FinanceProduct[] }>('/finance/cost-price', { key, name, priceKr, validFrom }),
  deletePrice:  (id: number) => del<{ products: import('../types').FinanceProduct[] }>(`/finance/cost-price/${id}`),
  setExcluded:  (key: string, excluded: boolean) => put<{ products: import('../types').FinanceProduct[] }>('/finance/product-excluded', { key, excluded }),
  expenses:     () => get<{ expenses: import('../types').FinanceExpense[] }>('/finance/expenses'),
  addExpense:   (e: { date: string; category: string; brand: string; amountKr: string; note: string; recurring: boolean; recurringTo: string }) =>
    post<{ expenses: import('../types').FinanceExpense[] }>('/finance/expenses', e),
  deleteExpense:(id: number) => del<{ expenses: import('../types').FinanceExpense[] }>(`/finance/expenses/${id}`),
  excludeOrder: (id: number, exclude: boolean) => post<{ excluded: boolean }>(`/finance/orders/${id}/exclude`, { exclude }),
  adsSettings:  () => get<import('../types').AdsSettings>('/ads/settings'),
  adsNewKey:    () => post<import('../types').AdsSettings>('/ads/key', {}),
  adsRevokeKey: () => del<import('../types').AdsSettings>('/ads/key'),
  adsCampaignBrand: (campaignId: string, brand: string) => put<import('../types').AdsSettings>('/ads/campaign-brand', { campaignId, brand }),
}

/* ---------- Partner-API (Provitalia): nycklar ---------- */
export interface PartnerKey {
  id: number
  label: string
  prefix: string
  ip_allowlist: string
  created_at: string
  created_by: string | null
  last_used_at: string | null
  last_used_ip: string | null
  revoked_at: string | null
  active: boolean
}
export const partnerKeysApi = {
  list:   () => get<PartnerKey[]>('/partner-keys'),
  /** Hela nyckeln finns bara i det här svaret. */
  create: (label: string, ip_allowlist: string) =>
    post<{ key: string; record: PartnerKey }>('/partner-keys', { label, ip_allowlist }),
  update: (id: number, ip_allowlist: string) => patch<PartnerKey>(`/partner-keys/${id}`, { ip_allowlist }),
  revoke: (id: number) => post<PartnerKey>(`/partner-keys/${id}/revoke`),
}

/* ---------- niptonline: provsvars-PDF + reveal-kuvert ---------- */
export const niptDeliveryApi = {
  /** Laddar upp (eller byter) provsvars-PDF:en. multipart, därför inte via req(). */
  uploadPdf: async (id: number, file: File): Promise<{ delivery: import('../types').NiptDelivery }> => {
    const fd = new FormData()
    fd.append('file', file)
    const res = await fetch(`${WP}/orders/${id}/nipt-delivery/pdf`, { method: 'POST', credentials: 'include', body: fd })
    const data = await res.json().catch(() => ({}))
    if (res.status === 401) throw unauthorized('/orders')
    if (!res.ok) throw new ApiError((data as { message?: string }).message ?? `HTTP ${res.status}`, res.status, data)
    return data as { delivery: import('../types').NiptDelivery }
  },
  pdfUrl: (id: number) => `${WP}/orders/${id}/nipt-delivery/pdf`,
  /** Kön-PDF (bara könsuppgiften): nås via reveal-länken i PDF-läget. */
  uploadSexPdf: async (id: number, file: File): Promise<{ delivery: import('../types').NiptDelivery }> => {
    const fd = new FormData()
    fd.append('file', file)
    const res = await fetch(`${WP}/orders/${id}/nipt-delivery/sexpdf`, { method: 'POST', credentials: 'include', body: fd })
    const data = await res.json().catch(() => ({}))
    if (res.status === 401) throw unauthorized('/orders')
    if (!res.ok) throw new ApiError((data as { message?: string }).message ?? `HTTP ${res.status}`, res.status, data)
    return data as { delivery: import('../types').NiptDelivery }
  },
  sexPdfUrl: (id: number) => `${WP}/orders/${id}/nipt-delivery/sexpdf`,
  /** Allmänremiss: PDF som patienten hämtar på sin sida (personnummer krävs), mejlas separat. */
  uploadRemiss: async (id: number, file: File): Promise<{ delivery: import('../types').NiptDelivery }> => {
    const fd = new FormData()
    fd.append('file', file)
    const res = await fetch(`${WP}/orders/${id}/nipt-delivery/remiss`, { method: 'POST', credentials: 'include', body: fd })
    const data = await res.json().catch(() => ({}))
    if (res.status === 401) throw unauthorized('/orders')
    if (!res.ok) throw new ApiError((data as { message?: string }).message ?? `HTTP ${res.status}`, res.status, data)
    return data as { delivery: import('../types').NiptDelivery }
  },
  remissUrl: (id: number) => `${WP}/orders/${id}/nipt-delivery/remiss`,
  /** Underlag till formuläret "Skriv remiss" (loggar att personnummer och deklaration lästs). */
  referralPrefill: (id: number) => get<Omit<import('./referralPdf').ReferralForm, 'question' | 'anamnes'> & { orderNumber: string; warnings: string[]; templates: import('./referralPdf').ReferralTemplate[] }>(`/orders/${id}/referral-prefill`),
  deleteRemiss: (id: number) => post<{ delivery: import('../types').NiptDelivery }>(`/orders/${id}/nipt-delivery/remiss/delete`),
  notifyRemiss: (id: number) => post<{ delivery: import('../types').NiptDelivery; newLink: boolean }>(`/orders/${id}/nipt-delivery/remiss/notify`),
  deleteSexPdf: (id: number) => post<{ delivery: import('../types').NiptDelivery }>(`/orders/${id}/nipt-delivery/sexpdf/delete`),
  /** Mejlar patienten att provsvaret finns (processlänken, inget om kön). */
  notify: (id: number) => post<{ delivery: import('../types').NiptDelivery; newLink: boolean }>(`/orders/${id}/nipt-delivery/notify`),
  deletePdf: (id: number) => post<{ delivery: import('../types').NiptDelivery }>(`/orders/${id}/nipt-delivery/pdf/delete`),
  unlock: (id: number, scope: 'pdf' | 'rv' | 'remiss') => post<{ delivery: import('../types').NiptDelivery }>(`/orders/${id}/nipt-delivery/unlock`, { scope }),
  setReveal: (id: number, b: { sex?: 'girl' | 'boy'; confirmed?: boolean; unlockAt: string | null; requirePnr: boolean }) =>
    post<{ delivery: import('../types').NiptDelivery }>(`/orders/${id}/nipt-delivery/reveal`, b),
  revealValue: (id: number) => get<{ sex: 'girl' | 'boy'; label: string }>(`/orders/${id}/nipt-delivery/reveal/value`),
  revealLink: (id: number, sendMail: boolean) =>
    post<{ url: string; mailed: boolean; delivery: import('../types').NiptDelivery }>(`/orders/${id}/nipt-delivery/reveal/link`, { sendMail }),
  deleteReveal: (id: number) => post<{ delivery: import('../types').NiptDelivery }>(`/orders/${id}/nipt-delivery/reveal/delete`),
}

/* ---------- Provitalia: provsvar (PDF) och radering ---------- */
export interface BulkDeleteResult { results: { id: number; ok: boolean; error?: string }[]; deleted: number; skipped: number }
export interface AutoDelete { enabled: boolean; patient_days: number }
export const provitaliaApi = {
  /** Laddar upp (eller byter) provsvarets PDF. multipart, därför inte via req(). */
  uploadResult: async (id: number, file: File, correction = false): Promise<{ provitalia: import('../types').ProvitaliaInfo }> => {
    const fd = new FormData()
    fd.append('file', file)
    if (correction) fd.append('correction', '1')   // bekräftelse: ny fil efter Provitalias kvittens = rättelse
    const res = await fetch(`${WP}/orders/${id}/provitalia/result`, { method: 'POST', credentials: 'include', body: fd })
    const data = await res.json().catch(() => ({}))
    if (res.status === 401) throw unauthorized('/orders')
    if (!res.ok) throw new ApiError((data as { message?: string }).message ?? `HTTP ${res.status}`, res.status, data)
    return data as { provitalia: import('../types').ProvitaliaInfo }
  },
  /** Adress som öppnar PDF:en i en ny flik (inloggningen följer med via cookien). */
  resultUrl: (id: number) => `${WP}/orders/${id}/provitalia/result`,
  deleteOne:  (id: number, what: 'patient' | 'pdf') =>
    post<{ ok: boolean; provitalia: import('../types').ProvitaliaInfo }>(`/orders/${id}/provitalia/delete`, { what }),
  deleteBulk: (order_ids: number[], what: 'patient' | 'pdf') =>
    post<BulkDeleteResult>('/provitalia/delete-bulk', { order_ids, what }),
  /** Avslår Provitalias begäran om rättelse (filen var rätt). */
  declineCorrection: (id: number) => post<{ provitalia: import('../types').ProvitaliaInfo }>(`/orders/${id}/provitalia/correction/decline`),
  /** Avbryter ordern (Provitalia ser status cancelled). Kan ångras. */
  cancel:  (id: number, reason: import('../types').CancelReason) =>
    post<{ ok: boolean; provitalia: import('../types').ProvitaliaInfo }>(`/orders/${id}/provitalia/cancel`, { reason }),
  restore: (id: number) => post<{ ok: boolean; provitalia: import('../types').ProvitaliaInfo }>(`/orders/${id}/provitalia/restore`),
  /** Raderar hela den avbrutna ordern permanent (bara ägare). `confirm` = ordernumret. */
  destroy: (id: number, confirm: string) => post<{ ok: boolean; deleted: boolean }>(`/orders/${id}/provitalia/destroy`, { confirm }),
  corrections:    () => get<{ enabled: boolean }>('/partner-corrections'),
  setCorrections: (enabled: boolean) => req<{ enabled: boolean }>('PUT', '/partner-corrections', { enabled }),
  autoDelete:    () => get<AutoDelete>('/partner-autodelete'),
  setAutoDelete: (enabled: boolean, patient_days: number) => req<AutoDelete>('PUT', '/partner-autodelete', { enabled, patient_days }),
}

/* ---------- Provitalia: faktureringsunderlag (bara ägare) ---------- */
export const invoicingApi = {
  month: (month: string) => get<import('../types').InvoicingData>(`/provitalia/invoicing?month=${encodeURIComponent(month)}`),
  mark:  (order_ids: number[], invoiced: boolean, reference: string) =>
    post<import('../types').InvoiceMarkResult>('/provitalia/invoicing/mark', { order_ids, invoiced, reference }),
}

/* ---------- Partner-API: webhook-inställningar ---------- */
export interface PartnerWebhook { url: string; hasSecret: boolean; secretPrefix: string }
export const partnerWebhookApi = {
  get:    () => get<PartnerWebhook>('/partner-webhook'),
  setUrl: (url: string) => req<PartnerWebhook>('PUT', '/partner-webhook', { url }),
  /** Skapar/byter hemligheten. Den visas bara i det här svaret. */
  secret: () => post<PartnerWebhook & { secret: string }>('/partner-webhook/secret'),
  test:   () => post<{ ok: boolean; http: number | null; error: string }>('/partner-webhook/test'),
}

/* ---------- Catalog ---------- */
export const catalogApi = {
  list:   (search?: string) =>
    get<import('../types').CatalogEntry[]>(`/catalog${search ? `?search=${encodeURIComponent(search)}` : ''}`),

  add:    (entry: { kod: string; namn: string; material: string; kategori: string; visningsnamn?: string }) =>
    post<import('../types').CatalogEntry>('/catalog', entry),

  update: (kod: string, data: Partial<import('../types').CatalogEntry>) =>
    patch<import('../types').CatalogEntry>(`/catalog/${kod}`, data),

  seed:   (entries: unknown[]) => post<{ inserted: number; skipped: number }>('/catalog/seed', entries),
}

/* ---------- Provpaket ---------- */
export const paketApi = {
  list:   () => get<import('../types').Paket[]>('/paket'),

  update: (id: number, koder: string[]) =>
    patch<{ id: number; koder: string[] }>(`/paket/${id}`, { koder }),
}

/* ---------- Telefonkö (46elks) ---------- */
export interface PhoneQueueItem {
  id: number; status: 'waiting' | 'connect_req' | 'connecting' | 'connected' | 'callback' | 'calling'
  live: boolean; position: number | null; waitedSeconds: number; number: string | null; hasNumber: boolean
  /** Begäran om uppringning som ligger kvar fast personen ringt in igen: sekunder sedan, och om hen väntar i kön just nu. */
  recalledSeconds: number | null; reCalling: boolean
  /** Niptonline-order som numret hör till (slås upp vid inringning), annars null. */
  order: { id: number; number: string; name: string; more: number } | null
}
export interface PhoneQueueStatus {
  mode: 'direct' | 'queue'
  settings: { maxWaitMinutes: number; connectTimeout: number; smsPerHour: number; mobile: string }
  ownerMobile: string | null
  items: PhoneQueueItem[]
  audio: Record<string, boolean>
  ipStat: { ok: number; other: number; last: string[] } | null
}
export const phoneQueueApi = {
  status:   () => get<PhoneQueueStatus>('/phone-queue/status'),
  mode:     (mode: 'direct' | 'queue') => post<{ mode: 'direct' | 'queue' }>('/phone-queue/mode', { mode }),
  settings: (data: { maxWaitMinutes?: number; mobile?: string }) => post<PhoneQueueStatus['settings']>('/phone-queue/settings', data),
  action:   (id: number, action: 'connect' | 'ring' | 'done') => post<{ ok: boolean; message: string }>('/phone-queue/action', { id, action }),
}

/* ---------- Telefoni (46elks) ---------- */
export const telephonyApi = {
  status:      () => get<import('../types').TelephonyStatus>('/telephony/status'),
  credentials: (username: string, password: string) => post<{ ok: boolean }>('/telephony/credentials', { username, password }),
  forwarding:  (data: { enabled?: boolean; number?: string }) =>
    post<{ forwarding: { enabled: boolean; number: string } }>('/telephony/forwarding', data),
  sync:        () => post<{ ok: boolean }>('/telephony/sync'),
  alerts:      (data: { newOrderSms?: boolean; mailFailSms?: boolean; number?: string }) =>
    post<{ alerts: { newOrderSms: boolean; mailFailSms: boolean; number: string } }>('/telephony/alerts', data),
  alertsTest:  () => post<{ ok: boolean }>('/telephony/alerts/test'),
  myMobile:    (number: string) => post<{ myMobile: string }>('/telephony/my-mobile', { number }),
  sms:         (data: { order_id?: number; to?: string; message: string }) => post<{ ok: boolean }>('/telephony/sms', data),
  doctorSmsTemplate: (orderId: number, kind?: 'sampling') => get<{ text: string }>(`/telephony/doctor-sms-template?order_id=${orderId}${kind ? `&kind=${kind}` : ''}`),
  call:        (data: { order_id?: number; to?: string }) => post<{ ok: boolean; ringing: string }>('/telephony/call', data),
  log:         (params?: { order_id?: number; limit?: number }) => {
    const qs = new URLSearchParams()
    if (params?.order_id) qs.set('order_id', String(params.order_id))
    if (params?.limit)    qs.set('limit', String(params.limit))
    const q = qs.toString()
    return get<{ items: import('../types').TelephonyItem[]; unread: number }>(`/telephony/log${q ? `?${q}` : ''}`)
  },
  markRead:    (data: { order_id?: number; peer?: string }) => post<{ unread: number }>('/telephony/read', data),
  resultSmsPreview: (orderId: number) => get<import('../types').ResultSmsPreview>(`/telephony/result-sms-preview?order_id=${orderId}`),
}


/* ---------- Paketbyte (uppgradera/nedgradera lagd order) ---------- */
export interface PkgOption { slug: string; label: string; price: number; direction: 'up' | 'down'; amount: number }
export interface PkgPending { to: string; toLabel: string; amount: number; url: string; createdAt: string | null; createdBy: string | null; sent: string[]; smsText: string }
export interface PkgCandidate { id: string; amount: number; createdAt: string; emailMatch: boolean }
export interface PkgState {
  eligible: boolean; reason: string | null
  current: { slug: string; label: string; price: number | null } | null
  options: PkgOption[]; warnings: string[]
  history: import('../types').PackageChange[]
  pending: PkgPending | null; candidates: PkgCandidate[]
}
export const packageChangeApi = {
  state:     (id: number, candidates = false) => get<PkgState>(`/orders/${id}/package-change${candidates ? '?candidates=1' : ''}`),
  link:      (id: number, to: string, resetRemiss: boolean) => post<PkgState>(`/orders/${id}/package-change/link`, { to, lab_confirmed: true, reset_remiss: resetRemiss }),
  sendLink:  (id: number) => post<PkgState>(`/orders/${id}/package-change/send-link`, {}),
  check:     (id: number) => post<PkgState>(`/orders/${id}/package-change/check`, {}),
  cancel:    (id: number) => post<PkgState>(`/orders/${id}/package-change/cancel`, {}),
  attach:    (id: number, to: string, paymentIntent: string, resetRemiss: boolean, notify: boolean) =>
    post<import('../types').Order>(`/orders/${id}/package-change/attach`, { to, payment_intent: paymentIntent, lab_confirmed: true, reset_remiss: resetRemiss, notify }),
  downgrade: (id: number, to: string, resetRemiss: boolean) =>
    post<import('../types').Order>(`/orders/${id}/package-change/downgrade`, { to, lab_confirmed: true, reset_remiss: resetRemiss }),
}

/* ---------- Klinikportalen (personalens sida: kliniker, provkit, användare) ---------- */
export interface ClinicKit { kitId: string; status: 'assigned' | 'used'; usedAt: string | null; orderId: number | null }
export interface ClinicUser { id: number; username: string; name: string; title: string; mobile: string; status: 'active' | 'inactive'; mustChange: boolean; totp: boolean; lastLoginAt: string | null; locked: boolean; deletable: boolean }
/** services = verksamheter kliniken samarbetar kring (BusinessKey), styr vilka verksamheter den får rapportera avvikelser för. */
export interface ClinicDetails { name: string; country: string; type: 'own' | 'partner'; address: string; phone: string; email: string; notes: string; services: string[] }
export interface ClinicInfo extends ClinicDetails { id: number; active: boolean; deletable: boolean; kits: ClinicKit[]; users: ClinicUser[] }
export interface ClinicAuditEvent { id: number; actor: string; action: string; order_id: string | null; detail: string; ip: string; created_at: string }
/** Avtal med kliniker (Galenius Health AB <-> kliniken). Texten fryses när avtalet skickas. */
export interface AgreementRow {
  id: number; clinicId: number; clinicName: string; title: string; body: string; hash: string; status: 'sent' | 'signed' | 'withdrawn'
  signerUserId: number; signerName: string; company: string
  counterpartyName: string; counterpartyOrg: string; counterpartyAddress: string
  sentAt: string; sentBy: string; sentIp: string
  signedAt: string | null; signedIp: string; signedUsername: string; signedMobile: string
  withdrawnAt: string | null; withdrawnBy: string
  summary: AgreementSummary | null
}
/** Har kliniken öppnat/läst avtalet? Bara klinikanvändare räknas (inte personal). */
export interface AgreementSummary {
  notified: boolean; linkOpenedAt: string | null; firstViewedAt: string | null; lastViewedAt: string | null; viewCount: number; viewedBy: string[]
  readToEndAt: string | null; readToEndBy: string | null; signerViewed: boolean; lastEventAt: string | null; eventCount: number
}
export interface AgreementEvent { id: number; event: string; actorType: 'clinic' | 'staff' | 'system'; actorName: string; source: 'server' | 'browser' | 'backfill'; ip: string; ua: string; detail: string; at: string }
export interface AgreementTemplate { title: string; body: string; updatedAt: string; updatedBy: string }
export interface AgreementParty { name: string; org: string; address: string }
export const agreementsApi = {
  list: () => get<{ company: string; template: AgreementTemplate; draftBody: string; counterparties: Record<string, AgreementParty>; agreements: AgreementRow[] }>('/agreements'),
  saveTemplate: (title: string, body: string) => post<AgreementTemplate>('/agreements/template', { title, body }),
  send: (p: { clinicId: number; userId: number; confirm: boolean; counterpartyName: string; counterpartyOrg: string; counterpartyAddress: string }) =>
    post<{ id: number; smsSent: boolean; mailSent: boolean; agreement: AgreementRow }>('/agreements/send', p),
  withdraw: (id: number) => post<{ ok: true }>(`/agreements/${id}/withdraw`, {}),
  remind: (id: number) => post<{ ok: true }>(`/agreements/${id}/remind`, {}),
  /** Personalen öppnar avtalet: loggas, och hela händelseloggen (med kontroll av kedjan) kommer tillbaka. */
  view: (id: number) => post<{ events: AgreementEvent[]; chainOk: boolean; chainBrokenAt: number | null; summary: AgreementSummary }>(`/agreements/${id}/view`, {}),
}

export const clinicsApi = {
  list:       () => get<{ clinics: ClinicInfo[] }>('/clinics'),
  create:     (p: Partial<ClinicDetails> & { name: string }) => post<{ id: number; name: string; country: string }>('/clinics', p),
  update:     (id: number, p: ClinicDetails) => post<{ ok: true }>(`/clinics/${id}`, p),
  setActive:  (id: number, active: boolean) => post<{ ok: true; active: boolean }>(`/clinics/${id}/active`, { active }),
  remove:     (id: number) => post<{ ok: true }>(`/clinics/${id}/delete`, {}),
  removeUser: (userId: number) => post<{ ok: true }>(`/clinic-users/${userId}/delete`, {}),
  addKits:    (id: number, ids: string[]) => post<{ added: string[]; rejected: { id: string; reason: string }[] }>(`/clinics/${id}/kits`, { ids }),
  recallKit:  (id: number, kitId: string) => post<{ ok: true }>(`/clinics/${id}/kits/recall`, { kitId }),
  audit:      (id: number) => get<{ events: ClinicAuditEvent[] }>(`/clinics/${id}/audit`),
  report:     (id: number, month: string) => get<ClinicReport>(`/clinics/${id}/report?month=${encodeURIComponent(month)}`),
  createUser: (id: number, p: { username: string; name: string; title: string; mobile: string; password?: string }) => post<{ id: number; username: string; password: string | null }>(`/clinics/${id}/users`, p),
  resetPw:    (userId: number, password?: string) => post<{ username: string; password: string | null }>(`/clinic-users/${userId}/reset-password`, password ? { password } : {}),
  setTitle:   (userId: number, title: string) => post<{ ok: true; title: string }>(`/clinic-users/${userId}/title`, { title }),
  setMobile:  (userId: number, mobile: string) => post<{ ok: true }>(`/clinic-users/${userId}/mobile`, { mobile }),
  setStatus:  (userId: number, status: 'active' | 'inactive') => post<{ ok: true }>(`/clinic-users/${userId}/status`, { status }),
  setOrderClinic: (orderId: number, clinicId: number | null) => post<{ clinicId: number | null }>(`/orders/${orderId}/clinic`, { clinicId }),
  /** Sätter eller tar bort bokad tid hos kliniken (visas i klinikportalen). */
  setBooking: (orderId: number, b: { date: string; time: string } | { clear: true }) =>
    post<{ bookedAt: string | null; bookedBy: string | null }>(`/orders/${orderId}/clinic-booking`, b),
}
