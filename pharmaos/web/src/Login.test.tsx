import { afterEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { Login } from './Login'
import { mockFetch } from './testing'

afterEach(() => vi.unstubAllGlobals())

describe('Login', () => {
  it('asks for the 6-digit code when two-step sign-in is on, then signs in', async () => {
    const fetch = mockFetch({ 'POST /auth/login': { status: 422, body: { message: 'Enter the code from your authenticator app.', error: 'mfa_required' } } })
    const onSignedIn = vi.fn()
    render(<Login onSignedIn={onSignedIn} />)

    await userEvent.type(screen.getByLabelText('Email'), 'qa@example.test')
    await userEvent.type(screen.getByLabelText('Password'), 'pw')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
    const code = await screen.findByLabelText(/6-digit code/)

    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ token: 'tok' }), { status: 200 }))
    await userEvent.type(code, '12a3456')
    await userEvent.click(screen.getByRole('button', { name: 'Confirm code' }))

    const body = JSON.parse(fetch.mock.calls[1]![1]!.body as string)
    expect(body.otp).toBe('123456')
    expect(onSignedIn).toHaveBeenCalledWith({ token: 'tok', orgId: null })
  })

  it('shows the field error from the server', async () => {
    mockFetch({ 'POST /auth/login': { status: 422, body: { errors: { email: ['Email or password is wrong, or the account is suspended.'] } } } })
    render(<Login onSignedIn={vi.fn()} />)

    await userEvent.type(screen.getByLabelText('Email'), 'qa@example.test')
    await userEvent.type(screen.getByLabelText('Password'), 'wrong')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('Email or password is wrong')
  })
})
