import { useEffect, useRef } from 'react'

interface Props {
  value: string
  onChange: (v: string) => void
  error?: boolean
  disabled?: boolean
}

export function OtpInput({ value, onChange, error, disabled }: Props) {
  const digits = Array.from({ length: 6 }, (_, i) => value[i] || '')

  const ref0 = useRef<HTMLInputElement>(null)
  const ref1 = useRef<HTMLInputElement>(null)
  const ref2 = useRef<HTMLInputElement>(null)
  const ref3 = useRef<HTMLInputElement>(null)
  const ref4 = useRef<HTMLInputElement>(null)
  const ref5 = useRef<HTMLInputElement>(null)
  const refs = [ref0, ref1, ref2, ref3, ref4, ref5]

  useEffect(() => {
    ref0.current?.focus()
  }, [])

  const handleChange = (i: number, ch: string) => {
    const d = ch.replace(/\D/g, '').slice(-1)
    const arr = Array.from({ length: 6 }, (_, idx) => value[idx] || '')
    arr[i] = d
    onChange(arr.join(''))
    if (d && i < 5) refs[i + 1].current?.focus()
  }

  const handleKey = (i: number, e: React.KeyboardEvent) => {
    if (e.key === 'Backspace' && !digits[i] && i > 0) {
      refs[i - 1].current?.focus()
      const arr = Array.from({ length: 6 }, (_, idx) => value[idx] || '')
      arr[i - 1] = ''
      onChange(arr.join(''))
    }
  }

  const handlePaste = (e: React.ClipboardEvent) => {
    e.preventDefault()
    const pasted = e.clipboardData.getData('text').replace(/\D/g, '').slice(0, 6)
    const arr = Array.from({ length: 6 }, (_, i) => pasted[i] || '')
    onChange(arr.join(''))
    const focusIdx = Math.min(pasted.length, 5)
    refs[focusIdx].current?.focus()
  }

  return (
    <div style={{ display: 'flex', gap: 'min(8px, 1.5vw)', width: '100%' }}>
      {refs.map((ref, i) => (
        <input
          key={i}
          ref={ref}
          type="text"
          inputMode="numeric"
          maxLength={1}
          disabled={disabled}
          value={digits[i]}
          onChange={e => handleChange(i, e.target.value)}
          onKeyDown={e => handleKey(i, e)}
          onPaste={handlePaste}
          style={{
            flex: 1,
            width: 0,
            height: 'min(64px, 13vw)',
            textAlign: 'center',
            fontSize: 'min(24px, 5vw)', fontWeight: 700, fontFamily: 'var(--font-mono)',
            borderRadius: 12, outline: 'none',
            border: `2px solid ${error ? 'var(--danger)' : digits[i] ? 'var(--teal)' : 'var(--line)'}`,
            background: digits[i] ? 'var(--teal-50)' : 'var(--surface)',
            color: 'var(--ink)',
            boxShadow: digits[i] && !error ? '0 0 0 3px var(--teal-100)' : 'none',
            transition: 'all .1s',
          }}
        />
      ))}
    </div>
  )
}
