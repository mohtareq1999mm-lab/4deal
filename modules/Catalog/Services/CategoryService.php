<?php

namespace Modules\Catalog\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Catalog\Contracts\CategoryLiveAds;
use Modules\Catalog\Contracts\CategoryUsage;
use Modules\Catalog\Events\CategorySubtreeMoved;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Repositories\CategoryFieldRepository;
use Modules\Catalog\Repositories\CategoryRepository;
use Modules\Catalog\Repositories\FieldTypeRepository;
use Modules\Settings\Services\HomePageService;
use Throwable;

/**
 * The Admin side of the category tree. Checks that depend on the tree (depth, ads) run inside the write's
 * transaction with the parent row locked. Every write is audited in its transaction, then the cached tree
 * is cleared once the transaction has committed.
 */
class CategoryService
{
    private const IMAGE_EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private const GALLERY_LABEL = ['ar' => 'الصور', 'en' => 'Images'];

    public function __construct(
        private CategoryRepository $categories,
        private CategoryTree $tree,
        private CategoryUsage $usage,
        private AuditLogger $audit,
        private CategoryFieldLabels $labels,
        private CategoryFieldRepository $fields,
        private FieldTypeRepository $fieldTypes,
        private CategoryLiveAds $liveAds,
        private HomePageService $homePage,
    ) {}

