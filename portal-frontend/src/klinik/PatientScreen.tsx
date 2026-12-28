import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Camera } from 'lucide-react'
import { clinicApi, fmtBooked, fmtClock, fmtWhen, type Patient } from './api'
import { BarcodeScannerModal } from '../components/ui/BarcodeScannerModal'
import { BookingEditor } from './BookingEditor'

/** En patient: kontrollera legitimation, se om hälsodeklarationen är ifylld, välj provkit och registrera provtagningen. */
export function PatientScreen({ id, onBack }: { id: number; onBack: () => void }) {
  const qc = useQueryClient()
  const { data: p, error, isLoading } = useQuery({
    queryKey: ['patient', id], queryFn: () => clinicApi.patient(id),
    // Medan patienten fyller i hälsodeklarationen uppdateras sidan av sig själv.
    refetchInterval: q => (q.state.data && q.state.data.hd !== 'submitted' && !q.state.data.sampledAt ? 8000 : false),
    refetchIntervalInBackground: true,   // sköterskan kan byta app medan patienten fyller i på sin mobil
  })
  const kitsQ = useQuery({ queryKey: ['kits'], queryFn: clinicApi.kits })
  const [kit, setKit] = useState('')   // valt i rullistan men ännu inte sparat
  const [idOk, setIdOk] = useState(false)
  const [confirming, setConfirming] = useState(false)
  const [scanOpen, setScanOpen] = useState(false)
  const [msg, setMsg] = useState('')
  const [err, setErr] = useState('')
  const [pnrEdit, setPnrEdit] = useState<string | null>(null)   // null = visar numret, text = rättar
  const [pnrErr, setPnrErr] = useState('')
  const saved = p?.prekit && kit === '' ? p.prekit : ''   // sparat kit som gäller (inget annat osparat val)
  const chosen = kit || p?.prekit || ''   // kit som används vid registrering: det valda, annars det som sparats i förväg

  const refresh = (next: Patient) => {
    qc.setQueryData(['patient', id], next)
    void qc.invalidateQueries({ queryKey: ['patients'] }); void qc.invalidateQueries({ queryKey: ['kits'] })
  }
  const send = useMutation({
    mutationFn: () => clinicApi.hdSend(id),
    onSuccess: r => { setErr(''); setMsg(`Länken skickades${r.sms ? ' med SMS' : ''}${r.sms && r.mail ? ' och' : ''}${r.mail ? ' mejl' : ''}. Sidan uppdateras när patienten är klar.`); void qc.invalidateQueries({ queryKey: ['patient', id] }) },
    onError: e => { setMsg(''); setErr((e as Error).message) },
  })
  const sample = useMutation({
    mutationFn: (scannedKit?: string) => clinicApi.sample(id, scannedKit ?? chosen, idOk),
    onSuccess: next => { setConfirming(false); setErr(''); setKit(''); refresh(next) },
    onError: e => { setConfirming(false); setErr((e as Error).message); void qc.invalidateQueries({ queryKey: ['kits'] }) },
  })
  const reserve = useMutation({
    mutationFn: (k: string) => clinicApi.prekit(id, k),
    onSuccess: next => { setKit(''); setErr(''); refresh(next) },
    onError: e => { setErr((e as Error).message); void qc.invalidateQueries({ queryKey: ['kits'] }) },
  })
  const fixPnr = useMutation({
    mutationFn: (v: string) => clinicApi.setPnr(id, v),
    onSuccess: next => { setPnrEdit(null); setPnrErr(''); setIdOk(false); refresh(next) },
    onError: e => setPnrErr((e as Error).message),
  })
  const undo = useMutation({
    mutationFn: () => clinicApi.undo(id),
    onSuccess: next => { setErr(''); setIdOk(false); refresh(next) },
    onError: e => setErr((e as Error).message),
  })

  // Lediga kit: i lager och inte sparade i förväg för någon annan patient.
  const free = (kitsQ.data?.kits ?? []).filter(k => k.status === 'assigned' && (!k.reservedOrderId || k.reservedOrderId === id)).map(k => k.kitId)
  // Skanning registrerar provtagningen direkt (legitimationen måste vara bockad, annars är knappen låst).
  // Fel kit? "Ångra registreringen" och skanna eller välj rätt kit igen.
  const onScan = (code: string) => {
    setScanOpen(false)
    if (!free.includes(code)) { setErr(`Provkit ${code} finns inte bland era lediga kit. Skanna igen eller välj i listan.`); return }
    // Finns ett sparat kit är skanningen en kontroll mot det: stämmer det går man vidare till bekräftelsen, annars stoppas det.
    if (saved) {
      if (code !== saved) { setErr(`Du skannade ${code}, men sparat för patienten är ${saved}. Kontrollera att du har rätt kit, eller ta bort det sparade kitet och välj om.`); return }
      setErr(''); setConfirming(true); return
    }
    setErr(''); sample.mutate(code)
  }

  if (isLoading) return <div className="kl-empty">Laddar…</div>
  if (error || !p) return <><button className="kl-link" onClick={onBack}>← Alla patienter</button><div className="kl-alert" role="alert">Kunde inte hämta patienten. {(error as Error)?.message}</div></>

  const sampled = !!p.sampledAt
  return (
    <>
      <button className="kl-link" onClick={onBack}>← Alla patienter</button>
      <h1 className="kl-h1" style={{ fontSize: 26 }}>{p.name}</h1>

      <div className="kl-card kl-pad">
        <h2>Kontrollera legitimationen</h2>
        <div className="kl-kv"><span>Personnummer</span><span className="mono" style={{ fontWeight: 700 }}>{p.pnr || 'saknas'}{!sampled && pnrEdit === null && <button className="kl-link" style={{ marginLeft: 12, minHeight: 32, fontWeight: 600 }} onClick={() => { setPnrEdit(''); setPnrErr('') }}>{p.pnr ? 'Rätta' : 'Ange'}</button>}</span></div>
        {pnrEdit !== null && (
          <div className="kl-book" style={{ marginTop: 6 }}>
            <div style={{ fontSize: 13.5, color: 'var(--ink-soft)' }}>Skriv det personnummer som står på patientens legitimation. Ändringen loggas.</div>
            <form style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center' }} onSubmit={e => { e.preventDefault(); if (pnrEdit.trim()) fixPnr.mutate(pnrEdit) }}>
              <input className="kl-book-in mono" style={{ flex: '1 1 200px', minWidth: 0 }} inputMode="numeric" autoComplete="off" autoFocus aria-label="Rättat personnummer" placeholder="ÅÅÅÅMMDD-XXXX" value={pnrEdit} onChange={e => { setPnrEdit(e.target.value); setPnrErr('') }} />
              <button className="kl-pri" type="submit" disabled={fixPnr.isPending || !pnrEdit.trim()}>{fixPnr.isPending ? 'Sparar…' : 'Spara'}</button>
              <button className="kl-sec" type="button" disabled={fixPnr.isPending} onClick={() => { setPnrEdit(null); setPnrErr('') }}>Avbryt</button>
            </form>
            {pnrErr && <div className="kl-err" role="alert">{pnrErr}</div>}
          </div>
        )}
        <div className="kl-kv"><span>Mobil</span><span className="mono">{p.phone || '–'}</span></div>
        {sampled && <div className="kl-kv"><span>Bokad tid</span><span style={{ fontWeight: p.bookedAt ? 700 : 400 }}>{p.bookedAt ? fmtBooked(p.bookedAt) : 'ingen tid angiven'}</span></div>}
        <div className="kl-kv"><span>Graviditetsvecka</span><span style={{ fontWeight: 700 }}>{p.week ?? '–'}</span></div>
        <div className="kl-kv"><span>Order</span><span className="mono">{p.orderNumber}</span></div>
      </div>

      {!sampled && (
        <div className="kl-card kl-pad">
          <h2>Bokad tid</h2>
          <div style={{ fontSize: 13.5, color: 'var(--ink-soft)' }}>{p.bookedAt ? 'Du kan ändra eller ta bort tiden.' : 'Ingen tid är angiven. Ange tiden när patienten har bokat, så syns den i Tidbok.'}</div>
          <BookingEditor id={id} current={p.bookedAt} />
        </div>
      )}

      {sampled && (
        <>
          <div className="kl-ok"><div style={{ fontWeight: 700, fontSize: 17 }}>Provtagningen är registrerad</div>
            <div style={{ fontSize: 14 }}>{fmtWhen(p.sampledAt)} · kit <span className="mono">{p.kit}</span> · Nipt Online har fått en notis. Fel kit? Tryck Ångra registreringen och skanna om.</div></div>
          <div className="kl-card kl-pad"><h2>Innan patienten går</h2><div style={{ fontSize: 14.5 }}>Lämna fraktsedel och fraktpåse. Patienten postar provet hos PostNord.</div></div>
          {err && <div className="kl-err" role="alert">{err}</div>}
          <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
            <button className="kl-pri" onClick={onBack}>Klar</button>
            {p.canUndo && <button className="kl-sec" disabled={undo.isPending} onClick={() => { if (window.confirm('Ångra registreringen? Kitet blir ledigt igen.')) undo.mutate() }}>Ångra registreringen</button>}
          </div>
        </>
      )}

      {!sampled && !confirming && (
        <div className="kl-card kl-pad">
          <h2>Provkit</h2>
          {p.prekit && kit === '' && free.includes(p.prekit) && <div className="kl-info" role="status">Sparat i förväg: <strong className="mono">{p.prekit}</strong>. Provtagningen är <strong>inte</strong> registrerad än.</div>}
          {p.prekit && kitsQ.data && !free.includes(p.prekit) && <div className="kl-err" role="alert">Det sparade kitet {p.prekit} finns inte längre bland era lediga kit. Välj ett annat.</div>}
          {!p.prekit && <div style={{ fontSize: 13.5, color: 'var(--ink-soft)' }}>Du kan välja provkit i förväg och spara det. Då är kitet reserverat för patienten, och du behöver bara trycka Registrera när provet är taget.</div>}
          <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'flex-start' }}>
            <select className="kl-select mono" style={{ flex: '1 1 220px', minWidth: 0, width: 'auto' }} aria-label="Provkit-ID" value={chosen} onChange={e => { setKit(e.target.value); setErr('') }}>
              <option value="">{free.length ? 'Välj provkit-ID' : 'Inga lediga kit'}</option>
              {free.map(k => <option key={k} value={k}>{k}</option>)}
            </select>
            <button className="kl-sec" disabled={!kit || kit === p.prekit || reserve.isPending} onClick={() => reserve.mutate(kit)}>{reserve.isPending ? 'Sparar…' : 'Spara kit'}</button>
            {p.prekit && <button className="kl-link" disabled={reserve.isPending} onClick={() => { setKit(''); reserve.mutate('') }}>Ta bort sparat kit</button>}
          </div>
          {kit !== '' && kit !== p.prekit && <div style={{ fontSize: 13, color: '#8F2A24' }}>Valet är inte sparat än. Tryck Spara kit, eller Registrera provtagning längre ner om provet redan är taget.</div>}
        </div>
      )}

      {!sampled && p.hd !== 'submitted' && (
        <div className="kl-alert">
          <div><div style={{ fontWeight: 700, fontSize: 15 }}>Hälsodeklarationen är inte ifylld. Ta inget prov ännu.</div>
            <div style={{ fontSize: 14 }}>Skicka länken, så fyller patienten i den här på kliniken.</div></div>
          {p.hd === 'sent' && p.hdSentAt && <div className="kl-info" role="status"><strong>Skickad</strong> kl. {fmtClock(p.hdSentAt)}. Väntar på att patienten fyller i. Sidan uppdateras av sig själv.</div>}
          {msg && <div className="kl-info" role="status">{msg}</div>}
          {err && <div className="kl-info" role="alert" style={{ color: '#8F2A24' }}>{err}</div>}
          <div><button className="kl-pri" disabled={send.isPending} onClick={() => send.mutate()}>
            {send.isPending ? 'Skickar…' : p.hd === 'sent' ? 'Skicka igen' : 'Skicka hälsodeklarationen nu'}</button></div>
        </div>
      )}

      {!sampled && p.hd === 'submitted' && !confirming && (
        <div className="kl-card kl-pad">
          <div><span className="kl-chip" style={{ background: 'var(--green-bg)', color: 'var(--green-fg)' }}>Hälsodeklaration ifylld</span></div>
          <h2>Registrera provtagning</h2>
          <label className="kl-check"><input type="checkbox" checked={idOk} onChange={e => setIdOk(e.target.checked)} /><span>Jag har kontrollerat patientens legitimation mot personnumret ovan.</span></label>
          <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'flex-start' }}>
            <button className="kl-sec" style={{ display: 'inline-flex', alignItems: 'center', gap: 8 }} disabled={!idOk || sample.isPending} title={idOk ? undefined : 'Bocka först i att du kontrollerat legitimationen'} onClick={() => setScanOpen(true)}><Camera size={18} aria-hidden />{saved ? 'Skanna kitet för att kontrollera' : 'Skanna och registrera'}</button>
          </div>
          <div style={{ fontSize: 13, color: 'var(--ink-soft)' }}>{saved
            ? <>Sparat kit: <strong className="mono">{saved}</strong>. Tryck Registrera provtagning när provet är taget. Du kan också skanna kitet för att kontrollera att det är rätt.</>
            : <>Kit: {chosen ? <strong className="mono">{chosen}</strong> : 'inget valt än, välj i rutan Provkit ovan'}. Skanna registrerar provtagningen direkt. Registrera provtagning bekräftar du på nästa steg.</>}</div>
          {err && <div className="kl-err" role="alert">{err}</div>}
          <button className="kl-pri" disabled={!chosen || !idOk} onClick={() => setConfirming(true)}>Registrera provtagning</button>
        </div>
      )}

      {!sampled && confirming && (
        <div className="kl-confirm">
          <h2 style={{ fontSize: 18 }}>Stämmer uppgifterna?</h2>
          <div><div style={{ fontWeight: 700, fontSize: 16 }}>{p.name}</div><div className="mono" style={{ fontSize: 13.5 }}>{p.pnr}</div></div>
          <div><div style={{ fontSize: 12.5, color: 'var(--ink-soft)' }}>Provkit-ID</div><div className="mono" style={{ fontSize: 20, fontWeight: 700 }}>{chosen}</div></div>
          <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
            <button className="kl-pri" style={{ flex: '1 1 180px' }} disabled={sample.isPending} onClick={() => sample.mutate(undefined)}>{sample.isPending ? 'Registrerar…' : 'Prov taget'}</button>
            <button className="kl-sec" disabled={sample.isPending} onClick={() => setConfirming(false)}>Avbryt</button>
          </div>
        </div>
      )}

      <BarcodeScannerModal open={scanOpen} onClose={() => setScanOpen(false)} onResult={onScan} />
    </>
  )
}
