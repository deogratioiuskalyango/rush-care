import { afterEach, describe, expect, it, vi } from 'vitest'
import { api, ApiError, saveSession, setUnauthorisedHandler } from './api'
import { mockFetch } from './testing'

afterEach(() => vi.unstubAllGlobals())

describe('api', () => {
  it('sends the token and the organisation header', async () => {
    const fetch = mockFetch({ 'GET /me': { body: { ok: true } } })
    saveSession({ token: 't1', orgId: 'org-1' })

    await api('/me')

    const headers = fetch.mock.calls[0]![1]!.headers as Record<string, string>
    expect(headers.Authorization).toBe('Bearer t1')
    expect(headers['X-Org-Id']).toBe('org-1')
  })

  it('turns a validation error into the first field message', async () => {
    mockFetch({ 'POST /auth/login': { status: 422, body: { message: 'x', errors: { email: ['Email or password is wrong.'] } } } })

    const err = await api('/auth/login', { method: 'POST', body: {}, session: null }).catch((e: unknown) => e)

    expect(err).toBeInstanceOf(ApiError)
    expect((err as ApiError).message).toBe('Email or password is wrong.')
    expect((err as ApiError).fields.email).toEqual(['Email or password is wrong.'])
  })

  it('signs the user out when the token is refused', async () => {
    mockFetch({ 'GET /me': { status: 401, body: { message: 'Unauthenticated.' } } })
    const handler = vi.fn()
    setUnauthorisedHandler(handler)
    saveSession({ token: 'old', orgId: null })

    await expect(api('/me')).rejects.toThrow('Your session ended. Sign in again.')
    expect(handler).toHaveBeenCalledOnce()
  })

  it('explains a network failure in plain words', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => { throw new TypeError('Failed to fetch') }))

    await expect(api('/me', { session: null })).rejects.toThrow('Can’t reach PharmaOS')
  })
})
