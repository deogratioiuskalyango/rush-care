import { useState } from 'react'
import { api, ApiError, type Session } from './api'
import { Button, Field, inputClass, Notice } from './ui'

export function Login({ onSignedIn }: { onSignedIn: (s: Session) => void }) {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [otp, setOtp] = useState('')
  const [needsOtp, setNeedsOtp] = useState(false)
  const [error, setError] = useState<ApiError | null>(null)
  const [busy, setBusy] = useState(false)

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    setError(null)
    try {
      const res = await api<{ token: string }>('/auth/login', {
        method: 'POST',
        session: null,
        body: { email, password, device_name: 'PharmaOS web', ...(needsOtp ? { otp } : {}) },
      })
      onSignedIn({ token: res.token, orgId: null })
    } catch (err) {
      if (err instanceof ApiError && err.code === 'mfa_required') {
        setNeedsOtp(true)
      } else {
        setError(err instanceof ApiError ? err : new ApiError('That didn’t work. Try again.', 0))
      }
    } finally {
      setBusy(false)
    }
  }

  return (
    <main className="grid min-h-screen place-items-center p-4">
      <form onSubmit={submit} className="w-full max-w-sm space-y-4 rounded-card border border-line bg-paper p-6" noValidate>
        <div>
          <p className="text-[13px] font-semibold uppercase tracking-wide text-brand">PharmaOS</p>
          <h1 className="text-[28px] font-bold leading-tight">Sign in</h1>
        </div>
        {error && error.status !== 422 && <Notice tone="danger">{error.message}</Notice>}
        <Field label="Email" error={error?.fields.email?.[0]}>
          <input className={inputClass} type="email" autoComplete="username" required value={email} onChange={(e) => setEmail(e.target.value)} />
        </Field>
        <Field label="Password" error={error?.fields.password?.[0]}>
          <input className={inputClass} type="password" autoComplete="current-password" required value={password} onChange={(e) => setPassword(e.target.value)} />
        </Field>
        {needsOtp && (
          <Field label="6-digit code" hint="From your authenticator app." error={error?.fields.otp?.[0]}>
            <input className={`${inputClass} num tracking-widest`} inputMode="numeric" autoComplete="one-time-code" maxLength={6} autoFocus value={otp} onChange={(e) => setOtp(e.target.value.replace(/\D/g, ''))} />
          </Field>
        )}
        <Button type="submit" disabled={busy} className="w-full">{busy ? 'Signing in…' : needsOtp ? 'Confirm code' : 'Sign in'}</Button>
      </form>
    </main>
  )
}
