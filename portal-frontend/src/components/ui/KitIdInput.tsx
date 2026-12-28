import { useState } from 'react'
import { BarcodeScannerModal } from './BarcodeScannerModal'
import { Icon } from './Icon'
import { isExpectedKitFormat } from '../../lib/kitCode'

/**
 * Provkit-ID-fält med kameraknapp för streckkodsskanning. Fältet är ett vanligt kontrollerat
 * <input>: skanningen fyller i fältet via onChange (som vid inskrivning).
 * Skickas onScanned med sparar anroparen direkt efter en lyckad skanning (koden skickas med, eftersom
 * state inte hunnit uppdateras). Utan onScanned sparas inget automatiskt. Manuell inmatning och
 * ändra-och-spara fungerar precis som förut.
 */
interface Props {
  value: string
  onChange: (value: string) => void
  onScanned?: (code: string) => void
  placeholder?: string
  autoFocus?: boolean
  width?: number | string
  height?: number
  fontSize?: number
}

export function KitIdInput({ value, onChange, onScanned, placeholder, autoFocus, width = '100%', height = 34, fontSize = 14 }: Props) {
  const [scanOpen, setScanOpen] = useState(false)
  const [scanned, setScanned]   = useState(false) // sant tills användaren ändrar värdet manuellt
  const [touched, setTouched]   = useState(false)

  const trimmed = value.trim()
  const oddFormat = trimmed !== '' && !isExpectedKitFormat(trimmed) && (scanned || touched)

  return (
    <div style={{ width, maxWidth: '100%' }}>
      <div style={{ position: 'relative' }}>
        <input
          autoFocus={autoFocus}
          value={value}
          onChange={e => { setScanned(false); onChange(e.target.value) }}
          onBlur={() => setTouched(true)}
          placeholder={placeholder}
          autoComplete="off"
          autoCapitalize="characters"
          spellCheck={false}
          maxLength={40}
          style={{ width: '100%', height, padding: '0 40px 0 10px', fontFamily: 'var(--font-mono)', fontSize }}
        />
        <button
          type="button"
          onClick={() => setScanOpen(true)}
          aria-label="Skanna streckkod med kameran"
          title="Skanna streckkod"
          style={{
            position: 'absolute', right: 4, top: '50%', transform: 'translateY(-50%)',
            width: height - 8, height: height - 8, borderRadius: 8, border: 'none',
            background: 'var(--surface-2)', color: 'var(--teal-700)',
            display: 'flex', alignItems: 'center', justifyContent: 'center',
          }}
        >
          <Icon name="camera" size={16} />
        </button>
      </div>
      {oddFormat ? (
        <div style={{ fontSize: 11.5, color: 'var(--amber-fg)', marginTop: 5, lineHeight: 1.35 }}>
          {scanned ? 'Skannat – ' : ''}ovanligt format, kontrollera mot etiketten.
        </div>
      ) : scanned && trimmed ? (
        <div style={{ fontSize: 11.5, color: 'var(--teal-700)', marginTop: 5, lineHeight: 1.35 }}>
          {onScanned ? 'Skannat och sparar – fel siffra? Ändra och spara igen.' : 'Skannat – kontrollera mot etiketten.'}
        </div>
      ) : null}
      <BarcodeScannerModal
        open={scanOpen}
        onClose={() => setScanOpen(false)}
        onResult={code => { setScanned(true); onChange(code); onScanned?.(code) }}
      />
    </div>
  )
}
