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
        ->and(array_key_exists('uploadDate', $schema))->toBeFalse()
        ->and($xpath->query('//main')->item(0)->textContent)->not->toContain('Read the video walkthrough');
})->with(['spas', 'nail-salons', 'massage', 'tattoo-piercing']);

it('preserves each industry suitability boundary alongside its video', function (string $slug, string $limit) {
    config(['inertia.ssr.enabled' => false]);
    $this->get('/solutions/'.$slug)->assertOk()->assertSee($limit);
})->with([
    ['spas', 'complete room allocation'],
    ['nail-salons', 'complete station allocation'],
    ['massage', 'There are no clinical notes'],
    ['tattoo-piercing', 'There is no automated age verification'],
]);
