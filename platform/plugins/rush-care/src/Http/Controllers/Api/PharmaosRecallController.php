<?php

namespace Botble\RushCare\Http\Controllers\Api;

use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\Recall;
use Botble\RushCare\Services\RecallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * `recall.opened` from PharmaOS (docs/pharmaos/04-API.md). Signed with the shared webhook secret:
 * X-PharmaOS-Timestamp (unix seconds) and X-PharmaOS-Signature: sha256=hex(HMAC-SHA256(secret, "{timestamp}.{raw body}")).
 * Same blocking path as a recall typed in by staff. Replays of the same recall id answer "duplicate".
 */
class PharmaosRecallController extends Controller
{
    public const MAX_SKEW_SECONDS = 300;

    public function store(Request $request, RecallService $recalls): JsonResponse
    {
        $secret = (string) config('plugins.rush-care.rush-care.pharmaos.webhook_secret');
        if ($secret === '') {
            return response()->json(['status' => 'disabled'], 503);
        }
        if (! self::signatureOk($secret, (string) $request->header('X-PharmaOS-Timestamp'), (string) $request->header('X-PharmaOS-Signature'), $request->getContent(), time())) {
            return response()->json(['status' => 'bad_signature'], 401);
        }

        $v = Validator::make($request->json()->all(), [
            'event' => ['required', 'in:recall.opened'],
            'recall_id' => ['required', 'string', 'max:64'],
            'nda_reg_no' => ['required', 'string', 'max:40'],
            'batch_nos' => ['required', 'array', 'min:1', 'max:200'],
            'batch_nos.*' => ['required', 'string', 'max:60'],
            'source_url' => ['required', 'url:https', 'max:500'],
            'issued_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        if ($v->fails()) {
            return response()->json(['status' => 'invalid', 'errors' => $v->errors()], 422);
        }
        $data = $v->validated();

        if ($existing = Recall::query()->where('pharmaos_ref', $data['recall_id'])->first()) {
            return response()->json(['status' => 'duplicate', 'recall' => $existing->id, 'batches_blocked' => $existing->batches_blocked]);
        }
        $product = Product::query()->whereRaw('LOWER(nda_reg_no) = ?', [mb_strtolower(trim($data['nda_reg_no']))])->first();
        if ($product === null) {
            // Not on our master list, so no shop can hold it. 200 so PharmaOS does not retry forever.
            Log::warning('Rush Care: PharmaOS recall for a product not on the master list', ['recall' => $data['recall_id'], 'nda_reg_no' => $data['nda_reg_no']]);

            return response()->json(['status' => 'no_product']);
        }

        $batches = RecallService::batchList(implode(',', $data['batch_nos']));
        $recall = $recalls->issue((string) $product->getKey(), $batches, $data['source_url'], $data['issued_on'], $data['note'] ?? null, null, $data['recall_id']);

        return response()->json(['status' => 'blocked', 'recall' => $recall->id, 'batches_blocked' => $recall->batches_blocked], 201);
    }

    public static function signatureOk(string $secret, string $timestamp, string $signature, string $body, int $now): bool
    {
        if (! ctype_digit($timestamp) || abs($now - (int) $timestamp) > self::MAX_SKEW_SECONDS || ! str_starts_with($signature, 'sha256=')) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $timestamp.'.'.$body, $secret), substr($signature, 7));
    }
}
