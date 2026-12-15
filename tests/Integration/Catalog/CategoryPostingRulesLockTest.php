<?php

namespace Tests\Integration\Catalog;

use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryPostingRules;
use Tests\TestCase;

/**
 * The posting rules take a category id and lock the row themselves (architecture finding 3), so no caller can forget the lock.
 */
class CategoryPostingRulesLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_checks_lock_the_category_row_and_return_it(): void
    {
        $leaf = Category::factory()->childOf(Category::factory()->create())->create();
        $rules = app(CategoryPostingRules::class);

        foreach (['assertCanReceiveNewAd', 'assertCanKeepAd'] as $check) {
            DB::enableQueryLog();
            DB::flushQueryLog();

            DB::transaction(fn () => $this->assertSame($leaf->id, $rules->$check($leaf->id)->id));

            $locked = collect(DB::getQueryLog())->contains(fn (array $query): bool => str_contains(strtolower($query['query']), 'for update') && str_contains($query['query'], 'categories'));
            $this->assertTrue($locked, "$check must lock the category row.");
        }
    }

    public function test_unknown_category_is_a_validation_error_and_a_non_leaf_is_not_postable(): void
    {
        $main = Category::factory()->create();
        Category::factory()->childOf($main)->create();
        $rules = app(CategoryPostingRules::class);

        try {
            $rules->assertCanReceiveNewAd(999999);
            $this->fail('Unknown id must be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('category_id', $e->errors());
        }

        $this->expectException(ApiException::class);
        $rules->assertCanKeepAd($main->id);
    }
}
