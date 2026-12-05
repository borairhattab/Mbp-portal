/**
 * Provkit-ID på provkitets etikett (Code 128-streckkod), t.ex. 26B03822583 och 26B03822686:
 * två siffror, en versal bokstav och åtta siffror. Bara två exempel är kända, så mönstret
 * används enbart för en MJUK varning i gränssnittet – servern och spara-knappen påverkas inte.
 */
export const KIT_CODE_PATTERN = /^\d{2}[A-Z]\d{8}$/

export function isExpectedKitFormat(code: string): boolean {
  return KIT_CODE_PATTERN.test(code)
}
