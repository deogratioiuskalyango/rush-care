<?php

namespace Botble\RushCare\Http\Requests;

use Botble\RushCare\Domain\SaleCheck;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Shape check only. Business problems (expired, oversold) become flags, not errors. */
class SyncPushRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // EnsureShopMember or EnsureDeviceActive already ran
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sales' => ['present', 'array', 'max:200'],
            'sales.*.id' => ['required', 'uuid', 'distinct'],
            'sales.*.occurred_at' => ['required', 'date', 'before:+1 day'],
            'sales.*.staff_id' => ['nullable', 'uuid'],
            'sales.*.discount_ugx' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'sales.*.discount_reason' => ['nullable', 'string', 'max:120'],
            'sales.*.customer' => ['nullable', 'array'],
            'sales.*.customer.id' => ['required_with:sales.*.customer', 'uuid'],
            'sales.*.customer.name' => ['required_with:sales.*.customer', 'string', 'max:80'],
            'sales.*.customer.phone' => ['nullable', 'string', 'max:20'],
            'sales.*.prescription' => ['nullable', 'array'],
            'sales.*.prescription.prescriber_name' => ['nullable', 'string', 'max:120'],
            'sales.*.prescription.prescriber_facility' => ['nullable', 'string', 'max:120'],
            'sales.*.prescription.patient_name' => ['nullable', 'string', 'max:120'],
            'sales.*.prescription.issued_on' => ['nullable', 'date_format:Y-m-d', 'before:+2 days'],
            'sales.*.lines' => ['required', 'array', 'min:1', 'max:100'],
            'sales.*.lines.*.id' => ['required', 'uuid', 'distinct'],
            'sales.*.lines.*.shop_product_id' => ['required', 'uuid'],
            'sales.*.lines.*.batch_id' => ['required', 'uuid'],
            'sales.*.lines.*.qty_base_units' => ['required', 'integer', 'min:1', 'max:1000000'],
            'sales.*.lines.*.unit_price_ugx' => ['required', 'integer', 'min:0', 'max:100000000'],
            'sales.*.lines.*.line_total_ugx' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'sales.*.payments' => ['required', 'array', 'min:1', 'max:4'],
            'sales.*.payments.*.id' => ['required', 'uuid', 'distinct'],
            'sales.*.payments.*.method' => ['required', Rule::in(SaleCheck::METHODS)],
            'sales.*.payments.*.amount_ugx' => ['required', 'integer', 'min:0', 'max:10000000000'],
            'sales.*.payments.*.tendered_ugx' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'sales.*.payments.*.reference' => ['nullable', 'string', 'max:64'],
        ];
    }
}
