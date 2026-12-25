import { useEffect, useState } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { Icon } from '../ui/Icon'
import { Modal } from '../ui/Modal'
import {
  PortalUser, Deviation, DeviationStatus, DeviationSeverity, DeviationLexMaria,
  SEVERITY_LABELS, Order,
} from '../../types'
import { deviationsApi, ordersApi } from '../../lib/api'
import { fmtDateTime, fmtDate } from '../../lib/utils'
import { orderNo } from '../../lib/brands'
import { BUSINESSES, businessLabel, orderBusiness, type BusinessKey } from '../../lib/businesses'

interface Props {
  currentUser: PortalUser
  flash: (msg: string) => void
  onOpenOrder: (orderId: number) => void
}

export function DeviationsScreen({ currentUser, flash, onOpenOrder }: Props) {
  const [reportOpen, setReportOpen] = useState(false)
  const [tab, setTab]               = useState<DeviationStatus>('open')
  const [detailId, setDetailId]     = useState<number | null>(null)
  const isAgare = currentUser.role === 'agare'

  return (
    <div style={{ animation: 'fadeUp .35s ease' }}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 24, flexWrap: 'wrap', gap: 12 }}>
        <div>
          <h1 style={{ marginBottom: 4 }}>Avvikelser</h1>
          <p style={{ fontSize: 13.5, color: 'var(--ink-soft)' }}>
            Rapportera händelser i vår hantering — inte kända medicinska risker vid provtagning.
          </p>
        </div>
        <Button variant="primary" icon="plus" onClick={() => setReportOpen(true)}>Ny avvikelse</Button>
      </div>

      {isAgare ? (
        <DeviationList tab={tab} setTab={setTab} onOpen={setDetailId} onOpenOrder={onOpenOrder} />
      ) : (
        <Card>
          <p style={{ fontSize: 14, color: 'var(--ink-soft)', lineHeight: 1.6 }}>
            Här rapporterar du avvikelser — t.ex. fel prov skickat till fel patient, felaktig eller missad uppgift
            i en beställning, tekniskt fel som gett fel information till patient, förväxling av patienter eller
            brister i journalföring. Rapporten går direkt till ägaren och du ser den inte igen efter inskick.
          </p>
        </Card>
      )}

      <ReportModal open={reportOpen} onClose={() => setReportOpen(false)} flash={flash} />
      {detailId != null && (
        <DetailModal id={detailId} onClose={() => setDetailId(null)} flash={flash} onOpenOrder={onOpenOrder} />
      )}
    </div>
  )
}

/* ===== Ohanterade/Hanterade-lista (agare) ===== */

const SEVERITY_CHIP: Record<DeviationSeverity, { bg: string; fg: string }> = {
  none:      { bg: 'var(--slate-bg)', fg: 'var(--slate-fg)' },
  lindrig:   { bg: 'var(--teal-50)',  fg: 'var(--teal-700)' },
  mattlig:   { bg: 'var(--amber-bg)', fg: 'var(--amber-fg)' },
  allvarlig: { bg: 'var(--danger-bg)', fg: 'var(--danger)' },
}

