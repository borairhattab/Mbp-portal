export type Role   = 'agare' | 'lakare'
export type Brand  = 'minablodprover' | 'niptonline' | 'provitalia'
/** Delar som översikten räknar för sig: verksamheterna, men niptonline delat i svenska (niptonline) och norska ordrar (niptonline_no). */
export type Segment = Brand | 'niptonline_no'
export type UserStatus = 'active' | 'invited' | 'inactive'
export type OrderStatus = 'behandlas' | 'fardighbehandlad' | 'journal' | 'aterbetald' | 'avbruten'
export type NoteKind = 'intern' | 'kund'
export type LogAction = 'PNR-DEKRYPTERING' | 'RADERING' | 'HD-SKICKAT' | 'HD-DEKRYPTERING' | 'HD-RADERING'
  | 'PROVTAGNINGSTID-SKICKAT' | 'NIPT-LANK-SKICKAT' | 'NIPT-LANK-SPARRAD' | 'NIPT-SVAR-LEVERERAT' | 'NIPT-ARENDE-AVSLUTAT'
  | 'AVVIKELSE-RAPPORTERAD' | 'AVVIKELSE-OPPNAD' | 'AVVIKELSE-HANTERAD'
export type HdStatus = 'none' | 'sent' | 'submitted' | 'deleted'
export type OrderEventType = 'hd_submitted' | 'sampling_submitted' | 'message_received' | 'sms_received' | 'message_unread' | 'email_failed' | 'delivery_locked' | 'nipt_link_resent' | 'correction_requested' | 'booking_help'
export type MessageThreadStatus = 'open' | 'closed'
/** Det automatiska läkarmeddelandet: pending = kan blockeras, blocked = spärrat, sent = skickat (knappen grå), off = inget att blockera */
export interface AutoDoctorMsg { state: 'pending' | 'blocked' | 'sent' | 'off'; at: string | null }
export type MessageSender = 'patient' | 'staff'

/** Ett schemalagt personalmeddelande som väntar på sin tid. Syns bara för personalen, patienten ser det först när det skickas. */
export interface ScheduledMessage {
  id: string
  text: string
  /** När det skickas (ISO med tidszon). */
  sendAt: string
  /** Vem som schemalade det. */
  by: string
  createdAt: string | null
  /** Patienten har skrivit sedan meddelandet schemalades: kolla att svaret fortfarande passar. */
  patientRepliedSince: boolean
}
/** Svar från meddelanderutterna: tråden och de väntande schemalagda meddelandena. */
export interface ThreadResponse { status: MessageThreadStatus; messages: Message[]; scheduled?: ScheduledMessage[] }

export interface OrderEvent {
  market?: 'SE' | 'NO'
  id: number
  orderId: number
  orderNumber: string
  customerName: string
  type: OrderEventType
  createdAt: string
  /** Avbockad. Klockan visar de senaste aktiviteterna även när de är sedda (dämpade). */
  seen?: boolean
  /** Ordens verksamhet (klockans flikar). Saknas på äldre svar. */
  brand?: Brand
}

export interface Message {
  id: number
  sender: MessageSender
  text: string
  createdAt: string
  readAt: string | null
}

export const EVENT_TYPE_LABELS: Record<OrderEventType, string> = {
  hd_submitted: 'Hälsodeklaration inkommen',
  sampling_submitted: 'Provtagning registrerad',
  message_received: 'Nytt meddelande',
  sms_received: 'SMS-svar från patient',
  message_unread: 'Markerad som oläst',
  email_failed: 'Ordermejl kunde inte skickas',
  delivery_locked: 'Patientens nedladdning/reveal spärrad (fel personnummer)',
  nipt_link_resent: 'Patienten begärde sin portallänk igen',
  correction_requested: 'Provitalia begärde rättelse av provsvaret',
  booking_help: 'Hjälp med tidbokning (norsk patient)',
}

