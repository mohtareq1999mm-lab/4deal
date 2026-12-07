<?php

namespace Modules\Catalog\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Repositories\CategoryRepository;
use Modules\Catalog\Services\CategoryService;
use Modules\Catalog\Services\CategoryTree;

#[Signature('catalog:ensure-gallery-fields')]
#[Description('Give every main category without one its system Images field (the ad gallery). Safe to repeat.')]
class EnsureGalleryFieldsCommand extends Command
{
    public function handle(CategoryRepository $categories, CategoryService $service, CategoryTree $tree): int
    {
        $created = 0;

        foreach ($categories->all()->whereNull('parent_id') as $category) {
            $created += (int) DB::transaction(fn (): bool => $service->ensureGalleryField(null, $category));
        }

        $tree->forget();
        $this->info("$created system Images fields created.");

        return self::SUCCESS;
    }
}
