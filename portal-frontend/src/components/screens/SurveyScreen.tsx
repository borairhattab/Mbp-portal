import { useState } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { SurveySummary, SurveyQuestionStat, SurveyReview, SurveyReviewStatus } from '../../types'
import { surveyApi } from '../../lib/api'
import { fmtDate } from '../../lib/utils'

interface Props {
  flash: (msg: string) => void
}

const reviewLabel = (r: SurveyReview) => `Kvinna, ${r.age} år`

export function SurveyScreen({ flash }: Props) {
  const qc = useQueryClient()
  const { data, isLoading, error } = useQuery<SurveySummary>({
    queryKey: ['survey-summary'],
    queryFn: surveyApi.summary,
  })

  const setStatus = useMutation({
    mutationFn: (v: { id: number; status: SurveyReviewStatus }) => surveyApi.setReviewStatus(v.id, v.status),
    onSuccess: (_r, v) => {
      qc.invalidateQueries({ queryKey: ['survey-summary'] })
      flash(v.status === 'approved' ? 'Omdömet är godkänt och visas på sajten.' : v.status === 'rejected' ? 'Omdömet är borttaget från sajten.' : 'Omdömet är återställt.')
    },
    onError: (e: Error) => flash(e.message),
  })

  const sections: string[] = []
  data?.questions.forEach(q => { if (!sections.includes(q.section)) sections.push(q.section) })

  const rate = data && data.delivered > 0 ? Math.round((data.answered / data.delivered) * 100) : null
  const nps = data?.questions.find(q => q.key === 'nps')
  const trust = data?.questions.find(q => q.key === 'trust')

  return (
    <div style={{ animation: 'fadeUp .35s ease' }}>
      <div style={{ marginBottom: 24 }}>
        <h1 style={{ marginBottom: 4 }}>Enkät</h1>
        <p style={{ fontSize: 13.5, color: 'var(--ink-soft)' }}>
          Svar från patienter efter att provsvaret levererats. Svaren är anonyma och kopplas inte till en order.
        </p>
      </div>

      {isLoading && <p style={{ color: 'var(--ink-soft)' }}>Laddar…</p>}
      {error && <Card><p style={{ color: 'var(--danger)' }}>Kunde inte hämta enkätsvaren.</p></Card>}

      {data && (
        <>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(170px, 1fr))', gap: 14, marginBottom: 24 }}>
            <Stat label="Svar" value={String(data.responses)}
              sub={data.firstDate ? `${fmtDate(data.firstDate)} – ${fmtDate(data.lastDate!)}` : 'Inga än'} />
            <Stat label="Svarsfrekvens" value={rate === null ? '–' : `${rate} %`}
              sub={`${data.answered} av ${data.delivered} levererade`} />
            <Stat label="NPS" value={nps?.score == null ? '–' : String(nps.score)}
              sub={nps ? `${nps.count} svar` : ''} />
            <Stat label="Trygghet (snitt av 5)" value={trust?.avg == null ? '–' : String(trust.avg).replace('.', ',')}
              sub={trust ? `${trust.count} svar` : ''} />
          </div>

          {data.responses > 0 && data.responses < 10 && (
            <Card style={{ marginBottom: 24, background: 'var(--amber-bg)', borderColor: 'transparent' }} padding={14}>
              <p style={{ fontSize: 13.5, color: 'var(--amber-fg)' }}>
                Färre än 10 svar hittills – tolka snitt och procent med försiktighet.
              </p>
            </Card>
          )}

          <Reviews reviews={data.reviews} busy={setStatus.isPending}
            onSet={(id, status) => setStatus.mutate({ id, status })} />

          {sections.map(sec => (
            <div key={sec} style={{ marginBottom: 28 }}>
              <h2 style={{ fontSize: 17, marginBottom: 12 }}>{sec}</h2>
              <div style={{ display: 'grid', gap: 14 }}>
                {data.questions.filter(q => q.section === sec).map(q => <Question key={q.key} q={q} />)}
              </div>
            </div>
          ))}
        </>
      )}
    </div>
  )
}

