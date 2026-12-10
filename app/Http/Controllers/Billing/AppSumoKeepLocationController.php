<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Services\SoloLocationSelection;
use App\Domain\PlatformAccess\Models\Business;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AppSumoKeepLocationController
{
    public function __invoke(Request $request, Business $business, SoloLocationSelection $selection): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['location' => ['required', 'ulid']]);
        $location = $selection->apply($business, $request->user(), $data['location']);
        $message = 'Your selected location is active. Your other locations and their records are saved.';

        return $request->expectsJson()
            ? response()->json(['location' => $location->public_id, 'message' => $message])
            : redirect()->route('business.billing.show', $business, 303)->with('status', $message);
    }
}
