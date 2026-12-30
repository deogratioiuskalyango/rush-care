import { useQuery } from '@tanstack/react-query'
import { api, type DemandSource, type Unmapped } from './api'
import { formatDate, formatQty } from './format'
import { Empty, Notice, Section, Table, td, th } from './ui'

export function DemandView({ orgId }: { orgId: string }) {
  const sources = useQuery({ queryKey: ['demand-sources', orgId], queryFn: () => api<{ data: DemandSource[] }>('/demand-sources').then((r) => r.data) })
  const unmapped = useQuery({ queryKey: ['unmapped', orgId], queryFn: () => api<{ data: Unmapped[] }>('/demand/unmapped').then((r) => r.data) })
  const names = new Map((sources.data ?? []).map((s) => [s.id, s.name]))

  return (
    <div className="space-y-4">
      <h1 className="text-[28px] font-bold leading-tight">Demand</h1>

      <Section title="Data sources">
        {sources.isPending && <Empty>Loading…</Empty>}
        {sources.isError && <Notice tone="danger">{sources.error.message}</Notice>}
        {sources.data?.length === 0 && <Empty>No shops or partners send sales yet. Add a source with a signed data-sharing agreement, then issue it a key.</Empty>}
        {!!sources.data?.length && (
          <Table caption="Demand data sources" head={<tr><th className={th}>Source</th><th className={th}>Region</th><th className={th}>Consent until</th><th className={th}>Key</th><th className={th}>Status</th></tr>}>
            {sources.data.map((s) => {
              const expired = s.consent_expires_on !== null && s.consent_expires_on < new Date().toISOString().slice(0, 10)
              return (
                <tr key={s.id}>
                  <td className={td}><span className="font-semibold">{s.name}</span><span className="block text-[13px] text-ink-muted">{s.kind.replace(/_/g, ' ')}</span></td>
                  <td className={td}>{s.region ?? '—'}</td>
                  <td className={`${td} whitespace-nowrap ${expired ? 'text-danger' : ''}`}>{s.consent_expires_on ? `${formatDate(s.consent_expires_on)}${expired ? ' (expired — data not used)' : ''}` : 'No end date'}</td>
                  <td className={`${td} whitespace-nowrap`}>{s.key_issued_at ? `Issued ${formatDate(s.key_issued_at)}` : 'Not issued'}</td>
                  <td className={td}>{s.status}</td>
                </tr>
              )
            })}
          </Table>
        )}
      </Section>

      <Section title="Shop codes not matched to a product">
        {unmapped.isPending && <Empty>Loading…</Empty>}
        {unmapped.isError && <Notice tone="danger">{unmapped.error.message}</Notice>}
        {unmapped.data?.length === 0 && <Empty>Every code the shops send is matched to a product.</Empty>}
        {!!unmapped.data?.length && (
          <>
            <p className="mb-3 text-[15px] text-ink-muted">Sales under these codes are left out of forecasts until a planner matches them.</p>
            <Table caption="Unmatched shop product codes" head={<tr><th className={th}>Code</th><th className={th}>Name the shop uses</th><th className={th}>Source</th><th className={`${th} text-right`}>Rows</th><th className={`${th} text-right`}>Qty sold</th></tr>}>
              {unmapped.data.map((u) => (
                <tr key={`${u.source_id}:${u.external_code}`}>
                  <td className={`${td} whitespace-nowrap font-mono`}>{u.external_code}</td>
                  <td className={td}>{u.external_name ?? '—'}</td>
                  <td className={td}>{names.get(u.source_id) ?? '—'}</td>
                  <td className={`${td} num text-right`}>{formatQty(Number(u.observations))}</td>
                  <td className={`${td} num text-right`}>{formatQty(Number(u.qty_sold))}</td>
                </tr>
              ))}
            </Table>
          </>
        )}
      </Section>
    </div>
  )
}
