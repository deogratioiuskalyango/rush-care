<?php

namespace Botble\RushCare\Http\Requests;

use Botble\RushCare\Support\ShopContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StockInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('rc.manage-stock');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $shopId = app(ShopContext::class)->requireShopId();

        return [
            'shop_product_id' => ['required', 'uuid', Rule::exists('rc_shop_products', 'id')->where('shop_id', $shopId)],
            'batch_no' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9\-\/\. ]+$/'],
            'expiry_date' => ['required', 'date_format:Y-m-d', 'after:today'],
            'pack' => ['required', 'string', 'max:24'],
            'qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'pack_cost_ugx' => ['required', 'integer', 'min:0', 'max:100000000'],
            'supplier' => ['nullable', 'string', 'max:160'],
            // Optional: saved on the product so the counter can find it by scanning.
            'barcode' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9\-]+$/',
                Rule::unique('rc_shop_products', 'barcode')->where('shop_id', $shopId)->ignore($this->input('shop_product_id'))],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('plugins/rush-care::counter.stock_in.fields');
    }
}
