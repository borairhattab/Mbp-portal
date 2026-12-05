import { Icon, IconName } from '../ui/Icon'
import { PortalUser } from '../../types'

export type View = 'dashboard' | 'orders' | 'detail' | 'survey' | 'telefoni' | 'shipments' | 'settings'

const NAV: { key: View; label: string; short?: string; icon: IconName; ownerOnly?: boolean; desktopOnly?: boolean }[] = [
  { key: 'dashboard',   label: 'Översikt',      icon: 'grid'     },
  { key: 'orders',      label: 'Beställningar', icon: 'receipt'  },
  { key: 'shipments',   label: 'Paket på väg',  short: 'Paket', icon: 'package' },
  { key: 'telefoni',    label: 'Telefoni',      icon: 'phone'    },
  { key: 'survey',      label: 'Enkät',         icon: 'trend', ownerOnly: true },
  { key: 'settings',    label: 'Inställningar', icon: 'settings' },
]

/** Menyval som rollen får se (servern skyddar dessutom varje ägarroute). */
export const navFor = (isOwner: boolean) => NAV.filter(n => !n.ownerOnly || isOwner)

interface Props {
  view: View
  onNav: (v: View) => void
  newCount: number
  deviationCount?: number
  telefoniCount?: number
  shipmentsCount?: number
  user: PortalUser
  onLogout: () => void
  lastSync?: string
}

export function Sidebar({ view, onNav, newCount, deviationCount = 0, telefoniCount = 0, shipmentsCount = 0, user, onLogout, lastSync }: Props) {
  return (
    <aside style={{
      width: 248, flex: '0 0 248px',
      background: 'var(--surface)', borderRight: '1px solid var(--line)',
      padding: '22px 16px', display: 'flex', flexDirection: 'column',
      position: 'sticky', top: 0, height: '100vh', overflow: 'auto',
    }}>
      <div style={{ padding: '4px 8px 22px', display: 'flex', alignItems: 'center', gap: 9 }}>
        {/* Droppikon */}
        <img
          src="https://minablodprover.se/wp-content/uploads/2026/01/LogoMB.png"
          alt="Mina Blodprover"
          style={{ height: 48, width: 'auto', maxWidth: 180, objectFit: 'contain' }}
        />
      </div>

      <nav style={{ display: 'flex', flexDirection: 'column', gap: 3 }}>
        {navFor(user.role === 'agare').map(n => {
          const active = view === n.key || (view === 'detail' && n.key === 'orders')
          const badge  = n.key === 'orders' ? newCount : n.key === 'settings' ? deviationCount : n.key === 'telefoni' ? telefoniCount : n.key === 'shipments' ? shipmentsCount : 0
          return (
            <button
              key={n.key}
              onClick={() => onNav(n.key)}
              className={active ? '' : 'nav-item'}
              style={{
                display: 'flex', alignItems: 'center', gap: 12,
                padding: '11px 12px', borderRadius: 11, border: 'none',
                cursor: 'pointer', fontSize: 14, fontWeight: 600,
                fontFamily: 'inherit', textAlign: 'left', width: '100%',
                transition: 'all .14s',
                background: active ? 'var(--teal-50)' : 'transparent',
                color: active ? 'var(--teal-700)' : 'var(--ink-soft)',
              }}
            >
              <Icon name={n.icon} size={19} style={{ opacity: active ? 1 : .8 }} />
              <span style={{ flex: 1 }}>{n.label}</span>
              {badge > 0 && (
                <span style={{
                  fontSize: 11.5, fontWeight: 700, padding: '1px 8px',
                  borderRadius: 999,
                  background: active ? 'var(--teal)' : 'var(--amber-bg)',
                  color: active ? '#fff' : 'var(--amber-fg)',
                }}>
                  {badge}
                </span>
              )}
            </button>
          )
        })}
      </nav>

      <div style={{ marginTop: 'auto' }}>
        <div style={{
          padding: 14,
          background: 'linear-gradient(150deg, var(--teal-50), transparent)',
          borderRadius: 14, border: '1px solid var(--teal-100)',
        }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 12.5, fontWeight: 700, color: 'var(--teal-700)' }}>
            <span style={{ width: 8, height: 8, borderRadius: 999, background: 'var(--green-fg)', boxShadow: '0 0 0 3px var(--green-bg)' }} />
            WooCommerce synkad
          </div>
          <div style={{ fontSize: 12, color: 'var(--ink-soft)', marginTop: 4 }}>
            {lastSync ? `Senast: ${lastSync}` : 'Ansluten'}
          </div>
        </div>
      </div>
    </aside>
  )
}

export { NAV }
