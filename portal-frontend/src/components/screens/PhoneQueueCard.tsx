import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { Icon } from '../ui/Icon'
import { phoneQueueApi, PhoneQueueItem, PhoneQueueStatus } from '../../lib/api'

const hint: React.CSSProperties = { fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 8, lineHeight: 1.5 }
const label: React.CSSProperties = { fontSize: 12.5, fontWeight: 600, color: 'var(--ink-soft)', display: 'block', marginBottom: 4 }

const fmtWait = (s: number) => `${Math.floor(s / 60)} min ${s % 60} s`

function itemText(it: PhoneQueueItem): string {
  if (it.status === 'waiting' || it.status === 'connect_req') {
    if (!it.live) return 'Har lagt på'
    return `Väntar · plats ${it.position} · ${fmtWait(it.waitedSeconds)}`
  }
  if (it.status === 'connecting') return 'Kopplar till din mobil…'
  if (it.status === 'connected') return 'Samtal pågår'
  if (it.status === 'calling') return `Vill bli uppringd · ${it.number ?? ''} · uppringning startad`
  return `Vill bli uppringd · ${it.number ?? ''}`
}

/** Extra rad när en begäran om uppringning ligger kvar fast personen ringt in igen. */
function recalledText(it: PhoneQueueItem): string | null {
  if (it.recalledSeconds == null) return null
  return it.reCalling
    ? 'Ringde in igen och väntar i kön nu · begäran ligger kvar'
    : `Ringde in igen för ${Math.floor(it.recalledSeconds / 60)} min sedan · begäran ligger kvar`
}

