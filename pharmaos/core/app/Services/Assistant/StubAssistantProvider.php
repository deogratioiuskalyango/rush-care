<?php

namespace App\Services\Assistant;

/**
 * No model: lists the records the search found and cites each one. Lets the Command Centre, its permission
 * filter and its citation rule be built and tested without sending data to an LLM.
 */
final class StubAssistantProvider implements AssistantProvider
{
    public function answer(string $question, array $context): array
    {
        if ($context === []) {
            return ['answer' => null, 'citations' => [], 'confidence' => 'none', 'limitations' => []];
        }

        $lines = array_map(function (array $item) {
            $facts = array_filter($item['facts'], fn ($v) => $v !== null && $v !== '');
            $detail = $facts ? ' ('.implode(', ', array_map(fn ($k, $v) => $k.': '.str_replace('_', ' ', (string) $v), array_keys($facts), $facts)).')' : '';

            return "- {$item['label']}{$detail}";
        }, $context);

        return [
            'answer' => count($context).' '.(count($context) === 1 ? 'record matches' : 'records match')." your question:\n".implode("\n", $lines),
            'citations' => array_map(fn ($i) => ['entity' => $i['entity'], 'id' => $i['id']], $context),
            'confidence' => 'low',
            'limitations' => ['Test assistant: it lists matching records and does not reason about them. A language model is not connected yet.'],
        ];
    }

    public function name(): string
    {
        return 'stub';
    }
}
