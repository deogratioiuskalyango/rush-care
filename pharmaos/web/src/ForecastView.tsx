import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, type ForecastRun, type Product } from './api'
import { formatDate, formatPct, formatQty, lookback, nextWeeks } from './format'
import { Button, Empty, Field, inputClass, Notice, Section, Table, td, th } from './ui'

const HISTORY_WEEKS = 52

export function ForecastView({ orgId, canRun }: { orgId: string; canRun: boolean }) {
  const qc = useQueryClient()
  const [productId, setProductId] = useState('')
  const [horizon, setHorizon] = useState(8)
  const [selectedRun, setSelectedRun] = useState<string | null>(null)

  const products = useQuery({ queryKey: ['products', orgId], queryFn: () => api<{ data: Product[] }>('/products').then((r) => r.data) })
  const runs = useQuery({
    queryKey: ['forecasts', orgId, productId],
    enabled: productId !== '',
    queryFn: () => api<{ data: ForecastRun[] }>(`/forecasts?product_id=${encodeURIComponent(productId)}`).then((r) => r.data),
  })
  const run = useMutation({
    mutationFn: () => api<{ data: ForecastRun }>('/forecasts', { method: 'POST', body: { product_id: productId, horizon_weeks: horizon, ...lookback(HISTORY_WEEKS) } }).then((r) => r.data),
    onSuccess: (r) => {
      setSelectedRun(r.id)
      return qc.invalidateQueries({ queryKey: ['forecasts', orgId, productId] })
    },
  })

  const shown = runs.data?.find((r) => r.id === selectedRun) ?? runs.data?.[0]

  return (
    <div className="space-y-4">
      <h1 className="text-[28px] font-bold leading-tight">Forecasts</h1>

      <div className="grid gap-3 sm:grid-cols-[1fr_auto_auto] sm:items-end">
        <Field label="Product">
          <select className={inputClass} value={productId} onChange={(e) => { setProductId(e.target.value); setSelectedRun(null) }}>
            <option value="">{products.isPending ? 'Loading products…' : 'Choose a product…'}</option>
            {products.data?.map((p) => <option key={p.id} value={p.id}>{p.code} · {p.generic_name} {p.strength_text}</option>)}
          </select>
        </Field>
        {canRun && (
          <>
            <Field label="Weeks ahead">
              <select className={inputClass} value={horizon} onChange={(e) => setHorizon(Number(e.target.value))}>
                {[4, 8, 12, 26].map((h) => <option key={h} value={h}>{h}</option>)}
              </select>
            </Field>
            <Button onClick={() => run.mutate()} disabled={!productId || run.isPending}>{run.isPending ? 'Forecasting…' : 'Run forecast'}</Button>
          </>
        )}
      </div>
      {canRun && <p className="text-[13px] text-ink-muted">Uses the last {HISTORY_WEEKS} weeks of sales from sources with valid consent.</p>}

      {products.isError && <Notice tone="danger">{products.error.message}</Notice>}
      {products.data?.length === 0 && <Empty>No products yet. Add them in the product master first.</Empty>}
      {run.isError && <Notice tone="danger">{run.error.message}</Notice>}

      {productId && runs.isSuccess && runs.data.length === 0 && (
        <Empty>{canRun ? 'No forecasts for this product yet. Run one above.' : 'No forecasts for this product yet. A planner can run one.'}</Empty>
      )}

      {shown && <ForecastDetail run={shown} />}

      {runs.data && runs.data.length > 1 && (
        <Section title="Earlier runs">
          <Table caption="Earlier forecast runs" head={<tr><th className={th}>Date</th><th className={th}>Method</th><th className={`${th} text-right`}>Error (WAPE)</th><th className={th}>Weeks ahead</th><th className={th}><span className="sr-only">Show</span></th></tr>}>
            {runs.data.map((r) => (
              <tr key={r.id} className={r.id === shown?.id ? 'bg-surface' : ''}>
                <td className={`${td} whitespace-nowrap`}>{formatDate(r.created_at)}</td>
                <td className={td}>{r.method ?? 'Not enough data'}</td>
                <td className={`${td} num text-right`}>{formatPct(r.wape)}</td>
                <td className={`${td} num`}>{r.horizon_weeks}</td>
                <td className={td}>{r.id !== shown?.id && <button className="min-h-11 font-semibold text-brand underline" onClick={() => setSelectedRun(r.id)}>Show</button>}</td>
              </tr>
            ))}
          </Table>
        </Section>
      )}
    </div>
  )
}

