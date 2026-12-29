import { Brand, Order, Segment } from '../types'

/** Delad varumärkeskonfig – används av både Beställningar och Översikt. */
export const BRAND_META: Record<Brand, { label: string; accent: string; soft: string; softText: string }> = {
  minablodprover: { label: 'Mina Blodprover', accent: 'var(--teal)', soft: 'var(--teal-50)', softText: 'var(--teal-700)' },
  niptonline:     { label: 'niptonline.se',   accent: '#b5677a',     soft: '#f9e9ec',        softText: '#9c5a6c' },
  provitalia:     { label: 'Provitalia',      accent: '#3f6fb5',     soft: '#e6eefa',        softText: '#2f5a99' },
}

/** Ordnad lista (för att rendera flikar/segment i en bestämd ordning). */
export const BRANDS: { key: Brand; label: string; accent: string; soft: string; softText: string }[] = [
  { key: 'minablodprover', ...BRAND_META.minablodprover },
  { key: 'niptonline',     ...BRAND_META.niptonline },
  { key: 'provitalia',     ...BRAND_META.provitalia },
]

/**
 * Ordernummer i portalen får ett prefix per verksamhet så att de går att skilja åt: niptonline NO3790, Provitalia PV3882,
 * Mina Blodprover MBP3825. Bara visning. Det riktiga ordernumret (order.number) är oförändrat och används överallt annars
 * (sortering, sökning mot servern, fraktkoppling, Provitalias API och kundmejl).
 */
export const ORDER_PREFIX: Record<Brand, string> = { minablodprover: 'MBP', niptonline: 'NO', provitalia: 'PV' }
export const orderLabel = (number: string | number, brand?: string | null, market?: string | null): string => {
  // Norska niptonline-ordrar heter NOR i stället för NO.
  if (brand === 'niptonline' && market === 'NO') return `NOR${number}`
  return `${ORDER_PREFIX[brand === 'niptonline' || brand === 'provitalia' ? brand : 'minablodprover']}${number}`
}
export const orderNo = (o: { number: string; brand?: string | null; market?: string | null }): string => orderLabel(o.number, o.brand, o.market)

/** Delarna i översikten: som verksamheterna, men niptonline delat i svenska och norska ordrar. */
export const SEGMENTS: { key: Segment; label: string; accent: string; soft: string; softText: string }[] = [
  { key: 'minablodprover', ...BRAND_META.minablodprover },
  { key: 'niptonline',     ...BRAND_META.niptonline, label: '🇸🇪 niptonline.se' },
  { key: 'niptonline_no',  label: '🇳🇴 niptonline.no', accent: '#c08a2e', soft: '#f8efd9', softText: '#8a6419' },
  { key: 'provitalia',     ...BRAND_META.provitalia },
]

/** Norska niptonline-ordrar har en egen flik i orderlistan. */
export const isNoOrder = (o: Order): boolean => o.brand === 'niptonline' && o.market === 'NO'

/** "Klinik, Ort" för patientens klinikval på en norsk order (ort utelämnas om den redan står i namnet). Tom sträng om inget val finns. */
export const noClinicLabel = (o: Order): string => {
  const c = o.noClinic
  if (!c || !c.name) return ''
  return c.ort && !c.name.toLowerCase().includes(c.ort.toLowerCase()) ? `${c.name}, ${c.ort}` : c.name
}

/** Delen en order hör till i översikten (norska niptonline-ordrar är en egen del). */
export const segmentOf = (o: Order): Segment => isNoOrder(o) ? 'niptonline_no' : brandOf(o)

/** Omärkta ordrar (lagda innan _mbp_brand fanns) räknas som minablodprover. */
export const brandOf = (o: Order): Brand => (o.brand === 'niptonline' || o.brand === 'provitalia' ? o.brand : 'minablodprover')

/**
 * Visningstext för orderstatus. Enbart UI – själva statusvärdet (och vad åtgärden gör) är oförändrat.
 * För niptonline-ordrar heter "Färdigbehandlad" "Provkit skickat".
 */
/**
 * Niptonline-orders efter "Provkit skickat": visa var patienten faktiskt är i processen
 * (samma steg som NIPT-processfältet på ordersidan). Enbart UI.
 */
export type NiptStage = 'hd' | 'sampling' | 'result' | 'done'

export const niptProgressStage = (p: { hdStatus?: string; samplingStatus?: string; niptResultDeliveredAt?: string | null }): NiptStage =>
  p.niptResultDeliveredAt ? 'done'
    : p.samplingStatus === 'submitted' ? 'result'
    : (p.hdStatus === 'submitted' || p.hdStatus === 'deleted') ? 'sampling'
    : 'hd'

