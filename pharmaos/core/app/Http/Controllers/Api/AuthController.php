<?php

namespace App\Http\Controllers\Api;

use App\Domain\Auth\Totp;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
            'otp' => ['nullable', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->isActive()) {
            throw ValidationException::withMessages(['email' => 'Email or password is wrong, or the account is suspended.']);
        }
        if ($user->mfa_enabled) {
            if (empty($data['otp'])) {
                return response()->json(['message' => 'Enter the code from your authenticator app.', 'error' => 'mfa_required'], 422);
            }
            if (! Totp::verify($user->mfa_secret, $data['otp'], time())) {
                throw ValidationException::withMessages(['otp' => 'That code is wrong or expired.']);
            }
        }

        $token = $user->createToken($data['device_name'], ['*'], now()->addDays(30));

        return response()->json(['token' => $token->plainTextToken, 'user' => $user]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Signed out.']);
    }

    public function mfaSetup(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->mfa_enabled) {
            return response()->json(['message' => 'Two-step sign-in is already on.'], 409);
        }
        $user->mfa_secret = Totp::generateSecret();
        $user->save();

        return response()->json(['secret' => $user->mfa_secret, 'otpauth_uri' => Totp::uri($user->mfa_secret, $user->email)]);
    }

    public function mfaConfirm(Request $request): JsonResponse
    {
        $data = $request->validate(['otp' => ['required', 'string']]);
        $user = $request->user();
        if (! $user->mfa_secret || ! Totp::verify($user->mfa_secret, $data['otp'], time())) {
            throw ValidationException::withMessages(['otp' => 'That code is wrong or expired.']);
        }
        $user->mfa_enabled = true;
        $user->save();

        return response()->json(['message' => 'Two-step sign-in is on.']);
    }
}
