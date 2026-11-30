<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Mail\DemoVerificationMail;
use App\Models\DemoVerification;
use App\Models\SalesEnquiry;
use App\Services\DeliverSalesEnquiry;
use App\Support\Seo\PublicPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class LiveDemoController extends Controller
{
    public function index(Request $request)
    {
        $id = $request->session()->get('live_demo_id') ?? (string) Str::uuid();
        $request->session()->put('live_demo_id', $id);
        $pending = DemoVerification::find($id);
        $saved = $pending?->verified_at ? SalesEnquiry::where('reference', $id)->first() : null;

        return PublicPage::render('Marketing/LiveDemo', [
            'pending' => $pending && ! $pending->verified_at && $pending->payload ? ['expired' => $pending->expires_at->isPast() || $pending->attempts >= 5, 'details' => $pending->payload, 'retry_after' => max(0, 60 - (int) $pending->sent_at->diffInSeconds(now()))] : null,
            'receipt' => $saved ? ['reference' => $id, 'delayed' => $saved->delivery_status !== 'sent'] : null,
            'seo' => ['title' => 'Book a Free Live Demo | ClipperDesk', 'description' => 'Explore ClipperDesk with a personal live demo for your service business. See booking, walk-ins and client records, and get answers to your questions.', 'canonical' => route('marketing.live-demo')],
            'publicContent' => ['title' => 'Less juggling. More flow.', 'description' => 'Request a free personal walkthrough of ClipperDesk. Verify your email and our team will contact you to agree a time. No subscription required.'],
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function send(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'not_regex:/[\r\n]/'],
            'email' => ['required', 'email:rfc', 'max:254', 'not_regex:/[\r\n]/'],
            'business' => ['required', 'string', 'max:160'],
            'message' => ['nullable', 'string', 'max:2000'],
            'availability' => ['nullable', 'string', 'max:300'],
            'website' => ['nullable', 'string', 'max:0'],
        ], ['name.required' => 'Enter your name so we know who to meet.', 'email.required' => 'Enter an email address for your verification code.', 'email.email' => 'Enter a valid email address, such as name@example.com.', 'business.required' => 'Enter your business name. If you’re starting out, tell us what you’re planning.']);
        $id = $request->session()->get('live_demo_id');
        abort_unless($id, 419);
        foreach (['ip:'.$request->ip(), 'email:'.strtolower($data['email'])] as $identity) {
            $key = 'demo-code:'.hash('sha256', $identity);
            if (RateLimiter::tooManyAttempts($key, 5)) {
                $wait = RateLimiter::availableIn($key);

                return response()->json(['message' => "Please wait {$wait} seconds before requesting another code. Your details are still here.", 'retry_after' => $wait], 429)->header('Retry-After', $wait);
            }
            RateLimiter::hit($key, 3600);
        }
        DemoVerification::firstOrCreate(['id' => $id]);

        return DB::transaction(function () use ($id, $data) {
            $item = DemoVerification::lockForUpdate()->findOrFail($id);
            if ($item->verified_at) {
                return response()->json(['verified' => true, 'reference' => $id, 'delayed' => SalesEnquiry::where('reference', $id)->value('delivery_status') !== 'sent']);
            }
            if ($item->sent_at && $item->sent_at->gt(now()->subSeconds(60))) {
                $wait = max(1, (int) ceil(now()->diffInSeconds($item->sent_at->copy()->addSeconds(60))));

                return response()->json(['message' => "Please wait {$wait} seconds before sending a new code.", 'retry_after' => $wait], 429)->header('Retry-After', $wait);
            }
            $code = (string) random_int(100000, 999999);
            try {
                Mail::to($data['email'])->send(new DemoVerificationMail($code));
            } catch (\Throwable $exception) {
                return response()->json(['message' => 'We couldn’t send your code just now. Your details are still here. Please try again in a minute, or contact sales@clipperdesk.com.', 'retry_after' => 60], 503);
            }
            $item->update(['payload' => $data, 'code_hash' => Hash::make($code), 'attempts' => 0, 'sent_at' => now(), 'expires_at' => now()->addMinutes(10)]);

            return response()->json(['sent' => true, 'retry_after' => 60]);
        });
    }

    public function reset(Request $request)
    {
        $id = $request->session()->get('live_demo_id');
        abort_unless($id, 419);
        $wait = DB::transaction(function () use ($id, $request) {
            $item = DemoVerification::lockForUpdate()->find($id);
            if ($item?->verified_at) {
                // A new request never deletes a previously verified enquiry.
                $request->session()->put('live_demo_id', (string) Str::uuid());

                return 0;
            }
            if ($item) {
                $item->update(['payload' => null, 'code_hash' => null, 'expires_at' => null, 'attempts' => 0]);
            }

            // Keep the same challenge and sent_at so clearing cannot bypass resend limits.
            return $item?->sent_at ? max(0, (int) ceil(now()->diffInSeconds($item->sent_at->copy()->addSeconds(60), false))) : 0;
        });

        return response()->json(['reset' => true, 'retry_after' => $wait]);
    }

    public function verify(Request $request, DeliverSalesEnquiry $delivery)
    {
        $request->validate(['code' => ['required', 'regex:/^[0-9]{6}$/']]);
        $id = $request->session()->get('live_demo_id');
        abort_unless($id, 419);
        $result = DB::transaction(function () use ($id, $request) {
            $item = DemoVerification::lockForUpdate()->find($id);
            if (! $item) {
                return ['error' => 'Request a new code to verify your email.', 'restart' => true];
            }
            if ($item->verified_at) {
                return ['reference' => $id];
            }
            if (! $item->expires_at || $item->expires_at->isPast() || $item->attempts >= 5) {
                return ['error' => 'This code has expired or reached its attempt limit. Request a new code below.', 'restart' => true];
            }
            $item->increment('attempts');
            if (! Hash::check($request->string('code')->toString(), $item->code_hash)) {
                return ['error' => $item->attempts >= 5 ? 'This code has reached its attempt limit. Request a new code below.' : 'That code doesn’t match. Check your latest email and try again.', 'restart' => $item->attempts >= 5];
            }
            $data = $item->payload;
            SalesEnquiry::firstOrCreate(['reference' => $id], [
                'name' => $data['name'], 'email' => $data['email'], 'business' => $data['business'],
                'message' => "FREE LIVE DEMO REQUEST — email verified\nPreferred times and time zone: ".(($data['availability'] ?? '') ?: 'Please arrange by email')."\nWhat they would like to explore: ".(($data['message'] ?? '') ?: 'A personal product walkthrough'),
            ]);
            $item->update(['verified_at' => now(), 'payload' => null, 'code_hash' => null]);

            return ['reference' => $id];
        });
        if (isset($result['error'])) {
            return response()->json(['message' => $result['error'], 'restart' => $result['restart']], 422);
        }
        $enquiry = SalesEnquiry::where('reference', $id)->firstOrFail();
        $delivery->send($enquiry);

        return response()->json(['verified' => true, 'reference' => $id, 'delayed' => $enquiry->fresh()->delivery_status !== 'sent']);
    }
}