/** Text och färg per steg i NIPT-processen – varje steg får egen färg i orderlistan. */
export const NIPT_STAGE: Record<NiptStage, { label: string; bg: string; fg: string }> = {
  hd:       { label: 'Inväntar hälsodeklaration', bg: 'var(--blue-bg)',   fg: 'var(--blue-fg)' },
  sampling: { label: 'Inväntar provtagning',      bg: 'var(--violet-bg)', fg: 'var(--violet-fg)' },
  result:   { label: 'Inväntar provsvar',         bg: 'var(--plum-bg)',   fg: 'var(--plum-fg)' },
  done:     { label: 'Provsvar levererat',        bg: 'var(--green-bg)',  fg: 'var(--green-fg)' },
}

export const niptProgressLabel = (p: { hdStatus?: string; samplingStatus?: string; niptResultDeliveredAt?: string | null }): string =>
  NIPT_STAGE[niptProgressStage(p)].label

/** Norsk order kopplad till en klinik (Strömstad): inget kit skickas hem, "färdigbehandlad" betyder provtaget på kliniken. */
export const isClinicTrack = (o: { brand?: string | null; market?: string | null; clinicId?: number | null }): boolean =>
  o.brand === 'niptonline' && o.market === 'NO' && !!o.clinicId

/** Norsk order där patienten valt annan klinik: kit skickas hem (samma flöde som svenska ordrar). */
export const isOtherTrack = (o: { brand?: string | null; market?: string | null; clinicId?: number | null; noClinic?: { mode?: string } | null }): boolean =>
  o.brand === 'niptonline' && o.market === 'NO' && !o.clinicId && o.noClinic?.mode === 'other'

export const statusLabel = (status: import('../types').OrderStatus, brand: Brand | undefined, fallback: string, clinicTrack = false): string =>
  brand === 'niptonline' && status === 'fardighbehandlad' ? (clinicTrack ? 'Provtaget på kliniken' : 'Provkit skickat') : fallback

/** Provitalia-ärendets steg (visas som statuschip i stället för WooCommerce-status). */
export const PROVITALIA_STAGE: Record<string, { label: string; bg: string; fg: string }> = {
  ny:              { label: 'Ny',                  bg: 'var(--blue-bg)',   fg: 'var(--blue-fg)' },
  remiss_skickad:  { label: 'Remiss skickad',      bg: 'var(--violet-bg)', fg: 'var(--violet-fg)' },
  svar_uppladdat:  { label: 'Svar uppladdat',      bg: 'var(--plum-bg)',   fg: 'var(--plum-fg)' },
  svar_ej_hamtat:  { label: 'Svar ej hämtat',      bg: 'var(--amber-bg)',  fg: 'var(--amber-fg)' },
  hamtat:          { label: 'Redo att raderas',    bg: 'var(--green-bg)',  fg: 'var(--green-fg)' },
  raderad:         { label: 'Raderad',             bg: 'var(--slate-bg)',  fg: 'var(--slate-fg)' },
}

/** Nyckel för statuschippet: samma som steget, men "Svar ej hämtat" när Provitalia dröjt med kvittensen. */
export const provStageKey = (pv: import('../types').ProvitaliaInfo | null | undefined): string | undefined =>
  !pv ? undefined : pv.stage === 'svar_uppladdat' && pv.result?.noAckWarning ? 'svar_ej_hamtat' : pv.stage

/**
 * "Ny beställning": väntar på första åtgärden (räknaren på Beställningar, "Nya beställningar" på översikten).
 * Provitalia har varken fraktsedel, status-ändring eller journalflytt, så deras order blir aldrig annat än
 * "Behandlas" i WooCommerce. De räknas därför som nya bara tills "Remisser skickade" är satt (steget är då längre fram).
 * Klinikordrar (norska, provtagning hos Strömstad-kliniken) skickar inget kit hemåt och blir därför aldrig "Provkit skickat". De räknas
 * som nya bara tills en tid är bokad hos kliniken (eller provtagningen är registrerad), eftersom den bokade tiden är deras första åtgärd.
 */
export const isNewOrder = (o: import('../types').Order): boolean =>
  o.status === 'behandlas' && !o.giddir && !(o.provitalia && o.provitalia.stage !== 'ny')
  && !(o.clinicId && (o.clinicBookedAt || o.clinicSampledAt))

/** Provitalia har begärt rättelse av provsvaret och begäran är obesvarad. Räknas på Beställningar som något som väntar på åtgärd. */
export const hasOpenCorrection = (o: import('../types').Order): boolean => o.provitalia?.correction?.state === 'open'