export type DeviationSeverity = 'none' | 'lindrig' | 'mattlig' | 'allvarlig'
export type DeviationLexMaria = 'none' | 'ja' | 'nej'
export type DeviationStatus = 'open' | 'handled'

export interface DeviationPersonSummary {
  id: number
  name: string
  email: string
  /** Kliniken rapportören tillhör (klinikanvändare, eller personal som rapporterat inifrån klinikportalen). */
  clinic?: string | null
}

/** Verksamhetsfält som både listan och detaljen har. Tom nyckel = äldre rapport utan verksamhet och utan order. */
export interface DeviationBusiness {
  business: '' | 'minablodprover' | 'niptonline_se' | 'niptonline_no' | 'provitalia'
  businessLabel: string
  reporterType: 'staff' | 'clinic'
}

export interface Deviation extends DeviationBusiness {
  id: number
  createdAt: string
  eventDate: string | null
  reporter: DeviationPersonSummary
  severity: DeviationSeverity
  lexMaria: DeviationLexMaria
  status: DeviationStatus
  summary: string
  orderId: number | null
  orderNumber: string | null
  /** Ordernumret med prefix (PV3882). Saknas på äldre svar. */
  orderLabel?: string | null
}

export interface DeviationAssessment {
  lexMariaMotivation: string
  action: string
  followupNotes: string
}

export interface DeviationDetail extends DeviationBusiness {
  id: number
  createdAt: string
  eventDate: string | null
  reporter: DeviationPersonSummary
  whatHappened: string
  probableCause: string
  howDiscovered: string
  consequence: string
  preventable: string
  patientRef: string
  severity: DeviationSeverity
  lexMaria: DeviationLexMaria
  status: DeviationStatus
  assessment: DeviationAssessment | null
  assessedBy: DeviationPersonSummary | null
  assessedAt: string | null
  orderId: number | null
  orderNumber: string | null
  /** Ordernumret med prefix (PV3882). Saknas på äldre svar. */
  orderLabel?: string | null
}

export const SEVERITY_LABELS: Record<DeviationSeverity, string> = {
  none: 'Ej bedömd',
  lindrig: 'Lindrig',
  mattlig: 'Måttlig',
  allvarlig: 'Allvarlig',
}

export interface AdTouch {
  utm_source?: string
  utm_medium?: string
  /** Kampanj-id */
  utm_campaign?: string
  /** Annonsens sökord ({keyword}), aldrig besökarens egen sökning */
  utm_term?: string
  /** Matchtyp: e = exakt, p = fras, b = bred */
  utm_content?: string
  utm_adgroup?: string
  utm_creative?: string
  landing_path?: string
  referrer_domain?: string
  /** ISO 8601 UTC */
  ts?: string
  /** Typ av Google-klick-ID som sparades; själva värdet lämnar aldrig servern. */
  clickId?: 'gclid' | 'gbraid' | 'wbraid' | null
}

export interface OrderAttribution {
  first: AdTouch | null
  last: AdTouch | null
}

export interface PortalUser {
  id: number
  name: string
  email: string
  role: Role
  /** Visningstitel, t.ex. "Specialistläkare". Tom => rollen visas. */
  title?: string
  status: UserStatus
  twofa: boolean
  last_active_at: string | null
  totp_enrolled_at: string | null
  created_at: string
}

export interface OrderItem {
  id: number
  name: string
  sku: string
  quantity: number
  price: number
  subtotal: number
}

export interface OrderNote {
  id: number
  author: string
  text: string
  kind: NoteKind
  t: string
}

export interface AnalysisEntry {
  kod: string
  namn: string
  material: string
  kategori: string
  visningsnamn: string | null
  product_name?: string
  product_sku?: string
}

/** Klinikvalet i den norska kassan. mode: clinic = Strömstad-kliniken (klinikportalen), other = annan klinik i Sverige (kit hem), '' = inget val sparat. */
export interface NoClinicChoice {
  mode: 'clinic' | 'other' | ''
  name: string
  ort: string
  bookingHelp: boolean
  bookingWishes: string
}

