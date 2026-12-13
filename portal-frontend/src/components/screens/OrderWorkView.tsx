import { ReactNode } from 'react'
import { Icon, IconName } from '../ui/Icon'

/**
 * Byggstenar till den nya arbetsvyn i orderdetaljen (flikar, rubrikfält, sticky header).
 * Själva innehållet (alla knappar och funktioner) ligger kvar i DetailScreen och återanvänds därifrån.
 */

export type NvTabKey = 'oversikt' | 'kontakt' | 'paket' | 'patient' | 'order'

export interface NvTab { key: NvTabKey; label: string; icon: IconName; badge?: number }

export type NvTone = 'soft' | 'solid' | 'done' | 'now' | 'todo' | 'lock'

const TONES: Record<NvTone, { bg: string; fg: string; bd: string }> = {
  soft:  { bg: 'var(--teal-50)',   fg: 'var(--teal-700)',  bd: 'var(--teal-100)' },
  solid: { bg: 'var(--teal)',      fg: '#fff',             bd: 'var(--teal)' },
  done:  { bg: 'var(--green-bg)',  fg: 'var(--green-fg)',  bd: 'transparent' },
  now:   { bg: 'var(--amber-bg)',  fg: 'var(--amber-fg)',  bd: 'transparent' },
  todo:  { bg: 'var(--surface-2)', fg: 'var(--ink-soft)',  bd: 'transparent' },
  lock:  { bg: 'var(--surface-2)', fg: 'var(--ink-faint)', bd: 'transparent' },
}

const TONE_WORD: Partial<Record<NvTone, string>> = { done: 'Klart', now: 'Aktuellt', todo: 'Att göra', lock: 'Låst' }

/** Kort med rubrikfält i färg. `mint` ger mintgrön botten (åtgärdskort, Att göra nu). */
export function NvSection({ title, tone = 'soft', mint, right, children, flat = true, id }: {
  title: string; tone?: NvTone; mint?: boolean; right?: ReactNode; children?: ReactNode; flat?: boolean; id?: string
}) {
  const t = TONES[tone]
  const strong = tone === 'solid'
  return (
    <section id={id} className="nv-section" style={{
      background: mint ? 'var(--teal-50)' : 'var(--surface)',
      border: strong ? '2px solid var(--teal)' : '1px solid var(--line)',
    }}>
      <div className="nv-band" style={{ background: t.bg, color: t.fg, borderBottom: `1px solid ${t.bd}` }}>
        <h2 style={{ margin: 0, fontSize: 14.5, fontWeight: 700, color: 'inherit' }}>{title}</h2>
        {right ?? (TONE_WORD[tone] ? <span style={{ fontSize: 11.5, fontWeight: 700, letterSpacing: '.03em' }}>{TONE_WORD[tone]}</span> : null)}
      </div>
      <div className={flat ? 'nv-body nv-flat' : 'nv-body'}>{children}</div>
    </section>
  )
}

/** Fliklist: längst ner på mobil, under headern på desktop. */
export function NvTabBar({ tabs, active, onChange, where }: {
  tabs: NvTab[]; active: NvTabKey; onChange: (k: NvTabKey) => void; where: 'top' | 'bottom'
}) {
  return (
    <nav aria-label="Orderflikar" className={where === 'bottom' ? 'nv-tabs-bottom hide-desktop' : 'nv-tabs-top hide-mobile'}>
      {tabs.map(t => {
        const on = t.key === active
        return (
          <button
            key={t.key} type="button" onClick={() => onChange(t.key)} aria-current={on ? 'page' : undefined}
            className={'nv-tab' + (on ? ' on' : '')}
          >
            <span className="nv-tab-icon"><Icon name={t.icon} size={where === 'bottom' ? 21 : 17} />
              {!!t.badge && t.badge > 0 && <span className="nv-badge">{t.badge > 9 ? '9+' : t.badge}</span>}
            </span>
            <span className="nv-tab-label">{t.label}</span>
          </button>
        )
      })}
    </nav>
  )
}

/** Utfällbar sida för huvudmenyn (mobil). Själva menyn skickas in från App. */
export function NvDrawer({ open, onClose, children }: { open: boolean; onClose: () => void; children: ReactNode }) {
  if (!open) return null
  return (
    <div className="nv-drawer" role="dialog" aria-label="Huvudmeny">
      <div className="nv-drawer-backdrop" onClick={onClose} />
      <div className="nv-drawer-panel">
        <button type="button" className="nv-iconbtn nv-drawer-close" aria-label="Stäng menyn" onClick={onClose}><Icon name="x" size={20} /></button>
        {children}
      </div>
    </div>
  )
}

const OLD_KEY = 'mbp_old_order_view'
export const readOldOrderView = (): boolean => { try { return localStorage.getItem(OLD_KEY) === '1' } catch { return false } }
export const writeOldOrderView = (v: boolean) => { try { if (v) localStorage.setItem(OLD_KEY, '1'); else localStorage.removeItem(OLD_KEY) } catch { /* ignore */ } }
/** Nya arbetsvyn gäller niptonline-ordrar; övriga varumärken behåller sin vy. */
export const usesNewOrderView = (brand: string | undefined, oldView: boolean) => brand === 'niptonline' && !oldView
