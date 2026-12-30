<?php

namespace App\Services\Signing;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class SignatureRefused extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'error' => 'signature_refused'], 422);
    }
}
