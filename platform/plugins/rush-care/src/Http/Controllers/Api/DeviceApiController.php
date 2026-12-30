<?php

namespace Botble\RushCare\Http\Controllers\Api;

use Botble\RushCare\Models\Shop;
use Botble\RushCare\Services\DeviceService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class DeviceApiController extends Controller
{
    public function pair(Request $request, DeviceService $devices): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']]);

        try {
            $paired = $devices->pair($data['code']);
        } catch (DomainException) {
            return response()->json(['message' => trans('plugins/rush-care::counter.device.bad_code')], 422);
        }
        $shop = Shop::query()->find($paired['device']->shop_id);

        return response()->json([
            'token' => $paired['token'], 'device_id' => $paired['device']->id,
            'shop' => ['id' => $shop?->id, 'name' => $shop?->name], 'label' => $paired['device']->label,
        ]);
    }
}
