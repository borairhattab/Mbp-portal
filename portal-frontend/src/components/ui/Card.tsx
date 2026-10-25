interface Props extends React.HTMLAttributes<HTMLDivElement> {
  padding?: number | string
  hover?: boolean
}

export function Card({ children, style, padding = 24, hover, ...rest }: Props) {
  return (
    <div
      style={{
        background: 'var(--surface)',
        borderRadius: 'var(--r-card)',
        boxShadow: 'var(--shadow-card)',
        border: '1px solid var(--line)',
        padding,
        transition: hover ? 'box-shadow .18s, transform .18s' : undefined,
        ...style,
      }}
      onMouseEnter={hover ? (e) => {
        const el = e.currentTarget
        el.style.boxShadow = 'var(--shadow-card-hover)'
        el.style.transform = 'translateY(-1px)'
      } : undefined}
      onMouseLeave={hover ? (e) => {
        const el = e.currentTarget
        el.style.boxShadow = 'var(--shadow-card)'
        el.style.transform = 'none'
      } : undefined}
      {...rest}
    >
      {children}
    </div>
  )
}
