import type { ReactNode } from 'react'

export function Button({ variant = 'primary', ...props }: React.ButtonHTMLAttributes<HTMLButtonElement> & { variant?: 'primary' | 'quiet' }) {
  const base = 'min-h-11 rounded-[6px] px-4 font-semibold disabled:opacity-60 disabled:cursor-not-allowed'
  const look = variant === 'primary' ? 'bg-brand text-white hover:bg-brand-strong' : 'border border-line bg-paper text-ink hover:bg-surface'
  return <button {...props} className={`${base} ${look} ${props.className ?? ''}`} />
}

export function Field({ label, hint, error, children }: { label: string; hint?: string; error?: string; children: ReactNode }) {
  return (
    <label className="block">
      <span className="mb-1 block text-[15px] font-semibold">{label}</span>
      {children}
      {hint && !error && <span className="mt-1 block text-[13px] text-ink-muted">{hint}</span>}
      {error && <span className="mt-1 block text-[13px] text-danger" role="alert">{error}</span>}
    </label>
  )
}

export const inputClass = 'block min-h-11 w-full rounded-[6px] border border-line bg-paper px-3 text-[17px] text-ink'

export function Section({ title, action, children }: { title: string; action?: ReactNode; children: ReactNode }) {
  return (
    <section className="rounded-card border border-line bg-paper">
      <header className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
        <h2 className="text-[17px] font-semibold">{title}</h2>
        {action}
      </header>
      <div className="p-4">{children}</div>
    </section>
  )
}

export function Notice({ tone = 'info', children }: { tone?: 'info' | 'warn' | 'danger' | 'ok'; children: ReactNode }) {
  const look = { info: 'bg-info-bg text-info-ink', warn: 'bg-warn-bg text-warn-ink', danger: 'bg-danger-bg text-danger', ok: 'bg-ok-bg text-ok-ink' }[tone]
  return <div className={`rounded-[6px] px-3 py-2 text-[15px] ${look}`} role={tone === 'danger' ? 'alert' : 'status'}>{children}</div>
}

export function Empty({ children }: { children: ReactNode }) {
  return <p className="text-[15px] text-ink-muted">{children}</p>
}

/** Wide data tables scroll inside their own box on phones, never the page. */
export function Table({ head, children, caption }: { head: ReactNode; children: ReactNode; caption: string }) {
  return (
    <div className="-mx-4 overflow-x-auto px-4">
      <table className="w-full border-collapse text-left text-[15px]">
        <caption className="sr-only">{caption}</caption>
        <thead className="text-[13px] text-ink-muted">{head}</thead>
        <tbody>{children}</tbody>
      </table>
    </div>
  )
}

export const th = 'whitespace-nowrap border-b border-line py-2 pr-4 font-semibold'
export const td = 'border-b border-line py-2 pr-4 align-top'