function DeviationList({ tab, setTab, onOpen, onOpenOrder }: {
  tab: DeviationStatus
  setTab: (t: DeviationStatus) => void
  onOpen: (id: number) => void
  onOpenOrder: (orderId: number) => void
}) {
  const [biz, setBiz] = useState('')
  const { data: rows = [], isLoading } = useQuery<Deviation[]>({
    queryKey: ['deviations', tab, biz],
    queryFn: () => deviationsApi.list(tab, biz),
  })

  return (
    <div>
      <div style={{ display: 'flex', gap: 6, marginBottom: 20 }}>
        {([
          { key: 'open' as DeviationStatus,    label: 'Ohanterade' },
          { key: 'handled' as DeviationStatus, label: 'Hanterade' },
        ]).map(t => (
          <button key={t.key} onClick={() => setTab(t.key)} style={{
            padding: '6px 14px', borderRadius: 999, border: '1.5px solid',
            borderColor: tab === t.key ? 'var(--teal)' : 'var(--line)',
            background: tab === t.key ? 'var(--teal-50)' : 'transparent',
            color: tab === t.key ? 'var(--teal-700)' : 'var(--ink-soft)',
            fontSize: 13, fontWeight: 600, cursor: 'pointer',
          }}>
            {t.label}
          </button>
        ))}
        <select
          value={biz} onChange={e => setBiz(e.target.value)} aria-label="Filtrera på verksamhet"
          style={{ marginLeft: 'auto', height: 34, padding: '0 10px', fontSize: 13, fontWeight: 600, borderRadius: 999, border: '1.5px solid var(--line)', background: 'transparent', color: 'var(--ink-soft)' }}
        >
          <option value="">Alla verksamheter</option>
          {BUSINESSES.map(b => <option key={b.key} value={b.key}>{b.label}</option>)}
        </select>
      </div>

      <Card padding={0}>
        {isLoading ? (
          <div style={{ padding: 40, textAlign: 'center', color: 'var(--ink-faint)', display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 8 }}>
            <Icon name="loader" size={18} style={{ animation: 'spin .8s linear infinite' }} /> Hämtar avvikelser…
          </div>
        ) : (
          <div className="table-scroll">
          <table style={{ width: '100%', borderCollapse: 'collapse' }}>
            <thead>
              <tr>
                {['Datum', 'Rapporterad av', 'Verksamhet', 'Sammanfattning', 'Order', 'Allvarlighet', ''].map(h => (
                  <th key={h} style={{ textAlign: 'left', padding: '12px 16px', fontSize: 12, fontWeight: 600, color: 'var(--ink-faint)', borderBottom: '1px solid var(--line)' }}>{h}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {rows.map(d => (
                <tr key={d.id} onClick={() => onOpen(d.id)} style={{ borderBottom: '1px solid var(--line)', cursor: 'pointer' }}>
                  <td style={{ padding: '13px 16px', fontSize: 13, color: 'var(--ink-soft)', whiteSpace: 'nowrap' }}>{fmtDateTime(d.createdAt)}</td>
                  <td style={{ padding: '13px 16px' }}>
                    <div style={{ fontSize: 13.5, fontWeight: 600 }}>{d.reporter.name}</div>
                    {d.reporter.clinic && <div style={{ fontSize: 12, color: 'var(--ink-faint)' }}>{d.reporterType === 'clinic' ? 'Klinik: ' : 'Via klinikportalen: '}{d.reporter.clinic}</div>}
                  </td>
                  <td style={{ padding: '13px 16px', fontSize: 13, whiteSpace: 'nowrap' }}>
                    {d.businessLabel ? <span style={{ fontWeight: 600 }}>{d.businessLabel}</span> : <span style={{ color: 'var(--ink-faint)' }}>Ej angiven</span>}
                  </td>
                  <td style={{ padding: '13px 16px', fontSize: 13, color: 'var(--ink)', maxWidth: 320 }}>{d.summary || '—'}</td>
                  <td style={{ padding: '13px 16px' }}>
                    {d.orderNumber ? (
                      <button
                        onClick={e => { e.stopPropagation(); onOpenOrder(d.orderId!) }}
                        style={{
                          fontFamily: 'var(--font-mono)', fontSize: 12.5, fontWeight: 600,
                          color: 'var(--teal-700)', background: 'var(--teal-50)', border: 'none',
                          borderRadius: 999, padding: '3px 10px', cursor: 'pointer',
                        }}
                      >
                        {d.orderLabel ?? '#' + d.orderNumber}
                      </button>
                    ) : <span style={{ color: 'var(--ink-faint)', fontSize: 13 }}>—</span>}
                  </td>
                  <td style={{ padding: '13px 16px' }}>
                    <span style={{
                      fontSize: 12, fontWeight: 600, padding: '2px 9px', borderRadius: 999,
                      background: SEVERITY_CHIP[d.severity].bg, color: SEVERITY_CHIP[d.severity].fg,
                    }}>
                      {SEVERITY_LABELS[d.severity]}
                    </span>
                  </td>
                  <td style={{ padding: '13px 16px' }}>
                    <Icon name="chevRight" size={16} style={{ color: 'var(--ink-faint)' }} />
                  </td>
                </tr>
              ))}
              {rows.length === 0 && (
                <tr><td colSpan={7} style={{ padding: 40, textAlign: 'center', color: 'var(--ink-faint)', fontSize: 13.5 }}>
                  {tab === 'open' ? 'Inga ohanterade avvikelser.' : 'Inga hanterade avvikelser ännu.'}
                </td></tr>
              )}
            </tbody>
          </table>
          </div>
        )}
      </Card>
    </div>
  )
}

/* ===== Rapporteringsformulär (alla roller) ===== */

function ReportModal({ open, onClose, flash }: { open: boolean; onClose: () => void; flash: (msg: string) => void }) {
  const qc = useQueryClient()
  const [eventDate, setEventDate]         = useState('')
  const [whatHappened, setWhatHappened]   = useState('')
  const [probableCause, setProbableCause] = useState('')
  const [howDiscovered, setHowDiscovered] = useState('')
  const [consequence, setConsequence]     = useState('')
  const [preventable, setPreventable]     = useState('')
  const [patientRef, setPatientRef]       = useState('')
  const [orderSearch, setOrderSearch]     = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [business, setBusiness]         = useState<BusinessKey | ''>('')
  const [selectedOrder, setSelectedOrder] = useState<{ id: number; number: string; label: string } | null>(null)

  useEffect(() => {
    const t = setTimeout(() => setDebouncedSearch(orderSearch.trim()), 300)
    return () => clearTimeout(t)
  }, [orderSearch])

  // Sökningen gäller bara ordrar i vald verksamhet. Servern filtrerar inte på verksamhet, så hämta max antal och filtrera här.
  const { data: rawResults = [] } = useQuery<Order[]>({
    queryKey: ['orderSearch', debouncedSearch],
    queryFn: () => ordersApi.list({ search: debouncedSearch, per_page: 50 }),
    enabled: !!business && debouncedSearch.length >= 2 && !selectedOrder,
  })
  const orderResults = rawResults.filter(o => orderBusiness(o) === business).slice(0, 8)

  const reset = () => {
    setEventDate(''); setWhatHappened(''); setProbableCause(''); setHowDiscovered('')
    setConsequence(''); setPreventable(''); setPatientRef(''); setOrderSearch('')
    setDebouncedSearch(''); setSelectedOrder(null); setBusiness('')
  }

  const submit = useMutation({
    mutationFn: () => deviationsApi.submit({
      business,
      eventDate: eventDate || undefined,
      whatHappened,
      probableCause: probableCause || undefined,
      howDiscovered: howDiscovered || undefined,
      consequence: consequence || undefined,
      preventable: preventable || undefined,
      orderId: selectedOrder?.id ?? null,
      patientRef: selectedOrder ? undefined : (patientRef || undefined),
    }),
    onSuccess: () => {
      flash('Avvikelsen rapporterad')
      qc.invalidateQueries({ queryKey: ['deviations'] })
      qc.invalidateQueries({ queryKey: ['deviationUnhandledCount'] })
      reset()
      onClose()
    },
    onError: (e: any) => flash(e.message),
  })

  const field = (label: string, value: string, onChange: (v: string) => void, placeholder?: string) => (
    <div>
      <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>{label}</label>
      <textarea
        value={value}
        onChange={e => onChange(e.target.value)}
        placeholder={placeholder}
        rows={2}
        style={{ width: '100%', padding: '10px 12px', resize: 'vertical', fontFamily: 'inherit', fontSize: 14 }}
      />
    </div>
  )

  return (
    <Modal
      open={open}
      onClose={() => { reset(); onClose() }}
      title="Rapportera avvikelse"
      wide
      footer={
        <>
          <Button variant="secondary" onClick={() => { reset(); onClose() }}>Avbryt</Button>
          <Button variant="primary" loading={submit.isPending} disabled={!business || !whatHappened.trim()} onClick={() => submit.mutate()}>
            Skicka rapport
          </Button>
        </>
      }
    >
      <div style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
        <div>
          <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 8 }}>Vilken verksamhet gäller avvikelsen? (obligatoriskt)</label>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            {BUSINESSES.map(b => (
              <button key={b.key} type="button" onClick={() => { if (b.key !== business) { setBusiness(b.key); setSelectedOrder(null); setOrderSearch('') } }} style={{
                padding: '8px 14px', borderRadius: 999, border: '1.5px solid ' + (business === b.key ? 'var(--teal)' : 'var(--line)'),
                background: business === b.key ? 'var(--teal-50)' : 'transparent',
                color: business === b.key ? 'var(--teal-700)' : 'var(--ink-soft)', fontSize: 13.5, fontWeight: 600, cursor: 'pointer',
              }}>
                {b.label}
              </button>
            ))}
          </div>
        </div>

        <div>
          <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Datum för händelsen</label>
          <input type="date" value={eventDate} onChange={e => setEventDate(e.target.value)} style={{ width: '100%', height: 42, padding: '0 12px' }} />
        </div>

        {field('Vad hände? (obligatoriskt)', whatHappened, setWhatHappened, 'Beskriv vad som hände…')}
        {field('Trolig orsak', probableCause, setProbableCause)}
        {field('Hur upptäcktes det', howDiscovered, setHowDiscovered)}
        {field('Konsekvens för patienten', consequence, setConsequence)}
        {field('Kunde det förhindrats?', preventable, setPreventable)}

        <div>
          <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>
            Koppla till en order{business ? ` i ${businessLabel(business)}` : ''} (valfritt)
          </label>
          {selectedOrder ? (
            <div style={{
              display: 'flex', alignItems: 'center', justifyContent: 'space-between',
              padding: '10px 12px', borderRadius: 'var(--r-btn)', border: '1.5px solid var(--teal)',
              background: 'var(--teal-50)',
            }}>
              <span style={{ fontSize: 13.5, fontWeight: 600, color: 'var(--teal-700)' }}>{selectedOrder.label}</span>
              <button onClick={() => setSelectedOrder(null)} style={{ background: 'none', border: 'none', cursor: 'pointer', color: 'var(--teal-700)', display: 'flex' }}>
                <Icon name="x" size={15} />
              </button>
            </div>
          ) : (
            <div style={{ position: 'relative' }}>
              <input
                value={orderSearch}
                onChange={e => setOrderSearch(e.target.value)}
                disabled={!business}
                placeholder={business ? 'Sök på ordernummer, namn…' : 'Välj verksamhet först'}
                style={{ width: '100%', height: 42, padding: '0 12px' }}
              />
              {debouncedSearch.length >= 2 && orderResults.length > 0 && (
                <div style={{
                  position: 'absolute', top: '100%', left: 0, right: 0, marginTop: 4, zIndex: 20,
                  background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 10,
                  boxShadow: 'var(--shadow-card-hover)', maxHeight: 220, overflowY: 'auto',
                }}>
                  {orderResults.map(o => (
                    <button
                      key={o.id}
                      onClick={() => { setSelectedOrder({ id: o.id, number: o.number, label: orderNo(o) }); setOrderSearch('') }}
                      style={{
                        display: 'block', width: '100%', textAlign: 'left', padding: '9px 12px',
                        background: 'none', border: 'none', cursor: 'pointer', fontFamily: 'inherit',
                      }}
                    >
                      <div style={{ fontSize: 13.5, fontWeight: 600 }}>{orderNo(o)}</div>
                      <div style={{ fontSize: 12, color: 'var(--ink-faint)' }}>{o.customer.name}</div>
                    </button>
                  ))}
                </div>
              )}
            </div>
          )}
        </div>

        {!selectedOrder && (
          <div>
            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>
              Eller fritext: patient/order (namn + ev. sista personnummersiffror)
            </label>
            <input value={patientRef} onChange={e => setPatientRef(e.target.value)} style={{ width: '100%', height: 42, padding: '0 12px' }} />
          </div>
        )}
      </div>
    </Modal>
  )
}

/* ===== Detaljvy + bedömning (agare) ===== */

function DetailModal({ id, onClose, flash, onOpenOrder }: {
  id: number
  onClose: () => void
  flash: (msg: string) => void
  onOpenOrder: (orderId: number) => void
}) {
  const qc = useQueryClient()
  const { data, isLoading } = useQuery({ queryKey: ['deviation', id], queryFn: () => deviationsApi.get(id) })

  const [severity, setSeverity]         = useState<DeviationSeverity>('lindrig')
  const [lexMaria, setLexMaria]         = useState<DeviationLexMaria>('none')
  const [lexMotivation, setLexMotivation] = useState('')
  const [action, setAction]             = useState('')
  const [followup, setFollowup]         = useState('')

  useEffect(() => {
    if (!data) return
    setSeverity(data.severity !== 'none' ? data.severity : 'lindrig')
    setLexMaria(data.lexMaria)
    setLexMotivation(data.assessment?.lexMariaMotivation ?? '')
    setAction(data.assessment?.action ?? '')
    setFollowup(data.assessment?.followupNotes ?? '')
  }, [data?.id, data?.assessedAt])

  const save = useMutation({
    mutationFn: () => deviationsApi.assess(id, {
      severity,
      lexMaria: severity === 'allvarlig' ? lexMaria : 'none',
      lexMariaMotivation: lexMotivation || undefined,
      action: action || undefined,
      followupNotes: followup || undefined,
    }),
    onSuccess: () => {
      flash('Bedömning sparad')
      qc.invalidateQueries({ queryKey: ['deviation', id] })
      qc.invalidateQueries({ queryKey: ['deviations'] })
      qc.invalidateQueries({ queryKey: ['deviationUnhandledCount'] })
    },
    onError: (e: any) => flash(e.message),
  })

  const row = (label: string, value: string) => value ? (
    <div style={{ marginBottom: 12 }}>
      <div style={{ fontSize: 11.5, fontWeight: 600, color: 'var(--ink-faint)', textTransform: 'uppercase', letterSpacing: '.02em', marginBottom: 3 }}>{label}</div>
      <div style={{ fontSize: 13.5, color: 'var(--ink)', whiteSpace: 'pre-wrap' }}>{value}</div>
    </div>
  ) : null

  return (
    <Modal open onClose={onClose} title={`Avvikelse #${id}`} wide>
      {isLoading || !data ? (
        <div style={{ padding: 20, textAlign: 'center', color: 'var(--ink-faint)' }}>
          <Icon name="loader" size={18} style={{ animation: 'spin .8s linear infinite' }} />
        </div>
      ) : (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 20 }}>
          <div style={{ display: 'flex', gap: 16, flexWrap: 'wrap', fontSize: 12.5, color: 'var(--ink-soft)' }}>
            <span>Rapporterad {fmtDateTime(data.createdAt)} av <strong>{data.reporter.name}</strong>{data.reporter.clinic ? ` (${data.reporterType === 'clinic' ? 'klinik' : 'via klinikportalen'}: ${data.reporter.clinic})` : ''}</span>
            <span>· Verksamhet: <strong>{data.businessLabel || 'Ej angiven'}</strong></span>
            {data.eventDate && <span>· Händelsedatum {fmtDate(data.eventDate)}</span>}
            {data.orderNumber && (
              <button onClick={() => onOpenOrder(data.orderId!)} style={{
                fontFamily: 'var(--font-mono)', fontWeight: 600, color: 'var(--teal-700)',
                background: 'var(--teal-50)', border: 'none', borderRadius: 999, padding: '2px 10px', cursor: 'pointer',
              }}>
                {data.orderLabel ?? '#' + data.orderNumber}
              </button>
            )}
          </div>

          <Card style={{ background: 'var(--surface-2)' }}>
            {row('Vad hände', data.whatHappened)}
            {row('Trolig orsak', data.probableCause)}
            {row('Hur upptäcktes det', data.howDiscovered)}
            {row('Konsekvens för patienten', data.consequence)}
            {row('Kunde det förhindrats', data.preventable)}
            {row('Patient/order (fritext)', data.patientRef)}
          </Card>

          <div>
            <h2 style={{ marginBottom: 12 }}>Bedömning</h2>

            <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 8 }}>Allvarlighetsgrad</label>
            <div style={{ display: 'flex', gap: 8, marginBottom: 16 }}>
              {(['lindrig', 'mattlig', 'allvarlig'] as DeviationSeverity[]).map(s => (
                <button key={s} onClick={() => setSeverity(s)} style={{
                  flex: 1, padding: '10px', borderRadius: 'var(--r-btn)',
                  border: '1.5px solid ' + (severity === s ? 'var(--teal)' : 'var(--line)'),
                  background: severity === s ? 'var(--teal-50)' : 'transparent',
                  color: severity === s ? 'var(--teal-700)' : 'var(--ink-soft)',
                  fontSize: 13.5, fontWeight: 600, cursor: 'pointer',
                }}>
                  {SEVERITY_LABELS[s]}
                </button>
              ))}
            </div>

            {severity === 'allvarlig' && (
              <>
                <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 8 }}>Lex Maria-bedömning</label>
                <div style={{ display: 'flex', gap: 8, marginBottom: 16 }}>
                  {(['ja', 'nej'] as DeviationLexMaria[]).map(l => (
                    <button key={l} onClick={() => setLexMaria(l)} style={{
                      flex: 1, padding: '10px', borderRadius: 'var(--r-btn)',
                      border: '1.5px solid ' + (lexMaria === l ? 'var(--teal)' : 'var(--line)'),
                      background: lexMaria === l ? 'var(--teal-50)' : 'transparent',
                      color: lexMaria === l ? 'var(--teal-700)' : 'var(--ink-soft)',
                      fontSize: 13.5, fontWeight: 600, cursor: 'pointer',
                    }}>
                      {l === 'ja' ? 'Ja' : 'Nej'}
                    </button>
                  ))}
                </div>
                <div style={{ marginBottom: 16 }}>
                  <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Motivering till IVO</label>
                  <textarea value={lexMotivation} onChange={e => setLexMotivation(e.target.value)} rows={3} style={{ width: '100%', padding: '10px 12px', resize: 'vertical', fontFamily: 'inherit', fontSize: 14 }} />
                </div>
              </>
            )}

            <div style={{ marginBottom: 16 }}>
              <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Beslutad åtgärd</label>
              <textarea value={action} onChange={e => setAction(e.target.value)} rows={2} style={{ width: '100%', padding: '10px 12px', resize: 'vertical', fontFamily: 'inherit', fontSize: 14 }} />
            </div>
            <div style={{ marginBottom: 16 }}>
              <label style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 5 }}>Uppföljningsanteckningar</label>
              <textarea value={followup} onChange={e => setFollowup(e.target.value)} rows={3} style={{ width: '100%', padding: '10px 12px', resize: 'vertical', fontFamily: 'inherit', fontSize: 14 }} />
            </div>

            {data.status === 'handled' && data.assessedBy && (
              <p style={{ fontSize: 12.5, color: 'var(--ink-faint)', marginBottom: 16 }}>
                Senast hanterad av {data.assessedBy.name}{data.assessedAt ? `, ${fmtDateTime(data.assessedAt)}` : ''}.
              </p>
            )}

            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10 }}>
              <Button variant="secondary" onClick={onClose}>Stäng</Button>
              <Button
                variant="primary"
                loading={save.isPending}
                disabled={severity === 'allvarlig' && (lexMaria === 'none' || !lexMotivation.trim())}
                onClick={() => save.mutate()}
              >
                {data.status === 'handled' ? 'Spara ändringar' : 'Spara bedömning'}
              </Button>
            </div>
          </div>
        </div>
      )}
    </Modal>
  )
}