function Stat({ label, value, sub }: { label: string; value: string; sub?: string }) {
  return (
    <Card padding={16}>
      <div style={{ fontSize: 12.5, color: 'var(--ink-soft)', fontWeight: 600 }}>{label}</div>
      <div style={{ fontSize: 28, fontWeight: 700, color: 'var(--ink)', margin: '2px 0' }}>{value}</div>
      {sub && <div style={{ fontSize: 12, color: 'var(--ink-faint)' }}>{sub}</div>}
    </Card>
  )
}

/* ===== Omdömen som patienter gett samtycke till att visa på sajten ===== */

function Reviews({ reviews, onSet, busy }: {
  reviews: SurveyReview[]
  onSet: (id: number, status: SurveyReviewStatus) => void
  busy: boolean
}) {
  const pending  = reviews.filter(r => r.status === 'pending')
  const approved = reviews.filter(r => r.status === 'approved')
  const rejected = reviews.filter(r => r.status === 'rejected')
  if (!reviews.length) return null

  return (
    <div style={{ marginBottom: 28 }}>
      <h2 style={{ fontSize: 17, marginBottom: 4 }}>Omdömen till webbplatsen</h2>
      <p style={{ fontSize: 13, color: 'var(--ink-soft)', marginBottom: 12 }}>
        Patienten har själv godkänt att svaret på "Vad var bäst?" visas tillsammans med åldern. Inget visas på sajten förrän du godkänner det.
        Begär en patient att få sitt omdöme borttaget: sök upp det här och välj "Ta bort".
      </p>

      <ReviewGroup title={`Väntar på godkännande (${pending.length})`} items={pending} busy={busy}
        actions={r => (
          <>
            <Button size="sm" variant="primary" icon="check" disabled={busy} onClick={() => onSet(r.id, 'approved')}>Godkänn</Button>
            <Button size="sm" variant="secondary" disabled={busy} onClick={() => onSet(r.id, 'rejected')}>Avvisa</Button>
          </>
        )} />
      <ReviewGroup title={`Visas på sajten (${approved.length})`} items={approved} busy={busy}
        actions={r => <Button size="sm" variant="secondary" icon="trash" disabled={busy} onClick={() => onSet(r.id, 'rejected')}>Ta bort</Button>} />
      <ReviewGroup title={`Avvisade / borttagna (${rejected.length})`} items={rejected} busy={busy} collapsed
        actions={r => <Button size="sm" variant="ghost" icon="reset" disabled={busy} onClick={() => onSet(r.id, 'pending')}>Återställ</Button>} />
    </div>
  )
}

function ReviewGroup({ title, items, actions, collapsed, busy }: {
  title: string
  items: SurveyReview[]
  actions: (r: SurveyReview) => React.ReactNode
  collapsed?: boolean
  busy: boolean
}) {
  const [open, setOpen] = useState(!collapsed)
  if (!items.length) return null
  return (
    <div style={{ marginBottom: 14, opacity: busy ? .7 : 1 }}>
      <button onClick={() => setOpen(o => !o)} style={{
        background: 'none', border: 'none', padding: 0, cursor: 'pointer', fontFamily: 'inherit',
        fontSize: 13.5, fontWeight: 700, color: 'var(--ink-soft)', marginBottom: 8,
      }}>
        {open ? '▾' : '▸'} {title}
      </button>
      {open && (
        <div style={{ display: 'grid', gap: 10 }}>
          {items.map(r => (
            <Card key={r.id} padding={16}>
              <p style={{ fontSize: 14.5, color: 'var(--ink)', lineHeight: 1.55, whiteSpace: 'pre-wrap', marginBottom: 8 }}>”{r.text}”</p>
              <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, flexWrap: 'wrap' }}>
                <span style={{ fontSize: 12.5, color: 'var(--ink-soft)' }}>
                  <strong>{reviewLabel(r)}</strong> · svarade {fmtDate(r.date)}
                </span>
                <span style={{ display: 'flex', gap: 8 }}>{actions(r)}</span>
              </div>
            </Card>
          ))}
        </div>
      )}
    </div>
  )
}

/* ===== En fråga med sammanställning ===== */