export interface Order {
  /** 'NO' för norska niptonline-ordrar. */
  market?: 'SE' | 'NO'
  currency?: string
  /** SEK per krona i orderns valuta (1 för svenska). null = inte hämtad än. */
  sekRatio?: number | null
  id: number
  number: string
  brand: Brand
  status: OrderStatus
  giddir: boolean
  redacted: boolean
  giddirAt: string | null
  customer: {
    name: string
    /** Förnamn/efternamn var för sig (saknas hos äldre svar; då delas `name`). */
    firstName?: string
    lastName?: string
    email: string
    phone: string
    address: string
    /** Leveransuppgifter uppdelade i PostNords fält (namn, adressrader, postnr, ort, mobil, e-post). */
    shipTo?: {
      name: string; address1: string; address2: string; postcode: string; city: string
      country: string; phone: string; email: string
    }
  }
  items: OrderItem[]
  subtotal: number
  shipping: number
  totalTax: number
  total: number
  totalRefunded: number
  refunds?: { id: number; amount: number; reason: string; t: string | null }[]
  payment: {
    method: string
    status: 'betald' | 'vantar'
    paidAt: string | null
  }
  ort: string
  pnrMasked: string
  hasPnr: boolean
  niptRevealSex?: 'yes' | 'no' | ''
  niptExtraInfo?: string
  customerNote?: string
  hdStatus: HdStatus
  hdSentAt: string | null
  hdSubmittedAt: string | null
  hdDeletedAt: string | null
  /** Inskickad deklaration som personalen öppnat för rättelse (patienten kan rätta sina svar). */
  hdReopened?: boolean
  /** Vad patienten får se av sin inskickade deklaration: none (standard), view (läsa), edit (läsa och rätta själv). */
  hdAccess?: 'none' | 'view' | 'edit'
  samplingStatus: 'none' | 'sent' | 'submitted'
  samplingSentAt: string | null
  samplingDate: string | null
  samplingTime: string | null
  samplingComment: string | null
  samplingSubmittedAt: string | null
  /** Klinikportalen: vald klinik (id) och när kliniken registrerade provtagningen. */
  clinicId?: number | null
  clinicSampledAt?: string | null
  /** Bokad tid hos kliniken ("ÅÅÅÅ-MM-DD TT:MM", lokal tid), satt av personalen. */
  clinicBookedAt?: string | null
  clinicBookedBy?: string | null
  /** Norska ordrar: patientens klinikval i kassan och om hen vill ha hjälp med tidbokning. null för andra marknader. */
  noClinic?: NoClinicChoice | null
  /** Provkit-ID (numret på kitet som skickats hem till patienten) – identifierar patienten hos labbet. */
  kitId?: string | null
  /** Tidigare (ersatta) provkit, nyast först. Kommentaren visas bara i orderns egen vy. */
  kitIdHistory?: KitHistoryEntry[]
  /** Provitalia-order: partnerns order-id, paketnyckel, steg och webhook-händelser (null/saknas för andra ordrar). */
  provitalia?: ProvitaliaInfo | null
  /** niptonline: provsvars-PDF och reveal-kuvert (bara status, aldrig könet). null/saknas för andra ordrar. */
  niptDelivery?: NiptDelivery | null
  /** Remissen är manuellt markerad som skickad i Giddir (tidpunkt + vem). Giddir pratar inte med portalen. */
  remissGiddirAt?: string | null
  remissGiddirBy?: string | null
  /** Remissen är manuellt markerad som skickad i LabPortalen (Synlab + Unilabs): tidpunkt + vem. */
  remissLpAt?: string | null
  remissLpBy?: string | null
  /** Provitalia: "Remisser skickade" (Giddir + LabPortalen klara). Skickar webhooken referral_sent. */
  remisserDoneAt?: string | null
  remisserDoneBy?: string | null
  /** Patienten manuellt markerad som överförd till Geneplanets Dr.Portal (tid + vem). */
  drPortalAt?: string | null
  drPortalBy?: string | null
  /** Fraktsedel skapad hos PostNord (manuell markering: tid + vem). */
  postnordAt?: string | null
  postnordBy?: string | null
  /** Fraktsedel skapad via PostNord-API: försändelsenummer utgående kit / retur (null = ej bokad via API). */
  pnOutId?: string | null
  pnRetId?: string | null
  /** När fraktsedeln bokades via API (null = ej bokad). */
  pnBookedAt?: string | null
  /** Paketbyten på ordern (uppgradering/nedgradering), äldst först. */
  packageChanges?: PackageChange[]
  /** Ordern har ett sparat Google Ads-klick-ID (gclid). Frånvaro betyder inte säkert 'inte från Ads' – gclid sparas bara om besökaren godkänt marknadsföring. */
  fromAds?: boolean
  /** Ekonomi: markerad som test, räknas inte i översiktens siffror (sätts av ägare). */
  financeExcluded?: boolean
  /** Första/sista annonsklicket (kampanj, sökord, landningssida). Servern skickar det bara till ägare; annars null/saknas. */
  attribution?: OrderAttribution | null
  /** Kampanj-id och sökord för orderlistan (sista klicket, annars första). Bara ägare. */
  adCampaign?: string | null
  adTerm?: string | null
  niptProcessSentAt: string | null
  niptLastSeenAt?: string | null
  niptResultDeliveredAt: string | null
  niptClosedAt: string | null
  /** När hälsodeklarationen skickades till Vivi Care (journalförd), annars null. */
  viviHdSentAt?: string | null
  niptSurveySentAt?: string | null
  niptSurveyShownAt?: string | null
  niptSurveyDone?: boolean
  messageThreadStatus: MessageThreadStatus
  unseenEventTypes: OrderEventType[]
  created: string
  notes: OrderNote[]
  assignee: number | null
  flaggad: boolean
  /** Vem som flaggade, när (serverns lokala tid) och en valfri enradig anledning. */
  flaggadAv?: string | null
  flaggadAt?: string | null
  flaggadNot?: string | null
  packageSnapshot: AnalysisEntry[] | null
}

