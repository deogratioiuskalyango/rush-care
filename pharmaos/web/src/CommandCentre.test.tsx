import { afterEach, describe, expect, it, vi } from 'vitest'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { CommandCentre } from './CommandCentre'
import { mockFetch, renderWithQuery } from './testing'

afterEach(() => vi.unstubAllGlobals())

async function ask(q: string) {
  renderWithQuery(<CommandCentre orgId="org-1" />)
  await userEvent.type(screen.getByLabelText('Question'), q)
  await userEvent.click(screen.getByRole('button', { name: 'Ask' }))
}

describe('CommandCentre', () => {
  it('shows the answer with numbered sources and its limits', async () => {
    mockFetch({ 'POST /assistant/ask': { body: { data: {
      answered: true, answer: '1 record matches your question:\n- Test substance A 10 mg tablet', confidence: 'low', provider: 'stub',
      citations: [{ entity: 'product', id: 'p1', label: 'Test substance A 10 mg tablet' }],
      limitations: ['Test assistant: it lists matching records.'],
    } } } })

    await ask('substance A')

    expect(await screen.findByRole('heading', { name: 'Answer' })).toBeInTheDocument()
    expect(screen.getByText('Low confidence')).toBeInTheDocument()
    expect(screen.getByText('[1]')).toBeInTheDocument()
    expect(screen.getByText('Product:')).toBeInTheDocument()
    expect(screen.getByText('Test assistant: it lists matching records.')).toBeInTheDocument()
  })

  it('says plainly when nothing backs an answer', async () => {
    mockFetch({ 'POST /assistant/ask': { body: { data: {
      answered: false, answer: null, citations: [], confidence: 'none', provider: 'stub',
      limitations: ['No answer shown: it could not be backed by records you can open.'],
    } } } })

    await ask('zzqx')

    expect(await screen.findByRole('heading', { name: 'No answer' })).toBeInTheDocument()
    expect(screen.queryByText('Sources')).not.toBeInTheDocument()
  })

  it('does not send questions shorter than 3 characters', async () => {
    const fetch = mockFetch({})
    renderWithQuery(<CommandCentre orgId="org-1" />)
    await userEvent.type(screen.getByLabelText('Question'), 'ab')

    expect(screen.getByRole('button', { name: 'Ask' })).toBeDisabled()
    expect(fetch).not.toHaveBeenCalled()
  })
})
