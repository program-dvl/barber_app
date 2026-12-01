<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('publishes only the matching industry video with a lightweight usable HTML player', function (string $slug) {
    config(['inertia.ssr.enabled' => false]);
    $video = config('marketing-videos.'.$slug);
    $html = $this->get('/solutions/'.$slug)->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//main//video')->length)->toBe(1)
        ->and($xpath->query('//main//h1')->length)->toBe(1);
    $player = $xpath->query('//main//video')->item(0);
    expect($player->getAttribute('preload'))->toBe('none')
        ->and($player->hasAttribute('controls'))->toBeTrue()
        ->and($player->hasAttribute('playsinline'))->toBeTrue()
        ->and($player->hasAttribute('autoplay'))->toBeFalse()
        ->and($xpath->query('//main//video/source')->item(0)->getAttribute('src'))->toBe($video['src'])
        ->and(strpos($html, '<video'))->toBeLessThan(strpos($html, '<h1>'))
        ->and(filesize(public_path($video['poster'])))->toBeLessThan(100 * 1024)
        ->and(filesize(public_path($video['src'])))->toBeLessThan(5 * 1024 * 1024);
    $nodes = json_decode($xpath->query('//script[@type="application/ld+json"]')->item(0)->textContent, true, flags: JSON_THROW_ON_ERROR)['@graph'];
    $schema = collect($nodes)->firstWhere('@type', 'VideoObject');
    expect(collect($nodes)->where('@type', 'VideoObject'))->toHaveCount(1)
        ->and($schema['@id'])->toBe(route('marketing.solutions.show', $slug).'#'.$video['id'])
        ->and($schema['contentUrl'])->toBe(url($video['src']))
        ->and($schema['thumbnailUrl'])->toBe([url($video['poster'])])
        ->and($schema['transcript'])->toBe(implode("\n\n", $video['transcript']))
        ->and($schema['uploadDate'] ?? null)->toBe($video['published_at'])
        ->and($xpath->query('//main')->item(0)->textContent)->not->toContain('Read the video walkthrough');
})->with(['spas', 'nail-salons', 'massage', 'tattoo-piercing', 'salons', 'independent-stylists', 'medspas', 'fitness-recovery', 'physical-therapy', 'health-practices', 'pet-grooming', 'tanning-studios']);

it('preserves each industry suitability boundary alongside its video', function (string $slug, string $limit) {
    config(['inertia.ssr.enabled' => false]);
    $this->get('/solutions/'.$slug)->assertOk()->assertSee($limit);
})->with([
    ['spas', 'complete room allocation'],
    ['nail-salons', 'complete station allocation'],
    ['massage', 'There are no clinical notes'],
    ['tattoo-piercing', 'There is no automated age verification'],
    ['salons', 'Prepaid packages, memberships and automated marketing campaigns are unavailable.'],
    ['independent-stylists', 'There is no native mobile app.'],
    ['medspas', 'Medspa suitability is unverified'],
    ['fitness-recovery', 'Group classes, bootcamp places, recurring session series'],
    ['physical-therapy', 'suitability for a physical therapy practice is unverified'],
    ['health-practices', 'No healthcare profession or regulated workflow is certified'],
    ['pet-grooming', 'There are no dedicated pet profiles'],
    ['tanning-studios', 'No bed timers, device controls'],
]);

it('provides a matching explainer for every published solution', function () {
    expect(array_keys(config('marketing-videos')))->toEqualCanonicalizing(array_keys(config('frontsite.solutions')));
});