export interface KitHistoryEntry {
  id: string
  note: string | null
  replacedAt: string
  replacedBy: string
  /** Provtagningen som gjordes med det gamla kitet (om patienten hunnit rapportera den). */
  samplingDate: string | null
  samplingTime: string | null
}

export interface AccessLogEntry {
  id: number
  t: string
  action: LogAction
  orderNumber: string
  ip: string
  user: {
    id: number
    name: string
    email: string
    role: Role
    title?: string
  }
}

export interface CatalogEntry {
  id: number
  kod: string
  namn: string
  material: string
  kategori: string
  visningsnamn: string | null
}

export interface Paket {
  id: number
  name: string
  sku: string
  price: number
  status: 'publish' | 'draft' | 'private'
  koder: string[]
  analyses: AnalysisEntry[]
}

export const STATUSES: Record<OrderStatus, { label: string; bg: string; fg: string; dot: string }> = {
  behandlas:        { label: 'Behandlas',         bg: 'var(--amber-bg)',  fg: 'var(--amber-fg)',  dot: '#E09A2A' },
  fardighbehandlad: { label: 'Färdigbehandlad',   bg: 'var(--teal-50)',   fg: 'var(--teal-700)',  dot: 'var(--teal)' },
  journal:          { label: 'Flyttad till journal', bg: 'var(--green-bg)', fg: 'var(--green-fg)', dot: '#1E7A4C' },
  aterbetald:       { label: 'Återbetald',         bg: 'var(--slate-bg)', fg: 'var(--slate-fg)',  dot: 'var(--ink-faint)' },
  avbruten:         { label: 'Avbruten',           bg: 'var(--danger-bg)', fg: 'var(--danger)',  dot: '#B4362F' },
}

