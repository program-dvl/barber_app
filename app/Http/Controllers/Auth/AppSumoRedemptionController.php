<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Fortify\CreateNewUser;
use App\Domain\Billing\Models\OwnerRegistrationIntent;
use App\Domain\Billing\Services\AppSumoRedemption;
use App\Domain\Billing\Services\EffectiveBusinessAccess;
use App\Domain\Billing\Services\OwnerOnboardingService;
use App\Domain\PlatformAccess\Enums\StarterRole;
use App\Domain\PlatformAccess\Models\Business;
use App\Domain\PlatformAccess\Models\Membership;
use App\Domain\PlatformAccess\Services\MembershipAccessManager;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AppSumoRedemptionController
{
    public function __construct(
        private readonly AppSumoRedemption $redemption,
        private readonly MembershipAccessManager $memberships,
        private readonly EffectiveBusinessAccess $access,
    ) {}

    public function show(Request $request): Response
    {
        $this->ensureEnabled();

        $user = $request->user();
        $intent = $user ? $this->appSumoIntent($user) : null;
        $workspaces = $user?->hasVerifiedEmail() ? $this->workspaces($user) : collect();
        $activatedBusinessId = $request->session()->get('appsumo_activated_business') ?? $intent?->business_id;
        $activatedBusiness = $activatedBusinessId ? $workspaces->firstWhere('id', $activatedBusinessId) : null;
        $license = $activatedBusiness ? $this->redemption->issuedFor($activatedBusiness) : null;

        $mode = match (true) {
            ! $user => 'register',
            ! $user->hasVerifiedEmail() => 'verify',
            $license?->isActive() => 'active',
            $license?->revoked_at !== null => 'revoked',
            $intent !== null && $intent->business_id === null => 'recover',
            default => 'existing',
        };

        if ($mode === 'verify') {
            $request->session()->put('appsumo_verification_owner', $user->getKey());
        }

        return Inertia::render('Auth/AppSumoRedemption', [
            'mode' => $mode,
            'csrfToken' => $request->session()->token(),
            'email' => $mode === 'verify' ? $user->email : null,
            'delivery' => $mode === 'verify' ? $request->session()->get('appsumo_verification_delivery') : null,
            'retryAfter' => $mode === 'verify' ? RateLimiter::availableIn($this->verificationLimit($user)) : 0,
            'savedCodeAvailable' => $mode === 'recover' && $this->redemption->isAvailable($intent->appsumo_code_digest),
            'activationRef' => $mode === 'recover' ? 'AS-'.str_pad((string) $intent->getKey(), 6, '0', STR_PAD_LEFT) : null,
            'activated' => $license ? [
                'business' => $activatedBusiness->name,
                'setupUrl' => route('business.configuration.show', $activatedBusiness),
                'billingUrl' => route('business.billing.show', $activatedBusiness),
                'newWorkspace' => $intent?->business_id === $activatedBusinessId,
                'reference' => $license->public_id,
            ] : null,
            'workspaces' => $mode === 'existing' ? $workspaces->map(fn (Business $business): array => [
                'publicId' => $business->public_id,
                'name' => $business->name,
            ])->values()->all() : [],
        ])->toResponse($request);
    }

    public function signIn(Request $request): Response
    {
        $this->ensureEnabled();

        if ($request->user()) {
            return redirect()->route('appsumo.redeem');
        }

        $request->session()->put('url.intended', route('appsumo.redeem'));

        return redirect()->route('login');
    }

    public function redeem(Request $request, CreateNewUser $registration, OwnerOnboardingService $onboarding): Response
    {
        $this->ensureEnabled();

        $user = $request->user();
        if (! $user) {
            return $this->register($request, $registration);
        }

        if (! $user->hasVerifiedEmail()) {
            return $this->destination($request);
        }

        $intent = $this->appSumoIntent($user);
        if ($intent && ! $intent->business_id) {
            $fingerprint = $request->filled('appsumo_code') ? $this->fingerprint($request) : null;
            $onboarding->complete($user, $fingerprint);

            return $this->destination($request);
        }

        $selection = $request->validate(['business' => ['required', 'string', 'size:26']]);
        $candidate = $this->workspaces($user)->firstWhere('public_id', $selection['business']);
        if (! $candidate) {
            throw ValidationException::withMessages(['business' => 'Choose a workspace you own to use this code.']);
        }
        $fingerprint = $this->fingerprint($request);

        DB::transaction(function () use ($candidate, $user, $fingerprint): void {
            $business = Business::query()->lockForUpdate()->findOrFail($candidate->getKey());
            $subscription = $business->subscription()->lockForUpdate()->first();
            if (! $subscription) {
                throw ValidationException::withMessages(['business' => 'This workspace can’t accept the code yet. Contact ClipperDesk support for help.']);
            }

            if (! $this->access->paid($subscription) && $this->access->overSoloLimit($business)) {
                throw ValidationException::withMessages(['business' => 'Solo Lifetime includes one location and one bookable professional. Review your active locations and staff in the workspace, or contact us for help.']);
            }

            $this->redemption->claim($fingerprint, $business, $user);
        }, 3);

        $request->session()->put('appsumo_activated_business', $candidate->getKey());

        return $this->destination($request);
    }

    public function resend(Request $request): Response
    {
        $this->ensureEnabled();
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return $this->destination($request);
        }

        $key = $this->verificationLimit($user);
        if (RateLimiter::tooManyAttempts($key, 1)) {
            $wait = max(1, RateLimiter::availableIn($key));

            return response()->json(['message' => 'Please wait before requesting another email.'], 429, ['Retry-After' => $wait]);
        }

        RateLimiter::hit($key, 60);
        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Your account is saved. We couldn’t send the email right now.'], 503, ['Retry-After' => 60]);
        }

        if (! $request->expectsJson()) {
            return redirect()->route('appsumo.redeem')->with('appsumo_verification_delivery', 'sent');
        }

        return response()->json(['sent' => true, 'retryAfter' => 60]);
    }

    private function register(Request $request, CreateNewUser $registration): Response
    {
        $fingerprint = $this->fingerprint($request);
        if (! $this->redemption->isAvailable($fingerprint)) {
            throw $this->invalidCode();
        }

        $input = $request->only('name', 'business_name', 'email', 'password', 'password_confirmation', 'terms');
        if (is_string($input['email'] ?? null)) {
            $input['email'] = Str::lower($input['email']);
        }

        try {
            $user = $registration->createAppSumoAccount($input, $fingerprint);
        } catch (UniqueConstraintViolationException $exception) {
            if (! User::query()->where('email', $input['email'] ?? null)->exists()) {
                throw $exception;
            }

            throw ValidationException::withMessages(['email' => 'An account already uses this email. Sign in to redeem your code.']);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->forget('url.intended');
        RateLimiter::hit($this->verificationLimit($user), 60);
        try {
            event(new Registered($user));
            $request->session()->flash('appsumo_verification_delivery', 'sent');
        } catch (Throwable $exception) {
            report($exception);
            $request->session()->flash('appsumo_verification_delivery', 'failed');
        }

        return $this->destination($request, 201);
    }

    private function ensureEnabled(): void
    {
        abort_unless(config('billing.appsumo.redemption_enabled') && Features::enabled(Features::emailVerification()), 404);
    }

    private function appSumoIntent(User $user): ?OwnerRegistrationIntent
    {
        return OwnerRegistrationIntent::query()->where('user_id', $user->getKey())->whereNotNull('appsumo_code_digest')->first();
    }

    /** @return Collection<int, Business> */
    private function workspaces(User $user): Collection
    {
        return $user->memberships()->active()->with('business')->oldest('id')->get()
            ->filter(fn (Membership $membership): bool => $membership->isActive() && $this->memberships->hasRole($membership, StarterRole::Owner->value))
            ->map->business;
    }

    private function fingerprint(Request $request): string
    {
        $data = $request->validate(['appsumo_code' => ['required', 'string', 'max:64']]);

        return $this->redemption->codeFingerprint($data['appsumo_code']) ?? throw $this->invalidCode();
    }

    private function invalidCode(): ValidationException
    {
        return ValidationException::withMessages(['appsumo_code' => 'This code couldn’t be accepted. Copy it from your AppSumo purchase again. If you already used it, sign in to that account.']);
    }

    private function destination(Request $request, int $status = 200): Response
    {
        return $request->expectsJson()
            ? response()->json(['redirect' => route('appsumo.redeem')], $status)
            : redirect()->route('appsumo.redeem');
    }

    private function verificationLimit(User $user): string
    {
        return 'appsumo-verify:'.$user->getKey();
    }
}
