import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Card } from '../ui/Card'
import { Button } from '../ui/Button'
import { financeApi } from '../../lib/api'
import { AdsSettings, FinanceExpense, FinanceProduct } from '../../types'
import { adsScriptText } from '../../lib/adsScript'
import { BRANDS } from '../../lib/brands'
import { kr } from '../../lib/utils'
import { stockholmDay } from '../../lib/period'

const money = (cents: number) => kr(cents / 100)
const input: React.CSSProperties = {
  padding: '8px 10px', border: '1.5px solid var(--line)', borderRadius: 10, fontSize: 13.5, fontFamily: 'inherit',
  background: 'var(--surface)', color: 'var(--ink)', minWidth: 0,
}
const CATEGORIES = ['Löner', 'Lokal och hyra', 'Programvara och abonnemang', 'Marknadsföring (övrigt)', 'Frakt och material', 'Redovisning och revision', 'Försäkring', 'Övrigt']

/** Inställningar > Ekonomi (bara ägare): inköpspris per produkt och egna utgifter. Allt exklusive moms. */
export function EconomyTab({ flash }: { flash: (msg: string) => void }) {
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 24 }}>
      <PricesCard flash={flash} />
      <ExpensesCard flash={flash} />
      <AdsCard flash={flash} />
    </div>
  )
}

