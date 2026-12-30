<?php

namespace Botble\RushCare\Http\Controllers\Owner;

use Botble\RushCare\Http\Requests\OwnerSignupRequest;
use Botble\RushCare\Listeners\RequireLoginCode;
use Botble\RushCare\Services\LoginSecurityService;
use Botble\RushCare\Services\OwnerSignupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SignupController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::guard()->check()) {
            return redirect()->route('rush-care.counter.owner');
        }

        return view('plugins/rush-care::owner.signup');
    }

    public function store(OwnerSignupRequest $request, OwnerSignupService $signup, LoginSecurityService $security): RedirectResponse
    {
        /** @var array{name: string, email: string, password: string, shop_name: string, outlet_type: string, district: string, closing_time: string, nda_licence_no?: ?string, ref?: ?string} $data */
        $data = $request->safe()->only(['name', 'email', 'password', 'shop_name', 'outlet_type', 'district', 'closing_time', 'nda_licence_no', 'ref']);
        $user = $signup->register($data);

        // They just proved this device by creating the account on it: no email code, and trust it.
        request()->attributes->set(RequireLoginCode::SKIP, true); // the app request: $request here is a FormRequest copy
        Auth::guard()->login($user);
        $security->trustDevice($user, $request);
        $request->session()->regenerate();

        return redirect()->route('rush-care.counter.owner')
            ->with('status', trans('plugins/rush-care::owner.signup.welcome', ['shop' => $data['shop_name']]));
    }
}
