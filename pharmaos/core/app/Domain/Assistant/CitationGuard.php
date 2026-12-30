<?php

namespace App\Domain\Assistant;

/**
 * Command Centre rule (02-ARCHITECTURE §recommendations, 04-API §assistant):
 * an answer is shown only when it cites our own records, and only records this user was allowed to read.
 *
 * The provider may cite anything; this guard keeps the citations that are in the retrieved, permission-filtered
 * context and withholds the answer when none are left. Pure: no DB, no HTTP.
 */
final class CitationGuard
{
    public const NO_ANSWER = 'No answer shown: it could not be backed by records you can open.';

    /**
     * @param  array{answer?: ?string, citations?: list<array{entity?: mixed, id?: mixed}>, confidence?: ?string, limitations?: list<string>}  $raw
     * @param  array<string, string>  $allowed  "entity:id" => label, for every record the user may read that was given to the provider
     * @return array{answered: bool, answer: ?string, citations: list<array{entity: string, id: string, label: string}>, confidence: string, limitations: list<string>}
     */
    public static function apply(array $raw, array $allowed): array
    {
        $citations = [];
        foreach ($raw['citations'] ?? [] as $c) {
            $key = (is_string($c['entity'] ?? null) ? $c['entity'] : '').':'.(is_string($c['id'] ?? null) ? $c['id'] : '');
            if (isset($allowed[$key]) && ! isset($citations[$key])) {
                $citations[$key] = ['entity' => (string) $c['entity'], 'id' => (string) $c['id'], 'label' => $allowed[$key]];
            }
        }

        $answer = trim((string) ($raw['answer'] ?? ''));
        $limitations = array_values(array_filter($raw['limitations'] ?? [], 'is_string'));

        if ($answer === '' || $citations === []) {
            return ['answered' => false, 'answer' => null, 'citations' => [], 'confidence' => 'none',
                'limitations' => [self::NO_ANSWER, ...$limitations]];
        }

        $confidence = in_array($raw['confidence'] ?? null, ['low', 'medium', 'high'], true) ? $raw['confidence'] : 'low';

        return ['answered' => true, 'answer' => $answer, 'citations' => array_values($citations),
            'confidence' => $confidence, 'limitations' => $limitations];
    }
}
