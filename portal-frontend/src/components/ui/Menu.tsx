import { useState, useRef, useEffect, useLayoutEffect } from 'react'
import { createPortal } from 'react-dom'
import { Icon, IconName } from './Icon'

interface MenuItemProps {
  icon?: IconName
  danger?: boolean
  onClick?: () => void
  children: React.ReactNode
  disabled?: boolean
}

export function MenuItem({ icon, danger, onClick, children, disabled }: MenuItemProps) {
  return (
    <button
      onClick={onClick}
      disabled={disabled}
      style={{
        width: '100%', textAlign: 'left', display: 'flex', alignItems: 'center', gap: 10,
        padding: '9px 13px', border: 'none', background: 'none', cursor: disabled ? 'not-allowed' : 'pointer',
        fontSize: 13.5, fontWeight: 500, fontFamily: 'inherit',
        color: danger ? 'var(--danger)' : 'var(--ink)',
        borderRadius: 8, transition: 'background .1s',
        opacity: disabled ? .5 : 1,
      }}
      onMouseEnter={e => !disabled && ((e.currentTarget as HTMLElement).style.background = 'var(--surface-2)')}
      onMouseLeave={e => ((e.currentTarget as HTMLElement).style.background = 'none')}
    >
      {icon && <Icon name={icon} size={16} style={{ color: danger ? 'var(--danger)' : 'var(--ink-soft)', flexShrink: 0 }} />}
      {children}
    </button>
  )
}

export function MenuDivider() {
  return <div style={{ height: 1, background: 'var(--line)', margin: '4px 8px' }} />
}

interface MenuProps {
  trigger: React.ReactNode
  children: React.ReactNode
  width?: number
  align?: 'left' | 'right'
}

export function Menu({ trigger, children, width = 200, align = 'right' }: MenuProps) {
  const [open, setOpen] = useState(false)
  const [pos, setPos] = useState<{ top: number; left: number } | null>(null)
  const ref = useRef<HTMLDivElement>(null)       // utlösaren
  const menuRef = useRef<HTMLDivElement>(null)   // själva menyn (ritas i document.body)

  // Menyn ritas via en portal med fast position, så att tabell- och kortbehållare med
  // overflow (t.ex. .table-scroll) inte klipper den när det bara finns någon enstaka rad.
  useLayoutEffect(() => {
    if (!open || !ref.current) { setPos(null); return }
    const t = ref.current.getBoundingClientRect()
    const menuH = menuRef.current?.offsetHeight ?? 0
    let left = align === 'right' ? t.right - width : t.left
    left = Math.max(8, Math.min(left, window.innerWidth - width - 8))
    let top = t.bottom + 6
    if (menuH && top + menuH > window.innerHeight - 8) top = Math.max(8, t.top - menuH - 6) // flippa uppåt
    setPos({ top, left })
  }, [open, align, width])

  useEffect(() => {
    if (!open) return
    const outside = (e: MouseEvent) => {
      const n = e.target as Node
      if (ref.current?.contains(n) || menuRef.current?.contains(n)) return
      setOpen(false)
    }
    const close = () => setOpen(false)
    // Sidan som rullas stänger menyn (den ligger fast och skulle hamna fel). Men rullar man INNE i menyn, t.ex. en lång
    // lista i klockan, ska den vara kvar. Scroll-händelser fångas på alla element, så avsändaren måste kontrolleras.
    const onScroll = (e: Event) => {
      if (menuRef.current && e.target instanceof Node && menuRef.current.contains(e.target)) return
      setOpen(false)
    }
    document.addEventListener('mousedown', outside)
    window.addEventListener('resize', close)
    window.addEventListener('scroll', onScroll, true)
    return () => {
      document.removeEventListener('mousedown', outside)
      window.removeEventListener('resize', close)
      window.removeEventListener('scroll', onScroll, true)
    }
  }, [open])

  return (
    <div ref={ref} style={{ position: 'relative', display: 'inline-block' }}>
      <div onClick={() => setOpen(v => !v)}>{trigger}</div>
      {open && createPortal(
        <div
          ref={menuRef}
          style={{
            position: 'fixed', top: pos?.top ?? 0, left: pos?.left ?? 0,
            visibility: pos ? 'visible' : 'hidden',
            width, background: 'var(--surface)',
            borderRadius: 12, border: '1px solid var(--line)',
            boxShadow: '0 8px 24px -8px rgba(20,40,45,.18)',
            zIndex: 200, padding: '5px',
            animation: 'fadeIn .12s ease',
          }}
          onClick={() => setOpen(false)}
        >
          {children}
        </div>,
        document.body
      )}
    </div>
  )
}
