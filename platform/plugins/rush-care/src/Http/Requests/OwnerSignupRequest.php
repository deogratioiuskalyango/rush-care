<?php

namespace Botble\RushCare\Http\Requests;

use Botble\Captcha\Facades\Captcha;
use Botble\RushCare\Models\Shop;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class OwnerSignupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:120', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::min(8)],
            'shop_name' => ['required', 'string', 'min:2', 'max:160'],
            'outlet_type' => ['required', Rule::in([Shop::DRUG_SHOP, Shop::RETAIL_PHARMACY])],
            'district' => ['required', 'string', 'min:2', 'max:80'],
            'closing_time' => ['required', 'date_format:H:i'],
            'nda_licence_no' => ['nullable', 'string', 'max:64'],
            'consent' => ['accepted'],
            'ref' => ['nullable', 'string', 'max:12', 'alpha_num'],
        ];

        if (is_plugin_active('captcha')) {
            $rules += Captcha::rules();
            if (Captcha::mathCaptchaEnabled()) {
                $rules += Captcha::mathCaptchaRules();
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('plugins/rush-care::owner.signup.fields');
    }
}