function Question({ q }: { q: SurveyQuestionStat }) {
  return (
    <Card padding={18}>
      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, marginBottom: 10 }}>
        <div style={{ fontSize: 14.5, fontWeight: 650, color: 'var(--ink)' }}>{q.label}</div>
        <div style={{ fontSize: 12.5, color: 'var(--ink-faint)', whiteSpace: 'nowrap' }}>{q.count} svar</div>
      </div>

      {q.count === 0 && <p style={{ fontSize: 13, color: 'var(--ink-faint)' }}>Inga svar än.</p>}

      {q.count > 0 && (q.type === 'rating' || q.type === 'nps') && (
        <>
          <div style={{ fontSize: 13, color: 'var(--ink-soft)', marginBottom: 8 }}>
            Snitt <strong style={{ color: 'var(--ink)' }}>{String(q.avg).replace('.', ',')}</strong> av {q.type === 'nps' ? 10 : 5}
            {q.type === 'nps' && q.score != null && <> · NPS <strong style={{ color: 'var(--ink)' }}>{q.score}</strong></>}
          </div>
          <Bars entries={Object.entries(q.dist ?? {})} total={q.count} />
          {(q.comments?.length ?? 0) > 0 && (
            <div style={{ marginTop: 14 }}>
              <div style={{ fontSize: 12.5, fontWeight: 700, color: 'var(--ink-soft)', marginBottom: 8 }}>
                Kommentarer från låga betyg
              </div>
              <Quotes items={q.comments!} />
            </div>
          )}
        </>
      )}

      {q.count > 0 && (q.type === 'radio' || q.type === 'multi') && (
        <>
          <Bars entries={Object.entries(q.counts ?? {})} total={q.count} />
          {(q.comments?.length ?? 0) > 0 && (
            <div style={{ marginTop: 14 }}>
              <div style={{ fontSize: 12.5, fontWeight: 700, color: 'var(--ink-soft)', marginBottom: 8 }}>
                Kommentarer under "Annat"
              </div>
              <Quotes items={q.comments!} />
            </div>
          )}
        </>
      )}

      {q.count > 0 && q.type === 'text' && <Quotes items={q.items ?? []} />}
    </Card>
  )
}

function Bars({ entries, total }: { entries: [string, number][]; total: number }) {
  return (
    <div style={{ display: 'grid', gap: 6 }}>
      {entries.map(([label, n]) => (
        <div key={label} style={{ display: 'grid', gridTemplateColumns: 'minmax(70px, 38%) 1fr 56px', alignItems: 'center', gap: 10, fontSize: 13 }}>
          <span style={{ color: 'var(--ink-soft)' }}>{label}</span>
          <span style={{ background: 'var(--teal-50)', borderRadius: 999, height: 8, overflow: 'hidden' }}>
            <span style={{ display: 'block', height: '100%', width: `${total ? (n / total) * 100 : 0}%`, background: 'var(--teal)' }} />
          </span>
          <span style={{ color: 'var(--ink)', textAlign: 'right' }}>{n} ({total ? Math.round((n / total) * 100) : 0} %)</span>
        </div>
      ))}
    </div>
  )
}

function Quotes({ items }: { items: { date: string; text: string; score?: number }[] }) {
  const [all, setAll] = useState(false)
  const shown = all ? items : items.slice(0, 5)
  return (
    <div style={{ display: 'grid', gap: 10 }}>
      {shown.map((it, i) => (
        <div key={i} style={{ borderLeft: '3px solid var(--teal-100)', paddingLeft: 12 }}>
          <div style={{ fontSize: 14, color: 'var(--ink)', lineHeight: 1.55, whiteSpace: 'pre-wrap' }}>{it.text}</div>
          <div style={{ fontSize: 12, color: 'var(--ink-faint)', marginTop: 2 }}>{it.score != null && <>Betyg {it.score} av 5 · </>}{fmtDate(it.date)}</div>
        </div>
      ))}
      {items.length > 5 && (
        <Button size="sm" variant="ghost" onClick={() => setAll(a => !a)}>
          {all ? 'Visa färre' : `Visa alla ${items.length}`}
        </Button>
      )}
    </div>
  )
}
