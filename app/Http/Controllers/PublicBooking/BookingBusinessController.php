<?php

namespace App\Http\Controllers\PublicBooking;

use App\Domain\Billing\Services\EffectiveBusinessAccess;
use App\Domain\BusinessConfiguration\Services\BookingSlugManager;
use App\Domain\Marketplace\LocalGrowth\Services\SeoPageRegistry;
use App\Domain\PublicBooking\Services\PublicBookingService;
use App\Http\Controllers\Controller;
use App\Support\BookingPageData;
use App\Support\BookingUrl;
use App\Support\Seo\PublicUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class BookingBusinessController extends Controller
{
    public function __invoke(string $slug, BookingSlugManager $slugs, PublicBookingService $booking, EffectiveBusinessAccess $access): Response|RedirectResponse|HttpResponse
    {
        $business = $slugs->resolve($slug);
        abort_unless($business?->configuration_published_at && $business->online_booking_enabled && $business->isActive(), 404);
        if ($business->booking_slug !== $slug) {
            return redirect(BookingUrl::forSlug($business->booking_slug), 301);
        }
        if ($access->blocksNewBookings($business)) {
            return Inertia::render('Booking/Unavailable', [
                'businessName' => $business->name,
                'phone' => preg_match('/^\+?[0-9 .()\-]{7,32}$/D', (string) $business->phone) ? $business->phone : null,
                'email' => filter_var($business->email, FILTER_VALIDATE_EMAIL) ?: null,
            ])->toResponse(request())->header('X-Robots-Tag', 'noindex, follow')->header('Cache-Control', 'private, no-store');
        }

        return Inertia::render('Booking/Welcome', [
            'seo' => ['title' => 'Book with '.$business->name, 'description' => 'Choose a service and book an appointment with '.$business->name.'.', 'canonical' => $this->canonical($business)],
            'acquisitionPublic' => config('marketplace-growth.enabled') ? ['page' => 'provider:'.$business->public_id, 'kind' => 'profile'] : null,
            'business' => app(BookingPageData::class)->business($business),
            'catalog' => $booking->catalog($business),
        ]);
    }

    private function canonical($business): string
    {
        if (config('marketplace-growth.enabled')) {
            $page = DB::table('marketplace_seo_pages')->where('business_id', $business->id)->where('kind', 'profile')->first();
            if ($page && app(SeoPageRegistry::class)->approved($page)) {
                return PublicUrl::canonical(url('/marketplace/salons/'.$business->booking_slug));
            }
        }

        return BookingUrl::forSlug($business->booking_slug);
    }
}
