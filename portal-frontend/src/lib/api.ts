const BASE = (import.meta.env.VITE_API_BASE as string) || ''
/** Sajtens adress (utan avslutande snedstreck). Tom = samma domän som portalen, så länkar fungerar även om .env.local saknas vid bygget. */
export const SITE_BASE = BASE
const WP   = `${BASE}/wp-json/mbp/v1`

async function req<T>(method: string, path: string, body?: unknown): Promise<T> {
  const res = await fetch(`${WP}${path}`, {
    method,
    credentials: 'include',
    headers: body ? { 'Content-Type': 'application/json' } : {},
    body: body ? JSON.stringify(body) : undefined,
  })

  if (res.status === 401) {
    throw new Error('Unauthorized')
  }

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

  setRemissGiddir: (id: number, sent: boolean) =>
    post<{ remissGiddirAt: string | null; remissGiddirBy: string | null; provitalia?: import('../types').ProvitaliaInfo | null }>(`/orders/${id}/remiss-giddir`, { sent }),

  /** Skicka en Provitalia-webhook igen (manuellt). */
  resendPartnerEvent: (id: number, eventId: string) =>
    post<import('../types').PartnerEvent>(`/orders/${id}/partner-events/${eventId}/resend`),

  setPostnord: (id: number, sent: boolean) =>
    post<{ postnordAt: string | null; postnordBy: string | null }>(`/orders/${id}/postnord`, { sent }),

  setDrPortal: (id: number, sent: boolean) =>
    post<{ drPortalAt: string | null; drPortalBy: string | null }>(`/orders/${id}/dr-portal`, { sent }),

  assign: (id: number, user_id: number | null) =>
    post<import('../types').Order>(`/orders/${id}/assign`, { user_id }),

  flag: (id: number) =>
    post<{ flaggad: boolean }>(`/orders/${id}/flag`),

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
    post<{ pnr: string; order_id: number }>(`/orders/${orderId}/pnr/reveal`),

  giddirMove: (orderId: number) =>
    post<{ ok: boolean; giddirAt: string }>(`/orders/${orderId}/giddir`),
}

/* ---------- Provtagningstid ---------- */
export const samplingTimeApi = {
  send: (orderId: number) =>
    post<{ ok: boolean; status: string; sentAt: string }>(`/orders/${orderId}/sampling-time/send`),
}

/* ---------- NIPT-processlänk ---------- */
export const niptProcessApi = {
  send: (orderId: number) =>
    post<{ ok: boolean; sentAt: string }>(`/orders/${orderId}/nipt-process/send`),

  revoke: (orderId: number) =>
    post<{ ok: boolean }>(`/orders/${orderId}/nipt-process/revoke`),

  markResultDelivered: (orderId: number) =>
    post<{ ok: boolean; deliveredAt: string }>(`/orders/${orderId}/nipt-process/result-delivered`),

  close: (orderId: number) =>
    post<{ ok: boolean; closedAt: string }>(`/orders/${orderId}/nipt-process/close`),

  sendSurvey: (orderId: number) =>
    post<{ ok: boolean; sentAt: string }>(`/orders/${orderId}/survey/send`),
}

/* ---------- Aktivitetsmärkning ---------- */
export const eventsApi = {
  unseen: () =>
    get<{ count: number; events: import('../types').OrderEvent[] }>('/orders/events/unseen'),

  markSeen: (orderId: number) =>
    post<{ ok: boolean }>(`/orders/${orderId}/events/mark-seen`),
}

/* ---------- Meddelanden ---------- */
export const messagesApi = {
  list: (orderId: number) =>
    get<{ status: import('../types').MessageThreadStatus; messages: import('../types').Message[] }>(
      `/orders/${orderId}/messages`
    ),

  send: (orderId: number, text: string) =>
    post<{ status: import('../types').MessageThreadStatus; messages: import('../types').Message[] }>(
      `/orders/${orderId}/messages`, { text }
    ),

  close: (orderId: number) =>
    post<{ ok: boolean; status: 'closed' }>(`/orders/${orderId}/messages/close`),
}

/* ---------- Avvikelser ---------- */
export const deviationsApi = {
  submit: (data: {
    eventDate?: string; whatHappened: string; probableCause?: string; howDiscovered?: string;
    consequence?: string; preventable?: string; orderId?: number | null; patientRef?: string;
  }) => post<{ ok: boolean; id: number }>('/deviations', data),

  list: (status: import('../types').DeviationStatus) =>
    get<import('../types').Deviation[]>(`/deviations?status=${status}`),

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
export const adsApi = {
  preview: () => get<{ pending: number; conversionName: string; value: string }>('/ads/conversions'),
  exportCsv: () => post<{ count: number; filename: string; csv: string }>('/ads/conversions'),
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

/* ---------- Provitalia: provsvar (PDF) och radering ---------- */
export interface BulkDeleteResult { results: { id: number; ok: boolean; error?: string }[]; deleted: number; skipped: number }
export interface AutoDelete { enabled: boolean; patient_days: number }
export const provitaliaApi = {
  /** Laddar upp (eller byter) provsvarets PDF. multipart, därför inte via req(). */
  uploadResult: async (id: number, file: File): Promise<{ provitalia: import('../types').ProvitaliaInfo }> => {
    const fd = new FormData()
    fd.append('file', file)
    const res = await fetch(`${WP}/orders/${id}/provitalia/result`, { method: 'POST', credentials: 'include', body: fd })
    const data = await res.json().catch(() => ({}))
    if (res.status === 401) throw new Error('Unauthorized')
    if (!res.ok) throw new ApiError((data as { message?: string }).message ?? `HTTP ${res.status}`, res.status, data)
    return data as { provitalia: import('../types').ProvitaliaInfo }
  },
  /** Adress som öppnar PDF:en i en ny flik (inloggningen följer med via cookien). */
  resultUrl: (id: number) => `${WP}/orders/${id}/provitalia/result`,
  deleteOne:  (id: number, what: 'patient' | 'pdf') =>
    post<{ ok: boolean; provitalia: import('../types').ProvitaliaInfo }>(`/orders/${id}/provitalia/delete`, { what }),
  deleteBulk: (order_ids: number[], what: 'patient' | 'pdf') =>
    post<BulkDeleteResult>('/provitalia/delete-bulk', { order_ids, what }),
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
