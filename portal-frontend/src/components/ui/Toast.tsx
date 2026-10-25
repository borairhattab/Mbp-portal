import { Icon } from './Icon'

interface Props { message: string | null }

export function Toast({ message }: Props) {
  if (!message) return null
  return (
    <div style={{
      position: 'fixed', bottom: 24, left: '50%',
      transform: 'translateX(-50%)',
      zIndex: 9999,
      background: 'var(--ink)', color: '#fff',
      padding: '13px 20px', borderRadius: 13,
      fontSize: 14, fontWeight: 600,
      display: 'flex', alignItems: 'center', gap: 10,
      boxShadow: '0 20px 50px -16px rgba(0,0,0,.5)',
      animation: 'toastIn .25s ease',
      whiteSpace: 'nowrap',
    }}>
      <span style={{
        width: 22, height: 22, borderRadius: '50%',
        background: 'var(--teal)',
        display: 'flex', alignItems: 'center', justifyContent: 'center', flexShrink: 0,
      }}>
        <Icon name="check" size={13} />
      </span>
      {message}
    </div>
  )
}
