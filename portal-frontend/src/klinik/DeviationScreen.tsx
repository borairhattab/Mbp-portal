import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { clinicApi, type DeviationOrder } from './api'

/** Små SVG-flaggor (emoji-flaggor visas som bokstäver på Windows). Svensk och norsk flagga för niptonline.se och niptonline.no. */
const FLAG_STYLE: React.CSSProperties = { height: 14, borderRadius: 2, boxShadow: '0 0 0 1px rgba(0,0,0,.18)', flex: 'none' }
function Flag({ business }: { business: string }) {
  if (business === 'niptonline_se') return (
    <svg viewBox="0 0 16 10" style={{ ...FLAG_STYLE, width: 22 }} aria-hidden="true" focusable="false">
      <rect width="16" height="10" fill="#006AA7" /><rect x="5" width="2" height="10" fill="#FECC02" /><rect y="4" width="16" height="2" fill="#FECC02" />
    </svg>
  )
  if (business === 'niptonline_no') return (
    <svg viewBox="0 0 22 16" style={{ ...FLAG_STYLE, width: 19 }} aria-hidden="true" focusable="false">
      <rect width="22" height="16" fill="#BA0C2F" /><rect x="6" width="4" height="16" fill="#fff" /><rect y="6" width="22" height="4" fill="#fff" />
      <rect x="7" width="2" height="16" fill="#00205B" /><rect y="7" width="22" height="2" fill="#00205B" />
    </svg>
  )
  return null
}
/** Verksamhetens namn med flagga framför (bara niptonline.se och niptonline.no har flagga). */
function BusinessName({ business, label }: { business: string; label: string }) {
  return <span style={{ display: 'inline-flex', alignItems: 'center', gap: 8 }}><Flag business={business} />{label}</span>
}

/**
 * Avvikelser: kliniken rapporterar en händelse i hanteringen (fel prov, förväxling, felaktig uppgift, tekniskt fel …).
 * Kliniken kan bara välja de verksamheter samarbetet gäller (ägaren ställer in det) och bara sina egna patienter. Servern kontrollerar
 * båda, listan här är bara bekvämlighet. Kliniken ser inte rapporten igen efter inskick: den går direkt till Galenius Health AB.
 */