export const EMAIL_TEMPLATES = [
  {
    id: 'remiss',
    label: 'Remiss skickad',
    subject: 'Din remiss är skickad – Mina Blodprover',
    body: 'Hej,\n\nDin remiss har nu skickats till dig. Prova gärna att boka tid för provtagning snarast.\n\nMed vänliga hälsningar,\nMina Blodprover',
  },
  {
    id: 'paminnelse',
    label: 'Påminnelse om bokning',
    subject: 'Påminnelse: Boka din provtagning – Mina Blodprover',
    body: 'Hej,\n\nVi vill påminna dig om att boka din provtagning. Remissen är giltig i 3 månader.\n\nMed vänliga hälsningar,\nMina Blodprover',
  },
  {
    id: 'aterbetala',
    label: 'Återbetalning',
    subject: 'Återbetalning – Mina Blodprover',
    body: 'Hej,\n\nDin återbetalning har behandlats. Pengarna återbetalas till ursprunglig betalningsmetod inom 3–5 bankdagar.\n\nMed vänliga hälsningar,\nMina Blodprover',
  },
  {
    id: 'eget',
    label: 'Eget meddelande',
    subject: '',
    body: '',
  },
]

/* ---------- Patientenkät ---------- */
export type SurveyReviewStatus = 'pending' | 'approved' | 'rejected'

export interface SurveyQuestionStat {
  key: string
  section: string
  type: 'rating' | 'nps' | 'radio' | 'multi' | 'text'
  label: string
  count: number
  avg?: number | null
  score?: number | null
  dist?: Record<string, number>
  counts?: Record<string, number>
  items?: { date: string; text: string }[]
  comments?: { date: string; score: number; text: string }[]
}

export interface SurveyReview {
  id: number
  date: string
  status: SurveyReviewStatus
  age: number
  text: string
}

export interface SurveySummary {
  responses: number
  delivered: number
  answered: number
  firstDate: string | null
  lastDate: string | null
  questions: SurveyQuestionStat[]
  reviews: SurveyReview[]
}


