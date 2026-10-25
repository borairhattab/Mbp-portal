import { initials, avatarColor } from '../../lib/utils'

interface Props {
  name: string
  size?: number
}

export function Avatar({ name, size = 36 }: Props) {
  return (
    <div style={{
      width: size, height: size, borderRadius: '50%',
      background: avatarColor(name),
      display: 'flex', alignItems: 'center', justifyContent: 'center',
      color: '#fff', fontSize: size * 0.36, fontWeight: 700,
      flexShrink: 0, userSelect: 'none',
    }}>
      {initials(name)}
    </div>
  )
}
