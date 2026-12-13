<?php

namespace Modules\Catalog\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An Admin moved a category with its subtree, dispatched once after the move committed.
 * Epic 7 listens and reindexes the ads of those categories, because the search index stores ancestor ids.
 */
class CategorySubtreeMoved
{
    use Dispatchable;

    /**
     * @param  list<int>  $subtreeIds  The moved category and every category below it.
     */
    public function __construct(
        public int $categoryId,
        public ?int $oldParentId,
        public ?int $newParentId,
        public array $subtreeIds,
    ) {}
}