/* ---------- Provitalia ---------- */
export type ProvitaliaStage = 'ny' | 'remiss_skickad' | 'svar_uppladdat' | 'hamtat' | 'raderad'
export type WebhookStatus = 'waiting' | 'pending' | 'delivered' | 'failed'
export interface PartnerEvent {
  id: string
  event: string
  status: WebhookStatus
  attempts: number
  createdAt: string
  lastAttemptAt: string | null
  lastHttp: number | null
  lastError: string
  deliveredAt: string | null
}
/** Provsvarets PDF och vad som får raderas. */
export interface ProvitaliaResult {
  uploadedAt: string | null
  uploadedBy: string | null
  size: number
  sha256: string | null
  /** Filversion (1 = första filen). Varje byte efter uppladdning ger en ny version. */
  version: number
  /** Äldre versioner: bara metadata, själva filerna är raderade. */
  history: { version: number; sha256: string | null; size: number; uploadedAt: string | null; uploadedBy: string | null; ackedAt: string | null; replacedAt: string | null }[]
  fetchedAt: string | null
  ackedAt: string | null
  purgedAt: string | null
  deleteAfter: string | null
  noAckWarning: boolean
  canDeletePatient: boolean
  canDeletePdf: boolean
}
/** Provitalias begäran om rättelse av provsvaret (senaste begäran på ordern). */
export type CorrectionReason = 'wrong_file' | 'wrong_patient' | 'unreadable' | 'incomplete' | 'other'
export interface ProvitaliaCorrection {
  requestId: string
  reason: CorrectionReason
  reasonLabel: string
  state: 'open' | 'corrected' | 'declined'
  requestedAt: string | null
  resolvedAt: string | null
  resolvedBy: string | null
  /** Antal begäranden på ordern totalt. */
  count: number
}
export interface NiptDeliveryPdf {
  uploadedAt: string | null; uploadedBy: string | null; size: number
  firstDownloadAt: string | null; downloads: number
  purgedAt: string | null; purgeAt: string | null; locked: boolean
  /** När patienten mejlades att provsvaret/remissen finns (inte kön-PDF:en). */
  notifiedAt?: string | null
}
export interface NiptDeliveryReveal {
  isSet: boolean; mode: 'animation' | 'pdf' | 'choice'; hasText: boolean; hasPdf: boolean; setAt: string | null; setBy: string | null
  unlockAt: string | null; requirePnr: boolean
  hasLink: boolean; linkSentAt: string | null
  firstOpenAt: string | null; expiresAt: string | null; purgeAt: string | null; deletedAt: string | null
  locked: boolean
  /** Länk som patienten själv delat med anhöriga (null om ingen skapats). */
  share: { createdAt: string | null; expiresAt: string | null; expired: boolean; firstOpenAt: string | null; opens: number } | null
}
export interface NiptDelivery { hasPnr: boolean; pdf: NiptDeliveryPdf | null; sexPdf: NiptDeliveryPdf | null; remiss?: NiptDeliveryPdf | null; reveal: NiptDeliveryReveal | null }
/** Anledning när en Provitalia-order avbryts (fast lista, ingen fritext). */
export type CancelReason = 'duplicate' | 'wrong_order' | 'patient_declined' | 'test' | 'other'
export interface ProvitaliaCancel {
  cancelledAt: string
  cancelledBy: string | null
  reason: CancelReason | null
  reasonLabel: string | null
}
export interface ProvitaliaInfo {
  partnerOrderId: string
  /** Avbruten (av oss eller i WooCommerce): Provitalia ser status cancelled. */
  cancelled?: boolean
  cancel?: ProvitaliaCancel | null
  canCancel?: boolean
  /** Varför ordern inte går att avbryta (null om den kan, eller redan är avbruten). */
  cancelBlocked?: string | null
  canRestore?: boolean
  canDestroy?: boolean
  destroyBlocked?: string | null
  /** Remissen är redan skickad (påminn om att dra tillbaka den i Giddir och LabPortalen). */
  remissSent?: boolean
  /** Patientuppgifterna kan raderas nu (kvitterad eller avbruten order). */
  canDeletePatient?: boolean
  packageKey: string
  stage: ProvitaliaStage
  events: PartnerEvent[]
  result: ProvitaliaResult | null
  /** Senaste begäran om rättelse (null om ingen). */
  correction?: ProvitaliaCorrection | null
  /** Ägarbrytaren: får filen bytas efter kvittens och tas begäranden emot? */
  correctionsEnabled?: boolean
  patientDeletedAt: string | null
  patientDeletedBy: string | null
  /** Markerad som fakturerad (tid) och ev. fakturareferens. */
  invoicedAt?: string | null
  invoiceRef?: string | null
}

/* ---------- Fakturering (Provitalia) ---------- */
export interface InvoiceRow {
  orderId: number
  orderNumber: string
  partnerOrderId: string
  packageKey: string
  packageName: string
  createdAt: string | null
  totalCents: number
  taxCents: number
  currency: string
  /** Partnerstatus: received | referral_sent | result_ready | completed */
  status: string
  stage: ProvitaliaStage
  invoicedAt: string | null
  invoicedBy: string | null
  invoiceRef: string | null
}
export interface InvoiceTotals {
  count: number
  totalCents: number
  openCount: number
  openCents: number
  invoicedCount: number
  invoicedCents: number
}
export interface InvoicePackage extends InvoiceTotals { packageKey: string; packageName: string }
export interface InvoicingData {
  month: string
  rows: InvoiceRow[]
  byPackage: InvoicePackage[]
  totals: InvoiceTotals
  /** Avbrutna ordrar som inte ingår. */
  cancelled: number
  earlierOpen: { count: number; totalCents: number; oldestMonth: string | null }
}
export interface InvoiceMarkResult {
  results: { id: number; ok: boolean; error?: string }[]
  changed: number
  skipped: number
}


