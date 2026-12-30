import { describe, expect, it } from 'vitest'
import { formatPct, formatQty, lookback, nextWeeks } from './format'

describe('format', () => {
  it('counts weeks forward from the last week, across a year end', () => {
    expect(nextWeeks('2026-12-21', 3)).toEqual(['2026-12-28', '2027-01-04', '2027-01-11'])
  })

  it('uses the Kampala date, not UTC, for today', () => {
    // 22:30 UTC on 31 Dec is 01:30 on 1 Jan in Kampala (UTC+3).
    expect(lookback(1, new Date('2026-12-31T22:30:00Z'))).toEqual({ from: '2026-12-25', to: '2027-01-01' })
  })

  it('formats quantities and percentages', () => {
    expect(formatQty(1234567)).toBe('1,234,567')
    expect(formatPct(0.1234)).toBe('12.3%')
    expect(formatPct(null)).toBe('—')
  })
})
