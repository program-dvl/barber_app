<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('serves useful feature evidence in initial HTML even when SSR is disabled', function (string $slug) {
    config(['inertia.ssr.enabled' => false]);
    $response = $this->get(route('marketing.features.show', $slug))->assertOk();
    $html = $response->getContent();
    $text = preg_replace('/<script\b[^>]*>.*?<\/script>/s', '', $html);
    expect($text)->toContain('<h1>')->toContain('How it works')->toContain('Important limits')
        ->and(substr_count($text, '<h1>'))->toBe(1);
    if ($evaluation = config('feature-evaluations.'.$slug)) {
        expect($text)->toContain(e($evaluation['title']))->toContain('<th scope="row">');
        foreach ($evaluation['links'] as $link) {
            $this->get($link['href'])->assertOk();
        }
        $response->assertInertia(fn (Assert $page) => $page->has('evaluation.rows')->where('evaluation.title', $evaluation['title']));
    }
})->with(['online-booking', 'calendar-and-walk-ins', 'client-management', 'checkout-and-reporting']);

it('retains the supported product boundary and fictional timing arithmetic', function () {
    $calendar = config('feature-evaluations.calendar-and-walk-ins');
    expect($calendar['rows'][0][2])->toContain('10:50')->toContain('overlap');
    expect($calendar['boundary'])->toContain('does not promise')->toContain('kiosk');
    expect(config('feature-evaluations.client-management.boundary'))->toContain('does not establish a fit');
    $this->get('/sitemap.xml')->assertOk()->assertSee('/features/client-management')->assertSee('/features/calendar-and-walk-ins');
});
