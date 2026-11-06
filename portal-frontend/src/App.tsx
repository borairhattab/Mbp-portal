import { useState, useEffect, useLayoutEffect, useCallback, useRef } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Sidebar, View } from './components/layout/Sidebar'
import { BottomNav } from './components/layout/BottomNav'
import { LoginScreen } from './components/screens/LoginScreen'
import { DashboardScreen } from './components/screens/DashboardScreen'
import { OrdersScreen } from './components/screens/OrdersScreen'
import { DetailScreen } from './components/screens/DetailScreen'
import { SettingsScreen } from './components/screens/SettingsScreen'
import { PaketScreen } from './components/screens/PaketScreen'
import { DeviationsScreen } from './components/screens/DeviationsScreen'
import { SurveyScreen } from './components/screens/SurveyScreen'
import { InvoicingScreen } from './components/screens/InvoicingScreen'
import { Toast } from './components/ui/Toast'
import { Avatar } from './components/ui/Avatar'
import { Icon } from './components/ui/Icon'
import { Menu, MenuItem, MenuDivider } from './components/ui/Menu'
import { NotificationBell } from './components/ui/NotificationBell'
import { PortalUser, Order, OrderEvent } from './types'
import { authApi, ordersApi, usersApi, eventsApi, deviationsApi } from './lib/api'
import { useInactivityLogout } from './hooks/useInactivityLogout'

// Webbläsarens refresh ska landa på samma ställe: aktuell vy, öppnad order och
// scrollposition sparas i sessionStorage (gäller bara den här fliken och rensas vid utloggning).
const NAV_KEY = 'mbp_portal_nav'
const VALID_VIEWS = ['dashboard', 'orders', 'detail', 'products', 'deviations', 'survey', 'invoicing', 'settings']
type SavedNav = { view: string; selectedId: number | null; scroll?: number }
function readNav(): SavedNav | null {
  try {
    const raw = sessionStorage.getItem(NAV_KEY)
    if (!raw) return null
    const n = JSON.parse(raw) as SavedNav
    if (!n || !VALID_VIEWS.includes(n.view)) return null
    if (n.view === 'detail' && !n.selectedId) return null
    return n
  } catch { return null }
}
function writeNav(patch: Partial<SavedNav>) {
  try {
    const cur = readNav() ?? { view: 'dashboard', selectedId: null }
    sessionStorage.setItem(NAV_KEY, JSON.stringify({ ...cur, ...patch }))
  } catch { /* sessionStorage kan vara avstängt – då startar portalen om från början */ }
}

