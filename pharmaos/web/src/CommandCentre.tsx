import { useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { api, type AssistantAnswer } from './api'
import { Button, Notice, Section } from './ui'

const ENTITY_LABEL: Record<string, string> = { product: 'Product', document: 'Document', forecast_run: 'Forecast', demand_source: 'Demand source' }
const CONFIDENCE_LABEL: Record<AssistantAnswer['confidence'], string> = { none: 'No answer', low: 'Low confidence', medium: 'Medium confidence', high: 'High confidence' }

export function CommandCentre({ orgId }: { orgId: string }) {
  const [question, setQuestion] = useState('')
  const ask = useMutation({
    mutationKey: ['assistant', orgId],
    mutationFn: (q: string) => api<{ data: AssistantAnswer }>('/assistant/ask', { method: 'POST', body: { question: q } }).then((r) => r.data),
  })

  function submit(e: React.FormEvent) {
    e.preventDefault()
    if (question.trim().length >= 3) ask.mutate(question.trim())
  }

  const a = ask.data
  return (
    <div className="space-y-4">
      <div>
        <h1 className="text-[28px] font-bold leading-tight">Command Centre</h1>
        <p className="text-[15px] text-ink-muted">Ask about your products, documents, demand and forecasts. Answers come only from records you can open, and list their sources.</p>
      </div>

      <form onSubmit={submit} className="flex flex-col gap-2 sm:flex-row">
        <label className="sr-only" htmlFor="question">Question</label>
        <input
          id="question"
          className="block min-h-11 w-full flex-1 rounded-[6px] border border-line bg-paper px-3 text-[17px]"
          placeholder="Product name, code or document number"
          maxLength={500}
          value={question}
          onChange={(e) => setQuestion(e.target.value)}
        />
        <Button type="submit" disabled={ask.isPending || question.trim().length < 3}>{ask.isPending ? 'Looking…' : 'Ask'}</Button>
      </form>

      {ask.isError && <Notice tone="danger">{ask.error.message}</Notice>}

      {a && (
        <Section
          title={a.answered ? 'Answer' : 'No answer'}
          action={<span className="rounded-full bg-surface px-2 py-0.5 text-[13px] text-ink-muted">{CONFIDENCE_LABEL[a.confidence]}</span>}
        >
          <div className="space-y-4">
            {a.answered ? (
              <p className="whitespace-pre-wrap text-[17px]">{a.answer}</p>
            ) : (
              <p className="text-[17px]">Nothing in your records answers that. Try the product name, code or document number.</p>
            )}

            {a.citations.length > 0 && (
              <div>
                <h3 className="mb-1 text-[15px] font-semibold">Sources</h3>
                <ol className="space-y-1 text-[15px]">
                  {a.citations.map((c, i) => (
                    <li key={`${c.entity}:${c.id}`} className="flex gap-2">
                      <span className="num text-ink-muted">[{i + 1}]</span>
                      <span><span className="text-ink-muted">{ENTITY_LABEL[c.entity] ?? c.entity}:</span> {c.label}</span>
                    </li>
                  ))}
                </ol>
              </div>
            )}

            {a.limitations.length > 0 && (
              <div>
                <h3 className="mb-1 text-[15px] font-semibold">Limits of this answer</h3>
                <ul className="list-disc space-y-1 pl-5 text-[15px] text-ink-muted">
                  {a.limitations.map((l) => <li key={l}>{l}</li>)}
                </ul>
              </div>
            )}
            <p className="text-[13px] text-ink-muted">Read-only. Answered by: {a.provider === 'stub' ? 'test assistant (no language model connected)' : a.provider}.</p>
          </div>
        </Section>
      )}
    </div>
  )
}
