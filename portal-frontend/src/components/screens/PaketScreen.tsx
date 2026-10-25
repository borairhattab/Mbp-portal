import { useState, useMemo } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { Icon } from '../ui/Icon'
import { Modal } from '../ui/Modal'
import { Paket, CatalogEntry, PortalUser } from '../../types'
import { paketApi, catalogApi } from '../../lib/api'
import { kr, KATEGORIER } from '../../lib/utils'

interface Props {
  currentUser: PortalUser
  flash: (msg: string) => void
}

export function PaketScreen({ currentUser, flash }: Props) {
  const [editPaket, setEditPaket] = useState<Paket | null>(null)

  const { data: paket = [], isLoading } = useQuery({ queryKey: ['paket'], queryFn: paketApi.list })

  if (editPaket) {
    return (
      <PaketEditor
        paket={editPaket}
        currentUser={currentUser}
        flash={flash}
        onBack={() => setEditPaket(null)}
      />
    )
  }

  return (
    <div style={{ animation: 'fadeUp .35s ease' }}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 24 }}>
        <div>
          <h1>Provpaket</h1>
          <p style={{ fontSize: 13, color: 'var(--ink-faint)', marginTop: 3 }}>
            WooCommerce-produkter som säljs som blodprovspaketen
          </p>
        </div>
      </div>

      {isLoading ? (
        <div style={{ padding: 60, textAlign: 'center', color: 'var(--ink-faint)', display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 10 }}>
          <Icon name="loader" size={20} style={{ animation: 'spin .8s linear infinite' }} />
          Hämtar provpaket…
        </div>
      ) : (
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(300px, 1fr))', gap: 16 }}>
          {paket.map(p => (
            <PaketCard key={p.id} paket={p} onEdit={() => setEditPaket(p)} isOwner={currentUser.role === 'agare'} />
          ))}
          {paket.length === 0 && (
            <div style={{ gridColumn: '1/-1', padding: 48, textAlign: 'center', color: 'var(--ink-faint)' }}>
              <Icon name="package" size={32} style={{ display: 'block', margin: '0 auto 12px', opacity: .3 }} />
              <p style={{ fontSize: 15, fontWeight: 600, color: 'var(--ink-soft)', marginBottom: 4 }}>Inga provpaket hittade</p>
              <p style={{ fontSize: 13.5 }}>Skapa WooCommerce-produkter och lägg till <code>_mbp_package_tests</code>-meta.</p>
            </div>
          )}
        </div>
      )}
    </div>
  )
}

function PaketCard({ paket, onEdit, isOwner }: { paket: Paket; onEdit: () => void; isOwner: boolean }) {
  const analysesByKat = useMemo(() => {
    const groups: Record<string, typeof paket.analyses> = {}
    for (const a of paket.analyses) {
      if (!groups[a.kategori]) groups[a.kategori] = []
      groups[a.kategori].push(a)
    }
    return groups
  }, [paket.analyses])

  const totalAnalyser = paket.analyses.length

  return (
    <Card hover style={{ display: 'flex', flexDirection: 'column', gap: 0 }}>
      <div style={{ marginBottom: 14 }}>
        <div style={{ display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 8 }}>
          <h2 style={{ fontSize: 17, lineHeight: 1.3, flex: 1 }}>{paket.name}</h2>
          {paket.status === 'publish'
            ? <span style={{ fontSize: 11, fontWeight: 700, padding: '3px 9px', borderRadius: 999, background: 'var(--green-bg)', color: 'var(--green-fg)', whiteSpace: 'nowrap', flexShrink: 0 }}>Publicerat</span>
            : <span style={{ fontSize: 11, fontWeight: 700, padding: '3px 9px', borderRadius: 999, background: 'var(--slate-bg)', color: 'var(--slate-fg)', whiteSpace: 'nowrap', flexShrink: 0 }}>Utkast</span>
          }
        </div>
        <div style={{ fontSize: 20, fontWeight: 700, color: 'var(--teal-700)', marginTop: 8 }}>
          {kr(paket.price)}
        </div>
      </div>

      <div style={{ borderTop: '1px solid var(--line)', paddingTop: 14, marginBottom: 16 }}>
        <div style={{ fontSize: 12.5, fontWeight: 600, color: 'var(--ink-faint)', marginBottom: 10 }}>
          {totalAnalyser} {totalAnalyser === 1 ? 'analys' : 'analyser'} ingår
        </div>
        {Object.keys(analysesByKat).slice(0, 3).map(kat => (
          <div key={kat} style={{ marginBottom: 8 }}>
            <div style={{ fontSize: 11.5, fontWeight: 700, color: 'var(--teal-700)', textTransform: 'uppercase', letterSpacing: '.04em', marginBottom: 4 }}>{kat}</div>
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: 4 }}>
              {analysesByKat[kat].slice(0, 6).map(a => (
                <span key={a.kod} style={{
                  fontSize: 11.5, padding: '2px 7px', borderRadius: 6,
                  background: 'var(--surface-2)', color: 'var(--ink-soft)',
                  fontFamily: 'var(--font-mono)',
                }}>
                  {a.kod}
                </span>
              ))}
              {analysesByKat[kat].length > 6 && (
                <span style={{ fontSize: 11.5, color: 'var(--ink-faint)', padding: '2px 4px' }}>+{analysesByKat[kat].length - 6}</span>
              )}
            </div>
          </div>
        ))}
        {Object.keys(analysesByKat).length > 3 && (
          <p style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 6 }}>
            +{Object.keys(analysesByKat).length - 3} fler kategorier
          </p>
        )}
      </div>

      {isOwner && (
        <Button variant="secondary" size="sm" onClick={onEdit} style={{ marginTop: 'auto' }}>
          Redigera analyser
        </Button>
      )}
    </Card>
  )
}

