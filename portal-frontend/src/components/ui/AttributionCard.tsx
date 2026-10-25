import { Card } from './Card'
import { AdTouch, OrderAttribution } from '../../types'
import { fmtDateTime } from '../../lib/utils'

/** utm_content = Google Ads {matchtype}: e = exakt, p = fras, b = bred. */
const MATCHTYPE: Record<string, string> = { e: 'Exakt', p: 'Fras', b: 'Bred' }
const CLICK_ID: Record<string, string> = { gclid: 'gclid', gbraid: 'gbraid (iOS)', wbraid: 'wbraid (iOS)' }

function rows(t: AdTouch): [string, string][] {
  const out: [string, string | undefined][] = [
    ['Kampanj-ID', t.utm_campaign],
    ['Annonsgrupp-ID', t.utm_adgroup],
    ['Sökord', t.utm_term],
    ['Matchtyp', t.utm_content ? (MATCHTYPE[t.utm_content.toLowerCase()] ?? t.utm_content) : undefined],
    ['Annons-ID', t.utm_creative],
    ['Källa / medium', [t.utm_source, t.utm_medium].filter(Boolean).join(' / ') || undefined],
    ['Landningssida', t.landing_path],
    ['Kom från', t.referrer_domain],
    ['Klick-ID', t.clickId ? CLICK_ID[t.clickId] ?? t.clickId : undefined],
    ['Klickets tid', t.ts ? fmtDateTime(t.ts) : undefined],
  ]
  return out.filter((r): r is [string, string] => !!r[1])
}

function Column({ title, touch }: { title: string; touch: AdTouch | null }) {
  return (
    <div style={{ minWidth: 0 }}>
      <div style={{ fontSize: 12, fontWeight: 700, letterSpacing: '0.04em', color: 'var(--ink-faint)', textTransform: 'uppercase', marginBottom: 8 }}>
        {title}
      </div>
      {touch ? (
        <dl style={{ margin: 0, display: 'flex', flexDirection: 'column', gap: 7 }}>
          {rows(touch).map(([k, v]) => (
            <div key={k}>
              <dt style={{ fontSize: 11.5, color: 'var(--ink-faint)' }}>{k}</dt>
              <dd style={{ margin: 0, fontSize: 13.5, fontWeight: 600, wordBreak: 'break-word' }}>{v}</dd>
            </div>
          ))}
        </dl>
      ) : (
        <div style={{ fontSize: 13, color: 'var(--ink-faint)' }}>Ej sparat</div>
      )}
    </div>
  )
}

/** Annonsattribution för en order (bara ägare får fältet från servern). */
export function AttributionCard({ attribution }: { attribution: OrderAttribution }) {
  const same = !!attribution.first && !!attribution.last && attribution.first.ts === attribution.last.ts
  return (
    <Card>
      <h2 style={{ marginBottom: 6 }}>Annonsattribution</h2>
      <p style={{ margin: '0 0 14px', fontSize: 12, color: 'var(--ink-faint)', lineHeight: 1.45 }}>
        Sparas bara om kunden godkänt marknadsföringscookies. Visas endast för ägare.
      </p>
      <div style={{ display: 'grid', gridTemplateColumns: same ? '1fr' : '1fr 1fr', gap: 18 }}>
        {same ? (
          <Column title="Första och sista klicket (samma)" touch={attribution.last} />
        ) : (
          <>
            <Column title="Första klicket" touch={attribution.first} />
            <Column title="Sista klicket" touch={attribution.last} />
          </>
        )}
      </div>
    </Card>
  )
}
