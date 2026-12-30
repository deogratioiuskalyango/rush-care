<?php

namespace Botble\RushCare\Http\Controllers\Owner;

use Botble\ACL\Models\User;
use Botble\RushCare\Services\LoginSecurityService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use RuntimeException;

class LoginCodeController extends Controller
{
    public function __construct(private readonly LoginSecurityService $security) {}

    private function pendingUser(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User && (int) $request->session()->get(LoginSecurityService::SESSION_PENDING) === (int) $user->getKey() ? $user : null;
    }

    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->intended(route('rush-care.counter.owner'));
        }

        // Show where the code went without giving the whole address away on a shared screen.
        $email = (string) preg_replace('/(?<=.).(?=[^@]*@)/', '•', $user->email);

        return view('plugins/rush-care::auth.login-code', ['email' => $email]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('rush-care.counter.owner');
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:12'], 'trust' => ['nullable', 'boolean']]);

        $result = $this->security->verify($user, $data['code'], $request);
        if ($result !== true) {
            return back()->withErrors(['code' => $result]);
        }

        $request->session()->forget(LoginSecurityService::SESSION_PENDING);
        $request->session()->regenerate();
        if ($request->boolean('trust')) {
            $this->security->trustDevice($user, $request);
        }

        return redirect()->intended(route('rush-care.counter.owner'));
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('rush-care.counter.owner');
        }
        try {
            $sent = $this->security->sendCode($user, $request);
        } catch (RuntimeException $e) {
            return back()->withErrors(['code' => $e->getMessage()]);
        }

        return back()->with('status', trans('plugins/rush-care::auth.code.'.($sent ? 'resent' : 'wait')));
    }
}
