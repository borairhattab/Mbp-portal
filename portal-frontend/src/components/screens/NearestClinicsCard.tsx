import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { nearestClinicsApi, NearClinic } from '../../lib/api'

function fmtKm(km: number) {
  const v = km < 10 ? km.toFixed(1) : String(Math.round(km))
  return v.replace('.', ',') + ' km'
}

function ClinicRow({ c }: { c: NearClinic }) {
  const link: React.CSSProperties = { color: 'var(--teal-700)', fontWeight: 600, textDecoration: 'underline', textUnderlineOffset: 2 }
  // Samma ordning som på patientens sida: bokningssätt först, sedan Mobil enhet.
  const chips = [...(c.booking ?? []), ...(c.mobile ? ['Mobil enhet'] : [])]
  return (
    <div style={{ padding: '12px 0', borderTop: '1px solid var(--line)' }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, alignItems: 'baseline' }}>
        <div style={{ fontWeight: 650, fontSize: 14.5, minWidth: 0, overflowWrap: 'anywhere' }}>{c.name}</div>
        <div style={{ fontWeight: 700, fontSize: 13.5, color: 'var(--teal-700)', whiteSpace: 'nowrap', fontVariantNumeric: 'tabular-nums' }}>{fmtKm(c.distanceKm)}</div>
      </div>
      <div style={{ fontSize: 13, color: 'var(--ink-soft)', margin: '2px 0 6px' }}>{[c.addr, [c.zip, c.ort].filter(Boolean).join(' ')].filter(Boolean).join(', ')}</div>
      {chips.length > 0 && (
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 6 }}>
          {chips.map(ch => (
            <span key={ch} style={{
              fontSize: 11.5, fontWeight: 700, padding: '2px 9px', borderRadius: 999,
              background: ch === 'Mobil enhet' ? 'var(--surface-2)' : ch === 'Tidsbokning' ? 'var(--amber-bg)' : 'var(--green-bg)',
              color: ch === 'Mobil enhet' ? 'var(--ink-soft)' : ch === 'Tidsbokning' ? 'var(--amber-fg)' : 'var(--green-fg)',
            }}>{ch}</span>
          ))}
        </div>
      )}
      <div style={{ fontSize: 13, marginBottom: 6 }}>
        <span style={{ color: 'var(--ink-faint)' }}>Öppet: </span>
        {c.hours ? <span>{c.hours}</span> : <span style={{ color: 'var(--ink-faint)' }}>Kontakta mottagningen för öppettider</span>}
      </div>
      <div style={{ display: 'flex', gap: 16, flexWrap: 'wrap', fontSize: 13 }}>
        <a href={c.mapUrl} target="_blank" rel="noopener noreferrer" style={link}>Visa på kartan</a>
        {c.bookUrl && <a href={c.bookUrl} target="_blank" rel="noopener noreferrer" style={link}>Boka tid</a>}
        {c.phone && (c.tel ? <a href={'tel:' + c.tel} style={link}>{c.phone}</a> : <span>{c.phone}</span>)}
      </div>
    </div>
  )
}

/** Närmaste provtagningsställen för ordern, utifrån ordens postnummer. Samma lista som patienten ser. */
export function NearestClinicsCard({ orderId }: { orderId: number }) {
  const { data, isLoading, error } = useQuery({ queryKey: ['nearestClinics', orderId], queryFn: () => nearestClinicsApi.get(orderId), staleTime: 10 * 60 * 1000 })
  const [all, setAll] = useState(false)
  const clinics = data?.clinics ?? []
  const shown = all ? clinics : clinics.slice(0, 3)

  return (
    <Card>
      <div style={{ display: 'flex', alignItems: 'baseline', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginBottom: 4 }}>
        <h2 style={{ margin: 0 }}>Närmaste provtagningsställen</h2>
        {data?.ok && data.label && <span style={{ fontSize: 12.5, color: 'var(--ink-faint)' }}>Från patientens postnummer {data.label}</span>}
      </div>
      {isLoading && <div style={{ fontSize: 13.5, color: 'var(--ink-faint)', marginTop: 10 }}>Hämtar…</div>}
      {!isLoading && (error || !data?.ok) && (
        <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', marginTop: 10, lineHeight: 1.55 }}>
          {data?.reason === 'no_postcode'
            ? 'Ordern saknar ett giltigt postnummer, så det går inte att räkna ut vilka ställen som ligger närmast.'
            : 'Kunde inte hämta provtagningsställen just nu. Försök igen om en stund.'}
        </div>
      )}
      {data?.ok && clinics.length === 0 && <div style={{ fontSize: 13.5, color: 'var(--ink-soft)', marginTop: 10 }}>Inga provtagningsställen hittades.</div>}
      {shown.length > 0 && <div style={{ marginTop: 8 }}>{shown.map(c => <ClinicRow key={c.id} c={c} />)}</div>}
      {clinics.length > 3 && (
        <div style={{ marginTop: 6 }}>
          <Button variant="secondary" size="sm" onClick={() => setAll(a => !a)}>{all ? 'Visa färre' : 'Visa fler'}</Button>
        </div>
      )}
      {data?.ok && (
        <div style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 10, lineHeight: 1.5 }}>
          Avstånden är fågelvägen från mitten av postnummerområdet. Kontrollera öppettider och bokningskrav hos mottagningen.
        </div>
      )}
    </Card>
  )
}
