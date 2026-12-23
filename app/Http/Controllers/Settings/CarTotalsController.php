<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\CarTotalsCheckService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CarTotalsController extends Controller
{
    public function check(CarTotalsCheckService $service): JsonResponse
    {
        return response()->json($service->check((int) Auth::user()->owner_id));
    }

    public function fix(Request $request, CarTotalsCheckService $service): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.kind' => ['required', 'in:sale,purchase'],
        ]);

        $ownerId = (int) Auth::user()->owner_id;

        return response()->json(['fixed' => $service->fix($ownerId, $data['items'])] + $service->check($ownerId));
    }
}
