import { describe, expect, it } from 'vitest'
import { render, screen, within } from '@testing-library/react'
import { ForecastDetail } from './ForecastView'
import type { ForecastRun } from './api'

const base: ForecastRun = {
  id: 'r1', product_id: 'p1', region: null, horizon_weeks: 2, status: 'ok', method: 'moving_average_4', wape: 0.214,
  model_version: 'baseline-0.1', created_at: '2026-12-14T10:00:00Z',
  input: Array.from({ length: 10 }, (_, i) => ({ week_start: `2026-10-${String(5 + (i % 4) * 7).padStart(2, '0')}`, qty_sold: 100 + i })).map((p, i, a) => i === a.length - 1 ? { week_start: '2026-12-07', qty_sold: 1234 } : p),
  result: { status: 'ok', method: 'moving_average_4', p10: [90, 80], p50: [120.4, 1500.6], p90: [150, 1800], wape: 0.214, bias: 0.01, history_points: 10,
    assumptions: ['Recorded sales stand in for demand.'], limitations: [] },
}

describe('ForecastDetail', () => {
  it('lists each future week with low, likely and high', () => {
    render(<ForecastDetail run={base} />)
    const rows = within(screen.getByRole('table', { name: 'Forecast by week' })).getAllByRole('row')

    expect(rows).toHaveLength(3) // header + 2 weeks
    expect(rows[1]).toHaveTextContent('14 Dec 2026')
    expect(rows[2]).toHaveTextContent('21 Dec 2026')
    expect(rows[2]).toHaveTextContent('1,501')
    expect(screen.getByText('21.4%')).toBeInTheDocument()
  })

  it('refuses to show numbers when history is too short', () => {
    render(<ForecastDetail run={{ ...base, status: 'insufficient_data', method: null, wape: null,
      result: { ...base.result, status: 'insufficient_data', method: null, p10: null, p50: null, p90: null, history_points: 5 } }} />)

    expect(screen.getByRole('status')).toHaveTextContent('not enough sales history (5 weeks)')
    expect(screen.queryByRole('table', { name: 'Forecast by week' })).not.toBeInTheDocument()
  })
})
