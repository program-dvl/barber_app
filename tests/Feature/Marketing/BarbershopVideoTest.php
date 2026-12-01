<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('serves a discoverable lightweight player before the introduction without SSR or JavaScript', function () {
    config(['inertia.ssr.enabled' => false]);
    $html = $this->get('/solutions/barbershops')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    $player = $xpath->query('//main//video')->item(0);
    expect($player)->not->toBeNull()
        ->and($player->getAttribute('preload'))->toBe('none')
        ->and($player->hasAttribute('playsinline'))->toBeTrue()
        ->and($player->hasAttribute('controls'))->toBeTrue()
        ->and($player->hasAttribute('autoplay'))->toBeFalse()
        ->and($player->getAttribute('poster'))->toBe(config('marketing-videos.barbershops.poster'));
    $source = $xpath->query('//main//video/source')->item(0);
    expect($source->getAttribute('src'))->toBe(config('marketing-videos.barbershops.src'))
        ->and($source->getAttribute('type'))->toBe('video/mp4');
    expect(strpos($html, '<video'))->toBeLessThan(strpos($html, '<h1>'));
    expect($xpath->query('//main')->item(0)->textContent)->not->toContain('Read the video walkthrough')->not->toContain('97 seconds');
    expect($xpath->query('//main//h1')->length)->toBe(1)
        ->and(filesize(public_path(config('marketing-videos.barbershops.poster'))))->toBeLessThan(100 * 1024)
        ->and(filesize(public_path(config('marketing-videos.barbershops.src'))))->toBeLessThan(5 * 1024 * 1024);
});

it('connects the video to the existing schema identity and uses the exact playable asset', function () {
    config(['inertia.ssr.enabled' => false, 'marketing-videos.barbershops.published_at' => '2026-11-30T10:15:12+05:30']);
    $this->travelTo(new DateTimeImmutable('2026-11-30T10:15:13+05:30'));
    $html = $this->get('/solutions/barbershops')->assertOk()->getContent();
    preg_match('/<script type="application\/ld\+json"[^>]*>(.*?)<\/script>/s', $html, $matches);
    $graph = collect(json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR)['@graph']);
    $video = $graph->firstWhere('@type', 'VideoObject');
    expect($graph->where('@type', 'VideoObject'))->toHaveCount(1)
        ->and($graph->where('@type', 'Organization'))->toHaveCount(1)
        ->and($video['contentUrl'])->toBe(rtrim(config('app.url'), '/').config('marketing-videos.barbershops.src'))
        ->and($video['thumbnailUrl'])->toBe([rtrim(config('app.url'), '/').config('marketing-videos.barbershops.poster')])
        ->and($video['uploadDate'])->toBe('2026-11-30T10:15:12+05:30')
        ->and($video['duration'])->toBe('PT1M37.2S')
        ->and($video['transcript'])->toBe(implode("\n\n", config('marketing-videos.barbershops.transcript')))
        ->and($graph->firstWhere('@type', 'WebPage')['video']['@id'])->toBe($video['@id'])
        ->and($graph->pluck('@type')->all())->not->toContain('VideoGallery');
});

it('does not invent an upload date before first publication or from invalid settings', function (?string $date) {
    config(['marketing-videos.barbershops.published_at' => $date]);
    $this->get('/solutions/barbershops')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('structuredData.@graph', function ($nodes) {
            $video = collect($nodes)->firstWhere('@type', 'VideoObject');

            return $video !== null && ! array_key_exists('uploadDate', $video);
        }));
})->with([null, '', 'not-a-date', '2099-01-01T00:00:00Z']);

it('keeps barbershop video content out of other industries and private routes', function () {
    $this->get('/solutions/salons')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('video.src', config('marketing-videos.salons.src'))
        ->where('structuredData.@graph', fn ($nodes) => collect($nodes)->firstWhere('@type', 'VideoObject')['contentUrl'] === url(config('marketing-videos.salons.src'))));
    $this->get('/register')->assertOk()->assertDontSee('barbershop-day-v1.mp4');
});

it('uses the primary production host for video identity even on an alias', function () {
    $this->app->instance('env', 'production');
    config(['brand.website_url' => 'https://clipperdesk.com']);
    $this->get('/solutions/barbershops')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('structuredData.@graph', function ($nodes) {
            $video = collect($nodes)->firstWhere('@type', 'VideoObject');

            return $video['contentUrl'] === 'https://clipperdesk.com'.config('marketing-videos.barbershops.src')
                && $video['@id'] === 'https://clipperdesk.com/solutions/barbershops#barbershop-video';
        }));
});

it('renders the native player and single schema node through the built SSR renderer', function () {
    if (! getenv('SOLUTIONS_LIVE_SSR')) {
        $this->markTestSkipped('Requires the built local SSR renderer.');
    }
    config(['inertia.ssr.enabled' => true, 'inertia.ssr.url' => 'http://127.0.0.1:13714']);
    $html = $this->get('/solutions/barbershops')->assertOk()->getContent();
    expect($html)->toContain('solution-video-hero')->toContain('preload="none"');
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//main//video/source')->length)->toBe(1)
        ->and($xpath->query('//main//h1')->length)->toBe(1)
        ->and($xpath->query('//script[@type="application/ld+json"]')->length)->toBe(1);
    $nodes = json_decode($xpath->query('//script[@type="application/ld+json"]')->item(0)->textContent, true, flags: JSON_THROW_ON_ERROR)['@graph'];
    expect(collect($nodes)->where('@type', 'VideoObject'))->toHaveCount(1);
});
