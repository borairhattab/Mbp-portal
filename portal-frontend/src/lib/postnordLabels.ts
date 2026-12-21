import { postnordApi, shipmentsApi } from './api'

/**
 * Lägger de två etiketterna på EN A4-sida, som PostNords egen utskrift:
 * retur (PostNord Return) till vänster, utgående kit (Home Small Prio) till höger,
 * var och en en halv A4-bredd (≈298 pt), överkant ≈149 pt från sidans topp, med streckade skärlinjer.
 * PostNord ger en PDF per försändelse (paperSize=LABEL, 298 pt bred); sammanslagningen sker här i
 * webbläsaren så att inga patientuppgifter passerar något extra.
 */
const A4: [number, number] = [595.276, 841.89]
// Avstånd från A4-sidans överkant till etikettens överkant. 149 pt var uppmätt mot PostNords PDF,
// men på ägarens klisterark hamnade etiketten 2 cm för högt (mitt i en förklippt delningslinje): +2 cm = +56,7 pt.
const TOP = 149 + 56.7

function b64ToBytes(b64: string): Uint8Array {
  const bin = atob(b64)
  const out = new Uint8Array(bin.length)
  for (let i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i)
  return out
}

export async function composeLabelSheet(retB64: string | null, outB64: string | null): Promise<Blob> {
  // Laddas först när etiketter skrivs ut, så portalens huvudfil inte växer.
  const { PDFDocument, rgb } = await import('pdf-lib')
  const doc = await PDFDocument.create()
  const page = doc.addPage(A4)
  const half = A4[0] / 2
  let height = 0
  const place = async (b64: string | null, x: number) => {
    if (!b64) return
    const src = await PDFDocument.load(b64ToBytes(b64))
    const [emb] = await doc.embedPdf(src, [0])
    page.drawPage(emb, { x, y: A4[1] - TOP - emb.height, width: emb.width, height: emb.height })
    height = Math.max(height, emb.height)
  }
  await place(retB64, 0)
  await place(outB64, half)
  for (const x of [0, half]) {
    page.drawRectangle({
      x, y: A4[1] - TOP - height, width: half, height,
      borderColor: rgb(0.6, 0.6, 0.6), borderWidth: 0.5, borderDashArray: [3, 3],
    })
  }
  const bytes = await doc.save()
  return new Blob([bytes as BlobPart], { type: 'application/pdf' })
}

/**
 * Hämtar etiketterna, bygger A4-sidan och öppnar den för utskrift (eller laddar ner).
 * Fönstret öppnas direkt vid klicket (annars blockerar webbläsaren popup efter väntetiden).
 */
export async function openLabelSheet(orderId: number, mode: 'open' | 'download' = 'open'): Promise<void> {
  return openLabelSheetWith(() => postnordApi.labels(orderId), mode)
}

/** Samma för en försändelse i paketlistan (manuell eller order). Om bara retur finns blir det en etikett på vänster halva. */
export async function openShipmentLabels(shipmentId: number, mode: 'open' | 'download' = 'open'): Promise<void> {
  return openLabelSheetWith(() => shipmentsApi.labels(shipmentId), mode)
}

async function openLabelSheetWith(fetchLabels: () => Promise<{ out: string | null; ret: string | null; orderNumber: string }>, mode: 'open' | 'download'): Promise<void> {
  const w = mode === 'open' ? window.open('', '_blank') : null
  try {
    const l = await fetchLabels()
    if (!l.out && !l.ret) throw new Error('Det finns ingen etikett att skriva ut (QR-returer visas som kod).')
    const blob = await composeLabelSheet(l.ret, l.out)
    const url = URL.createObjectURL(blob)
    if (mode === 'open' && w) {
      w.location.href = url
    } else {
      const a = document.createElement('a')
      a.href = url
      a.download = `PostNord-etiketter-${l.orderNumber}.pdf`
      document.body.appendChild(a); a.click(); a.remove()
    }
    setTimeout(() => URL.revokeObjectURL(url), 5 * 60 * 1000)
  } catch (e) {
    if (w) w.close()
    throw e
  }
}

/**
 * Flera returetiketter (reserv) på A4-sidor: två per sida, vänster och höger halva, samma placering och streckade skärlinjer
 * som i resten av portalen. Etiketterna är oberoende (egna försändelsenummer).
 */
export async function composeReturnSheets(retB64s: string[]): Promise<Blob> {
  const { PDFDocument, rgb } = await import('pdf-lib')
  const doc = await PDFDocument.create()
  const half = A4[0] / 2
  for (let i = 0; i < retB64s.length; i += 2) {
    const page = doc.addPage(A4)
    let height = 0
    const pair = retB64s.slice(i, i + 2)
    for (let j = 0; j < pair.length; j++) {
      const src = await PDFDocument.load(b64ToBytes(pair[j]))
      const [emb] = await doc.embedPdf(src, [0])
      page.drawPage(emb, { x: j * half, y: A4[1] - TOP - emb.height, width: emb.width, height: emb.height })
      height = Math.max(height, emb.height)
    }
    for (let j = 0; j < pair.length; j++) {
      page.drawRectangle({
        x: j * half, y: A4[1] - TOP - height, width: half, height,
        borderColor: rgb(0.6, 0.6, 0.6), borderWidth: 0.5, borderDashArray: [3, 3],
      })
    }
  }
  const bytes = await doc.save()
  return new Blob([bytes as BlobPart], { type: 'application/pdf' })
}

/** Hämtar returetiketterna för flera försändelser och öppnar (eller laddar ner) dem som ett utskriftsark. */
export async function openReturnSheets(shipmentIds: number[], mode: 'open' | 'download' = 'open'): Promise<void> {
  const w = mode === 'open' ? window.open('', '_blank') : null
  try {
    const pdfs: string[] = []
    for (const id of shipmentIds) {
      const l = await shipmentsApi.labels(id)
      if (l.ret) pdfs.push(l.ret)
    }
    if (!pdfs.length) throw new Error('Det finns inga etiketter att skriva ut.')
    const url = URL.createObjectURL(await composeReturnSheets(pdfs))
    if (mode === 'open' && w) { w.location.href = url } else {
      const a = document.createElement('a')
      a.href = url; a.download = `PostNord-returetiketter-${pdfs.length}-st.pdf`
      document.body.appendChild(a); a.click(); a.remove()
    }
    setTimeout(() => URL.revokeObjectURL(url), 5 * 60 * 1000)
  } catch (e) {
    if (w) w.close()
    throw e
  }
}
