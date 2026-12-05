import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import type { DecodeHintType as HintKey } from '@zxing/library'
import { Button } from './Button'
import { Icon } from './Icon'
import { isExpectedKitFormat } from '../../lib/kitCode'

/**
 * Skannar Code 128-streckkod med mobilens bakre kamera och returnerar texten via onResult.
 * - Allt avkodas lokalt i webbläsaren (ZXing). Inga bilder sparas eller skickas någonstans.
 * - Skanningsbiblioteket laddas först när modalen öppnas (dynamic import → egen chunk).
 * - Kameraströmmen stoppas alltid när modalen stängs, oavsett orsak (träff, avbryt, Esc,
 *   flik i bakgrunden, unmount).
 * - Skannern fyller bara i – den sparar eller skickar aldrig något själv.
 */
interface Props {
  open: boolean
  onClose: () => void
  onResult: (code: string) => void
}

type Status = 'starting' | 'scanning' | 'done' | 'error'
interface ScanError { title: string; body: string }

function mapError(e: unknown): ScanError {
  const name = (e as { name?: string })?.name ?? ''
  if (name === 'NotAllowedError' || name === 'SecurityError' || name === 'PermissionDeniedError') {
    return {
      title: 'Kameraåtkomst nekad',
      body: 'Tillåt kameran för den här sidan i webbläsarens inställningar (iPhone: Inställningar → Safari → Kamera) och försök igen. Du kan också skriva in koden manuellt.',
    }
  }
  if (name === 'NotFoundError' || name === 'DevicesNotFoundError' || name === 'OverconstrainedError') {
    return { title: 'Ingen kamera hittades', body: 'Enheten verkar sakna kamera. Skriv in koden manuellt.' }
  }
  if (name === 'NotReadableError' || name === 'TrackStartError' || name === 'AbortError') {
    return { title: 'Kameran kan inte startas', body: 'Kameran används kanske av en annan app eller flik. Stäng den och försök igen, eller skriv in koden manuellt.' }
  }
  return { title: 'Kunde inte starta skannern', body: 'Något gick fel. Försök igen eller skriv in koden manuellt.' }
}

const FRAME_OK = '#5BD08E'

