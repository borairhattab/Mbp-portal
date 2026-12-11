import type { PDFFont, PDFPage } from 'pdf-lib'

export interface ReferralForm {
  unit: string; doctor: string; receiver: string
  pnr: string; name: string; address: string; phone: string
  question: string; date: string; anamnes: string
}

const A4: [number, number] = [595.276, 841.89]
const M = 56          // marginal
const W = A4[0] - 2 * M
const SIZE = 10
const LEAD = 13

/**
 * Bygger remissen som A4-PDF i webbläsaren. Standardtypsnittet (Helvetica) klarar svenska och de flesta
 * västeuropeiska tecken. Övriga skrivs utan accent (ć → c) eller som "?", och räknas upp i `replaced`
 * så att formuläret kan visa det innan remissen sparas.
 */
export async function buildReferralPdf(f: ReferralForm): Promise<{ blob: Blob; bytes: Uint8Array; replaced: string[] }> {
  const { PDFDocument, StandardFonts, rgb } = await import('pdf-lib')
  const doc = await PDFDocument.create()
  const font = await doc.embedFont(StandardFonts.Helvetica)
  const bold = await doc.embedFont(StandardFonts.HelveticaBold)
  const grey = rgb(0.42, 0.45, 0.47)
  const ink = rgb(0.07, 0.1, 0.11)
  const replaced = new Set<string>()

  const fits = (ch: string) => { try { font.encodeText(ch); return true } catch { return false } }
  const clean = (s: string) => Array.from(s.replace(/\r/g, '').replace(/\t/g, ' ').normalize('NFC')).map(ch => {
    if (ch === '\n' || fits(ch)) return ch
    const plain = ch.normalize('NFD').replace(/[̀-ͯ]/g, '')
    const out = plain && Array.from(plain).every(fits) ? plain : '?'
    replaced.add(`${ch} → ${out}`)
    return out
  }).join('')

  const wrap = (text: string, fnt: PDFFont, size: number, width: number): string[] => {
    const out: string[] = []
    for (const para of clean(text).split('\n')) {
      let line = ''
      for (const word of para.split(' ')) {
        const next = line ? `${line} ${word}` : word
        if (fnt.widthOfTextAtSize(next, size) <= width) { line = next; continue }
        if (line) out.push(line)
        line = word
        // Ett enda ord bredare än raden bryts mitt i.
        while (fnt.widthOfTextAtSize(line, size) > width) {
          let n = line.length - 1
          while (n > 1 && fnt.widthOfTextAtSize(line.slice(0, n), size) > width) n--
          out.push(line.slice(0, n)); line = line.slice(n)
        }
      }
      out.push(line)
    }
    return out
  }

  let page: PDFPage
  let y = 0
  const newPage = () => {
    page = doc.addPage(A4)
    y = A4[1] - M
    if (doc.getPageCount() > 1) {
      page.drawText(clean(`Remiss · ${f.name} · ${f.pnr}`), { x: M, y, size: 9, font, color: grey })
      y -= 26
    }
  }
  const room = (h: number) => { if (y - h < M + 20) newPage() }

  newPage()
  page!.drawText('Remiss', { x: M, y: y - 18, size: 22, font: bold, color: ink })
  const dateText = clean(`Remissdatum: ${f.date}`)
  page!.drawText(dateText, { x: A4[0] - M - font.widthOfTextAtSize(dateText, SIZE), y: y - 16, size: SIZE, font, color: ink })
  y -= 36

  const section = (title: string, body: string) => {
    room(LEAD * 3)
    page!.drawLine({ start: { x: M, y }, end: { x: A4[0] - M, y }, thickness: 0.6, color: rgb(0.82, 0.84, 0.85) })
    y -= 13
    page!.drawText(title.toUpperCase(), { x: M, y, size: 8.5, font: bold, color: grey })
    y -= 14
    for (const line of wrap(body.trim() || '–', font, SIZE, W)) {
      room(LEAD)
      if (line) page!.drawText(line, { x: M, y, size: SIZE, font, color: ink })
      y -= line ? LEAD : 7
    }
    y -= 3
  }

  section('Remitterande enhet', f.unit)
  section('Remitterande läkare', f.doctor)
  section('Remissmottagande enhet', f.receiver)
  section('Patient', [`Personnummer: ${f.pnr}`, `Namn: ${f.name}`, `Adress: ${f.address.trim().split('\n').join(', ')}`, `Telefon: ${f.phone}`].join('\n'))
  section('Frågeställning', f.question)
  section('Anamnes', f.anamnes)

  const pages = doc.getPages()
  pages.forEach((p, i) => {
    const t = `Sida ${i + 1} av ${pages.length}`
    p.drawText(t, { x: A4[0] - M - font.widthOfTextAtSize(t, 8.5), y: M - 22, size: 8.5, font, color: grey })
  })

  const bytes = await doc.save()
  return { bytes, blob: new Blob([bytes as BlobPart], { type: 'application/pdf' }), replaced: [...replaced] }
}
