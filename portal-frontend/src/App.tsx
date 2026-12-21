import { useState, useEffect, useLayoutEffect, useCallback, useRef } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Sidebar, View } from './components/layout/Sidebar'
import { BottomNav } from './components/layout/BottomNav'
import { LoginScreen } from './components/screens/LoginScreen'
import { DashboardScreen } from './components/screens/DashboardScreen'
import { OrdersScreen, ORDERS_VIEW_KEY } from './components/screens/OrdersScreen'
import { DetailScreen } from './components/screens/DetailScreen'
import { readOldOrderView, writeOldOrderView, usesNewOrderView } from './components/screens/OrderWorkView'
import { SettingsScreen } from './components/screens/SettingsScreen'
import { SurveyScreen } from './components/screens/SurveyScreen'
import { TelefoniScreen } from './components/screens/TelefoniScreen'
import { ShipmentsScreen } from './components/screens/ShipmentsScreen'
import { Toast } from './components/ui/Toast'
import { Avatar } from './components/ui/Avatar'
import { Icon } from './components/ui/Icon'
import { Menu, MenuItem, MenuDivider } from './components/ui/Menu'
import { NotificationBell } from './components/ui/NotificationBell'
import { PortalUser, Order, OrderEvent, TelephonyStatus, Brand } from './types'
import { authApi, setUnauthorizedHandler, ordersApi, usersApi, eventsApi, deviationsApi, telephonyApi, shipmentsApi, ShipmentSummary } from './lib/api'
import { useInactivityLogout } from './hooks/useInactivityLogout'
import { isNewOrder, hasOpenCorrection } from './lib/brands'