/** Telefonkön: läge Direkt/Kö (ägare), kölista med "Koppla till mig" / "Ring upp". */
export function PhoneQueueCard({ isOwner, configured, flash, onOpenOrder }: { isOwner: boolean; configured: boolean; flash: (m: string) => void; onOpenOrder?: (id: number) => void }) {
  const qc = useQueryClient()
  const { data } = useQuery<PhoneQueueStatus>({
    queryKey: ['phoneQueue'], queryFn: phoneQueueApi.status,
    refetchInterval: q => (q.state.data?.mode === 'queue' || (q.state.data?.items.length ?? 0) > 0 ? 5_000 : 30_000),
  })
  const [busy, setBusy] = useState(false)
  const [maxWait, setMaxWait] = useState('')
  const [mobile, setMobile] = useState('')
  useEffect(() => { if (data) { setMaxWait(String(data.settings.maxWaitMinutes)); setMobile(data.settings.mobile) } }, [data?.settings.maxWaitMinutes, data?.settings.mobile])
  if (!data) return null

  const refresh = () => qc.invalidateQueries({ queryKey: ['phoneQueue'] })
  const clips = Object.entries(data.audio)
  const missing = clips.filter(([, ok]) => !ok).length

  const setMode = async (mode: 'direct' | 'queue') => {
    if (mode === data.mode) return
    if (mode === 'queue') {
      const warn = missing > 0 ? `\n\nObs: ${missing} av ${clips.length} röstfiler saknas. Kunder hör då tillfälliga pip.` : ''
      if (!window.confirm(`Slå på telefonkön? Nya samtal till numret hamnar då i kön i stället för att ringa din mobil.${warn}`)) return
    }
    setBusy(true)
    try { await phoneQueueApi.mode(mode); await refresh(); flash(mode === 'queue' ? 'Telefonkön är på' : 'Direkt vidarekoppling är på') }
    catch (e: any) { flash(e.message) }
    setBusy(false)
  }
  const act = async (id: number, action: 'connect' | 'ring' | 'done') => {
    setBusy(true)
    try { const r = await phoneQueueApi.action(id, action); flash(r.message); await refresh() }
    catch (e: any) { flash(e.message) }
    setBusy(false)
  }
  const saveSettings = async () => {
    setBusy(true)
    try { await phoneQueueApi.settings({ maxWaitMinutes: Number(maxWait), mobile }); await refresh(); flash('Köinställningar sparade') }
    catch (e: any) { flash(e.message) }
    setBusy(false)
  }
  const seg = (active: boolean): React.CSSProperties => ({
    flex: 1, height: 40, border: '1.5px solid ' + (active ? 'var(--teal-700)' : 'var(--line)'), borderRadius: 10, cursor: isOwner ? 'pointer' : 'default',
    background: active ? 'var(--teal-50)' : 'transparent', fontWeight: active ? 700 : 500, fontFamily: 'inherit', fontSize: 13.5, color: 'var(--ink)',
  })

  return (
    <Card style={{ marginBottom: 16 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 14, fontSize: 15, fontWeight: 700, color: 'var(--ink)' }}>
        <Icon name="phoneCall" size={18} style={{ color: 'var(--teal-700)' }} /> Telefonkö
      </div>

      <div style={{ display: 'flex', gap: 8, maxWidth: 420 }}>
        <button style={seg(data.mode === 'direct')} disabled={!isOwner || busy || !configured} onClick={() => setMode('direct')}>Direkt</button>
        <button style={seg(data.mode === 'queue')} disabled={!isOwner || busy || !configured} onClick={() => setMode('queue')}>Kö</button>
      </div>
      <p style={hint}>
        {data.mode === 'queue'
          ? 'Kö: den som ringer hamnar i kön och hör ett meddelande. Du får SMS och väljer "Koppla till mig" eller låter personen vänta. Personen kan trycka en knapp för att bli uppringd.'
          : 'Direkt: samtal till numret ringer din mobil (vidarekopplingen ovan).'}
        {!isOwner && ' Bara ägare kan byta läge.'}
      </p>
      {missing > 0 && <p style={{ ...hint, color: 'var(--amber-fg)' }}>{missing} av {clips.length} röstfiler är inte uppladdade än. Tillfälliga pip spelas i stället.</p>}

      {data.items.length > 0 && (
        <div style={{ marginTop: 14, borderTop: '1px solid var(--line)' }}>
          {data.items.map(it => (
            <div key={it.id} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '10px 0', borderBottom: '1px solid var(--line)', flexWrap: 'wrap' }}>
              <div style={{ flex: 1, minWidth: 200, fontSize: 13.5, fontWeight: 600, color: ((it.status === 'waiting' || it.status === 'connect_req') && !it.live) || it.reCalling ? 'var(--ink-faint)' : 'var(--ink)' }}>
                {it.order && <div style={{ marginBottom: 2 }}>{it.order.name ? `${it.order.name} · ` : ''}order {it.order.number}{it.order.more > 0 ? ` (+${it.order.more} till)` : ''}</div>}
                {itemText(it)}
                {recalledText(it) && <div style={{ marginTop: 2, fontSize: 12.5, fontWeight: 500, color: it.reCalling ? 'var(--amber-fg)' : 'var(--ink-soft)' }}>{recalledText(it)}</div>}
              </div>
              {it.order && onOpenOrder && <Button disabled={busy} onClick={() => onOpenOrder(it.order!.id)}>Öppna order</Button>}
              {it.status === 'waiting' && it.live && <Button variant="primary" disabled={busy} onClick={() => act(it.id, 'connect')}>Koppla till mig</Button>}
              {it.status === 'connect_req' && it.live && <span style={{ fontSize: 12.5, color: 'var(--amber-fg)' }}>Kopplar vid nästa ljudklipp – svara på mobilen</span>}
              {(it.status === 'callback' || it.status === 'calling') && <Button variant="primary" disabled={busy} onClick={() => act(it.id, 'ring')}>{it.status === 'calling' ? 'Ring igen' : 'Ring upp'}</Button>}
              {(it.status === 'callback' || it.status === 'calling' || it.status === 'connected' || ((it.status === 'waiting' || it.status === 'connect_req') && !it.live)) &&
                <Button disabled={busy} onClick={() => act(it.id, 'done')}>Klar</Button>}
            </div>
          ))}
        </div>
      )}
      {data.items.length === 0 && data.mode === 'queue' && <p style={{ ...hint, marginTop: 14 }}>Ingen väntar just nu.</p>}

      {isOwner && (
        <div style={{ marginTop: 16, display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'flex-end' }}>
          <div><label style={label}>Max väntetid (min)</label>
            <input value={maxWait} onChange={e => setMaxWait(e.target.value.replace(/\D/g, ''))} style={{ width: 90, height: 40, padding: '0 12px' }} /></div>
          <div><label style={label}>Mobil för kön (tomt = vidarekopplingsnumret)</label>
            <input value={mobile} onChange={e => setMobile(e.target.value)} placeholder={data.ownerMobile ?? '070-123 45 67'} style={{ width: 220, height: 40, padding: '0 12px' }} /></div>
          <Button disabled={busy || (maxWait === String(data.settings.maxWaitMinutes) && mobile === data.settings.mobile)} onClick={saveSettings}>Spara</Button>
        </div>
      )}
    </Card>
  )
}