function PricesCard({ flash }: { flash: (msg: string) => void }) {
  const qc = useQueryClient()
  const { data, isLoading, isError } = useQuery({ queryKey: ['finance-products'], queryFn: financeApi.products })
  const refresh = () => qc.invalidateQueries({ queryKey: ['finance-summary'] })
  const products = data?.products ?? []
  const missing = products.filter(p => !p.excluded && !p.costVaries && p.currentCents === null && p.qty > 0).length

  return (
    <Card>
      <h2 style={{ marginBottom: 6 }}>Inköpspris per produkt</h2>
      <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, marginBottom: 14, maxWidth: 720 }}>
        Vad varje produkt kostar er att köpa in (till exempel labbets pris), <strong>exklusive moms</strong>. Resultatet i översikten räknas som
        intäkt minus det här priset. Ändrar du ett pris väljer du från vilket datum det gäller: äldre ordrar behåller sitt gamla pris.
        Produkter som bara är tester markerar du som &quot;Räknas inte&quot;, då tas de bort ur alla siffror. Mina Blodprover och Provitalia behöver inget inköpspris (det varierar för mycket): deras produkter visas som &quot;Varierar&quot; och räknas utan inköp.
      </p>
      {missing > 0 && (
        <div style={{ background: '#FBF0DC', color: '#7A520C', borderRadius: 12, padding: '10px 14px', fontSize: 13.5, marginBottom: 14 }}>
          {missing === 1 ? '1 såld produkt saknar' : `${missing} sålda produkter saknar`} inköpspris. Tills de är ifyllda blir resultatet för högt.
        </div>
      )}
      {isLoading && <div style={{ color: 'var(--ink-faint)', fontSize: 13.5 }}>Läser in…</div>}
      {isError && <div style={{ color: 'var(--danger)', fontSize: 13.5 }}>Kunde inte läsa produkterna.</div>}
      {products.length > 0 && (
        <div className="table-scroll">
          <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: 13.5, minWidth: 720 }}>
            <thead>
              <tr style={{ textAlign: 'left', color: 'var(--ink-faint)', fontSize: 12 }}>
                <th style={{ padding: '0 8px 10px' }}>Produkt</th><th style={{ padding: '0 8px 10px', textAlign: 'right' }}>Sålda</th>
                <th style={{ padding: '0 8px 10px' }}>Inköpspris nu</th><th style={{ padding: '0 8px 10px' }}>Nytt pris (datum = gäller från, tomt = idag)</th><th style={{ padding: '0 8px 10px' }}>Räknas inte</th>
              </tr>
            </thead>
            <tbody>
              {products.map(p => (
                <PriceRow key={p.key} p={p} flash={flash} onChange={() => { qc.invalidateQueries({ queryKey: ['finance-products'] }); refresh() }} />
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Card>
  )
}

function PriceRow({ p, flash, onChange }: { p: FinanceProduct; flash: (m: string) => void; onChange: () => void }) {
  const today = stockholmDay(new Date())
  const [price, setPrice] = useState('')
  const [from, setFrom] = useState('')
  const [busy, setBusy] = useState(false)
  const [open, setOpen] = useState(false)

  const save = async () => {
    if (price.trim() === '') return
    setBusy(true)
    try {
      // Första priset gäller alla ordrar bakåt; ändring gäller från valt datum (standard: idag).
      const validFrom = from || (p.currentCents === null ? '2000-01-01' : today)
      await financeApi.setPrice(p.key, p.name, price, validFrom)
      setPrice(''); setFrom('')
      flash('Inköpspris sparat')
      onChange()
    } catch (e: any) { flash(e.message ?? 'Kunde inte spara priset') } finally { setBusy(false) }
  }
  const toggleExcluded = async (v: boolean) => {
    try { await financeApi.setExcluded(p.key, v); flash(v ? 'Produkten räknas inte längre' : 'Produkten räknas igen'); onChange() }
    catch (e: any) { flash(e.message ?? 'Kunde inte spara') }
  }
  const removeHistory = async (id: number) => {
    try { await financeApi.deletePrice(id); flash('Prisraden borttagen'); onChange() } catch (e: any) { flash(e.message ?? 'Kunde inte ta bort') }
  }

  return (
    <>
      <tr style={{ borderTop: '1px solid var(--line)', opacity: p.excluded ? 0.55 : 1 }}>
        <td style={{ padding: '10px 8px', fontWeight: 600 }}>
          {p.name}
          <div style={{ fontSize: 11.5, color: 'var(--ink-faint)', fontWeight: 400 }}>
            {p.history.length > 1 && <button type="button" onClick={() => setOpen(o => !o)} style={{ background: 'none', border: 'none', padding: 0, color: 'var(--teal-700)', cursor: 'pointer', fontSize: 11.5, fontFamily: 'inherit' }}>{open ? 'Dölj historik' : `Visa prishistorik (${p.history.length})`}</button>}
          </div>
        </td>
        <td style={{ padding: '10px 8px', textAlign: 'right', fontVariantNumeric: 'tabular-nums' }}>{p.qty}</td>
        <td style={{ padding: '10px 8px', fontVariantNumeric: 'tabular-nums' }}>
          {p.currentCents === null
            ? (p.costVaries
                ? <span style={{ background: 'var(--surface-2)', color: 'var(--ink-faint)', fontSize: 12, fontWeight: 700, borderRadius: 999, padding: '3px 10px' }}>Varierar, behövs ej</span>
                : <span style={{ background: '#FBF0DC', color: '#99680F', fontSize: 12, fontWeight: 700, borderRadius: 999, padding: '3px 10px' }}>Saknas</span>)
            : <b>{money(p.currentCents)}</b>}
        </td>
        <td style={{ padding: '10px 8px' }}>
          <div style={{ display: 'flex', gap: 6, alignItems: 'center', flexWrap: 'wrap' }}>
            <input value={price} onChange={e => setPrice(e.target.value)} inputMode="decimal" placeholder="kr" aria-label={`Nytt inköpspris för ${p.name}`}
              style={{ ...input, width: 90 }} onKeyDown={e => { if (e.key === 'Enter') save() }} />
            {p.currentCents !== null && (
              <input type="date" value={from} onChange={e => setFrom(e.target.value)} aria-label="Gäller från" title="Gäller från (tomt = idag)" style={{ ...input, width: 140 }} />
            )}
            <Button variant="secondary" size="sm" loading={busy} disabled={price.trim() === ''} onClick={save}>Spara</Button>
          </div>
        </td>
        <td style={{ padding: '10px 8px' }}>
          <input type="checkbox" checked={p.excluded} onChange={e => toggleExcluded(e.target.checked)} aria-label={`${p.name} räknas inte`} style={{ width: 18, height: 18 }} />
        </td>
      </tr>
      {open && p.history.map(h => (
        <tr key={h.id} style={{ background: 'var(--surface-2)', fontSize: 12.5 }}>
          <td colSpan={2} style={{ padding: '6px 8px 6px 24px', color: 'var(--ink-soft)' }}>Gäller från {h.from === '2000-01-01' ? 'start' : h.from}</td>
          <td style={{ padding: '6px 8px' }}>{money(h.cents)}</td>
          <td colSpan={2} style={{ padding: '6px 8px' }}>
            <button type="button" onClick={() => removeHistory(h.id)} style={{ background: 'none', border: 'none', color: 'var(--danger)', cursor: 'pointer', fontSize: 12.5, fontFamily: 'inherit' }}>Ta bort raden</button>
          </td>
        </tr>
      ))}
    </>
  )
}

function ExpensesCard({ flash }: { flash: (msg: string) => void }) {
  const qc = useQueryClient()
  const { data, isLoading } = useQuery({ queryKey: ['finance-expenses'], queryFn: financeApi.expenses })
  const today = stockholmDay(new Date())
  const [date, setDate] = useState(today)
  const [category, setCategory] = useState('')
  const [brand, setBrand] = useState('')
  const [amount, setAmount] = useState('')
  const [note, setNote] = useState('')
  const [recurring, setRecurring] = useState(false)
  const [recTo, setRecTo] = useState('')
  const [busy, setBusy] = useState(false)

  const changed = () => { qc.invalidateQueries({ queryKey: ['finance-expenses'] }); qc.invalidateQueries({ queryKey: ['finance-summary'] }) }
  const add = async () => {
    setBusy(true)
    try {
      await financeApi.addExpense({ date, category, brand, amountKr: amount, note, recurring, recurringTo: recurring ? recTo : '' })
      setAmount(''); setNote(''); setRecTo('')
      flash('Utgift sparad'); changed()
    } catch (e: any) { flash(e.message ?? 'Kunde inte spara utgiften') } finally { setBusy(false) }
  }
  const remove = async (e: FinanceExpense) => {
    if (!window.confirm(`Ta bort utgiften "${e.category}" på ${money(e.cents)}?`)) return
    try { await financeApi.deleteExpense(e.id); flash('Utgiften borttagen'); changed() } catch (err: any) { flash(err.message ?? 'Kunde inte ta bort') }
  }
  const brandLabel = (b: string) => BRANDS.find(x => x.key === b)?.label ?? 'Gemensam'
  const expenses = data?.expenses ?? []

  return (
    <Card>
      <h2 style={{ marginBottom: 6 }}>Utgifter</h2>
      <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, marginBottom: 14, maxWidth: 720 }}>
        Egna kostnader utöver produkternas inköpspris: löner, lokal, program och liknande, <strong>exklusive moms</strong>. Fasta kostnader kan du
        låta återkomma varje månad (räknas från första månaden tills du anger ett slutdatum). Välj &quot;Gemensam&quot; om kostnaden inte hör till en enskild verksamhet:
        den räknas då i totalen men inte i en enskild verksamhets resultat. Google Ads läggs inte in här: kostnaden hämtas automatiskt (se Google Ads nedan).
      </p>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 10, alignItems: 'end', marginBottom: 12 }}>
        <label style={{ fontSize: 12, fontWeight: 600, color: 'var(--ink-soft)', display: 'flex', flexDirection: 'column', gap: 4 }}>
          {recurring ? 'Första månaden' : 'Datum'}
          <input type="date" value={date} onChange={e => setDate(e.target.value)} style={input} />
        </label>
        <label style={{ fontSize: 12, fontWeight: 600, color: 'var(--ink-soft)', display: 'flex', flexDirection: 'column', gap: 4 }}>
          Kategori
          <input list="fin-categories" value={category} onChange={e => setCategory(e.target.value)} placeholder="Välj eller skriv" style={input} />
          <datalist id="fin-categories">{CATEGORIES.map(c => <option key={c} value={c} />)}</datalist>
        </label>
        <label style={{ fontSize: 12, fontWeight: 600, color: 'var(--ink-soft)', display: 'flex', flexDirection: 'column', gap: 4 }}>
          Verksamhet
          <select value={brand} onChange={e => setBrand(e.target.value)} style={input}>
            <option value="">Gemensam</option>
            {BRANDS.map(b => <option key={b.key} value={b.key}>{b.label}</option>)}
          </select>
        </label>
        <label style={{ fontSize: 12, fontWeight: 600, color: 'var(--ink-soft)', display: 'flex', flexDirection: 'column', gap: 4 }}>
          Belopp (kr, exkl. moms)
          <input value={amount} onChange={e => setAmount(e.target.value)} inputMode="decimal" placeholder="0" style={input} onKeyDown={e => { if (e.key === 'Enter') add() }} />
        </label>
        <label style={{ fontSize: 12, fontWeight: 600, color: 'var(--ink-soft)', display: 'flex', flexDirection: 'column', gap: 4 }}>
          Anteckning (valfritt)
          <input value={note} onChange={e => setNote(e.target.value)} maxLength={255} style={input} />
        </label>
      </div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 14, flexWrap: 'wrap', marginBottom: 22 }}>
        <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13.5, fontWeight: 600 }}>
          <input type="checkbox" checked={recurring} onChange={e => setRecurring(e.target.checked)} style={{ width: 18, height: 18 }} />
          Återkommer varje månad
        </label>
        {recurring && (
          <label style={{ fontSize: 13, color: 'var(--ink-soft)', display: 'flex', alignItems: 'center', gap: 8 }}>
            Till och med (valfritt)
            <input type="date" value={recTo} onChange={e => setRecTo(e.target.value)} style={input} />
          </label>
        )}
        <Button variant="primary" loading={busy} disabled={!category.trim() || !amount.trim()} onClick={add}>Lägg till utgift</Button>
      </div>

      {isLoading && <div style={{ color: 'var(--ink-faint)', fontSize: 13.5 }}>Läser in…</div>}
      {!isLoading && expenses.length === 0 && <div style={{ color: 'var(--ink-faint)', fontSize: 13.5 }}>Inga utgifter inlagda än.</div>}
      {expenses.length > 0 && (
        <div className="table-scroll">
          <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: 13.5, minWidth: 640 }}>
            <thead>
              <tr style={{ textAlign: 'left', color: 'var(--ink-faint)', fontSize: 12 }}>
                <th style={{ padding: '0 8px 10px' }}>Datum</th><th style={{ padding: '0 8px 10px' }}>Kategori</th><th style={{ padding: '0 8px 10px' }}>Verksamhet</th>
                <th style={{ padding: '0 8px 10px', textAlign: 'right' }}>Belopp</th><th style={{ padding: '0 8px 10px' }}>Anteckning</th><th />
              </tr>
            </thead>
            <tbody>
              {expenses.map(e => (
                <tr key={e.id} style={{ borderTop: '1px solid var(--line)' }}>
                  <td style={{ padding: '10px 8px', whiteSpace: 'nowrap' }}>
                    {e.recurring ? `${e.rfrom.slice(0, 7)} →${e.rto ? ' ' + e.rto.slice(0, 7) : ''}` : e.date}
                    {e.recurring && <span style={{ marginLeft: 6, fontSize: 11, fontWeight: 700, background: 'var(--surface-2)', borderRadius: 999, padding: '1px 7px' }}>varje månad</span>}
                  </td>
                  <td style={{ padding: '10px 8px', fontWeight: 600 }}>{e.category}</td>
                  <td style={{ padding: '10px 8px' }}>{brandLabel(e.brand)}</td>
                  <td style={{ padding: '10px 8px', textAlign: 'right', fontVariantNumeric: 'tabular-nums', whiteSpace: 'nowrap' }}>{money(e.cents)}</td>
                  <td style={{ padding: '10px 8px', color: 'var(--ink-soft)' }}>{e.note}</td>
                  <td style={{ padding: '10px 8px', textAlign: 'right' }}>
                    <button type="button" onClick={() => remove(e)} style={{ background: 'none', border: 'none', color: 'var(--danger)', cursor: 'pointer', fontSize: 13, fontFamily: 'inherit' }}>Ta bort</button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Card>
  )
}

function AdsCard({ flash }: { flash: (msg: string) => void }) {
  const qc = useQueryClient()
  const { data, isLoading, isError } = useQuery({ queryKey: ['ads-settings'], queryFn: financeApi.adsSettings })
  const [justMade, setJustMade] = useState<{ key: string } | null>(null)   // visas en gång, sparas aldrig i webbläsaren
  const [busy, setBusy] = useState(false)
  const set = (d: AdsSettings) => {
    const { key, ...rest } = d
    qc.setQueryData(['ads-settings'], rest)
    qc.invalidateQueries({ queryKey: ['finance-summary'] })
    return key
  }

  const makeKey = async () => {
    if (data?.configured && !window.confirm('Det finns redan en nyckel. Skapar du en ny slutar den gamla fungera, och skriptet i Google Ads måste uppdateras med den nya. Fortsätta?')) return
    setBusy(true)
    try { const key = set(await financeApi.adsNewKey()); if (key) setJustMade({ key }); flash('Ny nyckel skapad') }
    catch (e: any) { flash(e.message ?? 'Kunde inte skapa nyckeln') } finally { setBusy(false) }
  }
  const revoke = async () => {
    if (!window.confirm('Stänga av inläsningen? Skriptet i Google Ads får då fel tills du skapar en ny nyckel. Redan inlästa kostnader ligger kvar.')) return
    try { set(await financeApi.adsRevokeKey()); setJustMade(null); flash('Inläsningen är avstängd') } catch (e: any) { flash(e.message ?? 'Kunde inte stänga av') }
  }
  const setBrand = async (campaignId: string, brand: string) => {
    try { set(await financeApi.adsCampaignBrand(campaignId, brand)); flash('Kopplingen sparad') } catch (e: any) { flash(e.message ?? 'Kunde inte spara') }
  }
  const copy = async (text: string) => {
    try { await navigator.clipboard.writeText(text); flash('Kopierat') } catch { flash('Kunde inte kopiera, markera texten och kopiera själv') }
  }

  const script = justMade && data ? adsScriptText(data.ingestUrl, justMade.key) : ''
  const li: React.CSSProperties = { marginBottom: 4 }
  return (
    <Card>
      <h2 style={{ marginBottom: 6 }}>Google Ads</h2>
      <p style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, marginBottom: 14, maxWidth: 720 }}>
        Annonskostnaden hämtas automatiskt: ett litet skript i ditt Google Ads-konto skickar kostnad per dag och kampanj till portalen varje natt.
        Kostnaden räknas av i resultatet och visas i översikten. Kontot måste använda SEK. Portalen sparar bara ett hashvärde av nyckeln, så den visas en enda gång när du skapar den.
      </p>
      {isLoading && <div style={{ color: 'var(--ink-faint)', fontSize: 13.5 }}>Läser in…</div>}
      {isError && <div style={{ color: 'var(--danger)', fontSize: 13.5 }}>Kunde inte läsa inställningarna.</div>}
      {data && (
        <>
          <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 14 }}>
            <span style={{
              fontSize: 12.5, fontWeight: 700, borderRadius: 999, padding: '4px 12px',
              background: data.configured ? '#E3F1E7' : 'var(--surface-2)', color: data.configured ? '#1E7A4C' : 'var(--ink-faint)',
            }}>{data.configured ? 'Inläsning på' : 'Inte kopplat'}</span>
            <span style={{ fontSize: 13, color: 'var(--ink-soft)' }}>
              {data.lastIngest ? `Senaste inläsning ${data.lastIngest.at.slice(0, 16)}: ${data.lastIngest.rows} rader sparade${data.lastIngest.rejected ? `, ${data.lastIngest.rejected} avvisade` : ''}` : 'Ingen inläsning än'}
            </span>
            <Button variant={data.configured ? 'secondary' : 'primary'} size="sm" loading={busy} onClick={makeKey}>{data.configured ? 'Skapa ny nyckel' : 'Skapa nyckel och skript'}</Button>
            {data.configured && <Button variant="secondary" size="sm" onClick={revoke}>Stäng av</Button>}
          </div>

          {script && (
            <div style={{ border: '1.5px solid var(--teal-700)', borderRadius: 12, padding: 14, marginBottom: 16 }}>
              <div style={{ fontWeight: 700, fontSize: 14, marginBottom: 6 }}>Ditt skript (nyckeln visas bara nu)</div>
              <ol style={{ fontSize: 13.5, color: 'var(--ink-soft)', lineHeight: 1.6, paddingLeft: 20, marginBottom: 10 }}>
                <li style={li}>Kopiera skriptet nedan.</li>
                <li style={li}>Öppna Google Ads, välj Verktyg, Massåtgärder, Skript, plustecknet, Nytt skript.</li>
                <li style={li}>Klistra in, godkänn åtkomsten när Google frågar, och tryck Förhandsgranska. Loggen ska säga &quot;Skickade … rader&quot;.</li>
                <li style={li}>Första gången: ändra <code>DAGAR_BAKAT</code> till 400 för att hämta historik, kör en gång, sätt tillbaka till 35.</li>
                <li style={li}>Schemalägg skriptet att köras dagligen (till exempel 04:00).</li>
              </ol>
              <textarea readOnly value={script} onFocus={e => e.currentTarget.select()} aria-label="Google Ads-skript"
                style={{ ...input, width: '100%', height: 180, fontFamily: 'ui-monospace, Menlo, monospace', fontSize: 12, boxSizing: 'border-box' }} />
              <div style={{ marginTop: 8 }}><Button variant="primary" size="sm" onClick={() => copy(script)}>Kopiera skriptet</Button></div>
            </div>
          )}

          {data.campaigns.length > 0 && (
            <>
              <div style={{ fontWeight: 700, fontSize: 14, marginBottom: 4 }}>Kampanjer och verksamhet</div>
              <p style={{ fontSize: 13, color: 'var(--ink-soft)', lineHeight: 1.5, marginBottom: 10 }}>
                Varje kampanj räknas på en verksamhet (niptonline först från 1 oktober 2026, kostnad före det räknas till Mina Blodprover). Nya kampanjer går till standardverksamheten:{' '}
                <select value={data.defaultBrand} onChange={e => setBrand('*', e.target.value)} aria-label="Standardverksamhet för nya kampanjer" style={{ ...input, padding: '4px 8px' }}>
                  {BRANDS.map(b => <option key={b.key} value={b.key}>{b.label}</option>)}
                </select>
              </p>
              <div className="table-scroll">
                <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: 13.5, minWidth: 520 }}>
                  <thead>
                    <tr style={{ textAlign: 'left', color: 'var(--ink-faint)', fontSize: 12 }}>
                      <th style={{ padding: '0 8px 10px' }}>Kampanj</th><th style={{ padding: '0 8px 10px', textAlign: 'right' }}>Kostnad totalt</th><th style={{ padding: '0 8px 10px' }}>Verksamhet</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.campaigns.map(c => (
                      <tr key={c.id} style={{ borderTop: '1px solid var(--line)' }}>
                        <td style={{ padding: '10px 8px', fontWeight: 600 }}>
                          {c.name || `Kampanj ${c.id}`}
                          <div style={{ fontSize: 11.5, color: 'var(--ink-faint)', fontWeight: 400 }}>{c.firstDay} – {c.lastDay}</div>
                        </td>
                        <td style={{ padding: '10px 8px', textAlign: 'right', fontVariantNumeric: 'tabular-nums' }}>{money(c.costCents)}</td>
                        <td style={{ padding: '10px 8px' }}>
                          <select value={c.brand} onChange={e => setBrand(c.id, e.target.value)} aria-label={`Verksamhet för ${c.name}`} style={input}>
                            <option value="">Standard ({BRANDS.find(b => b.key === data.defaultBrand)?.label})</option>
                            {BRANDS.map(b => <option key={b.key} value={b.key}>{b.label}</option>)}
                          </select>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </>
          )}
        </>
      )}
    </Card>
  )
}
