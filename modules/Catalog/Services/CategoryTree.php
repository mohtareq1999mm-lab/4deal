<?php

namespace Modules\Catalog\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Modules\Ads\Support\AdSlug;
use Modules\Catalog\Http\Resources\CategoryFieldResource;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Repositories\CategoryFieldRepository;
use Modules\Catalog\Repositories\CategoryRepository;
use Throwable;

/**
 * The whole category tree, hidden categories included, cached in the failover store under one key.
 * Every write clears it after commit. The public tree is cut from the same cached copy. Beside it sits a second key
 * with every category's own fields in the Admin shape (options included, hidden ones flagged). forget() clears both,
 * so the merged forms (E2-05) read current fields and never copy them.
 *
 * @phpstan-type Node array{id: int, parent_id: int|null, name: array{ar: string|null, en: string|null}, image_url: string, position: int, is_hidden: bool, is_hidden_by_parent: bool, is_restricted: bool, is_restricted_by_parent: bool, can_hold_ads: bool, depth: int, children: list<array<string, mixed>>}
 */
class CategoryTree
{
    public const CACHE_KEY = 'catalog.category_tree';

    public const FIELDS_CACHE_KEY = 'catalog.category_fields';

    private const CACHE_SECONDS = 600;

    public function __construct(private CategoryRepository $categories, private CategoryFieldRepository $fields) {}

    /**
     * The path from the main category down to the category, or null for an unknown id. A category missing from the
     * cached tree but present in the database (written outside the services) clears the cache and is looked up once more.
     *
     * @return list<Node>|null
     */
    public function path(int $categoryId): ?array
    {
        $path = $this->findPath($categoryId);

        if ($path === null && $this->categories->find($categoryId) !== null) {
            $this->forget();
            $path = $this->findPath($categoryId);
        }

        return $path;
    }

    /**
     * The text in the language, Arabic when the language text is null or an empty string ("0" is kept).
     *
     * @param  array{ar?: string|null, en?: string|null}  $texts
     */
    public function pickText(array $texts, string $language): string
    {
        $text = $texts[$language] ?? null;

        return (string) ($text === null || $text === '' ? ($texts['ar'] ?? '') : $text);
    }

    private function nullIfEmpty(?string $text): ?string
    {
        return $text === '' ? null : $text;
    }

    /**
     * @return list<Node>|null
     */
    private function findPath(int $categoryId): ?array
    {
        $find = function (array $nodes, array $trail) use (&$find, $categoryId): ?array {
            foreach ($nodes as $node) {
                $next = [...$trail, $node];

                if ($node['id'] === $categoryId) {
                    return $next;
                }

                if (($found = $find($node['children'], $next)) !== null) {
                    return $found;
                }
            }

            return null;
        };

        return $find($this->all(), []);
    }

    /**
     * Each category's own fields in Admin shape (hidden fields and options included), by position, keyed by category id.
     *
     * @return array<int, list<array<string, mixed>>>
     */
    public function ownFields(): array
    {
        return Cache::store('failover')->remember(self::FIELDS_CACHE_KEY, self::CACHE_SECONDS, function (): array {
            $byCategory = [];

            foreach ($this->fields->all() as $field) {
                $resolved = (new CategoryFieldResource($field))->resolve();
                // The resource gives an empty object for no settings; an object does not survive the cache (it comes back as an incomplete class).
                $resolved['settings'] = (array) $resolved['settings'];
                $byCategory[$field->category_id][] = $resolved;
            }

            return $byCategory;
        });
    }

    /**
     * @return list<Node>
     */
    public function all(): array
    {
        return Cache::store('failover')->remember(self::CACHE_KEY, self::CACHE_SECONDS, fn () => $this->build());
    }

    /**
     * Visible categories only (a hidden category hides everything under it). Names are plain text in the language, Arabic when missing.
     *
     * @return list<array<string, mixed>>
     */
    public function visible(string $language): array
    {
        return $this->cutVisible($this->all(), $language);
    }

    /**
     * One visible category (the same shape as in the visible tree, children included), or null when it is missing or hidden.
     *
     * @return array<string, mixed>|null
     */
    public function visibleNode(int $categoryId, string $language): ?array
    {
        $find = function (array $nodes) use (&$find, $categoryId): ?array {
            foreach ($nodes as $node) {
                if ($node['id'] === $categoryId) {
                    return $node;
                }

                if (($found = $find($node['children'])) !== null) {
                    return $found;
                }
            }

            return null;
        };

        return $find($this->visible($language));
    }

    /**
     * Clears every store behind the failover store, so a copy left in a store that was down cannot come back.
     */
    public function forget(): void
    {
        foreach (config('cache.stores.failover.stores') as $store) {
            try {
                Cache::store($store)->forget(self::CACHE_KEY);
                Cache::store($store)->forget(self::FIELDS_CACHE_KEY);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array<string, mixed>>
     */
    private function cutVisible(array $nodes, string $language): array
    {
        $visible = [];

        foreach ($nodes as $node) {
            if ($node['is_hidden'] || $node['is_hidden_by_parent']) {
                continue;
            }

            $name = $this->pickText($node['name'], $language);
            $visible[] = [
                'id' => $node['id'],
                'parent_id' => $node['parent_id'],
                'name' => $name,
                'path' => '/categories/'.$node['id'].(($slug = AdSlug::for($node['name']['ar'] ?? '')) === '' ? '' : '-'.$slug),
                'seo' => ['title' => $name, 'description' => __('seo.category_description', ['name' => $name, 'site' => config('app.name')])],
                'image_url' => $node['image_url'],
                'position' => $node['position'],
                'is_restricted' => $node['is_restricted'] || $node['is_restricted_by_parent'],
                'can_hold_ads' => $node['can_hold_ads'],
                'depth' => $node['depth'],
                'children' => $this->cutVisible($node['children'], $language),
            ];
        }

        return $visible;
    }

    /**
     * @return list<Node>
     */
    private function build(): array
    {
        $byParent = $this->categories->all()->groupBy(fn (Category $category) => $category->parent_id ?? 0);
        $media = Storage::disk('media');

        $node = function (Category $category, int $depth, bool $parentHidden, bool $parentRestricted) use (&$node, $byParent, $media): array {
            $children = $byParent->get($category->id, collect());
            $hidden = $category->hidden_at !== null;
            $hiddenByParent = $parentHidden;
            $hasParent = $category->parent_id !== null;

            return [
                'id' => $category->id,
                'parent_id' => $category->parent_id,
                'name' => ['ar' => $this->nullIfEmpty($category->getTranslation('name', 'ar', false)), 'en' => $this->nullIfEmpty($category->getTranslation('name', 'en', false))],
                'image_url' => $media->url($category->image_path),
                'position' => $category->position,
                'is_hidden' => $hidden,
                'is_hidden_by_parent' => $hiddenByParent,
                'is_restricted' => $category->restricted,
                'is_restricted_by_parent' => $parentRestricted,
                'can_hold_ads' => $hasParent && $children->isEmpty() && ! $hidden && ! $hiddenByParent,
                'depth' => $depth,
                'children' => $children->map(fn (Category $child) => $node($child, $depth + 1, $hidden || $hiddenByParent, $category->restricted || $parentRestricted))->values()->all(),
            ];
        };

        return $byParent->get(0, collect())->map(fn (Category $category) => $node($category, 1, false, false))->values()->all();
    }
}
