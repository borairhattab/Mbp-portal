import { Icon } from '../ui/Icon'
import { View, navFor } from './Sidebar'

interface Props {
  view: View
  onNav: (v: View) => void
  newCount: number
  deviationCount?: number
  telefoniCount?: number
  shipmentsCount?: number
  isOwner?: boolean
}

export function BottomNav({ view, onNav, newCount, deviationCount = 0, telefoniCount = 0, shipmentsCount = 0, isOwner = false }: Props) {
  return (
    <nav style={{
      position: 'fixed', bottom: 0, left: 0, right: 0, zIndex: 50,
      background: 'var(--surface)', borderTop: '1px solid var(--line)',
      display: 'flex', padding: 'calc(8px) 8px calc(8px + env(safe-area-inset-bottom))',
      boxShadow: '0 -4px 20px -12px rgba(20,40,45,.3)',
    }}>
      {navFor(isOwner).filter(n => !n.desktopOnly).map(n => {
        const active = view === n.key || (view === 'detail' && n.key === 'orders')
        const badge  = n.key === 'orders' ? newCount : n.key === 'settings' ? deviationCount : n.key === 'telefoni' ? telefoniCount : n.key === 'shipments' ? shipmentsCount : 0
        return (
          <button
            key={n.key}
            onClick={() => onNav(n.key)}
            style={{
              flex: 1, display: 'flex', flexDirection: 'column',
              alignItems: 'center', gap: 4,
              background: 'none', border: 'none', cursor: 'pointer',
              padding: '6px 4px', borderRadius: 12, fontFamily: 'inherit',
              color: active ? 'var(--teal-700)' : 'var(--ink-soft)',
              minHeight: 44,
            }}
          >
            <span style={{ position: 'relative' }}>
              <Icon name={n.icon} size={22} stroke={active ? 2.2 : 2} />
              {badge > 0 && (
                <span style={{
                  position: 'absolute', top: -4, right: -8,
                  fontSize: 10, fontWeight: 700,
                  minWidth: 16, height: 16, padding: '0 4px',
                  borderRadius: 999, background: '#C9483F', color: '#fff',
                  display: 'flex', alignItems: 'center', justifyContent: 'center',
                }}>
                  {badge}
                </span>
              )}
            </span>
            <span style={{ fontSize: 11, fontWeight: 600 }}>{n.short ?? n.label}</span>
          </button>
        )
      })}
    </nav>
  )
}