export default function App() {
  const qc = useQueryClient()
  const [user, setUser]         = useState<PortalUser | null>(null)
  const [authLoading, setAuthLoading] = useState(true)
  const [view, setView]         = useState<View>('dashboard')
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const [detailFocus, setDetailFocus] = useState<string | null>(null)
  const [toast, setToast]       = useState<string | null>(null)
  const [inactiveWarn, setInactiveWarn] = useState(false)
  const mainRef = useRef<HTMLElement | null>(null)
  const pendingScroll = useRef<number | null>(null)
  // Scrollposition: en order öppnas alltid överst (annars ärvde den listans position), och går man
  // tillbaka från en order återställs listans position. Byte via menyn startar överst.
  const lastScroll = useRef(0)
  const prevView = useRef<View | null>(null)
  const viewScroll = useRef<Partial<Record<View, number>>>({})

  useEffect(() => {
    authApi.me()
      .then(u => { setUser(u); setAuthLoading(false) })
      .catch(() => setAuthLoading(false))
  }, [])

  const flash = useCallback((msg: string) => {
    setToast(msg)
    setTimeout(() => setToast(null), 3500)
  }, [])

  const { data: rawOrders, isLoading: ordersLoading } = useQuery<Order[]>({
    queryKey: ['orders'],
    // Hämtar ALLA sidor (50 per sida). Servern ger annars bara de 20 senaste, och sökning
    // (namn, ordernr, Provkit-ID m.m.) görs i webbläsaren – äldre ordrar skulle då aldrig hittas.
    queryFn: async () => {
      const PER = 50
      const seen = new Map<number, Order>()
      for (let page = 1; page <= 20; page++) {
        const res = await ordersApi.list({ per_page: PER, page })
        const arr = Array.isArray(res) ? res : []
        arr.forEach(o => seen.set(o.id, o))
        if (arr.length < PER) break
      }
      return [...seen.values()]
    },
    enabled: !!user,
    refetchInterval: 60_000,
    staleTime: 30_000,
  })
  const orders: Order[] = Array.isArray(rawOrders) ? rawOrders : []

  const { data: rawUsers } = useQuery<PortalUser[]>({
    queryKey: ['users'],
    queryFn: usersApi.list,
    enabled: !!user,
  })
  const portalUsers: PortalUser[] = Array.isArray(rawUsers) ? rawUsers : []

  const { data: unseenEvents } = useQuery<{ count: number; events: OrderEvent[] }>({
    queryKey: ['unseenEvents'],
    queryFn: eventsApi.unseen,
    enabled: !!user,
    refetchInterval: 60_000,
  })

  const { data: unhandledDeviations } = useQuery<{ count: number }>({
    queryKey: ['deviationUnhandledCount'],
    queryFn: deviationsApi.unhandledCount,
    enabled: !!user && user.role === 'agare',
    refetchInterval: 60_000,
  })

  const logout = useCallback(async () => {
    try { await authApi.logout() } catch {}
    setUser(null)
    setView('dashboard')
    setSelectedId(null)
    try { sessionStorage.removeItem(NAV_KEY); sessionStorage.removeItem('mbp_settings_tab') } catch { /* ignore */ }
    setInactiveWarn(false)
    qc.clear()
  }, [qc])

  useInactivityLogout(
    logout,
    useCallback(() => setInactiveWarn(true), []),
    useCallback(() => setInactiveWarn(false), []),
  )

  // Sätt initial historikpost när användaren loggar in – och återställ vyn efter refresh
  useEffect(() => {
    if (!user) return
    const saved = readNav()
    if (saved) {
      setView(saved.view as View)
      setSelectedId(saved.view === 'detail' ? saved.selectedId : null)
      pendingScroll.current = saved.scroll ?? null
      history.replaceState({ view: saved.view, selectedId: saved.view === 'detail' ? saved.selectedId : null }, '')
    } else {
      history.replaceState({ view: 'dashboard', selectedId: null }, '')
    }
  }, [!!user])

  // Spara var man är (vy + order). Nollställ sparad scroll när man byter vy.
  const restoredRef = useRef(false)
  useEffect(() => {
    if (!user) return
    if (!restoredRef.current) { restoredRef.current = true; if (readNav()) return }
    writeNav({ view, selectedId: view === 'detail' ? selectedId : null, scroll: 0 })
  }, [user, view, selectedId])

  useLayoutEffect(() => {
    const el = mainRef.current
    const prev = prevView.current
    prevView.current = view
    if (!el) return
    // lastScroll är värdet före bytet (webbläsaren hinner klämma scrollTop när innehållet byts)
    if (prev && prev !== 'detail') viewScroll.current[prev] = lastScroll.current
    const target = prev === 'detail' && view !== 'detail' ? (viewScroll.current[view] ?? 0) : 0
    el.scrollTop = target
    lastScroll.current = target
  }, [view, selectedId])

  // Spara scrollposition i huvudytan
  const onMainScroll = useCallback(() => {
    const el = mainRef.current
    if (el) { lastScroll.current = el.scrollTop; writeNav({ scroll: el.scrollTop }) }
  }, [])

  // Återställ scrollposition när innehållet har laddats efter refresh
  useEffect(() => {
    if (!user || ordersLoading || pendingScroll.current == null) return
    const top = pendingScroll.current
    pendingScroll.current = null
    if (!top) return
    const apply = () => { if (mainRef.current) mainRef.current.scrollTop = top }
    const t1 = setTimeout(apply, 80)
    const t2 = setTimeout(apply, 500)
    return () => { clearTimeout(t1); clearTimeout(t2) }
  }, [user, ordersLoading])

  // Sparad order som inte längre finns i listan – gå tillbaka till Beställningar
  useEffect(() => {
    if (view !== 'detail' || ordersLoading || !user) return
    if (selectedId && orders.length && !orders.some(o => o.id === selectedId)) {
      setView('orders'); setSelectedId(null)
    }
  }, [view, selectedId, ordersLoading, orders.length])

  // Hantera webbläsarens bakåt/framåt-knappar
  useEffect(() => {
    const onPop = (e: PopStateEvent) => {
      const s = e.state as { view: View; selectedId: number | null } | null
      if (s?.view) {
        setView(s.view)
        setSelectedId(s.selectedId ?? null)
      }
    }
    window.addEventListener('popstate', onPop)
    return () => window.removeEventListener('popstate', onPop)
  }, [])

  const openOrder = (id: number, focus: string | null = null) => {
    history.pushState({ view: 'detail', selectedId: id }, '')
    setDetailFocus(focus)
    setSelectedId(id)
    setView('detail' as View)
  }

  // Djuplänk från mejl: /portal/?order=<id> öppnar ordern direkt.
  const deepLinkedRef = useRef(false)
  useEffect(() => {
    if (deepLinkedRef.current || !user || ordersLoading) return
    const params = new URLSearchParams(window.location.search)
    // Djuplänk från enkätmejlet: /portal/?view=survey (bara ägare ser fliken).
    if (params.get('view') === 'survey' && user.role === 'agare') {
      deepLinkedRef.current = true
      handleNav('survey' as View)
      window.history.replaceState(history.state, '', window.location.pathname)
      return
    }
    const oid = parseInt(params.get('order') || '', 10)
    if (!oid) { deepLinkedRef.current = true; return }
    if (orders.some(o => o.id === oid)) {
      deepLinkedRef.current = true
      openOrder(oid)
      setDetailFocus(params.get('focus'))
      window.history.replaceState(history.state, '', window.location.pathname)
    } else if (orders.length) {
      deepLinkedRef.current = true // ordern finns inte i listan – loopa inte
    }
  }, [user, ordersLoading, orders])

  // Markera orderns nya händelser (hälsodeklaration/provtagning/meddelande
  // inkommen) som sedda så fort personal öppnar ordern.
  useEffect(() => {
    if (view !== 'detail' || !selectedId) return
    eventsApi.markSeen(selectedId)
      .then(() => {
        qc.invalidateQueries({ queryKey: ['unseenEvents'] })
        qc.invalidateQueries({ queryKey: ['orders'] })
      })
      .catch(() => {})
  }, [view, selectedId])

  const handleNav = (v: View) => {
    history.pushState({ view: v, selectedId: null }, '')
    setView(v)
    setDetailFocus(null)
    if (v !== 'detail' as View) setSelectedId(null)
  }

  const selectedOrder: Order | null = orders.find((o: Order) => o.id === selectedId) ?? null

  if (authLoading) {
    return (
      <div style={{ height: '100vh', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="var(--teal)" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ animation: 'spin .8s linear infinite' }}>
          <path d="M21 12a9 9 0 11-6.219-8.56" />
        </svg>
      </div>
    )
  }

  if (!user) {
    return (
      <>
        <LoginScreen onLogin={() => {
          authApi.me().then(u => setUser(u)).catch(() => {})
        }} />
        <Toast message={toast} />
      </>
    )
  }

  const newOrderCount = orders.filter((o: Order) => o.status === 'behandlas' && !o.giddir).length

  return (
    <div style={{ display: 'flex', height: '100vh', background: 'var(--bg)' }}>
      <div className="hide-mobile">
        <Sidebar
          view={view}
          onNav={handleNav}
          user={user}
          onLogout={logout}
          newCount={newOrderCount}
          deviationCount={unhandledDeviations?.count ?? 0}
        />
      </div>

      <main ref={mainRef} onScroll={onMainScroll} style={{ flex: 1, overflowY: 'auto', display: 'flex', flexDirection: 'column' }}>
        {/* Inaktivitetsvarning */}
        {inactiveWarn && (
          <div style={{
            background: '#FBF0DC', borderBottom: '1px solid #f0d080',
            padding: '10px clamp(16px, 4vw, 40px)',
            display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12,
          }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 9, fontSize: 13.5, color: '#99680F', fontWeight: 600 }}>
              <Icon name="clock" size={16} />
              Du loggas ut automatiskt om 2 minuter pga inaktivitet.
            </div>
            <button
              onClick={() => setInactiveWarn(false)}
              style={{ background: 'none', border: 'none', cursor: 'pointer', color: '#99680F', padding: 4, display: 'flex' }}
            >
              <Icon name="x" size={16} />
            </button>
          </div>
        )}

        {/* Toppbar */}
        <div className="hide-mobile" style={{
          position: 'sticky', top: 0, zIndex: 10,
          display: 'flex', justifyContent: 'flex-end', alignItems: 'center', gap: 10,
          padding: '10px clamp(16px, 4vw, 40px)',
          background: 'var(--bg)',
          borderBottom: '1px solid var(--line)',
        }}>
          <NotificationBell
            events={unseenEvents?.events ?? []}
            count={unseenEvents?.count ?? 0}
            onOpenOrder={openOrder}
          />
          <Menu
            align="right"
            width={220}
            trigger={
              <button style={{
                display: 'flex', alignItems: 'center', gap: 9,
                background: 'var(--surface)', border: '1.5px solid var(--line)',
                borderRadius: 11, padding: '6px 10px 6px 8px',
                cursor: 'pointer', transition: 'border-color .12s',
              }}
              onMouseEnter={e => (e.currentTarget.style.borderColor = 'var(--teal-200)')}
              onMouseLeave={e => (e.currentTarget.style.borderColor = 'var(--line)')}
              >
                <Avatar name={user.name} size={28} />
                <span style={{ fontSize: 13.5, fontWeight: 600, color: 'var(--ink)' }}>{user.name}</span>
                <Icon name="chevDown" size={13} style={{ color: 'var(--ink-faint)' }} />
              </button>
            }
          >
            <div style={{ padding: '6px 11px 8px' }}>
              <div style={{ fontSize: 13, fontWeight: 700, color: 'var(--ink)' }}>{user.name}</div>
              <div style={{ fontSize: 12, color: 'var(--ink-soft)' }}>{user.email}</div>
            </div>
            <MenuDivider />
            <MenuItem icon="settings" onClick={() => handleNav('settings')}>Inställningar</MenuItem>
            <MenuItem icon="shield"   onClick={() => handleNav('settings')}>Säkerhet & 2FA</MenuItem>
            <MenuDivider />
            <MenuItem icon="logout" danger onClick={logout}>Logga ut</MenuItem>
          </Menu>
        </div>

        <div style={{
          flex: 1,
          padding: 'clamp(16px, 4vw, 40px)',
          paddingBottom: 'calc(clamp(16px, 4vw, 40px) + 72px)',
        }}>
        {view === 'dashboard' && (
          <DashboardScreen
            orders={orders}
            onOpen={openOrder}
            onGoOrders={(brand) => {
              // Bär över varumärkesvalet från Översikt till Beställningar
              // (OrdersScreen läser mbp_orders_brand vid montering).
              if (brand) { try { localStorage.setItem('mbp_orders_brand', brand) } catch { /* ignore */ } }
              handleNav('orders')
            }}
            userName={user.name}
          />
        )}
        {view === 'orders' && (
          <OrdersScreen
            orders={orders}
            users={portalUsers}
            currentUser={user}
            onOpen={openOrder}
            onAssign={async (orderId, userId) => {
              try {
                await ordersApi.assign(orderId, userId)
                qc.invalidateQueries({ queryKey: ['orders'] })
              } catch (e: any) { flash(e.message) }
            }}
            loading={ordersLoading}
            onRefresh={() => qc.invalidateQueries({ queryKey: ['orders'] })}
            flash={flash}
          />
        )}
        {(view as string) === 'detail' && (
          <DetailScreen
            order={selectedOrder}
            users={portalUsers}
            currentUser={user}
            onBack={() => { setView('orders'); setSelectedId(null); setDetailFocus(null) }}
            onStatusChange={() => qc.invalidateQueries({ queryKey: ['orders'] })}
            onToggleGiddir={() => qc.invalidateQueries({ queryKey: ['orders'] })}
            onAddNote={() => qc.invalidateQueries({ queryKey: ['orders'] })}
            onSendEmail={() => {}}
            onAssign={async (orderId, userId) => {
              try {
                await ordersApi.assign(orderId, userId)
                qc.invalidateQueries({ queryKey: ['orders'] })
              } catch (e: any) { flash(e.message) }
            }}
            flash={flash}
            focusSection={detailFocus}
          />
        )}
        {view === 'products' && (
          <PaketScreen currentUser={user} flash={flash} />
        )}
        {view === 'deviations' && (
          <DeviationsScreen currentUser={user} flash={flash} onOpenOrder={openOrder} />
        )}
        {view === 'survey' && user.role === 'agare' && (
          <SurveyScreen flash={flash} />
        )}
        {view === 'invoicing' && user.role === 'agare' && (
          <InvoicingScreen flash={flash} onOpenOrder={openOrder} />
        )}
        {view === 'settings' && (
          <SettingsScreen currentUser={user} flash={flash} onLogout={logout} />
        )}
        </div>
      </main>

      <div className="hide-desktop">
        <BottomNav view={view} onNav={handleNav} newCount={newOrderCount} deviationCount={unhandledDeviations?.count ?? 0} isOwner={user.role === 'agare'} />
      </div>

      <Toast message={toast} />
    </div>
  )
}
