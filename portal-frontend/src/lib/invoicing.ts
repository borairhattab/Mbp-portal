import { InvoiceRow } from '../types'
import { TZ, parseTs } from './utils'
import { buildXlsx, excelDate, XlsxCell } from './xlsx'
import { orderLabel } from './brands'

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
      textCell(orderLabel(r.orderNumber, 'provitalia')),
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

/** Orderraderna som Excel-ark: riktiga datum och belopp, kolumnbredd och rubrikrad. */
export const XLSX_ORDER_HEADER = ['Ordernummer', 'Provitalia order-id', 'Paketnyckel', 'Paket', 'Orderdatum', 'Belopp inkl. moms (kr)', 'Varav moms (kr)', 'Valuta', 'Status', 'Fakturerad', 'Fakturareferens']

/**
 * Faktureringsunderlag som Excel-fil (.xlsx), två blad:
 *  1. Sammanfattning: antal och belopp per paket, totalt, och vad som är fakturerat respektive ofakturerat.
 *  2. Ordrar: en rad per order.
 * Inga personuppgifter. Datum är riktiga datum (inte text) och kolumnerna är så breda att inget visas som #####.
 */
export function buildInvoiceXlsx(rows: InvoiceRow[], month: string, now: Date = new Date()): Uint8Array {
  const kr = (c: number) => Math.round(c) / 100
  const today = new Intl.DateTimeFormat('sv-SE', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now)

  const by = new Map<string, { name: string; key: string; count: number; total: number; tax: number }>()
  const sum = { count: 0, total: 0, tax: 0, openCount: 0, openCents: 0, doneCount: 0, doneCents: 0 }
  for (const r of rows) {
    const g = by.get(r.packageKey) ?? { name: r.packageName, key: r.packageKey, count: 0, total: 0, tax: 0 }
    g.count++; g.total += r.totalCents; g.tax += r.taxCents
    by.set(r.packageKey, g)
    sum.count++; sum.total += r.totalCents; sum.tax += r.taxCents
    if (r.invoicedAt) { sum.doneCount++; sum.doneCents += r.totalCents } else { sum.openCount++; sum.openCents += r.totalCents }
  }
  const packages = [...by.values()].sort((a, b) => a.key.localeCompare(b.key, 'sv'))

  const summary: XlsxCell[][] = [
    [{ v: `Provitalia: fakturaunderlag ${monthLabel(month)}`, style: 'title' }],
    [{ v: 'Galenius Health AB. Underlaget innehåller inga personuppgifter. Avbrutna ordrar ingår inte.', style: 'muted' }],
    [{ v: `Skapat ${today}`, style: 'muted' }],
    [],
    ['Paket', 'Paketnyckel', 'Antal', 'Summa inkl. moms (kr)', 'Varav moms (kr)'].map(v => ({ v, style: 'header' as const })),
    ...packages.map(g => [g.name, g.key, { v: g.count, style: 'int' as const }, { v: kr(g.total), style: 'money' as const }, { v: kr(g.tax), style: 'money' as const }]),
    [{ v: 'Totalt', style: 'boldTop' }, { v: '', style: 'boldTop' }, { v: sum.count, style: 'boldIntTop' }, { v: kr(sum.total), style: 'boldMoney' }, { v: kr(sum.tax), style: 'boldMoney' }],
    [],
    [{ v: 'Varav ofakturerat', style: 'bold' }, '', { v: sum.openCount, style: 'int' }, { v: kr(sum.openCents), style: 'money' }],
    [{ v: 'Varav redan fakturerat', style: 'bold' }, '', { v: sum.doneCount, style: 'int' }, { v: kr(sum.doneCents), style: 'money' }],
  ]

  const orders: XlsxCell[][] = [
    XLSX_ORDER_HEADER.map(v => ({ v, style: 'header' as const })),
    ...rows.map(r => {
      const d = excelDate(ymd(r.createdAt))
      const inv = excelDate(ymd(r.invoicedAt))
      return [
        orderLabel(r.orderNumber, 'provitalia'),
        r.partnerOrderId,
        r.packageKey,
        r.packageName,
        d === null ? '' : { v: d, style: 'date' as const },
        { v: kr(r.totalCents), style: 'money' as const },
        { v: kr(r.taxCents), style: 'money' as const },
        r.currency,
        PARTNER_STATUS_LABEL[r.status] ?? r.status,
        inv === null ? '' : { v: inv, style: 'date' as const },
        r.invoiceRef ?? '',
      ]
    }),
  ]

  return buildXlsx([
    { name: 'Sammanfattning', widths: [34, 18, 9, 22, 18], rows: summary },
    { name: 'Ordrar', widths: [14, 24, 16, 30, 13, 22, 16, 9, 18, 13, 20], rows: orders, headerRow: true },
  ])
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

/** Laddar ner en binärfil i webbläsaren. */
export function downloadBytes(filename: string, bytes: Uint8Array, mime: string) {
  const url = URL.createObjectURL(new Blob([bytes as BlobPart], { type: mime }))
  const a = document.createElement('a')
  a.href = url
  a.download = filename
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

export const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
