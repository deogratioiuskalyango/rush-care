<?php

namespace Botble\RushCare\Listeners;

use Botble\ACL\Models\User;
use Botble\RushCare\Services\LoginSecurityService;
use Illuminate\Auth\Events\Login;
use RuntimeException;

/** After a password sign-in from an untrusted device: hold the session until the emailed code is entered. */
class RequireLoginCode
{
    /** Set by flows that just proved who the person is on this device (sign-up). */
    public const SKIP = 'rc.skip_login_code';

    public function __construct(private LoginSecurityService $security) {}

    public function handle(Login $event): void
    {
        $request = request();
        if ($event->guard !== 'web' || ! $event->user instanceof User || ! $request->hasSession()
            || ! LoginSecurityService::settings()['email_code'] || $request->attributes->get(self::SKIP)
            || $this->security->isTrusted($event->user, $request)) {
            return;
        }

        $request->session()->put(LoginSecurityService::SESSION_PENDING, (int) $event->user->getKey());
        try {
            $this->security->sendCode($event->user, $request, true);
        } catch (RuntimeException) {
            // The code page shows the problem and offers to resend; the session stays held.
            $request->session()->flash('rc_code_error', trans('plugins/rush-care::auth.code.mail_failed'));
        }
    }
}
