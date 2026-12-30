<?php

namespace App\Http\Middleware;

use App\Models\DemandSource;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Machine-to-machine ingest auth. Key format: "ds_<source uuid>.<secret>". The source is looked up
 * with the system connection (the caller has no org yet), the secret checked against its hash, and the
 * request then runs under that source's organisation with RLS.
 */
class AuthenticateDemandSource
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! preg_match('/^ds_([0-9a-f-]{36})\.([A-Za-z0-9]{40,})$/', (string) $request->bearerToken(), $m) || ! Str::isUuid($m[1])) {
            return response()->json(['message' => 'Send the source key as a Bearer token.'], 401);
        }
        $source = TenantContext::system(fn (string $c) => DemandSource::on($c)->find($m[1]));
        if (! $source || ! $source->key_hash || ! hash_equals($source->key_hash, hash('sha256', $m[2]))) {
            return response()->json(['message' => 'Unknown or revoked source key.'], 401);
        }
        if ($source->status !== 'active') {
            return response()->json(['message' => 'This source is suspended.'], 403);
        }
        if (! $source->hasValidConsent()) {
            return response()->json(['message' => 'No valid data-sharing consent is on file for this source, so its data is not accepted.', 'error' => 'consent_missing'], 403);
        }

        $this->context->set($source->org_id);
        $request->attributes->set('demand_source', $source);

        return $next($request);
    }

    public function terminate(): void
    {
        $this->context->clear();
    }
}
