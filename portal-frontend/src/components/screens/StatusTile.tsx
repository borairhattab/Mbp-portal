import { Icon } from '../ui/Icon'

/**
 * Statusbricka i åtgärdskortet överst i orderdetaljen (Giddir, LabPortalen, Dr.Portal, PostNord, Remisser skickade).
 * Brickan visar i ord vad som hänt. Klick på själva brickan gör huvudhandlingen (öppna länken, skapa/skriv ut),
 * den lilla pilen uppe till höger öppnar menyn (markera, ångra, fler val).
 *   done  = gjort (grön bock)
 *   todo  = inte gjort (streckad ram)
 *   error = något gick fel (röd)
 */
export type TileKind = 'done' | 'todo' | 'error'

export function TileMark({ kind }: { kind: TileKind }) {
  if (kind === 'done') {
    return (
      <span aria-hidden style={{
        width: 18, height: 18, borderRadius: '50%', background: 'var(--green-fg)', color: '#fff',
        display: 'inline-flex', alignItems: 'center', justifyContent: 'center', flexShrink: 0, marginTop: 1,
      }}>
        <Icon name="check" size={12} />
      </span>
    )
  }
  return (
    <span aria-hidden style={{
      width: 18, height: 18, borderRadius: '50%', flexShrink: 0, marginTop: 1, boxSizing: 'border-box',
      border: `1.8px dashed ${kind === 'error' ? 'var(--danger)' : 'var(--ink-faint)'}`,
    }} />
  )
}

/** Pilknappen som öppnar brickans meny. Lägg den som `trigger` i en <Menu>, eller ge den egen onClick. */
export function TileMenuButton({ label, loading, ref, onClick, expanded }: {
  label: string; loading?: boolean; ref?: React.Ref<HTMLButtonElement>; onClick?: () => void; expanded?: boolean
}) {
  return (
    <button
      ref={ref} type="button" aria-label={label} title={label} onClick={onClick} aria-expanded={expanded}
      style={{
        width: 28, height: 28, borderRadius: 8, border: 'none', background: 'none', cursor: 'pointer',
        color: 'var(--ink-faint)', display: 'flex', alignItems: 'center', justifyContent: 'center', opacity: loading ? .5 : 1,
      }}
      onMouseEnter={e => { (e.currentTarget as HTMLElement).style.background = 'var(--surface-2)' }}
      onMouseLeave={e => { (e.currentTarget as HTMLElement).style.background = 'none' }}
    >
      <Icon name="chevDown" size={15} />
    </button>
  )
}

/** Liten pennknapp (Ändra) i åtgärdskortet. Som `trigger` i en <Menu> behövs ingen onClick. */
export function EditIconButton({ label, onClick }: { label: string; onClick?: () => void }) {
  return (
    <button
      type="button" aria-label={label} title={label} onClick={onClick}
      style={{
        width: 28, height: 28, borderRadius: 8, border: 'none', background: 'none', cursor: 'pointer',
        color: 'var(--ink-faint)', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', flexShrink: 0,
      }}
      onMouseEnter={e => { (e.currentTarget as HTMLElement).style.background = 'var(--surface-2)'; (e.currentTarget as HTMLElement).style.color = 'var(--ink)' }}
      onMouseLeave={e => { (e.currentTarget as HTMLElement).style.background = 'none'; (e.currentTarget as HTMLElement).style.color = 'var(--ink-faint)' }}
    >
      <Icon name="edit" size={14} />
    </button>
  )
}

/** Behållaren som gör brickorna till en sammanhållen remsa. Lägg <StatusTile> som barn. */
export function StatusStrip({ children }: { children: React.ReactNode }) {
  return (
    <div className="status-strip">
      <div className="status-strip-grid">{children}</div>
    </div>
  )
}

/** En cell i remsan. Utseendet (rad/rader, färger) styrs av klasserna .sc i global.css. */
export function StatusTile({ brand, kind, text, hint, title, ariaLabel, onMain, loading, chevron, children }: {
  brand: React.ReactNode
  kind: TileKind
  text: string
  /** Visas som tooltip (tar ingen plats i remsan). */
  hint?: string
  title?: string
  ariaLabel?: string
  onMain: () => void
  loading?: boolean
  /** Normalt <Menu trigger={<TileMenuButton …/>}>…</Menu> */
  chevron: React.ReactNode
  children?: React.ReactNode
}) {
  const tip = [title, hint].filter(Boolean).join(' · ')
  return (
    <div className={`sc ${kind}`}>
      <button type="button" className="sc-main" onClick={onMain} title={tip || undefined} aria-label={ariaLabel} disabled={loading}
        style={{ cursor: loading ? 'progress' : 'pointer', opacity: loading ? .7 : 1 }}>
        <TileMark kind={kind} />
        <span className="sc-brand">{brand}</span>
        <span className="sc-text">{text}</span>
      </button>
      <div className="sc-chev">{chevron}</div>
      {children}
    </div>
  )
}
