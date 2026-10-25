import { useState, useRef, useEffect } from 'react'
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
  const ref = useRef<HTMLDivElement>(null)

  useEffect(() => {
    const handler = (e: MouseEvent) => {
      if (ref.current && !ref.current.contains(e.target as Node)) setOpen(false)
    }
    document.addEventListener('mousedown', handler)
    return () => document.removeEventListener('mousedown', handler)
  }, [])

  return (
    <div ref={ref} style={{ position: 'relative', display: 'inline-block' }}>
      <div onClick={() => setOpen(v => !v)}>{trigger}</div>
      {open && (
        <div
          style={{
            position: 'absolute', top: 'calc(100% + 6px)',
            [align === 'right' ? 'right' : 'left']: 0,
            width, background: 'var(--surface)',
            borderRadius: 12, border: '1px solid var(--line)',
            boxShadow: '0 8px 24px -8px rgba(20,40,45,.18)',
            zIndex: 200, padding: '5px',
            animation: 'fadeIn .12s ease',
          }}
          onClick={() => setOpen(false)}
        >
          {children}
        </div>
      )}
    </div>
  )
}
