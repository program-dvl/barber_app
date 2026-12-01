<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('publishes the evidence-backed feature hub', function () {
    $this->get(route('marketing.features'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Marketing/Features/Index')
            ->has('features', 4)
            ->where('features.0.slug', 'online-booking')
            ->where('seo.canonical', route('marketing.features')));
});

it('publishes unique substantive feature pages', function (string $slug, string $title) {
    $this->get(route('marketing.features.show', $slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Marketing/Features/Show')
            ->where('feature.slug', $slug)
            ->where('feature.title', $title)
            ->has('feature.workflow', $slug === 'calendar-and-walk-ins' ? 5 : 4)
            ->has('feature.proof', 3)
            ->has('feature.limitations', 2)
            ->has('related', 2)
            ->where('seo.canonical', route('marketing.features.show', $slug)));
})->with([
    ['online-booking', 'Book appointments online'],
    ['calendar-and-walk-ins', 'Manage appointments and walk-ins together'],
    ['client-management', 'Salon client management, from first visit to rebooking'],
    ['checkout-and-reporting', 'Complete checkout and understand your reports'],
]);

it('does not expose unapproved feature permutations', function () {
    $this->get('/features/ai-receptionist')->assertNotFound();
    $this->get('/features/payroll')->assertNotFound();

    $content = json_encode(config('frontsite.features'));
    expect($content)
        ->not->toContain('gift card')
        ->not->toContain('loyalty')
        ->not->toContain('forecasting')
        ->not->toContain('HIPAA');
});
