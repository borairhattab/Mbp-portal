import { Brand, Order } from '../types'

/** Delad varumärkeskonfig – används av både Beställningar och Översikt. */
export const BRAND_META: Record<Brand, { label: string; accent: string; soft: string; softText: string }> = {
  minablodprover: { label: 'Mina Blodprover', accent: 'var(--teal)', soft: 'var(--teal-50)', softText: 'var(--teal-700)' },
  niptonline:     { label: 'niptonline.se',   accent: '#b5677a',     soft: '#f9e9ec',        softText: '#9c5a6c' },
}

/** Ordnad lista (för att rendera flikar/segment i en bestämd ordning). */
export const BRANDS: { key: Brand; label: string; accent: string; soft: string; softText: string }[] = [
  { key: 'minablodprover', ...BRAND_META.minablodprover },
  { key: 'niptonline',     ...BRAND_META.niptonline },
]

/** Omärkta ordrar (lagda innan _mbp_brand fanns) räknas som minablodprover. */
export const brandOf = (o: Order): Brand => (o.brand === 'niptonline' ? 'niptonline' : 'minablodprover')

/**
 * Visningstext för orderstatus. Enbart UI – själva statusvärdet (och vad åtgärden gör) är oförändrat.
 * För niptonline-ordrar heter "Färdigbehandlad" "Provkit skickat".
 */
/**
 * Niptonline-orders efter "Provkit skickat": visa var patienten faktiskt är i processen
 * (samma steg som NIPT-processfältet på ordersidan). Enbart UI.
 */
export const niptProgressLabel = (p: { hdStatus?: string; samplingStatus?: string; niptResultDeliveredAt?: string | null }): string =>
  p.niptResultDeliveredAt ? 'Provsvar levererat'
    : p.samplingStatus === 'submitted' ? 'Inväntar provsvar'
    : (p.hdStatus === 'submitted' || p.hdStatus === 'deleted') ? 'Inväntar provtagning'
    : 'Inväntar hälsodeklaration'

export const statusLabel = (status: import('../types').OrderStatus, brand: Brand | undefined, fallback: string): string =>
  brand === 'niptonline' && status === 'fardighbehandlad' ? 'Provkit skickat' : fallback
