import { useEffect } from 'react'
import { Button } from './Button'
import { Icon } from './Icon'

interface Props {
  open: boolean
  onClose: () => void
  title: string
  children: React.ReactNode
  maxWidth?: number
  wide?: boolean
  danger?: boolean
  footer?: React.ReactNode
}

export function Modal({ open, onClose, title, children, maxWidth, wide, danger, footer }: Props) {
  const resolvedMaxWidth = maxWidth ?? (wide ? 700 : 480)
  useEffect(() => {
    if (!open) return
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && onClose()
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [open, onClose])

  if (!open) return null

  return (
    <div
      style={{
        position: 'fixed', inset: 0, zIndex: 500,
        background: 'rgba(10,25,28,.45)',
        display: 'flex', alignItems: 'center', justifyContent: 'center',
        padding: '16px',
        animation: 'fadeIn .18s ease',
      }}
      onClick={(e) => e.target === e.currentTarget && onClose()}
    >
      <div style={{
        background: 'var(--surface)',
        borderRadius: 'var(--r-modal)',
        boxShadow: 'var(--shadow-modal)',
        width: '100%', maxWidth: resolvedMaxWidth,
        animation: 'fadeUp .22s ease',
        maxHeight: '90vh', overflow: 'auto',
      }}>
        <div style={{
          padding: '22px 24px 18px',
          borderBottom: '1px solid var(--line)',
          display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12,
        }}>
          <h2 style={{
            fontSize: 16, fontWeight: 700, color: danger ? 'var(--danger)' : 'var(--ink)',
          }}>
            {title}
          </h2>
          <button
            onClick={onClose}
            style={{
              background: 'none', border: 'none', color: 'var(--ink-soft)',
              cursor: 'pointer', borderRadius: 8, padding: 4,
              display: 'flex', flexShrink: 0,
            }}
          >
            <Icon name="x" size={18} />
          </button>
        </div>

        <div style={{ padding: '20px 24px' }}>
          {children}
        </div>

        {footer && (
          <div style={{
            padding: '0 24px 22px',
            display: 'flex', gap: 10, justifyContent: 'flex-end',
          }}>
            {footer}
          </div>
        )}
      </div>
    </div>
  )
}

interface ConfirmProps {
  open: boolean
  onClose: () => void
  onConfirm: () => void
  title: string
  body: React.ReactNode
  confirmLabel?: string
  danger?: boolean
  loading?: boolean
}

export function ConfirmModal({ open, onClose, onConfirm, title, body, confirmLabel = 'Bekräfta', danger, loading }: ConfirmProps) {
  return (
    <Modal
      open={open}
      onClose={onClose}
      title={title}
      danger={danger}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={loading}>Avbryt</Button>
          <Button variant={danger ? 'danger' : 'primary'} onClick={onConfirm} loading={loading}>
            {confirmLabel}
          </Button>
        </>
      }
    >
      {body}
    </Modal>
  )
}