// Webbläsarens refresh ska landa på samma ställe: aktuell vy, öppnad order och
// scrollposition sparas i sessionStorage (gäller bara den här fliken och rensas vid utloggning).
const NAV_KEY = 'mbp_portal_nav'
const VALID_VIEWS = ['dashboard', 'orders', 'detail', 'survey', 'telefoni', 'shipments', 'settings']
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
  const [oldOrderView, setOldOrderViewState] = useState<boolean>(readOldOrderView)
  const setOldOrderView = (v: boolean) => { writeOldOrderView(v); setOldOrderViewState(v) }
  const [toast, setToast]       = useState<string | null>(null)
  const [inactiveWarn, setInactiveWarn] = useState(false)
  const [sessionExpired, setSessionExpired] = useState(false)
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
    // Kommer man tillbaka till fliken hämtas listan direkt (om den är äldre än 30 s) i stället
    // för att man väntar på nästa intervall. Datan byts på plats – ingen omladdning, ingen scroll.
    refetchOnWindowFocus: true,
  })
  const orders: Order[] = Array.isArray(rawOrders) ? rawOrders : []

  const { data: rawUsers } = useQuery<PortalUser[]>({
    queryKey: ['users'],
    queryFn: usersApi.list,
    enabled: !!user,
  })
  const portalUsers: PortalUser[] = Array.isArray(rawUsers) ? rawUsers : []

  const { data: unseenEvents } = useQuery<{ count: number; brandCounts?: Record<Brand, number>; events: OrderEvent[] }>({
    queryKey: ['unseenEvents'],
    queryFn: eventsApi.unseen,
    enabled: !!user,
    // Den här frågan är liten och billig, så den körs ofta (bara medan fliken syns) och direkt när
    // man kommer tillbaka till fliken. Ändras den hämtas den tunga orderlistan om (se nedan).
    refetchInterval: 15_000,
    refetchOnWindowFocus: true,
  })

  // Ny aktivitet från en patient (hälsodeklaration, provtagningstid, meddelande, SMS-svar) →
  // hämta orderlistan direkt i stället för att vänta på 60-sekundersintervallet.
  // (Bara osedda räknas: att klockan även visar sedda händelser ska inte hämta om orderlistan i onödan.)
  const unseenSig = unseenEvents ? `${unseenEvents.count}|${unseenEvents.events.filter(e => !e.seen).map(e => e.id).join(',')}` : null
  const prevUnseenSig = useRef<string | null>(null)
  useEffect(() => {
    if (unseenSig === null) return
    if (prevUnseenSig.current !== null && prevUnseenSig.current !== unseenSig) {
      qc.invalidateQueries({ queryKey: ['orders'] })
    }
    prevUnseenSig.current = unseenSig
  }, [unseenSig, qc])

  const { data: telephonyStatus } = useQuery<TelephonyStatus>({
    queryKey: ['telephonyStatus'],
    queryFn: telephonyApi.status,
    enabled: !!user,
    refetchInterval: 30_000,
  })

  const { data: unhandledDeviations } = useQuery<{ count: number }>({
    queryKey: ['deviationUnhandledCount'],
    queryFn: deviationsApi.unhandledCount,
    enabled: !!user && user.role === 'agare',
    refetchInterval: 60_000,
  })

  // Paket på väg: antal som kräver åtgärd (oinlämnat kit, retur som uteblir, stoppade paket) visas som siffra i menyn.
  const { data: shipSummary } = useQuery<ShipmentSummary>({
    queryKey: ['shipSummary'],
    queryFn: shipmentsApi.summary,
    enabled: !!user,
    refetchInterval: 60_000,
  })

  const logout = useCallback(async () => {
    try { await authApi.logout() } catch {}
    setUser(null)
    setView('dashboard')
    setSelectedId(null)
    try { sessionStorage.removeItem(NAV_KEY); sessionStorage.removeItem('mbp_settings_tab'); sessionStorage.removeItem(ORDERS_VIEW_KEY) } catch { /* ignore */ }
    setInactiveWarn(false)
    qc.clear()
  }, [qc])

  // Servern säger 401 mitt i en session (inloggningen har gått ut): skicka till inloggningen med ett tydligt besked
  // i stället för att låta portalen se inloggad ut medan varje knapp ger "Unauthorized".
  useEffect(() => {
    if (!user) { setUnauthorizedHandler(null); return }
    let done = false
    setUnauthorizedHandler(() => {
      if (done) return
      done = true
      setSessionExpired(true)
      setUser(null)
      setView('dashboard')
      setSelectedId(null)
      try { sessionStorage.removeItem(NAV_KEY); sessionStorage.removeItem('mbp_settings_tab'); sessionStorage.removeItem(ORDERS_VIEW_KEY) } catch { /* ignore */ }
      setInactiveWarn(false)
      qc.clear()
    })
    return () => setUnauthorizedHandler(null)
  }, [user, qc])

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

  // Klockan: bocka av eller gör en enskild händelse oläst. Visas direkt (optimistiskt) och hämtas sedan om.
  const toggleEventSeen = useCallback((ev: OrderEvent) => {
    const makeSeen = !ev.seen
    qc.setQueryData<{ count: number; brandCounts?: Record<Brand, number>; events: OrderEvent[] }>(['unseenEvents'], old => old && ({
      count: Math.max(0, old.count + (makeSeen ? -1 : 1)),
      brandCounts: old.brandCounts && ev.brand ? { ...old.brandCounts, [ev.brand]: Math.max(0, old.brandCounts[ev.brand] + (makeSeen ? -1 : 1)) } : old.brandCounts,
      events: old.events.map(e => e.id === ev.id ? { ...e, seen: makeSeen } : e),
    }))
    ;(makeSeen ? eventsApi.markEventSeen(ev.id) : eventsApi.markEventUnread(ev.id))
      .catch(() => flash('Kunde inte uppdatera aktiviteten'))
      .finally(() => {
        qc.invalidateQueries({ queryKey: ['unseenEvents'] })
        qc.invalidateQueries({ queryKey: ['orders'] })
      })
  }, [qc, flash])

  const handleNav = (v: View) => {
    // Orderlistans filter/sortering ska följa med tillbaka från en order, men inte hänga kvar när man går till en annan del.
    if (!((view as string) === 'detail' && v === 'orders')) { try { sessionStorage.removeItem(ORDERS_VIEW_KEY) } catch { /* ignore */ } }
    history.pushState({ view: v, selectedId: null }, '')
    setView(v)
    setDetailFocus(null)
    if (v !== 'detail' as View) setSelectedId(null)
  }

  const selectedOrder: Order | null = orders.find((o: Order) => o.id === selectedId) ?? null
  // Nya arbetsvyn har egen header och egna flikar längst ner, så appens mobilfält och bottennavigering döljs då
  const nvActive = (view as string) === 'detail' && !!selectedOrder && usesNewOrderView(selectedOrder.brand, oldOrderView)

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
        <LoginScreen notice={sessionExpired ? 'Din inloggning har gått ut. Logga in igen.' : undefined} onLogin={() => {
          authApi.me().then(u => { setSessionExpired(false); setUser(u) }).catch(() => {})
        }} />
        <Toast message={toast} />
      </>
    )
  }

  const newOrderCount = orders.filter(o => isNewOrder(o) || hasOpenCorrection(o)).length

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
          telefoniCount={telephonyStatus?.unread ?? 0}
          shipmentsCount={shipSummary?.flagged ?? 0}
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

        {/* Toppbar – mobil: bara notisklockan (användarmenyn finns under Inställningar) */}
        {!nvActive && <div className="hide-desktop" style={{
          position: 'sticky', top: 0, zIndex: 10,
          display: 'flex', justifyContent: 'space-between', alignItems: 'center',
          padding: 'calc(8px + env(safe-area-inset-top)) 16px 8px',
          background: 'var(--bg)',
          borderBottom: '1px solid var(--line)',
        }}>
          {(view as string) === 'detail' ? (
            <button
              onClick={() => { setView('orders'); setSelectedId(null); setDetailFocus(null) }}
              style={{
                display: 'flex', alignItems: 'center', gap: 7,
                background: 'none', border: 'none', cursor: 'pointer',
                fontSize: 14, fontWeight: 600, color: 'var(--ink-soft)',
                padding: '8px 4px 8px 0',
              }}
            >
              <Icon name="arrowLeft" size={16} /> Alla beställningar
            </button>
          ) : <span />}
          <NotificationBell
            events={unseenEvents?.events ?? []}
            count={unseenEvents?.count ?? 0}
            brandCounts={unseenEvents?.brandCounts}
            onOpenOrder={openOrder}
            onToggleSeen={toggleEventSeen}
          />
        </div>}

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
            brandCounts={unseenEvents?.brandCounts}
            onOpenOrder={openOrder}
            onToggleSeen={toggleEventSeen}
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
            onGoOrders={(brand, market) => {
              // Bär över varumärkesvalet (och marknaden, svensk/norsk) från Översikt till Beställningar
              // (OrdersScreen läser mbp_orders_brand och mbp_orders_market vid montering).
              if (brand) { try { localStorage.setItem('mbp_orders_brand', brand); localStorage.setItem('mbp_orders_market', market ?? 'SE') } catch { /* ignore */ } }
              handleNav('orders')
            }}
            userName={user.name}
            isOwner={user.role === 'agare'}
            onGoEconomy={() => { try { sessionStorage.setItem('mbp_settings_tab', 'ekonomi') } catch { /* ignore */ } handleNav('settings') }}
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
            // key: ny order = ny komponent. Annars ligger per-order-state kvar (öppnad hälsodeklaration, visat personnummer,
            // lokala markeringar, meddelandeutkast) när man hoppar mellan ordrar, t.ex. från klockan.
            key={selectedId ?? 'none'}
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
            oldView={oldOrderView}
            onSetOldView={setOldOrderView}
            bell={
              <NotificationBell
                events={unseenEvents?.events ?? []}
                count={unseenEvents?.count ?? 0}
                brandCounts={unseenEvents?.brandCounts}
                onOpenOrder={openOrder}
                onToggleSeen={toggleEventSeen}
              />
            }
            mobileMenu={
              <Sidebar
                view={view}
                onNav={handleNav}
                user={user}
                onLogout={logout}
                newCount={newOrderCount}
                deviationCount={unhandledDeviations?.count ?? 0}
                telefoniCount={telephonyStatus?.unread ?? 0}
                shipmentsCount={shipSummary?.flagged ?? 0}
              />
            }
          />
        )}
        {view === 'shipments' && (
          <ShipmentsScreen flash={flash} onOpenOrder={openOrder} />
        )}
        {view === 'telefoni' && (
          <TelefoniScreen currentUser={user} flash={flash} onOpenOrder={openOrder} />
        )}
        {view === 'survey' && user.role === 'agare' && (
          <SurveyScreen flash={flash} />
        )}
        {view === 'settings' && (
          <SettingsScreen currentUser={user} flash={flash} onLogout={logout} onOpenOrder={openOrder} deviationCount={unhandledDeviations?.count ?? 0} />
        )}
        </div>
      </main>

      {!nvActive && <div className="hide-desktop">
        <BottomNav view={view} onNav={handleNav} newCount={newOrderCount} deviationCount={unhandledDeviations?.count ?? 0} telefoniCount={telephonyStatus?.unread ?? 0} shipmentsCount={shipSummary?.flagged ?? 0} isOwner={user.role === 'agare'} />
      </div>}

      <Toast message={toast} />
    </div>
  )
}
