// Kör Google Ads-skriptet som portalen genererar mot låtsas-objekt (AdsApp, UrlFetchApp) och kontrollerar vad det skickar.
// Kör: cd portal-frontend && npx tsx ../tests/dashboard/test_adsscript.ts
import { adsScriptText } from '../../portal-frontend/src/lib/adsScript'
let n = 0, f = 0
const t = (name: string, got: any, want: any) => { n++; if (JSON.stringify(got) !== JSON.stringify(want)) { f++; console.log('FEL', name, '\n  fick   ', JSON.stringify(got), '\n  väntade', JSON.stringify(want)) } }

const KEY = 'mbpads_' + 'a'.repeat(40)
const src = adsScriptText('https://exempel.se/wp-json/mbp/v1/ads/ingest', KEY)
t('nyckel och adress är med', [src.includes(KEY), src.includes('https://exempel.se/wp-json/mbp/v1/ads/ingest')], [true, true])

function run(rowCount: number, status = 200, currency = 'SEK') {
  const calls: any[] = []; let queryText = ''; const logs: string[] = []
  const rows = Array.from({ length: rowCount }, (_, i) => ({
    campaign: { id: 1000 + i, name: 'Kampanj ' + i }, segments: { date: '2026-12-09' },
    metrics: { costMicros: '12345678', clicks: '5', impressions: '100', conversions: '1.5' },
  }))
  let idx = 0
  const AdsApp = {
    currentAccount: () => ({ getTimeZone: () => 'Europe/Stockholm', getCurrencyCode: () => currency }),
    search: (q: string) => { queryText = q; return { hasNext: () => idx < rows.length, next: () => rows[idx++] } },
  }
  const Utilities = { formatDate: (d: Date) => d.toISOString().slice(0, 10) }
  const UrlFetchApp = { fetch: (url: string, o: any) => { calls.push({ url, o }); return { getResponseCode: () => status, getContentText: () => status === 200 ? JSON.stringify({ saved: JSON.parse(o.payload).rows.length, rejected: 0 }) : 'fel' } } }
  const Logger = { log: (s: string) => logs.push(s) }
  const fn = new Function('AdsApp', 'Utilities', 'UrlFetchApp', 'Logger', src + '\nmain();')
  let err = ''
  try { fn(AdsApp, Utilities, UrlFetchApp, Logger) } catch (e: any) { err = e.message }
  return { calls, queryText, logs, err }
}

const a = run(3)
t('inga fel', a.err, '')
t('ett anrop med nyckeln i rubriken', [a.calls.length, a.calls[0].o.headers['X-MBP-Ads-Key'], a.calls[0].o.method], [1, KEY, 'post'])
const body = JSON.parse(a.calls[0].o.payload)
t('valuta och rader skickas', [body.currency, body.rows.length], ['SEK', 3])
t('radformat', body.rows[0], { date: '2026-12-09', campaignId: '1000', campaign: 'Kampanj 0', costMicros: 12345678, clicks: 5, impressions: 100, conversions: 1.5 })
t('frågan hämtar kostnad per kampanj och dag', [/FROM campaign/.test(a.queryText), /segments\.date BETWEEN/.test(a.queryText), /metrics\.cost_micros/.test(a.queryText)], [true, true, true])
t('logg', a.logs, ['Skickade 3 rader, 3 sparades.'])

const b = run(1200)
t('1200 rader delas i 3 anrop om högst 500', b.calls.map(c => JSON.parse(c.o.payload).rows.length), [500, 500, 200])
const c = run(2, 401)
t('fel från portalen gör att skriptet misslyckas synligt', c.err.startsWith('Portalen svarade 401'), true)
const d = run(0)
t('inga rader: inga anrop', [d.calls.length, d.err], [0, ''])

console.log(`${n - f}/${n} ok`); process.exit(f ? 1 : 0)
