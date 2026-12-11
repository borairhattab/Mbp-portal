import type { PDFFont, PDFPage } from 'pdf-lib'

export interface ReferralForm {
  unit: string; doctor: string; receiver: string
  pnr: string; name: string; address: string; phone: string
  question: string; date: string; anamnes: string
}

const A4: [number, number] = [595.276, 841.89]
const W = A4[0], H = A4[1]
const L = 36, R = W - 36, CW = R - L, MID = L + CW / 2
const BOTTOM = H - 58          // lägsta raden (uppifrån) innan ny sida
const VALUE_X = L + 300        // anamnesens svarskolumn
/** Rubriker i anamnesen som skrivs i fetstil (sätts av includes/rest/referral.php). */
const HEADINGS = ['Provtagning', 'Aktuell graviditet', 'Tidigare graviditeter och födslar']

/**
 * Bygger allmänremissen som A4-PDF i webbläsaren (blankettlayout med rutor). Alla y-värden räknas uppifrån.
 * Standardtypsnittet (Helvetica) klarar svenska och de flesta västeuropeiska tecken. Övriga skrivs utan
 * accent (ć → c) eller som "?", och räknas upp i `replaced` så att formuläret kan visa det innan remissen sparas.
 * Anamnesen är fritext: raden "Rubrik: svar" blir två kolumner, allt annat skrivs som löpande text.
 */
