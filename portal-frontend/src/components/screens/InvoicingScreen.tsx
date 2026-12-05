import { useEffect, useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { Icon } from '../ui/Icon'
import { Modal } from '../ui/Modal'
import { InvoiceRow, InvoicingData } from '../../types'
import { invoicingApi } from '../../lib/api'
import { fmtDate } from '../../lib/utils'
import { orderLabel } from '../../lib/brands'
import { buildInvoiceCsv, buildInvoiceXlsx, currentMonth, downloadBytes, downloadText, krCents, XLSX_MIME, monthLabel, PARTNER_STATUS_LABEL, shiftMonth } from '../../lib/invoicing'

interface Props {
  flash: (msg: string) => void
  onOpenOrder: (id: number) => void
}

type Filter = 'open' | 'all' | 'invoiced'
const FILTER_LABEL: Record<Filter, string> = { open: 'Ej fakturerade', all: 'Alla', invoiced: 'Fakturerade' }

export function InvoicingScreen({ flash, onOpenOrder }: Props) {
  const qc = useQueryClient()
  const [month, setMonth] = useState(currentMonth())
  const [filter, setFilter] = useState<Filter>('open')
  const [selected, setSelected] = useState<Set<number>>(new Set())
  const [markOpen, setMarkOpen] = useState(false)
  const [undoOpen, setUndoOpen] = useState(false)
  const [reference, setReference] = useState('')
  const [busy, setBusy] = useState(false)

  const { data, isLoading, error } = useQuery<InvoicingData>({
    queryKey: ['pv-invoicing', month],
    queryFn: () => invoicingApi.month(month),
  })

  useEffect(() => { setSelected(new Set()) }, [month, filter])

  const rows = useMemo(() => {
    const all = data?.rows ?? []
    return filter === 'open' ? all.filter(r => !r.invoicedAt) : filter === 'invoiced' ? all.filter(r => !!r.invoicedAt) : all
  }, [data, filter])

  const selRows = rows.filter(r => selected.has(r.orderId))
  const selOpen = selRows.filter(r => !r.invoicedAt)
  const selDone = selRows.filter(r => !!r.invoicedAt)
  const sum = (rs: InvoiceRow[]) => rs.reduce((s, r) => s + r.totalCents, 0)
  const allChecked = rows.length > 0 && rows.every(r => selected.has(r.orderId))

  const toggle = (id: number) => setSelected(prev => { const n = new Set(prev); if (n.has(id)) n.delete(id); else n.add(id); return n })
  const toggleAll = () => setSelected(allChecked ? new Set() : new Set(rows.map(r => r.orderId)))

  const run = async (invoiced: boolean, ids: number[]) => {
    setBusy(true)
    try {
      const res = await invoicingApi.mark(ids, invoiced, invoiced ? reference.trim() : '')
      flash(invoiced
        ? `${res.changed} ${res.changed === 1 ? 'order markerad' : 'ordrar markerade'} som fakturerade${res.skipped ? `, ${res.skipped} hoppades över` : ''}.`
        : `Markeringen togs bort på ${res.changed} ${res.changed === 1 ? 'order' : 'ordrar'}.`)
      setMarkOpen(false); setUndoOpen(false); setReference(''); setSelected(new Set())
      await qc.invalidateQueries({ queryKey: ['pv-invoicing'] })
      qc.invalidateQueries({ queryKey: ['orders'] })
    } catch (e: any) {
      flash(e.message || 'Något gick fel.')
    } finally { setBusy(false) }
  }

  const csv = () => {
    if (!rows.length) return
    const suffix = filter === 'open' ? '-ej-fakturerade' : filter === 'invoiced' ? '-fakturerade' : ''
    downloadText(`provitalia-fakturaunderlag-${month}${suffix}.csv`, buildInvoiceCsv(rows))
  }
  const excel = () => {
    if (!rows.length) return
    const suffix = filter === 'open' ? '-ej-fakturerade' : filter === 'invoiced' ? '-fakturerade' : ''
    downloadBytes(`provitalia-fakturaunderlag-${month}${suffix}.xlsx`, buildInvoiceXlsx(rows, month), XLSX_MIME)
  }

  const t = data?.totals
  const earlier = data?.earlierOpen
  const isNow = month === currentMonth()

  return (
    <div style={{ animation: 'fadeUp .35s ease' }}>
      <div style={{ marginBottom: 20 }}>
        <h1 style={{ marginBottom: 4 }}>Fakturering</h1>
        <p style={{ fontSize: 13.5, color: 'var(--ink-soft)' }}>
          Underlag för fakturering av Provitalia. Provitalia betalar inte vid beställning utan faktureras per paket i efterhand.
          Underlaget innehåller inga personuppgifter, och avbrutna ordrar ingår inte.
        </p>
      </div>

      {/* Månadsval */}
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 18, flexWrap: 'wrap' }}>
        <Button variant="secondary" size="sm" icon="chevLeft" aria-label="Föregående månad" onClick={() => setMonth(shiftMonth(month, -1))} />
        <div style={{ minWidth: 160, textAlign: 'center', fontSize: 17, fontWeight: 700, textTransform: 'capitalize' }}>{monthLabel(month)}</div>
        <Button variant="secondary" size="sm" icon="chevRight" aria-label="Nästa månad" onClick={() => setMonth(shiftMonth(month, 1))} />
        {!isNow && <Button variant="ghost" size="sm" onClick={() => setMonth(currentMonth())}>Denna månad</Button>}
      </div>

      {isLoading && <p style={{ color: 'var(--ink-soft)' }}>Laddar…</p>}
      {error && <Card><p style={{ color: 'var(--danger)' }}>Kunde inte hämta underlaget.</p></Card>}

      {earlier && earlier.count > 0 && earlier.oldestMonth && (
        <div role="status" style={{
          display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap',
          background: 'var(--amber-bg)', color: 'var(--amber-fg)', borderRadius: 12, padding: '12px 16px', marginBottom: 18, fontSize: 13.5,
        }}>
          <Icon name="alert" size={18} />
          <span style={{ flex: 1, minWidth: 220 }}>
            <b>{earlier.count} {earlier.count === 1 ? 'order' : 'ordrar'} från tidigare månader är inte fakturerade</b> ({krCents(earlier.totalCents)}). Äldsta är från {monthLabel(earlier.oldestMonth)}.
          </span>
          <Button variant="secondary" size="sm" onClick={() => setMonth(earlier.oldestMonth!)}>Visa {monthLabel(earlier.oldestMonth)}</Button>
        </div>
      )}

      {data && t && (
        <>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(170px, 1fr))', gap: 14, marginBottom: 22 }}>
            <Stat label="Ordrar" value={String(t.count)} sub={data.cancelled ? `${data.cancelled} avbrutna ingår inte` : ' '} />
            <Stat label="Totalt" value={krCents(t.totalCents)} sub=" " />
            <Stat label="Ej fakturerat" value={krCents(t.openCents)} sub={`${t.openCount} ${t.openCount === 1 ? 'order' : 'ordrar'}`} tone={t.openCount > 0 ? 'amber' : undefined} />
            <Stat label="Fakturerat" value={krCents(t.invoicedCents)} sub={`${t.invoicedCount} ${t.invoicedCount === 1 ? 'order' : 'ordrar'}`} tone={t.invoicedCount > 0 && t.openCount === 0 ? 'green' : undefined} />
          </div>

          <Card padding={0} style={{ marginBottom: 22, overflow: 'hidden' }}>
            <div style={{ padding: '16px 20px', fontWeight: 700, fontSize: 15, borderBottom: '1px solid var(--line)' }}>Per paket</div>
            {data.byPackage.length === 0 ? (
              <p style={{ padding: '20px', color: 'var(--ink-soft)', fontSize: 14 }}>Inga ordrar i {monthLabel(month)}.</p>
            ) : (
              <div style={{ overflowX: 'auto' }}>
                <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: 14 }}>
                  <thead>
                    <tr style={{ borderBottom: '1px solid var(--line)' }}>
                      {['Paket', 'Ordrar', 'Belopp', 'Ej fakturerat', 'Fakturerat'].map((h, i) => <Th key={h} right={i > 0}>{h}</Th>)}
                    </tr>
                  </thead>
                  <tbody>
                    {data.byPackage.map(p => (
                      <tr key={p.packageKey} style={{ borderBottom: '1px solid var(--line)' }}>
                        <Td><div style={{ fontWeight: 600 }}>{p.packageName || p.packageKey}</div><div className="mono" style={{ fontSize: 12, color: 'var(--ink-faint)' }}>{p.packageKey}</div></Td>
                        <Td right>{p.count}</Td>
                        <Td right>{krCents(p.totalCents)}</Td>
                        <Td right>{p.openCount > 0 ? <>{krCents(p.openCents)} <span style={{ color: 'var(--ink-faint)' }}>({p.openCount})</span></> : <span style={{ color: 'var(--ink-faint)' }}>–</span>}</Td>
                        <Td right>{p.invoicedCount > 0 ? <>{krCents(p.invoicedCents)} <span style={{ color: 'var(--ink-faint)' }}>({p.invoicedCount})</span></> : <span style={{ color: 'var(--ink-faint)' }}>–</span>}</Td>
                      </tr>
                    ))}
                    <tr style={{ background: 'var(--bg)' }}>
                      <Td><b>Summa</b></Td><Td right><b>{t.count}</b></Td><Td right><b>{krCents(t.totalCents)}</b></Td>
                      <Td right><b>{krCents(t.openCents)}</b></Td><Td right><b>{krCents(t.invoicedCents)}</b></Td>
                    </tr>
                  </tbody>
                </table>
              </div>
            )}
          </Card>

          {/* Ordrar */}
          <Card padding={0} style={{ overflow: 'hidden' }}>
            <div style={{ padding: '14px 20px', display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', borderBottom: '1px solid var(--line)' }}>
              <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', flex: 1 }}>
                {(['open', 'all', 'invoiced'] as Filter[]).map(f => {
                  const n = f === 'open' ? t.openCount : f === 'invoiced' ? t.invoicedCount : t.count
                  const on = filter === f
                  return (
                    <button key={f} type="button" onClick={() => setFilter(f)} aria-pressed={on} style={{
                      border: '1.5px solid ' + (on ? 'var(--teal)' : 'var(--line)'), background: on ? 'var(--teal-50)' : 'var(--surface)',
                      color: on ? 'var(--teal-700)' : 'var(--ink-soft)', borderRadius: 999, padding: '6px 14px', fontSize: 13, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit',
                    }}>{FILTER_LABEL[f]} <span style={{ opacity: .7 }}>{n}</span></button>
                  )
                })}
              </div>
              <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                <Button variant="primary" size="sm" icon="download" onClick={excel} disabled={rows.length === 0}>Ladda ner Excel</Button>
                <Button variant="secondary" size="sm" icon="download" onClick={csv} disabled={rows.length === 0}>CSV</Button>
              </div>
            </div>

            {selected.size > 0 && (
              <div style={{ padding: '10px 20px', display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', background: 'var(--teal-50)', borderBottom: '1px solid var(--line)', fontSize: 13.5 }}>
                <b>{selected.size} markerade</b>
                <span style={{ color: 'var(--ink-soft)' }}>{krCents(sum(selRows))}</span>
                <span style={{ flex: 1 }} />
                {selOpen.length > 0 && <Button size="sm" variant="primary" onClick={() => setMarkOpen(true)}>Markera {selOpen.length} som fakturerade</Button>}
                {selDone.length > 0 && <Button size="sm" variant="secondary" onClick={() => setUndoOpen(true)}>Ångra markering ({selDone.length})</Button>}
                <Button size="sm" variant="ghost" onClick={() => setSelected(new Set())}>Avmarkera</Button>
              </div>
            )}

            {rows.length === 0 ? (
              <p style={{ padding: 20, color: 'var(--ink-soft)', fontSize: 14 }}>
                {data.rows.length === 0 ? `Inga ordrar i ${monthLabel(month)}.` : filter === 'open' ? 'Allt i den här månaden är fakturerat.' : 'Inga ordrar att visa.'}
              </p>
            ) : (
              <div style={{ overflowX: 'auto' }}>
                <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: 14 }}>
                  <thead>
                    <tr style={{ borderBottom: '1px solid var(--line)' }}>
                      <th style={{ width: 36, padding: '12px 0 12px 20px' }}>
                        <input type="checkbox" aria-label="Markera alla" checked={allChecked} onChange={toggleAll} />
                      </th>
                      {['Order', 'Provitalia order-id', 'Paket', 'Datum', 'Status'].map(h => <Th key={h}>{h}</Th>)}
                      <Th right>Belopp</Th>
                      <Th>Fakturerad</Th>
                    </tr>
                  </thead>
                  <tbody>
                    {rows.map(r => (
                      <tr key={r.orderId} style={{ borderBottom: '1px solid var(--line)', background: selected.has(r.orderId) ? 'var(--teal-50)' : undefined }}>
                        <td style={{ padding: '10px 0 10px 20px' }}>
                          <input type="checkbox" aria-label={`Markera order ${orderLabel(r.orderNumber, 'provitalia')}`} checked={selected.has(r.orderId)} onChange={() => toggle(r.orderId)} />
                        </td>
                        <Td><button type="button" onClick={() => onOpenOrder(r.orderId)} style={{ background: 'none', border: 'none', color: 'var(--teal-700)', fontWeight: 700, cursor: 'pointer', padding: 0, fontFamily: 'inherit', fontSize: 14 }}>{orderLabel(r.orderNumber, 'provitalia')}</button></Td>
                        <Td><span className="mono" style={{ fontSize: 12.5 }}>{r.partnerOrderId}</span></Td>
                        <Td>{r.packageName || r.packageKey}</Td>
                        <Td>{r.createdAt ? fmtDate(r.createdAt) : ''}</Td>
                        <Td>{PARTNER_STATUS_LABEL[r.status] ?? r.status}</Td>
                        <Td right>{krCents(r.totalCents)}</Td>
                        <Td>{r.invoicedAt
                          ? <span title={r.invoicedBy ? `Av ${r.invoicedBy}` : undefined} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, color: 'var(--green-fg)', fontWeight: 600 }}>
                              <Icon name="check" size={15} />{fmtDate(r.invoicedAt)}{r.invoiceRef ? <span style={{ color: 'var(--ink-soft)', fontWeight: 500 }}>· {r.invoiceRef}</span> : null}
                            </span>
                          : <span style={{ color: 'var(--ink-faint)' }}>–</span>}</Td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Card>
        </>
      )}

      <Modal
        open={markOpen}
        onClose={() => !busy && setMarkOpen(false)}
        title={`Markera ${selOpen.length} ${selOpen.length === 1 ? 'order' : 'ordrar'} som fakturerade`}
        footer={<>
          <Button variant="secondary" onClick={() => setMarkOpen(false)} disabled={busy}>Avbryt</Button>
          <Button variant="primary" onClick={() => run(true, selOpen.map(r => r.orderId))} loading={busy}>Markera som fakturerade</Button>
        </>}
      >
        <p style={{ marginBottom: 14, fontSize: 14 }}>
          {selOpen.length} {selOpen.length === 1 ? 'order' : 'ordrar'} på totalt <b>{krCents(sum(selOpen))}</b> markeras som fakturerade. Det ändrar inte orderns status i WooCommerce och går att ångra.
        </p>
        <label style={{ display: 'block', fontSize: 13, fontWeight: 600, marginBottom: 6 }}>Fakturareferens (valfritt)</label>
        <input value={reference} maxLength={60} onChange={e => setReference(e.target.value)} placeholder="t.ex. fakturanummer"
          style={{ width: '100%', padding: '10px 12px', border: '1.5px solid var(--line)', borderRadius: 10, fontSize: 14, fontFamily: 'inherit' }} />
      </Modal>

      <Modal
        open={undoOpen}
        onClose={() => !busy && setUndoOpen(false)}
        title={`Ångra markering på ${selDone.length} ${selDone.length === 1 ? 'order' : 'ordrar'}`}
        footer={<>
          <Button variant="secondary" onClick={() => setUndoOpen(false)} disabled={busy}>Avbryt</Button>
          <Button variant="primary" onClick={() => run(false, selDone.map(r => r.orderId))} loading={busy}>Ta bort markeringen</Button>
        </>}
      >
        <p style={{ fontSize: 14 }}>{selDone.length} {selDone.length === 1 ? 'order' : 'ordrar'} räknas då som ej fakturerade igen.</p>
      </Modal>
    </div>
  )
}

function Stat({ label, value, sub, tone }: { label: string; value: string; sub?: string; tone?: 'amber' | 'green' }) {
  const color = tone === 'amber' ? 'var(--amber-fg)' : tone === 'green' ? 'var(--green-fg)' : 'var(--ink)'
  return (
    <Card padding={18}>
      <div style={{ fontSize: 12.5, color: 'var(--ink-soft)', fontWeight: 600, marginBottom: 6 }}>{label}</div>
      <div style={{ fontSize: 24, fontWeight: 700, color, letterSpacing: '-.01em' }}>{value}</div>
      <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 4, minHeight: 18 }}>{sub}</div>
    </Card>
  )
}

const Th = ({ children, right }: { children: React.ReactNode; right?: boolean }) => (
  <th style={{ textAlign: right ? 'right' : 'left', padding: '12px 16px', fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)', whiteSpace: 'nowrap' }}>{children}</th>
)
const Td = ({ children, right }: { children: React.ReactNode; right?: boolean }) => (
  <td style={{ textAlign: right ? 'right' : 'left', padding: '11px 16px', whiteSpace: right ? 'nowrap' : undefined, fontVariantNumeric: right ? 'tabular-nums' : undefined }}>{children}</td>
)
