// Test av intäktsberäkningar för översikten (exkl. moms, per månad och verksamhet).
// Kör: cd portal-frontend && TZ=America/Los_Angeles npx tsx ../tests/dashboard/test_revenue.ts
import { netCents } from '../../portal-frontend/src/lib/period'
import { monthlySeries, brandSales, chartEndMonth, niceMax, shiftMonthKey } from '../../portal-frontend/src/lib/revenue'
let n = 0, f = 0
const t = (name: string, got: any, want: any) => { n++; if (JSON.stringify(got) !== JSON.stringify(want)) { f++; console.log('FEL', name, '\n  fick   ', JSON.stringify(got), '\n  väntade', JSON.stringify(want)) } }
const O = (id: number, created: string, total: number, extra: any = {}) =>
  ({ id, created, total, totalTax: 0, totalRefunded: 0, status: 'fardighbehandlad', brand: 'niptonline', items: [], ...extra }) as any

t('momsfri order: total', netCents(O(1, '2026-12-01T10:00:00+01:00', 4290)), 429000)
t('moms dras av: 1250 inkl 250 moms = 1000', netCents(O(1, '2026-12-01T10:00:00+01:00', 1250, { totalTax: 250 })), 100000)
t('delåterbetalning, momsfri: 1290-290', netCents(O(1, '2026-12-01T10:00:00+01:00', 1290, { totalRefunded: 290 })), 100000)
t('delåterbetalning med moms dras proportionellt: 1250 (250 moms), 625 återbetalt = hälften av 1000', netCents(O(1, '2026-12-01T10:00:00+01:00', 1250, { totalTax: 250, totalRefunded: 625 })), 50000)
t('helt återbetald via belopp blir 0', netCents(O(1, '2026-12-01T10:00:00+01:00', 1000, { totalRefunded: 1000 })), 0)
t('saknad moms (undefined) räknas som 0', netCents({ total: 500, totalRefunded: 0 } as any), 50000)

const orders = [
  O(1, '2026-12-05T10:00:00+01:00', 4290, { brand: 'niptonline' }),
  O(2, '2026-12-06T10:00:00+01:00', 1000, { brand: 'provitalia' }),
  O(3, '2026-12-07T10:00:00+01:00', 500, { brand: 'minablodprover', totalTax: 100 }),
  O(4, '2026-11-30T23:30:00+01:00', 4790, { brand: 'niptonline' }),
  O(5, '2026-11-10T10:00:00+01:00', 999, { brand: 'niptonline', status: 'aterbetald' }),
  O(6, '2026-11-11T10:00:00+01:00', 999, { brand: 'niptonline', status: 'avbruten' }),
  O(7, '2025-12-15T10:00:00+01:00', 777, { brand: 'minablodprover' }),   // exakt ett år före: utanför 12 månader
  O(8, '2026-01-02T10:00:00+01:00', 300, { brand: undefined }),            // omärkt = minablodprover
]
const s = monthlySeries(orders, '2026-12', 12)
t('12 månader, äldst först', [s[0].month, s[11].month, s.length], ['2026-01', '2026-12', 12])
t('december: per verksamhet', s[11].byBrand, { minablodprover: 40000, niptonline: 429000, provitalia: 100000 })
t('december: total', s[11].total, 569000)
t('november: bara order 4 (återbetald/avbruten räknas inte)', s[10].total, 479000)
t('omärkt order hamnar på minablodprover i januari', s[0].byBrand.minablodprover, 30000)
t('order äldre än 12 månader ignoreras', s.reduce((a, p) => a + p.total, 0), 569000 + 479000 + 30000)
t('månadsskifte i svensk tid: 23:30 den 30 nov är november', s[10].byBrand.niptonline, 479000)
t('tom månad ger nollor', s[5].total, 0)
t('shiftMonthKey över årsskifte bakåt', shiftMonthKey('2026-01', -1), '2025-12')
t('shiftMonthKey över årsskifte framåt', shiftMonthKey('2026-12', 1), '2027-01')

const bs = brandSales(orders, { from: '2026-12-01', to: '2026-12-31' })
t('verksamhetskort december', [bs.niptonline, bs.provitalia, bs.minablodprover], [{ cents: 429000, orders: 1 }, { cents: 100000, orders: 1 }, { cents: 40000, orders: 1 }])
t('hela tiden räknar alla giltiga', brandSales(orders, { from: null, to: null }).niptonline.orders, 2)

t('slutmånad: period i framtiden kapas till idag', chartEndMonth({ from: '2026-01-01', to: '2026-12-31' }, '2026-06-10'), '2026-06')
t('slutmånad: förra månaden', chartEndMonth({ from: '2026-10-01', to: '2026-10-31' }, '2026-12-10'), '2026-10')
t('slutmånad: hela tiden = idag', chartEndMonth({ from: null, to: null }, '2026-12-10'), '2026-12')
t('niceMax 0', niceMax(0), 1)
t('niceMax 569000', niceMax(5690), 10000)
t('niceMax 43000', niceMax(43000), 50000)
t('niceMax 21000', niceMax(21000), 25000)
t('niceMax 1900', niceMax(1900), 2000)
console.log(`${n - f}/${n} ok`)
if (f) process.exit(1)
