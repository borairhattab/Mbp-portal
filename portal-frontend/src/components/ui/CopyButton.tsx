import { useState } from 'react'
import { Icon } from './Icon'

interface Props {
  value: string
  size?: number
}

export function CopyButton({ value, size = 15 }: Props) {
  const [copied, setCopied] = useState(false)

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(value)
    } catch {
      const ta = document.createElement('textarea')
      ta.value = value
      document.body.appendChild(ta)
      ta.select()
      document.execCommand('copy')
      document.body.removeChild(ta)
    }
    setCopied(true)
    setTimeout(() => setCopied(false), 1500)
  }

  return (
    <button
      onClick={copy}
      title="Kopiera"
      style={{
        background: 'none', border: 'none', cursor: 'pointer',
        color: copied ? 'var(--teal)' : 'var(--ink-faint)',
        padding: 4, borderRadius: 6, display: 'flex',
        transition: 'color .15s',
      }}
    >
      <Icon name={copied ? 'check' : 'copy'} size={size} />
    </button>
  )
}
