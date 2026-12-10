<?php

namespace App\Http\Responses\Auth;

use App\Domain\Billing\Models\OwnerRegistrationIntent;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\VerifyEmailResponse;

class VerifiedEmailResponse implements VerifyEmailResponse
{
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 204);
        }

        $intent = OwnerRegistrationIntent::query()
            ->where('user_id', $request->user()->getKey())
            ->with('business:id,public_id')
            ->first();

        $request->session()->forget('url.intended');
        $resumeRedemption = $request->session()->pull('appsumo_verification_owner') === $request->user()->getKey();
        if (config('billing.appsumo.redemption_enabled') && ($intent?->isAppSumo() || $resumeRedemption)) {
            return redirect()->route('appsumo.redeem');
        }

        $business = $intent?->business;

        $destination = $business
            ? route('business.configuration.show', $business)
            : route('dashboard');

        return redirect()->to($destination.'?verified=1');
    }
}