export function BarcodeScannerModal({ open, onClose, onResult }: Props) {
  const videoRef = useRef<HTMLVideoElement>(null)
  const trackRef = useRef<MediaStreamTrack | null>(null)
  // Callbacks i refs så att effekten bara körs när modalen öppnas/stängs, inte vid varje omrendering.
  const onCloseRef  = useRef(onClose)
  const onResultRef = useRef(onResult)
  onCloseRef.current  = onClose
  onResultRef.current = onResult

  const [status, setStatus]   = useState<Status>('starting')
  const [error, setError]     = useState<ScanError | null>(null)
  const [torchOk, setTorchOk] = useState(false)
  const [torchOn, setTorchOn] = useState(false)

  useEffect(() => {
    if (!open) return
    setStatus('starting'); setError(null); setTorchOk(false); setTorchOn(false)

    let cancelled = false
    let finished = false
    let stream: MediaStream | null = null
    let loopTimer: ReturnType<typeof setTimeout> | undefined
    let closeTimer: ReturnType<typeof setTimeout> | undefined
    let last: { text: string; t: number } | null = null

    const stopAll = () => {
      clearTimeout(loopTimer)
      stream?.getTracks().forEach(t => t.stop())
      stream = null
      trackRef.current = null
      if (videoRef.current) videoRef.current.srcObject = null
    }

    const accept = (text: string) => {
      if (finished || cancelled) return
      finished = true
      try { navigator.vibrate?.(120) } catch { /* iOS saknar vibrate */ }
      stopAll()
      setStatus('done')
      onResultRef.current(text)
      closeTimer = setTimeout(() => onCloseRef.current(), 400)
    }

    const onKey = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return
      e.stopPropagation() // stäng bara skannern, inte modalen under
      onCloseRef.current()
    }
    const onHide = () => { if (document.hidden) onCloseRef.current() }
    window.addEventListener('keydown', onKey, true)
    document.addEventListener('visibilitychange', onHide)
    window.addEventListener('pagehide', onHide)
    const prevOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'

    ;(async () => {
      if (!navigator.mediaDevices?.getUserMedia) {
        setError({
          title: 'Kameran stöds inte',
          body: 'Den här webbläsaren eller anslutningen ger inte åtkomst till kameran (kräver https). Skriv in koden manuellt.',
        })
        setStatus('error')
        return
      }
      try {
        // Biblioteket och kameran startar parallellt – biblioteket laddas bara här, aldrig vid sidladdning.
        const lib = import('@zxing/library')
        stream = await navigator.mediaDevices.getUserMedia({
          audio: false,
          video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } },
        })
        if (cancelled) { stopAll(); return }

        const track = stream.getVideoTracks()[0]
        trackRef.current = track ?? null
        try { await track?.applyConstraints({ advanced: [{ focusMode: 'continuous' } as MediaTrackConstraintSet] }) } catch { /* stöds ej */ }
        try { setTorchOk(!!(track?.getCapabilities?.() as { torch?: boolean } | undefined)?.torch) } catch { /* ignore */ }

        const { Code128Reader, DecodeHintType, RGBLuminanceSource, BinaryBitmap, HybridBinarizer } = await lib
        if (cancelled) { stopAll(); return }

        const video = videoRef.current
        if (!video) throw new Error('no video element')
        video.srcObject = stream
        await video.play().catch(() => { /* autoplay hanteras av attributen */ })
        if (cancelled) { stopAll(); return }

        // Bara Code 128-läsaren (ingen OCR, inga andra format). TRY_HARDER = tätare radavsökning, tål lutning.
        const reader = new Code128Reader()
        const hints = new Map<HintKey, unknown>([[DecodeHintType.TRY_HARDER, true]])
        const canvas = document.createElement('canvas')
        const ctx = canvas.getContext('2d', { willReadFrequently: true })
        if (!ctx) throw new Error('no canvas context')
        setStatus('scanning')

        const MAX_W = 1280
        const tick = () => {
          if (cancelled || finished) return
          try {
            if (video.readyState >= 2 && video.videoWidth > 0) {
              const scale = Math.min(1, MAX_W / video.videoWidth)
              const w = Math.round(video.videoWidth * scale), h = Math.round(video.videoHeight * scale)
              if (canvas.width !== w || canvas.height !== h) { canvas.width = w; canvas.height = h }
              ctx.drawImage(video, 0, 0, w, h)
              const rgba = ctx.getImageData(0, 0, w, h).data
              const lum = new Uint8ClampedArray(w * h)
              for (let i = 0, j = 0; i < lum.length; i++, j += 4) {
                lum[i] = (rgba[j] * 299 + rgba[j + 1] * 587 + rgba[j + 2] * 114) / 1000
              }
              try {
                const res = reader.decode(new BinaryBitmap(new HybridBinarizer(new RGBLuminanceSource(lum, w, h))), hints)
                const text = res.getText().trim() // inga andra ändringar – inledande nollor och versaler bevaras
                if (text) {
                  if (isExpectedKitFormat(text)) { accept(text); return }
                  // Okänt format: kräv samma värde två gånger i rad så en felläsning inte slinker igenom.
                  const now = Date.now()
                  if (last && last.text === text && now - last.t < 2500) { accept(text); return }
                  last = { text, t: now }
                }
              } catch { /* ingen streckkod i den här bilden – vanligt, försök igen */ }
            }
          } catch { /* enstaka bildruta kunde inte läsas */ }
          loopTimer = setTimeout(tick, 70)
        }
        tick()
      } catch (e) {
        if (cancelled) return
        stopAll()
        setError(mapError(e))
        setStatus('error')
      }
    })()

    return () => {
      cancelled = true
      clearTimeout(closeTimer)
      stopAll()
      window.removeEventListener('keydown', onKey, true)
      document.removeEventListener('visibilitychange', onHide)
      window.removeEventListener('pagehide', onHide)
      document.body.style.overflow = prevOverflow
    }
  }, [open])

  const toggleTorch = async () => {
    const track = trackRef.current
    if (!track) return
    const next = !torchOn
    try {
      await track.applyConstraints({ advanced: [{ torch: next } as MediaTrackConstraintSet] })
      setTorchOn(next)
    } catch { setTorchOk(false) }
  }

  if (!open) return null

  const done = status === 'done'
  const frameColor = done ? FRAME_OK : 'rgba(255,255,255,.92)'

  return createPortal(
    <div
      role="dialog"
      aria-modal="true"
      aria-label="Skanna streckkod"
      style={{
        position: 'fixed', inset: 0, zIndex: 1000, background: '#0A1A1D', color: '#fff',
        display: 'flex', flexDirection: 'column', height: '100dvh',
        animation: 'fadeIn .18s ease',
      }}
    >
      <div style={{ padding: '14px 16px', display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
        <h2 style={{ fontSize: 16, fontWeight: 700, color: '#fff' }}>Skanna streckkod</h2>
        <button
          type="button"
          onClick={onClose}
          aria-label="Stäng"
          style={{ background: 'rgba(255,255,255,.12)', border: 'none', color: '#fff', borderRadius: 10, padding: 8, display: 'flex' }}
        >
          <Icon name="x" size={18} />
        </button>
      </div>

      <div style={{ position: 'relative', flex: 1, minHeight: 0, overflow: 'hidden' }}>
        {status !== 'error' && (
          <video
            ref={videoRef}
            playsInline
            muted
            autoPlay
            style={{ position: 'absolute', inset: 0, width: '100%', height: '100%', objectFit: 'cover' }}
          />
        )}

        {status === 'error' && error ? (
          <div style={{ position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
            <div style={{ background: 'var(--surface)', color: 'var(--ink)', borderRadius: 'var(--r-modal)', padding: '22px 22px 20px', maxWidth: 420, width: '100%', boxShadow: 'var(--shadow-modal)' }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 10, color: 'var(--danger)', marginBottom: 8 }}>
                <Icon name="alert" size={20} />
                <div style={{ fontSize: 16, fontWeight: 700 }}>{error.title}</div>
              </div>
              <p style={{ fontSize: 14, color: 'var(--ink-soft)', lineHeight: 1.5 }}>{error.body}</p>
            </div>
          </div>
        ) : (
          <div style={{
            position: 'absolute', inset: 0, display: 'flex', flexDirection: 'column',
            alignItems: 'center', justifyContent: 'center', gap: 18, padding: '0 16px',
          }}>
            {/* Skanningsram – området utanför mörkas ned */}
            <div style={{
              position: 'relative', width: 'min(100%, 520px)', aspectRatio: '3 / 1', borderRadius: 14,
              border: `2.5px solid ${frameColor}`, boxShadow: '0 0 0 100vmax rgba(10,26,29,.55)',
              transition: 'border-color .15s',
            }}>
              {status === 'scanning' && (
                <div style={{
                  position: 'absolute', left: 10, right: 10, height: 2, borderRadius: 2,
                  background: 'var(--teal-200)', boxShadow: '0 0 10px var(--teal)',
                  animation: 'scanLine 2s ease-in-out infinite',
                }} />
              )}
              {status === 'starting' && (
                <div style={{ position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                  <Icon name="loader" size={26} style={{ animation: 'spin .8s linear infinite' }} />
                </div>
              )}
              {done && (
                <div style={{ position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', justifyContent: 'center', color: FRAME_OK }}>
                  <Icon name="checkCircle" size={44} />
                </div>
              )}
            </div>
            <div style={{ textAlign: 'center', textShadow: '0 1px 6px rgba(0,0,0,.6)' }}>
              <div style={{ fontSize: 15, fontWeight: 600 }}>
                {done ? 'Streckkoden är avläst' : 'Placera streckkoden inom ramen'}
              </div>
              {!done && (
                <div style={{ fontSize: 12.5, opacity: .8, marginTop: 4 }}>
                  Håll telefonen rakt och ca 15–20 cm från etiketten
                </div>
              )}
            </div>
          </div>
        )}
      </div>

      <div style={{
        padding: '14px 16px calc(14px + env(safe-area-inset-bottom))',
        display: 'flex', gap: 10, justifyContent: 'center',
      }}>
        {torchOk && status === 'scanning' && (
          <Button type="button" variant="secondary" icon="flashlight" onClick={toggleTorch} aria-pressed={torchOn}
            style={torchOn ? { background: 'var(--teal-50)', borderColor: 'var(--teal)' } : undefined}>
            Lampa
          </Button>
        )}
        <Button type="button" variant="secondary" onClick={onClose} style={{ minWidth: 130 }}>
          {status === 'error' ? 'Stäng' : 'Avbryt'}
        </Button>
      </div>
    </div>,
    document.body,
  )
}
