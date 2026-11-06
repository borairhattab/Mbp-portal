// Test av periodlogik (omsättning/antal produkter per period). Kör: cd portal-frontend && TZ=America/Los_Angeles npx tsx ../tests/provitalia/test_period.ts
import { defaultPeriod, periodRange, salesSummary, orderDay, addDays, lastDayOfMonth, periodLabel, Period } from '../../portal-frontend/src/lib/period'
let n = 0, f = 0
const t = (name: string, got: any, want: any) => { n++; if (JSON.stringify(got) !== JSON.stringify(want)) { f++; console.log('FEL', name, '\n  fick   ', JSON.stringify(got), '\n  väntade', JSON.stringify(want)) } }
const O = (id: number, created: string, total: number, items: [string, number, number][], extra: any = {}) =>
  ({ id, created, total, totalRefunded: 0, status: 'fardighbehandlad', items: items.map(([name, quantity, subtotal], i) => ({ id: i, name, sku: '', quantity, price: subtotal / quantity, subtotal })), ...extra }) as any

t('svensk dag vid midnatt (23:30 UTC 31/10 = 1/11 svensk tid, UTC+1)', orderDay('2026-10-31T23:30:00+00:00'), '2026-11-01')
t('svensk dag sommar (22:30 UTC 30/6 = 1/7, UTC+2)', orderDay('2026-06-30T22:30:00+00:00'), '2026-07-01')
t('naiv sträng tolkas som svensk tid', orderDay('2026-11-06 23:59:59'), '2026-11-06')
t('skräp ger tom dag', orderDay('inte ett datum'), '')
t('addDays över månadsskifte', addDays('2026-03-01', -1), '2026-02-28')
t('addDays över årsskifte', addDays('2026-12-31', 1), '2027-01-01')
t('skottår', lastDayOfMonth('2028-02'), '2028-02-29')
t('inte skottår', lastDayOfMonth('2026-02'), '2026-02-28')

const today = '2026-11-06'
const base = defaultPeriod(today)
t('standard = innevarande månad', periodRange(base, today), { from: '2026-11-01', to: '2026-11-30' })
t('månad: förra månaden', periodRange({ ...base, month: '2026-10' }, today), { from: '2026-10-01', to: '2026-10-31' })
t('år', periodRange({ ...base, mode: 'year', year: 2025 }, today), { from: '2025-01-01', to: '2025-12-31' })
t('senaste 30 dagarna = 30 dagar inklusive idag', periodRange({ ...base, mode: 'last30' }, today), { from: '2026-10-08', to: '2026-11-06' })
t('allt', periodRange({ ...base, mode: 'all' }, today), { from: null, to: null })
t('anpassat', periodRange({ ...base, mode: 'custom', from: '2026-11-02', to: '2026-11-04' }, today), { from: '2026-11-02', to: '2026-11-04' })
t('anpassat omvänt byts', periodRange({ ...base, mode: 'custom', from: '2026-11-04', to: '2026-11-02' }, today), { from: '2026-11-02', to: '2026-11-04' })
t('anpassat med bara från', periodRange({ ...base, mode: 'custom', from: '2026-11-02', to: '' }, today), { from: '2026-11-02', to: null })
t('etikett månad', periodLabel(base, today), 'november 2026')
t('etikett år', periodLabel({ ...base, mode: 'year', year: 2026 }, today), '2026')

const orders = [
  O(1, '2026-10-31T23:30:00+00:00', 3990, [['NIPT Basic', 1, 3990]]),                           // 1 nov svensk tid
  O(2, '2026-11-02T10:00:00+01:00', 5990, [['NIPT PRO', 1, 5990]]),
  O(3, '2026-11-30T23:59:59+01:00', 4490, [['NIPT Standard', 1, 4490]]),                        // sista sekunden i november
  O(4, '2026-12-01T00:00:00+01:00', 3990, [['NIPT Basic', 1, 3990]]),                           // december
  O(5, '2025-11-10T12:00:00+01:00', 1000, [['Gammal', 1, 1000]]),                               // november FÖRRA året
  O(6, '2026-11-10T12:00:00+01:00', 999, [['Återbetald', 1, 999]], { status: 'aterbetald' }),
  O(7, '2026-11-12T12:00:00+01:00', 1290, [['Paket A', 2, 1290]], { totalRefunded: 290 }),      // 2 st, delåterbetalad
  O(8, '2026-11-15T12:00:00+01:00', 1000, [['Paket A', 1, 745], ['Paket B', 1, 355]]),          // 100 kr frakt/övrigt
]
const nov = salesSummary(orders, periodRange(base, today))
t('november: ordrar 1,2,3,7,8 (inte dec, inte fjolårets november, inte återbetald)', nov.orders, 5)
t('november: omsättning i öre = 3990+5990+4490+(1290-290)+1000', nov.revenueCents, (3990 + 5990 + 4490 + 1000 + 1000) * 100)
t('november: antal produkter = 1+1+1+2+2', nov.units, 7)
t('produkter sorterade på antal, sedan belopp (högst först)', nov.byProduct.map(p => [p.name, p.quantity]), [['Paket A', 3], ['NIPT PRO', 1], ['NIPT Standard', 1], ['NIPT Basic', 1], ['Paket B', 1]])
t('Paket A summeras över ordrar', nov.byProduct.find(p => p.name === 'Paket A'), { name: 'Paket A', quantity: 3, cents: (1290 + 745) * 100 })
t('övrigt = omsättning minus produktrader (delåterbetalning −290, frakt +0 ... )', nov.otherCents, nov.revenueCents - (3990 + 5990 + 4490 + 1290 + 745 + 355) * 100)
t('fjolårets november ingår INTE i november 2026 (årsfelet)', nov.byProduct.some(p => p.name === 'Gammal'), false)
const nov25 = salesSummary(orders, periodRange({ ...base, month: '2025-11' }, today))
t('november 2025 ger bara den gamla ordern', [nov25.orders, nov25.revenueCents], [1, 100000])
const all = salesSummary(orders, { from: null, to: null })
t('allt: 7 ordrar (alla utom återbetald)', all.orders, 7)
const cust = salesSummary(orders, periodRange({ ...base, mode: 'custom', from: '2026-11-02', to: '2026-11-02' }, today))
t('en enda dag (2 nov)', [cust.orders, cust.revenueCents], [1, 599000])
const empty = salesSummary(orders, { from: '2030-01-01', to: '2030-01-31' })
t('tom period ger nollor', [empty.orders, empty.revenueCents, empty.units, empty.byProduct.length, empty.otherCents], [0, 0, 0, 0, 0])
t('flyttal: tio gånger 0,10 kr blir exakt 1,00 kr', salesSummary(Array.from({ length: 10 }, (_, i) => O(100 + i, '2026-11-03T10:00:00+01:00', 0.1, [['X', 1, 0.1]])), { from: '2026-11-01', to: '2026-11-30' }).revenueCents, 100)
t('order utan items eller med trasigt datum kraschar inte', salesSummary([{ id: 1, created: 'x', total: 5, status: 'behandlas' } as any, { id: 2, created: '2026-11-03T10:00:00+01:00', total: 5, status: 'behandlas' } as any], { from: null, to: null }).orders, 1)
console.log(`${n - f}/${n} ok`)