export async function buildReferralPdf(f: ReferralForm, orderNumber = ''): Promise<{ blob: Blob; bytes: Uint8Array; replaced: string[] }> {
  const [{ PDFDocument, StandardFonts, rgb }, { default: logoData }] = await Promise.all([
    import('pdf-lib'),
    import('../assets/niptonline-logo.png?inline'),
  ])
  const doc = await PDFDocument.create()
  const font = await doc.embedFont(StandardFonts.Helvetica)
  const bold = await doc.embedFont(StandardFonts.HelveticaBold)
  const logo = await doc.embedPng(logoData)
  const ink = rgb(0.08, 0.08, 0.09), grey = rgb(0.45, 0.45, 0.47), line = rgb(0.62, 0.62, 0.64), tint = rgb(0.975, 0.945, 0.95)
  const replaced = new Set<string>()

  const fits = (ch: string) => { try { font.encodeText(ch); return true } catch { return false } }
  const clean = (s: string) => Array.from(s.replace(/\r/g, '').replace(/\t/g, ' ').normalize('NFC')).map(ch => {
    if (ch === '\n' || fits(ch)) return ch
    const plain = ch.normalize('NFD').replace(/[̀-ͯ]/g, '')
    const out = plain && Array.from(plain).every(fits) ? plain : '?'
    replaced.add(`${ch} → ${out}`)
    return out
  }).join('')

  // Mäts tecken för tecken: widthOfTextAtSize på hela strängen räknar med kerning som drawText inte använder,
  // och då blir raderna bredare i PDF:en än de mättes (rann utanför rutan).
  const measure = (s: string, size: number, fnt: PDFFont = font) => Array.from(s).reduce((sum, ch) => sum + fnt.widthOfTextAtSize(ch, size), 0)

  const wrap = (text: string, width: number, size: number, fnt: PDFFont = font): string[] => {
    const out: string[] = []
    for (const para of clean(text).split('\n')) {
      let cur = ''
      for (const word of para.split(' ')) {
        const next = cur ? `${cur} ${word}` : word
        if (measure(next, size, fnt) <= width) { cur = next; continue }
        if (cur) out.push(cur)
        cur = word
        // Ett enda ord bredare än raden bryts mitt i.
        while (measure(cur, size, fnt) > width) {
          let n = cur.length - 1
          while (n > 1 && measure(cur.slice(0, n), size, fnt) > width) n--
          out.push(cur.slice(0, n)); cur = cur.slice(n)
        }
      }
      out.push(cur)
    }
    return out
  }

  let page: PDFPage
  let y = 0
  const text = (s: string, x: number, top: number, size = 9.5, fnt: PDFFont = font, color = ink) =>
    page.drawText(clean(s), { x, y: H - top, size, font: fnt, color })
  const textRight = (s: string, top: number, size: number, fnt: PDFFont = font, color = ink) =>
    text(s, R - measure(clean(s), size, fnt), top, size, fnt, color)
  const rect = (x: number, top: number, w: number, h: number, fill?: ReturnType<typeof rgb>) =>
    page.drawRectangle({ x, y: H - top - h, width: w, height: h, borderColor: line, borderWidth: 0.7, ...(fill ? { color: fill } : {}) })
  const hline = (top: number) => page.drawLine({ start: { x: L, y: H - top }, end: { x: R, y: H - top }, color: line, thickness: 0.7 })
  const vline = (top: number, bottom: number) => page.drawLine({ start: { x: MID, y: H - top }, end: { x: MID, y: H - bottom }, color: line, thickness: 0.7 })
  const caption = (s: string, x: number, top: number) => text(s.toUpperCase(), x + 7, top + 11, 7, bold, grey)

  const newPage = () => {
    page = doc.addPage(A4)
    if (doc.getPageCount() === 1) {
      const lw = 130
      page.drawImage(logo, { x: L - 4, y: H - 26 - lw * logo.height / logo.width, width: lw, height: lw * logo.height / logo.width })
      textRight('Allmänremiss', 50, 22, bold)
      y = 84
    } else {
      text(`Allmänremiss  ·  ${f.name}  ·  ${f.pnr}`, L, 50, 9, font, grey)
      y = 70
    }
  }

  /** Två rutor bredvid varandra; höjden följer den längsta texten. */
  const pair = (a: [string, string], b: [string, string], size: number, fnt: PDFFont = font, minH = 33) => {
    const lead = size + 3.5
    const la = wrap(a[1], CW / 2 - 14, size, fnt), lb = wrap(b[1], CW / 2 - 14, size, fnt)
    const h = Math.max(minH, 20 + Math.max(la.length, lb.length) * lead)
    rect(L, y, CW, h); vline(y, y + h)
    caption(a[0], L, y); caption(b[0], MID, y)
    la.forEach((s, i) => text(s, L + 7, y + 26 + i * lead, size, fnt))
    lb.forEach((s, i) => text(s, MID + 7, y + 26 + i * lead, size, fnt))
    y += h
  }

  /** Rubrikband + ruta med innehåll som får brytas över flera sidor (ramen stängs och öppnas igen). */
  const section = (title: string, body: (room: (h: number) => void) => void) => {
    if (y + 60 > BOTTOM) newPage()
    rect(L, y, CW, 17, tint); text(title.toUpperCase(), L + 7, y + 12, 8.5, bold); y += 17
    let top = y
    const frame = () => {
      hline(y)
      for (const x of [L, R]) page.drawLine({ start: { x, y: H - top }, end: { x, y: H - y }, color: line, thickness: 0.7 })
    }
    body(h => { if (y + h > BOTTOM) { frame(); newPage(); hline(y); top = y; y += 6 } })
    frame()
  }

  newPage()
  pair(['Remissmottagande enhet', f.receiver], ['Remitterande enhet', f.unit], 10.5, font, 96)
  pair(['Patientens namn', f.name], ['Personnummer', f.pnr], 11.5, bold)
  pair(['Adress', f.address.trim().split('\n').join(', ')], ['Telefon', f.phone], 10)
  pair(['Remitterande läkare', f.doctor], ['Remissdatum', f.date], 10.5)

  section('Frågeställning', room => {
    y += 4
    for (const s of wrap(f.question.trim() || '–', CW - 14, 10.5)) { room(14); text(s, L + 7, y + 13, 10.5); y += 14 }
    y += 10
  })

  section('Anamnes', room => {
    y += 6
    for (const raw of (f.anamnes.trim() || '–').split('\n')) {
      const t = raw.trim()
      if (!t) { y += 5; continue }
      if (HEADINGS.includes(t)) { room(34); text(t, L + 7, y + 11, 9.5, bold); y += 17; continue }
      const m = t.match(/^(.*?)(: |\? |:$|\?$)(.*)$/)
      const label = m ? clean(m[1] + (m[2].startsWith('?') ? '?' : '')) : ''
      if (m && measure(label, 9.5) <= VALUE_X - L - 16) {
        const values = wrap(m[3], R - VALUE_X - 7, 9.5)
        room(values.length * 14)
        text(label, L + 7, y + 9, 9.5, font, grey)
        for (const v of values) { text(v, VALUE_X, y + 9, 9.5); y += 14 }
      } else {
        for (const s of wrap(t, CW - 14, 9.5)) { room(14); text(s, L + 7, y + 9, 9.5); y += 14 }
      }
    }
    y += 5
  })

  const pages = doc.getPages()
  pages.forEach((p, i) => {
    page = p
    textRight(`${orderNumber ? `Order ${orderNumber}  ·  ` : ''}Sida ${i + 1} (${pages.length})`, i === 0 ? 66 : 50, 8, font, grey)
    text('Svar på remissen skickas till remitterande enhet.', L, H - 28, 8, font, grey)
  })

  const bytes = await doc.save()
  return { bytes, blob: new Blob([bytes as BlobPart], { type: 'application/pdf' }), replaced: [...replaced] }
}