/* ---------- Telefoni (46elks) ---------- */
export interface TelephonyStatus {
  configured: boolean
  number: string
  smsSender: string
  linked: boolean
  forwarding: { enabled: boolean; number: string }
  myMobile: string
  callbackTo: string | null
  unread: number
  alerts: { newOrderSms: boolean; mailFailSms: boolean; number: string } | null
}

export interface ResultSmsPreview {
  canSend: boolean
  reason: string
  number: string
  text: string
}

export interface TelephonyItem {
  id: number
  kind: 'sms' | 'call'
  direction: 'in' | 'out'
  orderId: number | null
  market?: 'SE' | 'NO'
  orderNumber?: string
  customerName?: string
  peer: string
  text: string | null
  status: string
  userName: string
  read: boolean
  createdAt: string
}

/* ---------- Ekonomi (ägare) ---------- */
export interface FinanceBrandRow { revenueCents: number; purchaseCents: number; expensesCents: number; adsCents: number; resultCents: number; orders: number }
export interface FinanceMonthRow { month: string; revenueCents: number; purchaseCents: number; expensesCents: number; adsCents: number; resultCents: number }
export interface FinancePackageRow {
  key: string; name: string; qty: number; revenueCents: number; purchaseCents: number
  missingQty: number; marginCents: number | null; marginPct: number | null
  /** Inköpspriset varierar (Mina Blodprover/Provitalia): ingen marginal och ingen varning. */
  costVaries: boolean
}
export interface FinanceAdsCampaign { id: string; name: string; brand: Brand; costCents: number; clicks: number; impressions: number; conversions: number }
export interface FinanceAds {
  costCents: number; clicks: number; impressions: number; conversions: number
  /** Ordrar och intäkt (exkl. moms) där köparen kom via en Google-annons (gclid). */
  adOrders: number; adRevenueCents: number
  roas: number | null; costPerOrderCents: number | null
  campaigns: FinanceAdsCampaign[]
  configured: boolean; lastIngestAt: string
}
export interface AdsSettings {
  configured: boolean; lastIngest: { at: string; rows: number; rejected: number } | null
  defaultBrand: Brand; ingestUrl: string
  campaigns: { id: string; name: string; costCents: number; firstDay: string; lastDay: string; brand: '' | Brand }[]
  /** Finns bara i svaret när en ny nyckel just skapats: visas en gång. */
  key?: string
}
export interface FinanceSummary {
  revenueCents: number; purchaseCents: number; expensesCents: number; adsCents: number; ads: FinanceAds; resultCents: number; marginPct: number | null
  orders: number; excludedOrders: number; commonExpensesCents: number
  expensesByCategory: { category: string; cents: number }[]
  byBrand: Record<Segment, FinanceBrandRow>
  byMonth: FinanceMonthRow[]
  byPackage: FinancePackageRow[]
  missingCost: { key: string; name: string; qty: number }[]
  range: { from: string | null; to: string | null; brand: string; endMonth: string }
}
export interface FinanceProduct {
  key: string; name: string; qty: number; currentCents: number | null; excluded: boolean; costVaries: boolean
  history: { id: number; from: string; cents: number }[]
}
export interface FinanceExpense {
  id: number; date: string; category: string; brand: '' | Brand; cents: number; note: string
  recurring: boolean; rfrom: string; rto: string
}

/** Ett genomfört paketbyte på en order (se package-change.php). */
export interface PackageChange {
  at: string; from: string; to: string; kind: 'upgrade' | 'downgrade'; diff: number; by: string; via: string
}
