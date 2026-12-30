<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ESignature;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuditController extends Controller
{
    public function index(Request $request, AuditLogger $audit): JsonResponse
    {
        Gate::authorize('audit.read');
        $q = $request->validate(['entity_type' => ['required', 'string', 'max:100'], 'entity_id' => ['required', 'uuid']]);

        return response()->json([
            'data' => $audit->stream($q['entity_type'], $q['entity_id']),
            'signatures' => ESignature::where('entity_type', $q['entity_type'])->where('entity_id', $q['entity_id'])->orderBy('signed_at')->get(),
            'integrity' => $audit->verify($q['entity_type'], $q['entity_id']),
        ]);
    }
}
