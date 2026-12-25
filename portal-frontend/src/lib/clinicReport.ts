import { buildXlsx, excelDate, type XlsxCell } from './xlsx'
import { monthLabel } from './invoicing'

/** Klinikens månadsrapport: genomförda provtagningar, land och ersättning enligt Bilaga A (SEK exkl. moms). Inga personuppgifter. */
export interface ClinicReport {
  clinic: string
  month: string
  currency: 'SEK'
  count: number
  total: number
  byCountry: { country: 'NO' | 'SE'; count: number; rate: number; amount: number }[]
  rows: { orderNumber: string; sampledAt: string; kitId: string; country: 'NO' | 'SE'; amount: number }[]
}

export const COUNTRY_LABEL: Record<'NO' | 'SE', string> = { NO: 'Norsk patient', SE: 'Svensk patient' }

export const REPORT_NOTE_EXCLUDED = 'Uteblivna och sent avbokade besök ingår inte i rapporten. Kliniken redovisar dem separat.'

const kr = (n: number) => n.toLocaleString('sv-SE', { minimumFractionDigits: 0, maximumFractionDigits: 2 }) + ' kr'
export const fmtKr = kr

export function reportFileName(clinic: string, month: string): string {
  return `${clinic.toLowerCase().replace(/[^a-zåäö0-9]+/g, '-')}-manadsrapport-${month}.xlsx`
}

/** Excel med en sammanfattning (per land och totalt) och en rad per provtagning. Delas av klinikportalen och personalportalen. */
export function buildReportXlsx(d: ClinicReport): Uint8Array {
  const head = (cols: string[]): XlsxCell[] => cols.map(v => ({ v, style: 'header' as const }))
  const summary: XlsxCell[][] = [
    [{ v: `${d.clinic}: månadsrapport ${monthLabel(d.month)}`, style: 'title' }],
    [{ v: 'Genomförda provtagningar registrerade i klinikportalen. Ångrade registreringar ingår inte. Rapporten innehåller inga personuppgifter.', style: 'muted' }],
    [{ v: `Ersättning enligt Bilaga A i klinikavtalet, ${d.currency} exkl. moms. ${REPORT_NOTE_EXCLUDED}`, style: 'muted' }],
    [],
    head(['Patientens land', 'Antal', 'Pris per provtagning (kr)', 'Belopp (kr)']),
    ...d.byCountry.map(c => [COUNTRY_LABEL[c.country], { v: c.count, style: 'int' as const }, { v: c.rate, style: 'money' as const }, { v: c.amount, style: 'money' as const }] as XlsxCell[]),
    [{ v: 'Totalt', style: 'boldTop' }, { v: d.count, style: 'boldIntTop' }, { v: '', style: 'boldTop' }, { v: d.total, style: 'boldMoney' }],
  ]
  const rows: XlsxCell[][] = [
    head(['Ordernummer', 'Provtagningsdatum', 'Klockslag', 'Provkit-ID', 'Patientens land', 'Ersättning (kr)']),
    ...d.rows.map(r => {
      const dt = excelDate(r.sampledAt.slice(0, 10))
      return [r.orderNumber, dt === null ? '' : { v: dt, style: 'date' as const }, r.sampledAt.slice(11, 16), r.kitId, COUNTRY_LABEL[r.country], { v: r.amount, style: 'money' as const }] as XlsxCell[]
    }),
  ]
  return buildXlsx([
    { name: 'Sammanfattning', widths: [28, 10, 26, 16], rows: summary },
    { name: 'Provtagningar', widths: [16, 18, 11, 18, 18, 16], rows, headerRow: true },
  ])
}
