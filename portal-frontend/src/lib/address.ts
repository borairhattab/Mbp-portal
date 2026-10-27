/**
 * Delar upp leveransadressen i PostNords fält: Adressrad 1, C/o, Adressrad 2 och Portkod.
 *
 * Kassan har ett enda fält ("C/o eller portkod") som sparas som adressrad 2, och kunder skriver
 * dessutom ofta lägenhetsnummer i gatuadressen. Därför:
 *  - "Storgatan 12 lgh 1102"  → Adressrad 1 "Storgatan 12", Adressrad 2 "lgh 1102"
 *  - "c/o Svensson"           → C/o
 *  - "Portkod 1234", "kod: 1234#", "dörrkod 55" eller bara en kod ("1234", "1234#") → Portkod
 *  - "Port 4" (entré) och annat fritt → Adressrad 2
 *  - flera delar åtskilda med komma/semikolon klassas var för sig ("c/o Berg, portkod 1234")
 *
 * Medvetet försiktig: en adress utan nyckelord (t.ex. "Storgatan 12, 1102") lämnas orörd.
 * En enskild kod i adressrad 2 (t.ex. "1102") tolkas som portkod, eftersom kassans fält heter
 * "C/o eller portkod". Allt visas ändå i PostNords formulär innan du trycker Spara.
 */
export interface AddressParts { address1: string; co: string; address2: string; portkod: string }

// lgh/lägenhet/apt/vån + siffra, efter gatuadressen
const APARTMENT = /^(.*?\S)[\s,]+((?:lgh|lägenhet(?:snummer|snr)?|apt|apartment|vån(?:ing)?)\.?\s*[A-Za-z]?\d.*)$/i
// "portkod 1234" i slutet av gatuadressen
const PORTKOD_TAIL = /^(.*?\S)[\s,]+(?:port\s*kod|dörr\s*kod)\b[\s:.\-]*([A-Za-z0-9#*][A-Za-z0-9#*\s\-]{0,15})$/i
const CO = /^c\/?o\b\.?\s*/i
// kod med tydligt nyckelord (kräver minst ett tecken)
const PORTKOD_KW = /^(?:port\s*kod|dörr\s*kod|kod)\b[\s:.\-]*(\S.*)$/i
// "port 1234": "port" betyder oftast entré (Port 4), så här krävs minst 3 tecken för att räknas som kod
const PORT_CODE = /^port\b[\s:.\-]*([A-Za-z0-9#*]{3,12})$/i
// bara en kod: 3-8 siffror, ev. en bokstav före/efter eller #/*
const BARE_CODE = /^[#*]?[A-Za-z]?\d{3,8}[A-Za-z#*]?$/

export function splitAddress(address1: string, address2: string): AddressParts {
  let street = (address1 || '').trim()
  const codes: string[] = []
  const extras: string[] = []

  // 1. portkod sist i gatuadressen, 2. lägenhet sist i gatuadressen
  const pk = street.match(PORTKOD_TAIL)
  if (pk) { street = pk[1].replace(/[\s,]+$/, ''); codes.push(pk[2].trim()) }
  const ap = street.match(APARTMENT)
  if (ap) { street = ap[1].replace(/[\s,]+$/, ''); extras.push(ap[2].trim()) }

  // 3. adressrad 2: dela upp och klassa varje del
  const coParts: string[] = []
  const rest: string[] = []
  for (const part of (address2 || '').split(/\s*[,;\n]\s*/).map(p => p.trim()).filter(Boolean)) {
    if (CO.test(part)) { coParts.push(part.replace(CO, '').trim()); continue }
    const kw = part.match(PORTKOD_KW) || part.match(PORT_CODE)
    if (kw) { codes.push(kw[1].trim()); continue }
    if (BARE_CODE.test(part)) { codes.push(part); continue }
    rest.push(part)
  }

  return {
    address1: street,
    co: coParts.filter(Boolean).join(' '),
    address2: [...extras, ...rest].filter(Boolean).join(', '),
    portkod: codes.filter(Boolean).join(', '),
  }
}
