import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { viviApi } from '../../lib/api'

const inp: React.CSSProperties = {
  width: '100%', maxWidth: 420, boxSizing: 'border-box', padding: '10px 12px', fontSize: 14, fontFamily: 'inherit', color: 'var(--ink)',
  background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 10,
}

/** Inställningar > Vivi Care (bara ägare): Tenant-GUID, på/av och om läkare får journalföra. */
export function ViviTab({ flash }: { flash: (m: string) => void }) {
  const qc = useQueryClient()
  const { data, isLoading } = useQuery({ queryKey: ['viviSettings'], queryFn: viviApi.settings })
  const [tenant, setTenant] = useState('')
  const [enabled, setEnabled] = useState(false)
  const [allowDoctors, setAllowDoctors] = useState(false)
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    if (data) { setTenant(data.tenantId); setEnabled(data.enabled); setAllowDoctors(data.allowDoctors) }
  }, [data])

  const dirty = !!data && (tenant.trim() !== data.tenantId || enabled !== data.enabled || allowDoctors !== data.allowDoctors)

  const save = async () => {
    setBusy(true)
    try {
      await viviApi.saveSettings({ tenantId: tenant.trim(), enabled, allowDoctors })
      qc.invalidateQueries({ queryKey: ['viviSettings'] })
      qc.invalidateQueries({ queryKey: ['viviStatus'] })
      flash('Vivi Care-inställningarna är sparade')
    } catch (e: any) { flash(e?.message ?? 'Kunde inte spara') } finally { setBusy(false) }
  }

  return (
    <Card>
      <h2 style={{ marginBottom: 6 }}>Vivi Care (journalföring)</h2>
      <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, marginBottom: 18, maxWidth: 640 }}>
        Kopplar niptonline-ordrar till journalen i Vivi Care, samma konto som Göta Vaccin. Personalen loggar in med sitt eget BankID
        och skickar hälsodeklaration, remiss och en kort bedömning. <strong>Posten signeras inte</strong> av portalen (signera i Vivi Care),
        och <strong>inget raderas automatiskt</strong> efter journalföring.
      </p>

      <label style={{ display: 'block', marginBottom: 16 }}>
        <span style={{ display: 'block', fontSize: 12.5, fontWeight: 700, color: 'var(--ink-soft)', marginBottom: 5 }}>Tenant-GUID</span>
        <input value={tenant} onChange={e => setTenant(e.target.value)} placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"
          autoComplete="off" spellCheck={false} disabled={isLoading} style={{ ...inp, fontFamily: 'var(--mono, monospace)' }} />
        <span style={{ display: 'block', fontSize: 12.5, color: 'var(--ink-faint)', marginTop: 5 }}>
          Skickas som <span className="mono">tenant</span>-header på alla anrop. Samma värde som i Göta Vaccins Vivi Care-inställningar.
        </span>
      </label>

      <label style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 14, marginBottom: 10, cursor: 'pointer' }}>
        <input type="checkbox" checked={enabled} onChange={e => setEnabled(e.target.checked)} />
        <span><strong>Slå på Vivi Care.</strong> Av: ingen knapp visas och inga anrop görs.</span>
      </label>
      <label style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 14, marginBottom: 20, cursor: 'pointer' }}>
        <input type="checkbox" checked={allowDoctors} onChange={e => setAllowDoctors(e.target.checked)} />
        <span>Låt läkare journalföra (annars bara ägare). De behöver BankID och en clinician-roll i Vivi Care.</span>
      </label>

      <Button variant="primary" loading={busy} disabled={!dirty} onClick={save}>Spara</Button>
    </Card>
  )
}
