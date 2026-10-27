/**
 * Delar upp leveransadressen i PostNords fält.
 *
 * - "Storgatan 12 lgh 1102" → Adressrad 1: "Storgatan 12", Adressrad 2: "lgh 1102"
 *   (lgh/lägenhet/apt/vån följt av en siffra, efter gatuadressen).
 * - "c/o …" i adressrad 2 hör till fältet C/o hos PostNord.
 * - Fanns redan något i adressrad 2 hamnar lägenhetsdelen först: "lgh 1102, Port 4".
 *
 * Medvetet försiktig: en adress utan nyckelord (t.ex. "Storgatan 12, 1102") lämnas orörd,
 * eftersom ett fyrsiffrigt tal efter gatunumret inte säkert är ett lägenhetsnummer.
 */
export interface AddressParts { address1: string; co: string; address2: string }

const APARTMENT = /^(.*?\S)[\s,]+((?:lgh|lägenhet(?:snummer|snr)?|apt|apartment|vån(?:ing)?)\.?\s*[A-Za-z]?\d.*)$/i
const CO = /^c\/?o\b\.?\s*/i

export function splitAddress(address1: string, address2: string): AddressParts {
  let street = (address1 || '').trim()
  let extra = ''
  const m = street.match(APARTMENT)
  if (m) {
    street = m[1].replace(/[\s,]+$/, '')
    extra = m[2].trim()
  }

  let a2 = (address2 || '').trim()
  let co = ''
  if (CO.test(a2)) {
    co = a2.replace(CO, '').trim()
    a2 = ''
  }

  return { address1: street, co, address2: [extra, a2].filter(Boolean).join(', ') }
}
