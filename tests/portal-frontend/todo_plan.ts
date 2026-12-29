/* Test av "Att göra nu"-planen (portal-frontend/src/lib/todoPlan.ts). Körs lokalt, ingen server behövs:
 *   cd portal-frontend && npx esbuild ../tests/portal-frontend/todo_plan.ts --bundle --platform=node --format=cjs --outfile=/tmp/todo_plan.cjs && node /tmp/todo_plan.cjs
 * Alla värden är påhittade. Exit-kod 1 vid fel. */
import { todoPlan, TodoInput } from '../../portal-frontend/src/lib/todoPlan'
const base: TodoInput = { kitId: '123', paid: true, remissAt: null, lpAt: null, status: 'behandlas', clinicOrder: false, hdSubmitted: false, samplingSubmitted: false, drAt: null, resultDelivered: false }
const t = (n: string, i: Partial<TodoInput>, step: string, remiss: string | null) => {
  const r = todoPlan({ ...base, ...i }); const ok = r.step === step && r.remiss === remiss
  console.log((ok ? '  ok   ' : '  FAIL ') + n + (ok ? '' : `  fick ${r.step}/${r.remiss}`)); if (!ok) process.exitCode = 1
}
const clinic = { clinicOrder: true, hdSubmitted: true, samplingSubmitted: true }
t('order 3949 (klinik, provtagning klar, remiss ej markerad): Dr.Portal + remiss', clinic, 'dr', 'both')
t('klinikorder, remissen klar: Dr.Portal', { ...clinic, remissAt: 'x', lpAt: 'x' }, 'dr', null)
t('klinikorder visar aldrig "Provkit klart att skickas"', { ...clinic, remissAt: 'x', lpAt: 'x', drAt: 'x' }, 'res', null)
t('klinikorder före provtagning: väntar', { clinicOrder: true, remissAt: 'x', lpAt: 'x' }, 'wait', null)
t('klinikorder, bara Giddir klar: LabPortalen återstår', { ...clinic, remissAt: 'x' }, 'dr', 'lp')
t('klinikorder, bara LabPortalen klar: Giddir återstår', { ...clinic, lpAt: 'x' }, 'dr', 'giddir')
t('klinikorder utan Provkit-ID: kit först', { ...clinic, kitId: null }, 'kit', null)
t('hemkit, behandlas, remiss saknas: remissen spärrar som förut', {}, 'remiss', 'both')
t('hemkit, behandlas, remiss klar: Provkit skickat', { remissAt: 'x', lpAt: 'x' }, 'kitsent', null)
t('hemkit, bara Giddir klar: remissen spärrar (LabPortalen)', { remissAt: 'x' }, 'remiss', 'lp')
t('hemkit gått vidare (färdigbehandlad), remiss saknas, prov lämnat: Dr.Portal + remiss', { status: 'fardighbehandlad', hdSubmitted: true, samplingSubmitted: true }, 'dr', 'both')
t('hemkit färdigbehandlad, väntar på patient', { status: 'fardighbehandlad', remissAt: 'x', lpAt: 'x' }, 'wait', null)
t('hemkit utan Provkit-ID: kit först', { kitId: '' }, 'kit', null)
t('obetald utan Provkit-ID går vidare', { kitId: null, paid: false, remissAt: 'x', lpAt: 'x' }, 'kitsent', null)
t('Dr.Portal klar: provsvar', { status: 'fardighbehandlad', remissAt: 'x', lpAt: 'x', hdSubmitted: true, samplingSubmitted: true, drAt: 'x' }, 'res', null)
t('provsvar levererat: val', { status: 'fardighbehandlad', remissAt: 'x', lpAt: 'x', hdSubmitted: true, samplingSubmitted: true, drAt: 'x', resultDelivered: true }, 'choices', null)
