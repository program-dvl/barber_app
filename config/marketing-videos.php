<?php

return [
    'barbershops' => [
        'title' => 'Your craft. A calmer queue.',
        'description' => 'See how ClipperDesk connects barbershop bookings, walk-ins, service timing, checkout and client history in one connected working day.',
        'src' => '/videos/marketing/barbershop-day-v1.mp4',
        'poster' => '/images/marketing/barbershops/video-poster-v1.webp',
        'duration' => 'PT1M37.2S',
        'width' => 1280,
        'height' => 720,
        // First verified public availability on the live page; retained across releases.
        'published_at' => env('BARBERSHOP_VIDEO_PUBLISHED_AT', '2026-11-30T17:48:03Z'),
        'transcript' => [
            'Your craft deserves your full attention. Even on a busy Saturday. Meet ClipperDesk: barbershop software for a calmer, more connected day.',
            'See booked appointments and barber hours. Let clients book online with an available, qualified barber, or choose any available team member.',
            'When a walk-in arrives, add their service and preferred barber. Keep waiting and in-service visits together, without a second whiteboard.',
            'Can the full service fit? At ten, a forty-five-minute haircut and beard finishes before the eleven o’clock booking. A seventy-five-minute service would overlap.',
            'Before starting, check barber eligibility, working hours and booked appointments. Wait times are estimates. Staff stay in control of the final decision.',
            'Finish the service. Review checkout, record the payment you received, and issue a receipt. The visit stays in your client’s history, ready for next time.',
            'Starting fresh, or switching systems? Get personal help preparing your services, team and booking page. Agree migration details with our team before moving your records.',
            'Try your own Saturday with fictional clients first. Start your two-month free trial after email verification. No card required. ClipperDesk. Your craft. A calmer queue.',
        ],
    ],
];
