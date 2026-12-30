<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class FacilityController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('facilities.read');

        return response()->json(['data' => Facility::orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('facilities.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'kind' => ['required', Rule::in(Facility::KINDS)],
            'address' => ['nullable', 'string', 'max:1000'],
            'is_gmp' => ['boolean'],
            'is_demo' => ['boolean'],
        ]);

        return response()->json(['data' => Facility::create($data)], 201);
    }
}
