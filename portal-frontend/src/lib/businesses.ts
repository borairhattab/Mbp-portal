import type { Order } from '../types'

/**
 * Verksamheter för avvikelser (samma indelning som i backend, includes/deviation-scope.php): varumärke + marknad.
 * niptonline är delat i en svensk och en norsk, precis som ordernumren (NO/NOR).
 */
export type BusinessKey = 'minablodprover' | 'niptonline_se' | 'niptonline_no' | 'provitalia'

export const BUSINESSES: { key: BusinessKey; label: string }[] = [
  { key: 'minablodprover', label: 'Mina Blodprover' },
  { key: 'niptonline_se',  label: 'niptonline.se' },
  { key: 'niptonline_no',  label: 'niptonline.no' },
  { key: 'provitalia',     label: 'Provitalia' },
]

export const businessLabel = (key: string | null | undefined): string => BUSINESSES.find(b => b.key === key)?.label ?? ''

/** Orderns verksamhet. Omärkta ordrar räknas som Mina Blodprover. */
export const orderBusiness = (o: Pick<Order, 'brand' | 'market'>): BusinessKey =>
  o.brand === 'niptonline' ? (o.market === 'NO' ? 'niptonline_no' : 'niptonline_se')
  : o.brand === 'provitalia' ? 'provitalia'
  : 'minablodprover'
