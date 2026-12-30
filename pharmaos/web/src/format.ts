// Display in Africa/Kampala; numbers with thousands separators.
const dateFmt = new Intl.DateTimeFormat('en-UG', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Africa/Kampala' })
const numFmt = new Intl.NumberFormat('en-UG', { maximumFractionDigits: 0 })

export const formatDate = (iso: string): string => dateFmt.format(new Date(iso.length === 10 ? `${iso}T00:00:00+03:00` : iso))
export const formatQty = (n: number): string => numFmt.format(n)
export const formatPct = (ratio: number | null | undefined): string => (ratio == null ? '—' : `${(ratio * 100).toFixed(1)}%`)

/** Monday-start ISO dates (yyyy-mm-dd) for the weeks after `lastWeek`. */
export function nextWeeks(lastWeek: string, count: number): string[] {
  const out: string[] = []
  const d = new Date(`${lastWeek}T00:00:00Z`)
  for (let i = 0; i < count; i++) {
    d.setUTCDate(d.getUTCDate() + 7)
    out.push(d.toISOString().slice(0, 10))
  }
  return out
}

/** Today in Kampala as yyyy-mm-dd, and the same date `weeks` earlier. */
export function lookback(weeks: number, now = new Date()): { from: string; to: string } {
  const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Kampala' }).format(now)
  const from = new Date(`${today}T00:00:00Z`)
  from.setUTCDate(from.getUTCDate() - weeks * 7)
  return { from: from.toISOString().slice(0, 10), to: today }
}
