<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\TwoFactorCodeRequest;
use App\Http\Requests\Auth\TwoFactorPasswordRequest;
use App\Services\Auth\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TwoFactorController extends Controller
{
    public function __construct(private TwoFactorService $twoFactor) {}

    public function status(Request $request): JsonResponse
    {
        return response()->json(['enabled' => $request->user()->two_factor_confirmed_at !== null]);
    }

    public function begin(TwoFactorPasswordRequest $request): JsonResponse
    {
        return $this->private($this->twoFactor->begin($request->user(), $request->validated('current_password')));
    }

    public function confirm(TwoFactorCodeRequest $request): JsonResponse
    {
        return $this->private(['recovery_codes' => $this->twoFactor->confirm(
            $request->user(), $request->validated('current_password'), $request->validated('code')
        )]);
    }

    public function disable(TwoFactorCodeRequest $request): JsonResponse
    {
        $this->twoFactor->disable($request->user(), $request->validated('current_password'), $request->validated('code'));

        return response()->json(['enabled' => false]);
    }

    public function regenerate(TwoFactorCodeRequest $request): JsonResponse
    {
        return $this->private(['recovery_codes' => $this->twoFactor->regenerate(
            $request->user(), $request->validated('current_password'), $request->validated('code')
        )]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function private(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store');
    }
}
