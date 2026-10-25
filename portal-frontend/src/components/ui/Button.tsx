import { Icon, IconName } from './Icon'

type Variant = 'primary' | 'secondary' | 'ghost' | 'danger'
type Size    = 'sm' | 'md' | 'lg'

interface Props extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: Variant
  size?: Size
  icon?: IconName
  iconRight?: IconName
  loading?: boolean
  fullWidth?: boolean
}

const styles: Record<Variant, React.CSSProperties> = {
  primary: {
    background: 'var(--teal)',
    color: '#fff',
    border: 'none',
    boxShadow: 'var(--shadow-btn)',
  },
  secondary: {
    background: 'var(--surface)',
    color: 'var(--ink)',
    border: '1.5px solid var(--line)',
    boxShadow: 'none',
  },
  ghost: {
    background: 'transparent',
    color: 'var(--ink-soft)',
    border: 'none',
    boxShadow: 'none',
  },
  danger: {
    background: 'var(--danger)',
    color: '#fff',
    border: 'none',
    boxShadow: 'none',
  },
}

const sizes: Record<Size, React.CSSProperties> = {
  sm: { height: 34, padding: '0 12px', fontSize: 13, borderRadius: 9 },
  md: { height: 42, padding: '0 18px', fontSize: 14, borderRadius: 'var(--r-btn)' },
  lg: { height: 48, padding: '0 22px', fontSize: 15, borderRadius: 'var(--r-btn)' },
}

export function Button({
  variant = 'secondary', size = 'md', icon, iconRight, loading,
  fullWidth, children, style, ...rest
}: Props) {
  return (
    <button
      style={{
        display: 'inline-flex', alignItems: 'center', justifyContent: 'center',
        gap: 8, fontWeight: 600, fontFamily: 'inherit', cursor: 'pointer',
        transition: 'all .14s', width: fullWidth ? '100%' : undefined,
        ...styles[variant], ...sizes[size], ...style,
      }}
      {...rest}
    >
      {loading
        ? <Icon name="loader" size={16} style={{ animation: 'spin .8s linear infinite' }} />
        : icon && <Icon name={icon} size={16} />
      }
      {children}
      {iconRight && !loading && <Icon name={iconRight} size={16} />}
    </button>
  )
}