/* ===== Paket Editor ===== */
function PaketEditor({
  paket, currentUser, flash, onBack,
}: {
  paket: Paket
  currentUser: PortalUser
  flash: (msg: string) => void
  onBack: () => void
}) {
  const qc = useQueryClient()
  const [analyses, setAnalyses] = useState<{ kod: string; kategori: string; visningsnamn?: string; material?: string }[]>(
    paket.analyses.map(a => ({ kod: a.kod, kategori: a.kategori, visningsnamn: a.visningsnamn ?? undefined, material: a.material || undefined }))
  )
  const [addOpen, setAddOpen] = useState(false)
  const [katFilter, setKatFilter] = useState('all')
  const [search, setSearch] = useState('')
  const [saving, setSaving] = useState(false)

  const { data: catalog = [] } = useQuery({ queryKey: ['catalog', ''], queryFn: () => catalogApi.list('') })

  const groupedByKat = useMemo(() => {
    const groups: Record<string, typeof analyses> = {}
    for (const a of analyses) {
      if (!groups[a.kategori]) groups[a.kategori] = []
      groups[a.kategori].push(a)
    }
    return groups
  }, [analyses])

  const filteredCatalog = useMemo(() => {
    const included = new Set(analyses.map(a => a.kod))
    let list = catalog.filter(e => !included.has(e.kod))
    if (katFilter !== 'all') list = list.filter(e => e.kategori === katFilter)
    if (search) {
      const q = search.toLowerCase()
      list = list.filter(e => e.kod.toLowerCase().includes(q) || e.namn.toLowerCase().includes(q))
    }
    return list
  }, [catalog, analyses, katFilter, search])

  const addAnalysis = (entry: CatalogEntry) => {
    setAnalyses(v => [...v, { kod: entry.kod, kategori: entry.kategori, visningsnamn: entry.visningsnamn ?? undefined, material: entry.material || undefined }])
  }

  const removeAnalysis = (kod: string) => {
    setAnalyses(v => v.filter(a => a.kod !== kod))
  }

  const save = async () => {
    setSaving(true)
    try {
      await paketApi.update(paket.id, analyses.map(a => a.kod))
      qc.invalidateQueries({ queryKey: ['paket'] })
      flash(`${paket.name} uppdaterat`)
      onBack()
    } catch (e: any) {
      flash(e.message)
    } finally {
      setSaving(false)
    }
  }

  return (
    <div style={{ animation: 'fadeUp .35s ease' }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 14, marginBottom: 24 }}>
        <button
          onClick={onBack}
          style={{ background: 'none', border: 'none', cursor: 'pointer', padding: 6, borderRadius: 9, color: 'var(--ink-soft)', display: 'flex' }}
        >
          <Icon name="chevLeft" size={20} />
        </button>
        <div style={{ flex: 1 }}>
          <h1 style={{ fontSize: 20 }}>{paket.name}</h1>
          <p style={{ fontSize: 13, color: 'var(--ink-faint)', marginTop: 2 }}>
            {analyses.length} analyser · {kr(paket.price)}
          </p>
        </div>
        <Button variant="secondary" onClick={() => setAddOpen(true)} icon="plus">
          Lägg till analys
        </Button>
        <Button variant="primary" loading={saving} onClick={save}>
          Spara ändringar
        </Button>
      </div>

      {/* Inkluderade analyser */}
      {Object.keys(groupedByKat).length === 0 ? (
        <Card style={{ textAlign: 'center', padding: 40, color: 'var(--ink-faint)' }}>
          <Icon name="package" size={28} style={{ display: 'block', margin: '0 auto 10px', opacity: .3 }} />
          <p style={{ fontSize: 14, fontWeight: 600, marginBottom: 4 }}>Inga analyser tillagda</p>
          <p style={{ fontSize: 13 }}>Klicka på "Lägg till analys" för att välja från katalogen.</p>
        </Card>
      ) : (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
          {Object.entries(groupedByKat).map(([kat, entries]) => (
            <Card key={kat} padding={0}>
              <div style={{ padding: '14px 18px 10px', borderBottom: '1px solid var(--line)' }}>
                <div style={{ fontSize: 12.5, fontWeight: 700, color: 'var(--teal-700)', textTransform: 'uppercase', letterSpacing: '.04em' }}>
                  {kat}
                  <span style={{ marginLeft: 8, fontWeight: 600, color: 'var(--ink-faint)', textTransform: 'none', letterSpacing: 0 }}>
                    ({entries.length})
                  </span>
                </div>
              </div>
              <div>
                {entries.map((a, i) => (
                  <div
                    key={a.kod}
                    style={{
                      display: 'flex', alignItems: 'center', gap: 14,
                      padding: '11px 18px',
                      borderBottom: i < entries.length - 1 ? '1px solid var(--line)' : 'none',
                    }}
                  >
                    <span style={{
                      fontFamily: 'var(--font-mono)', fontSize: 12.5, fontWeight: 700,
                      color: 'var(--teal-700)', minWidth: 80,
                    }}>{a.kod}</span>
                    <div style={{ flex: 1 }}>
                      {a.visningsnamn && (
                        <div style={{ fontSize: 13.5, fontWeight: 600 }}>{a.visningsnamn}</div>
                      )}
                    </div>
                    {a.material && (
                      <span style={{ fontSize: 11.5, padding: '2px 8px', borderRadius: 999, background: 'var(--teal-50)', color: 'var(--teal-700)', fontWeight: 600 }}>
                        {a.material}
                      </span>
                    )}
                    <button
                      onClick={() => removeAnalysis(a.kod)}
                      style={{
                        background: 'none', border: 'none', cursor: 'pointer',
                        color: 'var(--ink-faint)', padding: 4, borderRadius: 6, display: 'flex',
                      }}
                      title="Ta bort analys"
                    >
                      <Icon name="x" size={15} />
                    </button>
                  </div>
                ))}
              </div>
            </Card>
          ))}
        </div>
      )}

      {/* Lägg till analys-modal */}
      <Modal
        open={addOpen}
        onClose={() => setAddOpen(false)}
        title="Lägg till analys"
        wide
        footer={
          <Button variant="secondary" onClick={() => setAddOpen(false)}>Stäng</Button>
        }
      >
        <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <div style={{ position: 'relative', flex: 1, minWidth: 200 }}>
              <span style={{ position: 'absolute', left: 10, top: '50%', transform: 'translateY(-50%)', color: 'var(--ink-faint)', display: 'flex', pointerEvents: 'none' }}>
                <Icon name="search" size={15} />
              </span>
              <input
                value={search}
                onChange={e => setSearch(e.target.value)}
                placeholder="Sök kod eller namn…"
                style={{ width: '100%', height: 40, padding: '0 10px 0 34px' }}
              />
            </div>
            <select
              value={katFilter}
              onChange={e => setKatFilter(e.target.value)}
              style={{ height: 40, padding: '0 12px', minWidth: 140 }}
            >
              <option value="all">Alla kategorier</option>
              {KATEGORIER.map(k => <option key={k} value={k}>{k}</option>)}
            </select>
          </div>

          <div style={{ maxHeight: 400, overflowY: 'auto', borderRadius: 10, border: '1px solid var(--line)' }}>
            {filteredCatalog.length === 0 ? (
              <div style={{ padding: 32, textAlign: 'center', color: 'var(--ink-faint)', fontSize: 13.5 }}>
                Inga analyser att lägga till (alla i katalogen är redan tillagda eller filtret ger inga träffar).
              </div>
            ) : (
              filteredCatalog.map((e, i) => (
                <div
                  key={e.kod}
                  style={{
                    display: 'flex', alignItems: 'center', gap: 12,
                    padding: '10px 14px',
                    borderBottom: i < filteredCatalog.length - 1 ? '1px solid var(--line)' : 'none',
                    cursor: 'pointer', transition: 'background .1s',
                  }}
                  onClick={() => addAnalysis(e)}
                  onMouseEnter={ev => (ev.currentTarget.style.background = 'var(--teal-50)')}
                  onMouseLeave={ev => (ev.currentTarget.style.background = 'transparent')}
                >
                  <span style={{ fontFamily: 'var(--font-mono)', fontSize: 12, fontWeight: 700, color: 'var(--teal-700)', minWidth: 70 }}>{e.kod}</span>
                  <div style={{ flex: 1 }}>
                    <div style={{ fontSize: 13.5 }}>{e.visningsnamn || e.namn}</div>
                    <div style={{ fontSize: 12, color: 'var(--ink-faint)' }}>{e.kategori}</div>
                  </div>
                  {e.material && (
                    <span style={{ fontSize: 11, padding: '2px 7px', borderRadius: 999, background: 'var(--surface-2)', color: 'var(--ink-soft)', fontWeight: 600 }}>{e.material}</span>
                  )}
                  <Icon name="plus" size={16} style={{ color: 'var(--teal)', flexShrink: 0 }} />
                </div>
              ))
            )}
          </div>
          <p style={{ fontSize: 12, color: 'var(--ink-faint)' }}>
            {filteredCatalog.length} analyser ej tillagda · Klicka på en rad för att lägga till
          </p>
        </div>
      </Modal>
    </div>
  )
}
