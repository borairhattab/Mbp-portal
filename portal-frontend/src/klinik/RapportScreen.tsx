import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { clinicApi, fmtWhen } from './api'
import { buildReportXlsx, COUNTRY_LABEL, fmtKr, REPORT_NOTE_EXCLUDED, reportFileName } from '../lib/clinicReport'
import { currentMonth, downloadBytes, monthLabel, shiftMonth, XLSX_MIME } from '../lib/invoicing'

/**
 * Månadsrapport: kliniken ser och hämtar sina genomförda provtagningar per månad, med land och ersättning enligt Bilaga A
 * (SEK exkl. moms). Servern ger bara den egna klinikens rader. Inga personuppgifter i rapporten.
 */
export function RapportScreen() {
  const [month, setMonth] = useState(() => shiftMonth(currentMonth(), -1))
  const { data, isLoading, error } = useQuery({ queryKey: ['rapport', month], queryFn: () => clinicApi.report(month) })

  const download = () => { if (data) downloadBytes(reportFileName(data.clinic, month), buildReportXlsx(data), XLSX_MIME) }
  const print = () => {
    const el = document.getElementById('rapport-print')
    el?.classList.add('kl-printing')
    window.print()
    setTimeout(() => el?.classList.remove('kl-printing'), 500)
  }

  return (
    <>
      <div className="kl-noprint">
        <h1 className="kl-h1">Månadsrapport</h1>
        <div style={{ color: 'var(--ink-soft)', marginTop: 4 }}>Genomförda provtagningar per månad och ersättning enligt avtalet. Underlag för fakturan.</div>
      </div>
      <div className="kl-noprint" style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
        <button className="kl-sec" onClick={() => setMonth(shiftMonth(month, -1))} aria-label="Föregående månad">‹</button>
        <strong style={{ minWidth: 150, textAlign: 'center', textTransform: 'capitalize' }}>{monthLabel(month)}</strong>
        <button className="kl-sec" onClick={() => setMonth(shiftMonth(month, 1))} disabled={month >= currentMonth()} aria-label="Nästa månad">›</button>
        <span style={{ flex: 1 }} />
        <button className="kl-sec" onClick={print} disabled={!data}>Skriv ut / spara som PDF</button>
        <button className="kl-sec" onClick={download} disabled={!data || data.count === 0}>Ladda ner Excel</button>
      </div>

      <section className="kl-card" id="rapport-print" aria-label={`Månadsrapport ${monthLabel(month)}`}>
        <div className="kl-pad">
          {isLoading && <div className="kl-empty">Räknar…</div>}
          {error && <div className="kl-empty" role="alert">Kunde inte hämta rapporten. {(error as Error).message}</div>}
          {data && (<>
            <h2 style={{ fontSize: 17 }}>{data.clinic}: {monthLabel(month)}</h2>
            <table style={{ width: '100%', borderCollapse: 'collapse', marginTop: 12, fontSize: 14.5 }}>
              <thead>
                <tr style={{ textAlign: 'left', color: 'var(--ink-soft)', fontSize: 12.5 }}>
                  <th style={{ padding: '6px 0' }}>Patientens land</th><th style={{ textAlign: 'right' }}>Antal</th><th style={{ textAlign: 'right' }}>Pris</th><th style={{ textAlign: 'right' }}>Belopp</th>
                </tr>
              </thead>
              <tbody>
                {data.byCountry.map(c => (
                  <tr key={c.country} style={{ borderTop: '1px solid var(--line)' }}>
                    <td style={{ padding: '9px 0' }}>{COUNTRY_LABEL[c.country]}</td>
                    <td className="mono" style={{ textAlign: 'right' }}>{c.count}</td>
                    <td className="mono" style={{ textAlign: 'right' }}>{fmtKr(c.rate)}</td>
                    <td className="mono" style={{ textAlign: 'right' }}>{fmtKr(c.amount)}</td>
                  </tr>
                ))}
                <tr style={{ borderTop: '2px solid var(--ink)', fontWeight: 700 }}>
                  <td style={{ padding: '9px 0' }}>Totalt</td>
                  <td className="mono" style={{ textAlign: 'right' }}>{data.count}</td><td />
                  <td className="mono" style={{ textAlign: 'right' }}>{fmtKr(data.total)}</td>
                </tr>
              </tbody>
            </table>
            <div className="kl-sub" style={{ display: 'block', marginTop: 10 }}>Belopp i svenska kronor exkl. moms enligt Bilaga A. {REPORT_NOTE_EXCLUDED} Ångrade registreringar ingår inte.</div>

            <h3 style={{ fontSize: 14, margin: '20px 0 6px' }}>Provtagningar</h3>
            {data.rows.length === 0 && <div className="kl-sub" style={{ display: 'block' }}>Inga provtagningar registrerade den här månaden.</div>}
            {data.rows.map(r => (
              <div key={r.kitId + r.sampledAt} style={{ display: 'flex', justifyContent: 'space-between', gap: 12, padding: '9px 0', borderTop: '1px solid var(--line)', fontSize: 14 }}>
                <span><b className="mono">{r.orderNumber || '–'}</b> <span style={{ color: 'var(--ink-soft)' }}>· {fmtWhen(r.sampledAt)} · <span className="mono">{r.kitId}</span> · {COUNTRY_LABEL[r.country]}</span></span>
                <span className="mono">{fmtKr(r.amount)}</span>
              </div>
            ))}
          </>)}
        </div>
      </section>
    </>
  )
}
