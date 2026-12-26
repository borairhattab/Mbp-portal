import type { ReactNode } from 'react'

/**
 * Visar en avtalstext. Samma enkla format som servern (includes/clinic-agreements.php, mbp_agr_body_html):
 * "# Rubrik", "## Underrubrik", "- punkt", tomma rader mellan stycken. All text visas som text (inget HTML tolkas).
 * Används i både personalportalen och klinikportalen.
 */
export function AgreementText({ body }: { body: string }) {
  const out: ReactNode[] = []
  let para: string[] = []
  let list: string[] = []
  const flushPara = () => {
    if (!para.length) return
    out.push(<p key={out.length} style={{ margin: '0 0 12px', lineHeight: 1.6 }}>{para.map((l, i) => <span key={i}>{i > 0 && <br />}{l}</span>)}</p>)
    para = []
  }
  const flushList = () => {
    if (!list.length) return
    out.push(<ul key={out.length} style={{ margin: '0 0 12px', paddingLeft: 22, lineHeight: 1.6 }}>{list.map((l, i) => <li key={i}>{l}</li>)}</ul>)
    list = []
  }
  for (const line of body.split('\n')) {
    let m: RegExpExecArray | null
    if ((m = /^-\s+(.*)$/.exec(line))) { flushPara(); list.push(m[1]); continue }
    flushList()
    if ((m = /^##\s+(.*)$/.exec(line))) { flushPara(); out.push(<h3 key={out.length} style={{ margin: '18px 0 6px', fontSize: 15 }}>{m[1]}</h3>) }
    else if ((m = /^#\s+(.*)$/.exec(line))) { flushPara(); out.push(<h2 key={out.length} style={{ margin: '4px 0 10px', fontSize: 19 }}>{m[1]}</h2>) }
    else if (line.trim() === '') flushPara()
    else para.push(line)
  }
  flushPara(); flushList()
  return <div style={{ fontSize: 14.5, color: 'var(--ink)' }}>{out}</div>
}

/** Platshållare i hakparentes som ännu inte är ifyllda (samma regel som servern). */
export const placeholdersIn = (text: string): string[] => Array.from(new Set(text.match(/\[[^\]\n]{1,600}\]/g) ?? []))