    /**
     * The whole tree, hidden categories included.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(): array
    {
        return $this->tree->all();
    }

    /**
     * One visible category by id.
     *
     * @return array<string, mixed>
     *
     * @throws ApiException
     */
    public function visibleCategory(int $categoryId, string $language): array
    {
        return $this->tree->visibleNode($categoryId, $language) ?? throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function visibleTree(string $language): array
    {
        return $this->tree->visible($language);
    }

    /**
     * @param  array<string, string|null>  $name  Language code to text; Arabic is required.
     */
    public function create(Admin $actor, array $name, ?int $parentId, UploadedFile $image, bool $restricted = false): Category
    {
        $name = $this->cleanName($name);
        $path = null;

        try {
            $path = $this->storeImage($image);
            $category = DB::transaction(function () use ($actor, $name, $parentId, $path, $restricted): Category {
                if ($parentId !== null) {
                    $this->categories->lockTree();
                    $this->assertParentAcceptsChild($this->categories->findForUpdate($parentId));
                }

                $category = $this->categories->create([
                    'parent_id' => $parentId,
                    'name' => $name,
                    'image_path' => $path,
                    'position' => $this->categories->nextPosition($parentId),
                    'restricted' => $restricted,
                ]);
                $this->audit->log('category.created', $category, new: ['name' => $name, 'parent_category' => $parentId, 'image' => $path, 'restricted' => $restricted], actor: $actor);

                if ($parentId === null) {
                    $this->ensureGalleryField($actor, $category);
                }

                return $category;
            });
        } catch (Throwable $e) {
            $this->deleteImage($path);

            throw $e;
        }

        $this->forgetCaches();

        return $category;
    }

    /**
     * @param  array<string, string|null>  $name
     * @param  bool|null  $restricted  Null keeps the current flag.
     */
    public function rename(Admin $actor, Category $category, array $name, ?bool $restricted = null): Category
    {
        $name = $this->cleanName($name);

        DB::transaction(function () use ($actor, &$category, $name, $restricted): void {
            $category = $this->categories->findForUpdate($category->id) ?? $category;
            $old = ['name' => $category->getTranslations('name'), 'restricted' => $category->restricted];
            $new = ['name' => $name, 'restricted' => $restricted ?? $category->restricted];
            $this->categories->update($category, $new);
            $this->audit->log('category.updated', $category, $old, $new, actor: $actor);
        });

        $this->forgetCaches();

        return $category;
    }

    /**
     * Stores the new image, then deletes the old file once the change has committed.
     */
    public function replaceImage(Admin $actor, Category $category, UploadedFile $image): Category
    {
        $oldPath = null;
        $newPath = null;

        try {
            DB::transaction(function () use ($actor, &$category, $image, &$oldPath, &$newPath): void {
                $category = $this->categories->findForUpdate($category->id) ?? $category;
                $oldPath = $category->image_path;
                $newPath = $this->storeImage($image);
                $this->categories->update($category, ['image_path' => $newPath]);
                $this->audit->log('category.image_replaced', $category, ['image' => $oldPath], ['image' => $newPath], actor: $actor);
            });
        } catch (Throwable $e) {
            $this->deleteImage($newPath);

            throw $e;
        }

        $this->forgetCaches();

        try {
            $this->deleteImage($oldPath);
        } catch (Throwable $e) {
            report($e);
        }

        return $category;
    }

    /**
     * @param  list<int>  $ids  Exactly the current siblings under the parent, in the new order.
     */
    public function reorder(Admin $actor, ?int $parentId, array $ids): void
    {
        DB::transaction(function () use ($actor, $parentId, $ids): void {
            $parent = $parentId === null ? null : $this->categories->findForUpdate($parentId);
            $current = $this->categories->siblingIds($parentId);
            $sortedCurrent = $current;
            $sortedIds = $ids;
            sort($sortedCurrent);
            sort($sortedIds);

            if ($sortedCurrent !== $sortedIds) {
                throw new ApiException(ErrorCode::ValidationFailed, ['ids' => [ErrorCode::ValidationFailed->message()]]);
            }

            $this->categories->setPositions($ids);
            $this->audit->log('category.reordered', $parent, ['order' => $current], ['order' => $ids], actor: $actor);
        });

        $this->forgetCaches();
    }

    /**
     * Moves the category with its whole subtree; only its own parent_id and position are written, so every link inside
     * the subtree stays as it was and the moved category lands last under its new parent. All moves wait on one
     * tree-level lock first (so two moves cannot form a cycle), then the moved row and the target are locked in id order.
     * A move to the current parent changes nothing. The cache is cleared and the event is dispatched once, after commit.
     */
    public function move(Admin $actor, Category $category, ?int $parentId): Category
    {
        $moved = DB::transaction(function () use ($actor, &$category, $parentId): ?array {
            $this->categories->lockTree();
            $ids = array_unique(array_filter([$category->id, $parentId]));
            sort($ids);
            $locked = [];

            foreach ($ids as $id) {
                $locked[$id] = $this->categories->findForUpdate($id);
            }

            $category = $locked[$category->id] ?? $category;
            $target = $parentId === null ? null : ($locked[$parentId] ?? null);

            if ($parentId !== null && $target === null) {
                throw new ApiException(ErrorCode::ValidationFailed, ['parent_id' => [ErrorCode::ValidationFailed->message()]]);
            }

            if ($category->parent_id === $parentId) {
                return null;
            }

            [$subtreeIds, $height] = $this->subtreeOf($category);

            if ($parentId !== null && in_array($parentId, $subtreeIds, true)) {
                throw new ApiException(ErrorCode::CatalogInvalidParent);
            }

            if ($this->usage->hasAds($target ?? $category)) {
                throw new ApiException(ErrorCode::CatalogCategoryHasAds);
            }

            $maxDepth = config('catalog.max_depth');

            if ($maxDepth !== null && ($target === null ? 0 : $this->depthOf($target)) + 1 + $height > (int) $maxDepth) {
                throw new ApiException(ErrorCode::CatalogMaxDepthExceeded);
            }

            $this->labels->assertMoveFree($subtreeIds, $target);

            $oldParentId = $category->parent_id;
            $this->categories->update($category, ['parent_id' => $parentId, 'position' => $this->categories->nextPosition($parentId)]);
            $this->audit->log('category.moved', $category, ['parent_category' => $oldParentId], ['parent_category' => $parentId, 'subtree' => $subtreeIds], actor: $actor);

            if ($parentId === null) {
                $this->ensureGalleryField($actor, $category);
            }

            return [$oldParentId, $subtreeIds];
        });

        if ($moved === null) {
            return $category;
        }

        [$oldParentId, $subtreeIds] = $moved;
        $this->forgetCaches();
        CategorySubtreeMoved::dispatch($category->id, $oldParentId, $parentId, $subtreeIds);

        return $category;
    }

    /**
     * @param  bool  $confirm  Hide even when live ads sit under the category (Epic 7 D17).
     *
     * @throws ApiException 409 catalog.hide_has_live_ads with meta.live_ads_count.
     */
    public function hide(Admin $actor, Category $category, bool $confirm = false): Category
    {
        return $this->setHidden($actor, $category, true, $confirm);
    }

    public function show(Admin $actor, Category $category): Category
    {
        return $this->setHidden($actor, $category, false);
    }

    /**
     * Refused while the category has children or holds ads. The image file goes after commit; a failed delete is reported, not raised.
     */
    public function remove(Admin $actor, Category $category): void
    {
        $path = null;

        DB::transaction(function () use ($actor, &$category, &$path): void {
            $category = $this->categories->findForUpdate($category->id) ?? $category;

            if ($this->categories->hasChildren($category)) {
                throw new ApiException(ErrorCode::CatalogCategoryHasChildren);
            }

            if ($this->usage->hasAds($category)) {
                throw new ApiException(ErrorCode::CatalogCategoryHasAds);
            }

            $path = $category->image_path;
            $this->audit->log('category.removed', $category, ['name' => $category->getTranslations('name'), 'parent_category' => $category->parent_id, 'image' => $path], actor: $actor);
            $this->categories->delete($category);
        });

        $this->forgetCaches();

        try {
            $this->deleteImage($path);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * A main category carries its system Images field (D23): the gallery configuration, with empty limits so the
     * settings apply. A category that became main again keeps and reuses the field it already had.
     * Returns true when a field was created. No actor means a system job.
     */
    public function ensureGalleryField(?Admin $actor, Category $category): bool
    {
        if ($this->fields->forCategory($category->id)->contains(fn ($field) => $field->is_system && $field->fieldType->key === 'images')) {
            return false;
        }

        $field = $this->fields->create([
            'category_id' => $category->id,
            'field_type_id' => $this->fieldTypes->idForKey('images'),
            'label' => self::GALLERY_LABEL,
            'is_required' => false,
            'is_system' => true,
            'position' => $this->fields->nextPosition($category->id),
        ]);
        $this->audit->log('category_field.created', $field, new: [
            'category' => $category->id, 'type' => 'images', 'label' => self::GALLERY_LABEL, 'is_required' => false, 'order' => $field->position,
        ], actor: $actor);

        return true;
    }

    /**
     * Writes only the category's own hidden_at; the children are hidden by computation and ads are never touched.
     */
    private function setHidden(Admin $actor, Category $category, bool $hidden, bool $confirm = false): Category
    {
        DB::transaction(function () use ($actor, &$category, $hidden, $confirm): void {
            $category = $this->categories->findForUpdate($category->id) ?? $category;

            if (($category->hidden_at !== null) === $hidden) {
                return;
            }

            $liveAds = $hidden && ! $confirm ? $this->liveAds->countLiveAds($this->subtreeOf($category)[0]) : 0;

            if ($liveAds > 0) {
                throw new ApiException(ErrorCode::CatalogHideHasLiveAds, meta: ['live_ads_count' => $liveAds]);
            }

            $this->categories->update($category, ['hidden_at' => $hidden ? now() : null]);
            $this->audit->log($hidden ? 'category.hidden' : 'category.shown', $category, actor: $actor);
        });

        $this->forgetCaches();

        return $category;
    }

    /**
     * The home page shows main categories by name and visibility (Epic 8 D22), so its cache goes with the tree cache.
     */
    private function forgetCaches(): void
    {
        $this->tree->forget();
        $this->homePage->forget();
    }

    private function assertParentAcceptsChild(?Category $parent): void
    {
        if ($parent === null) {
            throw new ApiException(ErrorCode::ValidationFailed, ['parent_id' => [ErrorCode::ValidationFailed->message()]]);
        }

        if ($this->usage->hasAds($parent)) {
            throw new ApiException(ErrorCode::CatalogCategoryHasAds);
        }

        $maxDepth = config('catalog.max_depth');

        if ($maxDepth !== null && $this->depthOf($parent) + 1 > (int) $maxDepth) {
            throw new ApiException(ErrorCode::CatalogMaxDepthExceeded);
        }
    }

    /**
     * The category's id plus every id below it, and the subtree height (0 for a leaf). Walks level by level; an id seen
     * twice (cycle in bad data) is not followed again.
     *
     * @return array{0: list<int>, 1: int}
     */
    private function subtreeOf(Category $category): array
    {
        $ids = [$category->id];
        $level = [$category->id];
        $height = -1;

        while ($level !== []) {
            $height++;
            $level = array_values(array_diff($this->categories->childIds($level), $ids));
            $ids = [...$ids, ...$level];
        }

        return [$ids, $height];
    }

    /**
     * Level of the category in the tree: a main category is level 1.
     */
    private function depthOf(Category $category): int
    {
        $depth = 1;
        $seen = [$category->id];

        while ($category->parent_id !== null && ! in_array($category->parent_id, $seen, true) && ($category = $this->categories->find($category->parent_id)) !== null) {
            $seen[] = $category->id;
            $depth++;
        }

        return $depth;
    }

    /**
     * Stores the image under categories/ named by its content type, not by what the client called it.
     */
    private function storeImage(UploadedFile $image): string
    {
        $extension = self::IMAGE_EXTENSIONS[(string) $image->getMimeType()] ?? null;

        if ($extension === null) {
            throw new ApiException(ErrorCode::ValidationFailed, ['image' => [ErrorCode::ValidationFailed->message()]]);
        }

        $path = Storage::disk('media')->putFileAs('categories', $image, Str::uuid().'.'.$extension);

        if ($path === false) {
            throw new ApiException(ErrorCode::ServerError);
        }

        return $path;
    }

    private function deleteImage(?string $path): void
    {
        if ($path !== null) {
            Storage::disk('media')->delete($path);
        }
    }

    /**
     * Drops an empty English name so it falls back to Arabic.
     *
     * @param  array<string, string|null>  $name
     * @return array<string, string>
     */
    private function cleanName(array $name): array
    {
        return array_filter(Arr::only($name, ['ar', 'en']), fn (?string $text): bool => $text !== null && $text !== '');
    }
}
