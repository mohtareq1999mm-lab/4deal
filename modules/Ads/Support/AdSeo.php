<?php

namespace Modules\Ads\Support;

/**
 * The page title and description of a public ad (Epic 8 D14), from its title, area and price. Never contact details.
 */
final class AdSeo
{
    /**
     * @return array{title: string, description: string}
     */
    public static function for(string $title, ?string $area, ?int $price): array
    {
        $parts = array_filter([$title, $area, $price === null ? null : number_format($price).' '.__('seo.currency')]);

        return ['title' => implode(' | ', array_filter([$title, $area])), 'description' => implode(' - ', $parts)];
    }
}
