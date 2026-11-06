import { InvoiceRow } from '../types'
import { TZ, parseTs } from './utils'

/** Belopp i öre -> '1 249,00 kr' (alltid två decimaler, svenskt format). */
export function krCents(cents: number): string {
  return new Intl.NumberFormat('sv-SE', { style: 'currency', currency: 'SEK', minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(cents / 100)
}

/** Belopp i öre -> '1249,00' (CSV: decimalkomma, ingen tusentalsavgränsare, ingen valutatext). */
export function centsToCsv(cents: number): string {
  const neg = cents < 0
  const abs = Math.abs(Math.round(cents))
  return `${neg ? '-' : ''}${Math.floor(abs / 100)},${String(abs % 100).padStart(2, '0')}`
}

/** Innevarande månad (ÅÅÅÅ-MM) i svensk tid. */
export function currentMonth(now: Date = new Date()): string {
  const p: Record<string, string> = {}
  for (const x of new Intl.DateTimeFormat('en-US', { timeZone: TZ, year: 'numeric', month: '2-digit' }).formatToParts(now)) p[x.type] = x.value
  return `${p.year}-${p.month}`
}

/** Förskjuter en månad ('2026-11') med n månader. */
export function shiftMonth(month: string, n: number): string {
  const [y, m] = month.split('-').map(Number)
  const t = y * 12 + (m - 1) + n
  return `${Math.floor(t / 12)}-${String((t % 12) + 1).padStart(2, '0')}`
}

/** '2026-11' -> 'november 2026'. */
export function monthLabel(month: string): string {
  const [y, m] = month.split('-').map(Number)
  return new Date(Date.UTC(y, m - 1, 15)).toLocaleDateString('sv-SE', { timeZone: 'UTC', month: 'long', year: 'numeric' })
}

export const PARTNER_STATUS_LABEL: Record<string, string> = {
  received: 'Mottagen',
  referral_sent: 'Remiss skickad',
  result_ready: 'Svar uppladdat',
  completed: 'Svar hämtat',
}

const ymd = (iso: string | null): string => {
  if (!iso) return ''
  const d = parseTs(iso)
  return isNaN(d.getTime()) ? '' : d.toLocaleDateString('sv-SE', { timeZone: TZ })
}

/** En textcell. Börjar den med =, +, -, @ eller styrtecken kan Excel tolka den som formel (Provitalia styr partner-id:t), så den får ett ' före. */
function textCell(v: string): string {
  const safe = /^[=+\-@\t\r]/.test(v) ? `'${v}` : v
  return /[;"\r\n]/.test(safe) ? `"${safe.replace(/"/g, '""')}"` : safe
}

export const CSV_HEADER = ['Ordernummer', 'Provitalia order-id', 'Paketnyckel', 'Paket', 'Orderdatum', 'Belopp (kr)', 'Varav moms (kr)', 'Valuta', 'Status', 'Fakturerad', 'Fakturareferens']

/**
 * Faktureringsunderlag som CSV för Excel: semikolon, decimalkomma, CRLF, UTF-8 med BOM.
 * Innehåller inga personuppgifter (bara order, paket, datum och belopp).
 */
export function buildInvoiceCsv(rows: InvoiceRow[]): string {
  const lines = [CSV_HEADER.map(textCell).join(';')]
  for (const r of rows) {
    lines.push([
      textCell(r.orderNumber),
      textCell(r.partnerOrderId),
      textCell(r.packageKey),
      textCell(r.packageName),
      ymd(r.createdAt),
      centsToCsv(r.totalCents),
      centsToCsv(r.taxCents),
      textCell(r.currency),
      textCell(PARTNER_STATUS_LABEL[r.status] ?? r.status),
      ymd(r.invoicedAt),
      textCell(r.invoiceRef ?? ''),
    ].join(';'))
  }
  return '﻿' + lines.join('\r\n') + '\r\n'
}

/** Laddar ner en textfil i webbläsaren. */
export function downloadText(filename: string, text: string, mime = 'text/csv;charset=utf-8') {
  const url = URL.createObjectURL(new Blob([text], { type: mime }))
  const a = document.createElement('a')
  a.href = url
  a.download = filename
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