export function ForecastDetail({ run }: { run: ForecastRun }) {
  const r = run.result
  const last = run.input.at(-1)?.week_start
  const weeks = last ? nextWeeks(last, r.p50?.length ?? 0) : []
  const recent = run.input.slice(-8)

  return (
    <Section title={`Forecast of ${formatDate(run.created_at)}`} action={<span className="text-[13px] text-ink-muted">Model {run.model_version}</span>}>
      <div className="space-y-4">
        {r.status !== 'ok' || !r.p50 ? (
          <Notice tone="warn">No forecast made: not enough sales history ({r.history_points} weeks). PharmaOS needs at least 8 weeks before it will forecast.</Notice>
        ) : (
          <>
            <dl className="grid grid-cols-2 gap-3 text-[15px] sm:grid-cols-4">
              <div><dt className="text-ink-muted">Method</dt><dd className="font-semibold">{r.method}</dd></div>
              <div><dt className="text-ink-muted">Past error (WAPE)</dt><dd className="num font-semibold">{formatPct(r.wape)}</dd></div>
              <div><dt className="text-ink-muted">History used</dt><dd className="num font-semibold">{r.history_points} weeks</dd></div>
              <div><dt className="text-ink-muted">Range</dt><dd className="font-semibold">{r.p10 ? '10th–90th percentile' : 'Point forecast only'}</dd></div>
            </dl>
            <Table caption="Forecast by week" head={<tr><th className={th}>Week starting</th><th className={`${th} text-right`}>Low</th><th className={`${th} text-right`}>Likely</th><th className={`${th} text-right`}>High</th></tr>}>
              {r.p50.map((v, i) => (
                <tr key={weeks[i] ?? i}>
                  <td className={`${td} whitespace-nowrap`}>{weeks[i] ? formatDate(weeks[i]) : `Week ${i + 1}`}</td>
                  <td className={`${td} num text-right text-ink-muted`}>{r.p10 ? formatQty(r.p10[i] ?? 0) : '—'}</td>
                  <td className={`${td} num text-right text-[17px] font-semibold`}>{formatQty(v)}</td>
                  <td className={`${td} num text-right text-ink-muted`}>{r.p90 ? formatQty(r.p90[i] ?? 0) : '—'}</td>
                </tr>
              ))}
            </Table>
          </>
        )}

        {recent.length > 0 && (
          <details className="text-[15px]">
            <summary className="min-h-11 cursor-pointer py-2 font-semibold">Recent sales used ({recent.length} of {run.input.length} weeks)</summary>
            <ul className="num grid grid-cols-2 gap-x-6 sm:grid-cols-4">
              {recent.map((p) => <li key={p.week_start} className="flex justify-between border-b border-line py-1"><span className="text-ink-muted">{formatDate(p.week_start)}</span><span>{formatQty(p.qty_sold)}</span></li>)}
            </ul>
          </details>
        )}

        {[...r.assumptions, ...r.limitations].length > 0 && (
          <div>
            <h3 className="mb-1 text-[15px] font-semibold">Assumptions and limits</h3>
            <ul className="list-disc space-y-1 pl-5 text-[15px] text-ink-muted">
              {[...r.assumptions, ...r.limitations].map((t) => <li key={t}>{t}</li>)}
            </ul>
          </div>
        )}
      </div>
    </Section>
  )
}
