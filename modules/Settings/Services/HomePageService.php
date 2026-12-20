<?php

namespace Modules\Settings\Services;

use App\Support\Markdown\SafeMarkdown;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Modules\Ads\Http\Resources\AdCardResource;
use Modules\Ads\Repositories\HomePlacementRepository;
use Modules\Catalog\Services\CategoryTree;
use Modules\Settings\Enums\HomeSectionType;
use Modules\Settings\Models\HomeSection;
use Modules\Settings\Repositories\HomeSectionRepository;
use Throwable;

/**
 * The public home page (Epic 8 D10, D22): the visible sections in order, one cached copy per language. The copy is
 * cleared on every Admin change and expires after 5 minutes, so a start or end hour takes effect on time.
 */
class HomePageService
{
    public const CACHE_KEY = 'settings.home_page';

    public const CACHE_SECONDS = 300;

    private const LANGUAGES = ['ar', 'en'];

    public function __construct(private HomeSectionRepository $sections, private CategoryTree $categories, private SafeMarkdown $markdown, private HomePlacementRepository $placements) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function sections(string $language): array
    {
        $language = in_array($language, self::LANGUAGES, true) ? $language : 'ar';

        return Cache::store('failover')->remember(self::CACHE_KEY.'.'.$language, self::CACHE_SECONDS, fn (): array => $this->build($language));
    }

    /**
     * Clears every store behind the failover store, so a copy left in a store that was down cannot come back.
     */
    public function forget(): void
    {
        foreach (config('cache.stores.failover.stores') as $store) {
            foreach (self::LANGUAGES as $language) {
                try {
                    Cache::store($store)->forget(self::CACHE_KEY.'.'.$language);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function build(string $language): array
    {
        $mainCategories = collect($this->categories->visible($language))->keyBy('id');

        return $this->sections->visibleAt(now())->map(fn (HomeSection $section): array => ['id' => $section->id, 'type' => $section->type->value, 'position' => $section->position] + match ($section->type) {
            HomeSectionType::Banner => [
                'image_url' => $section->mediaUpload === null ? null : Storage::disk('media')->url($section->mediaUpload->path),
                'link' => $section->link,
                'alt' => $section->getTranslation('content', $language),
            ],
            HomeSectionType::Categories => [
                'categories' => collect($section->category_ids)
                    ->map(fn (int $id): ?array => ($node = $mainCategories->get($id)) === null ? null : ['id' => $node['id'], 'name' => $node['name'], 'image_url' => $node['image_url']])
                    ->filter()->values()->all(),
            ],
            // The ads of the slider come from the home placements (Epic 8 D9).
            HomeSectionType::AdsSlider => ['title' => $section->getTranslation('content', $language), 'ads' => AdCardResource::collection($this->placements->shownAds())->resolve()],
            default => [
                'markdown' => $text = $section->getTranslation('content', $language),
                'html' => $this->markdown->toHtml($text),
            ],
        })->values()->all();
    }
}
