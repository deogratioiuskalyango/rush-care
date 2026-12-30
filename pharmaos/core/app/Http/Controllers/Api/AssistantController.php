<?php

namespace App\Http\Controllers\Api;

use App\Domain\Assistant\CitationGuard;
use App\Http\Controllers\Controller;
use App\Services\Assistant\AssistantProvider;
use App\Services\Assistant\ContextRetriever;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssistantController extends Controller
{
    /** Command Centre: read-only. Answers only from the user's own permitted records, with citations, or not at all. */
    public function ask(Request $request, ContextRetriever $retriever, AssistantProvider $provider): JsonResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'min:3', 'max:500']]);

        $context = $retriever->find($data['question']);
        $allowed = [];
        foreach ($context as $item) {
            $allowed["{$item['entity']}:{$item['id']}"] = $item['label'];
        }

        $result = CitationGuard::apply($provider->answer($data['question'], $context), $allowed);

        return response()->json(['data' => $result + ['provider' => $provider->name()]]);
    }
}
