// Thin client for the PharmaOS Core API (/api/v1). Every org-scoped call sends X-Org-Id; RLS does the rest server-side.

export type Session = { token: string; orgId: string | null }

export class ApiError extends Error {
  constructor(
    message: string,
    readonly status: number,
    readonly code?: string,
    readonly fields: Record<string, string[]> = {},
  ) {
    super(message)
  }
}

const KEY = 'pharmaos.session'

// shortcut: token in sessionStorage (cleared when the tab closes). Move to an httpOnly cookie
// (Sanctum SPA mode) before the app is exposed beyond staff laptops.
export function loadSession(): Session | null {
  try {
    const raw = sessionStorage.getItem(KEY)
    return raw ? (JSON.parse(raw) as Session) : null
  } catch {
    return null
  }
}

export function saveSession(s: Session | null): void {
  if (s) sessionStorage.setItem(KEY, JSON.stringify(s))
  else sessionStorage.removeItem(KEY)
}

let onUnauthorised: () => void = () => {}
export function setUnauthorisedHandler(fn: () => void): void {
  onUnauthorised = fn
}

export async function api<T>(path: string, init: { method?: string; body?: unknown; session?: Session | null } = {}): Promise<T> {
  const session = init.session === undefined ? loadSession() : init.session
  const headers: Record<string, string> = { Accept: 'application/json' }
  if (init.body !== undefined) headers['Content-Type'] = 'application/json'
  if (session?.token) headers.Authorization = `Bearer ${session.token}`
  if (session?.orgId) headers['X-Org-Id'] = session.orgId

  let res: Response
  try {
    res = await fetch(`/api/v1${path}`, {
      method: init.method ?? 'GET',
      headers,
      body: init.body === undefined ? undefined : JSON.stringify(init.body),
    })
  } catch {
    throw new ApiError('Can’t reach PharmaOS. Check your connection and try again.', 0, 'network')
  }

  const data = (await res.json().catch(() => ({}))) as { message?: string; error?: string; errors?: Record<string, string[]> }
  if (res.ok) return data as T

  if (res.status === 401 && session?.token) onUnauthorised()
  const message =
    res.status === 401 ? 'Your session ended. Sign in again.'
    : res.status === 403 ? (data.message ?? 'You don’t have access to this.')
    : res.status === 429 ? 'Too many tries. Wait a minute and try again.'
    : res.status >= 500 && !data.message ? 'Something went wrong on our side. Try again in a minute.'
    : (Object.values(data.errors ?? {})[0]?.[0] ?? data.message ?? 'That didn’t work. Try again.')
  throw new ApiError(message, res.status, data.error, data.errors)
}

// --- Shapes returned by Core -----------------------------------------------------------

export type Organisation = { id: string; name: string; type: string; country: string; is_demo: boolean }
export type Membership = { organisation: Organisation; roles: string[]; permissions: string[] }
export type Me = { user: { id: string; name: string; email: string }; organisations: Membership[] }

export type Citation = { entity: 'product' | 'document' | 'forecast_run' | 'demand_source' | string; id: string; label: string }
export type AssistantAnswer = {
  answered: boolean
  answer: string | null
  citations: Citation[]
  confidence: 'none' | 'low' | 'medium' | 'high'
  limitations: string[]
  provider: string
}

export type Product = { id: string; code: string; generic_name: string; brand_name: string | null; strength_text: string; dosage_form: string; status: string }
export type DemandSource = { id: string; name: string; kind: string; region: string | null; status: string; consent_expires_on: string | null; key_issued_at: string | null }
export type Unmapped = { source_id: string; external_code: string; external_name: string | null; observations: number; qty_sold: number }
export type WeekPoint = { week_start: string; qty_sold: number }

export type ForecastResult = {
  status: 'ok' | 'insufficient_data'
  method: string | null
  p10: number[] | null
  p50: number[] | null
  p90: number[] | null
  wape?: number | null
  bias?: number | null
  history_points: number
  assumptions: string[]
  limitations: string[]
}
export type ForecastRun = {
  id: string
  product_id: string
  region: string | null
  horizon_weeks: number
  status: string
  method: string | null
  wape: number | null
  model_version: string
  input: WeekPoint[]
  result: ForecastResult
  created_at: string
}
