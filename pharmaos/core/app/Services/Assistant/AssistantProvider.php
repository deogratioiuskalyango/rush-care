<?php

namespace App\Services\Assistant;

/**
 * Command Centre language provider. Dev and tests use `stub`; a real LLM provider is added only when the owner
 * chooses one (docs/pharmaos/PHASES.md). Whatever it returns passes through CitationGuard before anyone sees it.
 */
interface AssistantProvider
{
    /**
     * @param  list<array{entity: string, id: string, label: string, facts: array<string, scalar|null>}>  $context  records the asking user may read
     * @return array{answer: ?string, citations: list<array{entity: string, id: string}>, confidence: string, limitations: list<string>}
     */
    public function answer(string $question, array $context): array;

    /** Shown in the UI and kept with each answer, so a reviewer knows what produced it. */
    public function name(): string;
}
