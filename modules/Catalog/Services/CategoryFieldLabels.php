<?php

namespace Modules\Catalog\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Repositories\CategoryFieldRepository;
use Modules\Catalog\Repositories\CategoryRepository;

/**
 * The label rule (E2-03): no two visible fields share an Arabic label in one category's full form, which is its
 * ancestors, itself and its whole subtree. System fields are not compared. Callers hold the tree-level lock
 * (CategoryRepository::lockTree) so a field write and a move cannot both pass the check and then clash.
 */
class CategoryFieldLabels
{
    public function __construct(private CategoryRepository $categories, private CategoryFieldRepository $fields) {}

    /**
     * Refuses a visible field labelled $label in the category (422 catalog.label_taken). $ignoreFieldId is the field being changed.
     */
    public function assertFree(Category $category, string $label, ?int $ignoreFieldId = null): void
    {
        $scope = [...$this->ancestorIds($category), $category->id, ...$this->descendantIds($category->id)];
        $taken = $this->labelsIn($scope, $ignoreFieldId);

        if (in_array($label, $taken, true)) {
            throw new ApiException(ErrorCode::CatalogLabelTaken, ['labels' => [$label]]);
        }
    }

    /**
     * Refuses a move when a visible field of the moved subtree has the Arabic label of a visible field of the
     * new parent or any of its ancestors. The errors list every clashing label.
     *
     * @param  list<int>  $subtreeIds
     */
    public function assertMoveFree(array $subtreeIds, ?Category $target): void
    {
        if ($target === null) {
            return;
        }

        $clashes = array_values(array_unique(array_intersect(
            $this->labelsIn($subtreeIds),
            $this->labelsIn([...$this->ancestorIds($target), $target->id]),
        )));

        if ($clashes !== []) {
            throw new ApiException(ErrorCode::CatalogLabelTaken, ['labels' => $clashes]);
        }
    }

    /**
     * @param  list<int>  $categoryIds
     * @return list<string>
     */
    private function labelsIn(array $categoryIds, ?int $ignoreFieldId = null): array
    {
        return $this->fields->visibleInCategories($categoryIds)
            ->reject(fn ($field) => $field->id === $ignoreFieldId)
            ->map(fn ($field) => trim((string) $field->getTranslation('label', 'ar', false)))
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    private function ancestorIds(Category $category): array
    {
        $ids = [];
        $parentId = $category->parent_id;

        while ($parentId !== null && ! in_array($parentId, $ids, true) && ($parent = $this->categories->find($parentId)) !== null) {
            $ids[] = $parent->id;
            $parentId = $parent->parent_id;
        }

        return $ids;
    }

    /**
     * @return list<int>
     */
    private function descendantIds(int $categoryId): array
    {
        $all = [];
        $level = [$categoryId];

        while ($level !== []) {
            $level = array_values(array_diff($this->categories->childIds($level), $all, [$categoryId]));
            $all = [...$all, ...$level];
        }

        return $all;
    }
}
