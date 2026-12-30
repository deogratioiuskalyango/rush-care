import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api, loadSession, saveSession, setUnauthorisedHandler, type Me, type Session } from './api'
import { Login } from './Login'
import { CommandCentre } from './CommandCentre'
import { DemandView } from './DemandView'
import { ForecastView } from './ForecastView'
import { Button, Empty, inputClass, Notice } from './ui'

type Screen = 'assistant' | 'demand' | 'forecasts'

export function App() {
  const qc = useQueryClient()
  const [session, setSession] = useState<Session | null>(loadSession)

  function update(s: Session | null) {
    saveSession(s)
    setSession(s)
    if (!s) qc.clear()
  }

  useEffect(() => setUnauthorisedHandler(() => update(null)))

  if (!session) return <Login onSignedIn={update} />
  return <Shell session={session} onChange={update} />
}

function Shell({ session, onChange }: { session: Session; onChange: (s: Session | null) => void }) {
  const me = useQuery({ queryKey: ['me', session.token], queryFn: () => api<Me>('/me', { session: { ...session, orgId: null } }) })
  const [screen, setScreen] = useState<Screen>('assistant')

  const orgs = me.data?.organisations ?? []
  const current = orgs.find((m) => m.organisation.id === session.orgId)

  useEffect(() => {
    if (!session.orgId && orgs.length === 1) onChange({ ...session, orgId: orgs[0]!.organisation.id })
  }, [orgs, session, onChange])

  async function signOut() {
    await api('/auth/logout', { method: 'POST' }).catch(() => undefined)
    onChange(null)
  }

  const can = (p: string) => current?.permissions.includes(p) ?? false
  const screens: { id: Screen; label: string; show: boolean }[] = [
    { id: 'assistant', label: 'Command Centre', show: true },
    { id: 'demand', label: 'Demand', show: can('demand.read') },
    { id: 'forecasts', label: 'Forecasts', show: can('demand.read') && can('products.read') },
  ]
  const visible = screens.filter((s) => s.show)
  const active = visible.some((s) => s.id === screen) ? screen : 'assistant'

  return (
    <div className="min-h-screen">
      <header className="border-b border-line bg-paper">
        <div className="mx-auto flex max-w-6xl flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
          <span className="font-bold text-brand">PharmaOS</span>
          {orgs.length > 1 && (
            <label className="flex items-center gap-2 text-[15px]">
              <span className="sr-only">Organisation</span>
              <select className={`${inputClass} min-h-10 w-auto py-1 text-[15px]`} value={session.orgId ?? ''} onChange={(e) => onChange({ ...session, orgId: e.target.value || null })}>
                <option value="">Choose organisation…</option>
                {orgs.map((m) => <option key={m.organisation.id} value={m.organisation.id}>{m.organisation.name}</option>)}
              </select>
            </label>
          )}
          {orgs.length === 1 && <span className="text-[15px] text-ink-muted">{current?.organisation.name}</span>}
          <span className="ml-auto hidden text-[15px] text-ink-muted sm:inline">{me.data?.user.name}</span>
          <Button variant="quiet" onClick={signOut}>Sign out</Button>
        </div>
        {current && (
          <nav aria-label="Screens" className="mx-auto flex max-w-6xl gap-1 overflow-x-auto px-2">
            {visible.map((s) => (
              <button
                key={s.id}
                aria-current={active === s.id ? 'page' : undefined}
                onClick={() => setScreen(s.id)}
                className={`min-h-11 whitespace-nowrap border-b-[3px] px-3 text-[15px] font-semibold ${active === s.id ? 'border-brand text-brand' : 'border-transparent text-ink-muted hover:text-ink'}`}
              >
                {s.label}
              </button>
            ))}
          </nav>
        )}
      </header>

      <main className="mx-auto max-w-6xl space-y-4 px-4 py-5">
        {me.isPending && <Empty>Loading your organisations…</Empty>}
        {me.isError && <Notice tone="danger">{me.error.message}</Notice>}
        {me.isSuccess && orgs.length === 0 && <Notice tone="warn">Your account isn’t a member of any organisation yet. Ask your system admin to add you.</Notice>}
        {me.isSuccess && orgs.length > 1 && !current && <Empty>Choose an organisation at the top to continue.</Empty>}
        {current && active === 'assistant' && <CommandCentre orgId={current.organisation.id} />}
        {current && active === 'demand' && <DemandView orgId={current.organisation.id} />}
        {current && active === 'forecasts' && <ForecastView orgId={current.organisation.id} canRun={can('demand.create')} />}
      </main>
    </div>
  )
}
