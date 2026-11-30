<?php

namespace App\Support\Seo;

use Illuminate\Http\Request;

class StructuredDataGraph
{
    public function for(Request $request, array $props): array
    {
        if ($request->attributes->get('force_noindex') === true
            || ! app(PublicIndexation::class)->isIndexableRouteName($request->route()?->getName())) {
            return [];
        }
        $root = rtrim(app()->environment('production') ? config('brand.website_url') : config('app.url'), '/');
        $canonical = data_get($props, 'seo.canonical', $request->url());
        $organizationId = $root.'/#organization';
        $websiteId = $root.'/#website';
        $softwareId = $root.'/#software';
        $webPage = [
            '@type' => $request->routeIs('marketing.contact') ? 'ContactPage' : 'WebPage',
            '@id' => $canonical.'#webpage',
            'url' => $canonical,
            'name' => data_get($props, 'seo.title', config('brand.product_name')),
            'description' => data_get($props, 'seo.description', config('brand.description')),
            'isPartOf' => ['@id' => $websiteId],
            'about' => ['@id' => $softwareId],
            'inLanguage' => 'en-IN',
        ];

        if (filled(data_get($props, 'seo.image'))) {
            $webPage['primaryImageOfPage'] = [
                '@type' => 'ImageObject',
                'url' => data_get($props, 'seo.image'),
            ];
        }

        $graph = [
            ['@type' => 'Organization', '@id' => $organizationId, 'name' => config('brand.company_name'), 'url' => $root, 'logo' => url(config('brand.logo')), 'description' => config('brand.description')],
            ['@type' => 'WebSite', '@id' => $websiteId, 'name' => config('brand.product_name'), 'url' => $root, 'publisher' => ['@id' => $organizationId], 'inLanguage' => 'en-IN'],
            $webPage,
        ];

        $software = [
            '@type' => 'SoftwareApplication',
            '@id' => $softwareId,
            'name' => config('brand.product_name'),
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web',
            'url' => $root,
            'description' => config('brand.description'),
            'featureList' => collect(config('frontsite.features'))->pluck('label')->values()->all(),
            'audience' => [
                '@type' => 'BusinessAudience',
                'audienceType' => 'Appointment-led beauty, wellness, personal care, fitness, recovery, health and pet-service businesses',
            ],
            'publisher' => ['@id' => $organizationId],
        ];
        if ($request->routeIs('marketing.pricing') && data_get($props, 'catalog.available') === true) {
            $software['offers'] = collect(data_get($props, 'catalog.markets', []))->flatMap(fn (array $market) => collect($market['intervals'])->map(fn (array $rate, string $interval) => [
                '@type' => 'Offer', 'name' => 'ClipperDesk '.($interval === 'annual' ? 'yearly' : 'monthly').' subscription',
                'url' => PublicUrl::canonical(route('marketing.pricing')),
                'price' => number_format($rate['base_minor'] / 100, 2, '.', ''),
                'priceCurrency' => $market['currency'],
                'description' => 'Starting price includes one location and one bookable staff member. Additional locations and progressive staff charges apply.',
                'priceSpecification' => [
                    '@type' => 'UnitPriceSpecification',
                    'name' => 'Starting subscription: one location and one bookable staff member',
                    'price' => number_format($rate['base_minor'] / 100, 2, '.', ''),
                    'priceCurrency' => $market['currency'],
                    'billingDuration' => $interval === 'annual' ? 'P1Y' : 'P1M',
                    'valueAddedTaxIncluded' => false,
                ],
            ]))->values()->all();
        }
        $graph[] = $software;
        if ($request->routeIs('marketing.solutions.show') && data_get($props, 'solution.slug') === 'barbershops' && is_array($video = data_get($props, 'video'))) {
            // Supporting video, not a claim that this solution is a watch page.
            $graph[2]['video'] = ['@id' => $canonical.'#barbershop-video'];
            $videoNode = [
                '@type' => 'VideoObject',
                '@id' => $canonical.'#barbershop-video',
                'name' => $video['title'],
                'description' => $video['description'],
                'thumbnailUrl' => [PublicUrl::canonical(url($video['poster']))],
                'contentUrl' => PublicUrl::canonical(url($video['src'])),
                'duration' => $video['duration'],
                'width' => $video['width'],
                'height' => $video['height'],
                'inLanguage' => 'en-GB',
                'publisher' => ['@id' => $organizationId],
                'isPartOf' => ['@id' => $canonical.'#webpage'],
                'transcript' => implode("\n\n", $video['transcript']),
            ];
            // Never invent a public upload date from the build/request clock.
            if (is_string($publishedAt = $video['published_at'] ?? null)
                && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/', $publishedAt)
                && ($timestamp = strtotime($publishedAt)) !== false
                && $timestamp <= now()->getTimestamp()) {
                $videoNode['uploadDate'] = $publishedAt;
            }
            $graph[] = $videoNode;
        }
        if ($request->routeIs('marketing.tools.no-show')) {
            $graph[] = ['@type' => 'BreadcrumbList', 'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => PublicUrl::canonical(route('marketing.home'))],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Resources', 'item' => PublicUrl::canonical(route('marketing.resources'))],
                ['@type' => 'ListItem', 'position' => 3, 'name' => 'No-show cost calculator', 'item' => $canonical],
            ]];
        }
        if ($request->routeIs('blog.article') && filled(data_get($props, 'article.title'))) {
            $article = data_get($props, 'article', []);
            $graph[] = ['@type' => 'Article', '@id' => $canonical.'#article', 'headline' => $article['title'], 'description' => $article['excerpt'], 'datePublished' => $article['published_at'], 'dateModified' => $article['materially_updated_at'] ?? $article['published_at'], 'image' => data_get($props, 'seo.image'), 'author' => ['@type' => 'Person', 'name' => $article['author']], 'publisher' => ['@id' => $organizationId], 'mainEntityOfPage' => ['@id' => $canonical.'#webpage']];
        }
        if ($request->routeIs('marketing.guides.show') && filled(data_get($props, 'guide.title'))) {
            $guide = data_get($props, 'guide', []);
            $graph[] = ['@type' => 'Article', '@id' => $canonical.'#article', 'headline' => $guide['title'], 'description' => $guide['description'], 'datePublished' => $guide['published_at'], 'dateModified' => $guide['reviewed_at'] ?? $guide['published_at'], 'author' => ['@type' => 'Organization', 'name' => $guide['reviewed_by']], 'publisher' => ['@id' => $organizationId], 'mainEntityOfPage' => ['@id' => $canonical.'#webpage']];
        }

        if ($request->routeIs('help.article') && filled(data_get($props, 'article.title'))) {
            $article = $props['article'];
            $graph[] = ['@type' => 'TechArticle', '@id' => $canonical.'#article', 'headline' => $article['title'], 'description' => $article['summary'], 'dateModified' => $article['updated_at'], 'publisher' => ['@id' => $organizationId], 'mainEntityOfPage' => ['@id' => $canonical.'#webpage']];
            $graph[] = ['@type' => 'BreadcrumbList', 'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Help Center', 'item' => PublicUrl::canonical(route('help.index'))],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $props['category']['title'], 'item' => PublicUrl::canonical(route('help.category', $article['category']))],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $article['title'], 'item' => $canonical],
            ]];
        }

        return ['@context' => 'https://schema.org', '@graph' => $graph];
    }
}