export function DeviationScreen() {
  const { data: opt, isLoading, error } = useQuery({ queryKey: ['deviationOptions'], queryFn: clinicApi.deviationOptions })
  const [business, setBusiness] = useState('')
  const [eventDate, setEventDate] = useState('')
  const [whatHappened, setWhatHappened] = useState('')
  const [probableCause, setProbableCause] = useState('')
  const [howDiscovered, setHowDiscovered] = useState('')
  const [consequence, setConsequence] = useState('')
  const [preventable, setPreventable] = useState('')
  const [patientRef, setPatientRef] = useState('')
  const [search, setSearch] = useState('')
  const [debounced, setDebounced] = useState('')
  const [order, setOrder] = useState<DeviationOrder | null>(null)
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  const [sentId, setSentId] = useState<number | null>(null)

  const businesses = opt?.businesses ?? []
  // En enda verksamhet väljs automatiskt. Annars måste kliniken välja själv.
  useEffect(() => { if (businesses.length === 1) setBusiness(businesses[0].key) }, [businesses.length])
  useEffect(() => { const t = setTimeout(() => setDebounced(search.trim()), 300); return () => clearTimeout(t) }, [search])

  const { data: found } = useQuery({
    queryKey: ['deviationOrders', debounced],
    queryFn: () => clinicApi.deviationOrders(debounced),
    enabled: !!business && debounced.length >= 2 && !order,
  })
  const results = (found?.orders ?? []).filter(o => o.business === business).slice(0, 8)

  const pickBusiness = (key: string) => { if (key !== business) { setBusiness(key); setOrder(null); setSearch(''); setDebounced('') } }
  const reset = () => {
    setEventDate(''); setWhatHappened(''); setProbableCause(''); setHowDiscovered(''); setConsequence(''); setPreventable('')
    setPatientRef(''); setSearch(''); setDebounced(''); setOrder(null); setErr('')
    setBusiness(businesses.length === 1 ? businesses[0].key : '')
  }
  const submit = async (e: React.FormEvent) => {
    e.preventDefault(); setErr(''); setBusy(true)
    try {
      const r = await clinicApi.deviationSubmit({
        business, orderId: order?.id ?? null, patientRef: order ? undefined : (patientRef.trim() || undefined),
        eventDate: eventDate || undefined, whatHappened: whatHappened.trim(),
        probableCause: probableCause.trim() || undefined, howDiscovered: howDiscovered.trim() || undefined,
        consequence: consequence.trim() || undefined, preventable: preventable.trim() || undefined,
      })
      setSentId(r.id)
    } catch (ex) { setErr((ex as Error).message) } finally { setBusy(false) }
  }

  const area = (label: string, value: string, set: (v: string) => void, hint?: string) => (
    <label>{label}
      <textarea className="kl-area" rows={3} value={value} onChange={e => set(e.target.value)} placeholder={hint} />
    </label>
  )

  if (sentId !== null) {
    return (
      <>
        <h1 className="kl-h1">Avvikelser</h1>
        <div className="kl-ok" role="status">
          <b>Tack, rapporten är skickad.</b>
          <div style={{ marginTop: 6 }}>Den har gått direkt till Galenius Health AB och behandlas där. Du ser den inte igen här i portalen.</div>
        </div>
        <div><button className="kl-sec" onClick={() => { setSentId(null); reset() }}>Rapportera en till</button></div>
      </>
    )
  }

  return (
    <>
      <h1 className="kl-h1">Avvikelser</h1>
      <div style={{ color: 'var(--ink-soft)', fontSize: 14.5, lineHeight: 1.55 }}>
        Rapportera en händelse i hanteringen, till exempel fel prov eller etikett, förväxling av patienter, felaktig eller saknad uppgift eller ett tekniskt fel.
        En normal reaktion vid provtagning är ingen avvikelse. Rapporten går direkt till Galenius Health AB. Skriv aldrig personnummer.
      </div>
      {isLoading && <div className="kl-empty">Laddar…</div>}
      {error && <div className="kl-err" role="alert">Kunde inte hämta uppgifterna. {(error as Error).message}</div>}
      {opt && businesses.length === 0 && (
        <div className="kl-alert" role="alert">Kliniken har inte behörighet att rapportera avvikelser ännu. Kontakta Galenius Health AB.</div>
      )}
      {opt && businesses.length > 0 && (
        <form className="kl-card kl-pad kl-form kl-wide" onSubmit={submit}>
          <div>
            <div className="kl-flabel">Vilken verksamhet gäller avvikelsen?</div>
            {businesses.length === 1
              ? <div style={{ fontWeight: 700 }}><BusinessName business={businesses[0].key} label={businesses[0].label} /></div>
              : <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                  {businesses.map(b => (
                    <button key={b.key} type="button" className={`kl-seg${business === b.key ? ' on' : ''}`} aria-pressed={business === b.key} onClick={() => pickBusiness(b.key)} style={{ display: 'inline-flex', alignItems: 'center' }}><BusinessName business={b.key} label={b.label} /></button>
                  ))}
                </div>}
          </div>

          <label>Datum för händelsen<input type="date" value={eventDate} onChange={e => setEventDate(e.target.value)} max={new Date().toISOString().slice(0, 10)} /></label>
          {area('Vad hände? (obligatoriskt)', whatHappened, setWhatHappened, 'Beskriv vad som hände…')}
          {area('Trolig orsak', probableCause, setProbableCause)}
          {area('Hur upptäcktes det?', howDiscovered, setHowDiscovered)}
          {area('Konsekvens för patienten', consequence, setConsequence)}
          {area('Kunde det ha förhindrats?', preventable, setPreventable)}

          <div>
            <div className="kl-flabel">Koppla till en patient hos kliniken (valfritt)</div>
            {order ? (
              <div className="kl-pick">
                <span><b>{order.orderNumber}</b> · {order.name}</span>
                <button type="button" className="kl-link" onClick={() => setOrder(null)}>Ta bort</button>
              </div>
            ) : (
              <>
                <input className="kl-search" value={search} onChange={e => setSearch(e.target.value)} disabled={!business}
                  placeholder={business ? 'Sök på namn eller ordernummer…' : 'Välj verksamhet först'} />
                {results.length > 0 && (
                  <div className="kl-card" style={{ marginTop: 6, overflow: 'hidden' }}>
                    {results.map(o => (
                      <button key={o.id} type="button" className="kl-hit" onClick={() => { setOrder(o); setSearch('') }}>
                        <b>{o.orderNumber}</b><span style={{ color: 'var(--ink-soft)' }}>{o.name}</span>
                      </button>
                    ))}
                  </div>
                )}
                {business && debounced.length >= 2 && found && results.length === 0 && <div style={{ fontSize: 13, color: 'var(--ink-soft)', marginTop: 6 }}>Ingen patient hos kliniken matchar sökningen.</div>}
              </>
            )}
          </div>
          {!order && (
            <label>Eller beskriv patienten med några ord (namn, aldrig personnummer)
              <input value={patientRef} onChange={e => setPatientRef(e.target.value)} maxLength={255} />
            </label>
          )}

          {err && <div className="kl-err" role="alert">{err}</div>}
          <div><button className="kl-pri" type="submit" disabled={busy || !business || !whatHappened.trim()}>{busy ? 'Skickar…' : 'Skicka rapport'}</button></div>
        </form>
      )}
    </>
  )
}
