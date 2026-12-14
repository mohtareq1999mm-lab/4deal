<?php

namespace Tests\Integration\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Support\AdCategoryUsage;
use Modules\Catalog\Contracts\CategoryUsage;
use Modules\Catalog\Models\Category;
use Tests\TestCase;

class AdCategoryUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_usage_resolves_to_the_ads_class(): void
    {
        $this->assertInstanceOf(AdCategoryUsage::class, app(CategoryUsage::class));
    }

    public function test_t_c_e3_07_07_category_usage_counts_every_non_deleted_ad(): void
    {
        $usage = app(CategoryUsage::class);

        foreach (AdStatus::cases() as $status) {
            $category = Category::factory()->create();
            $this->assertFalse($usage->hasAds($category), "{$status->value}: before");

            $ad = Ad::factory()->{$status->value}()->create(['category_id' => $category->id]);
            $this->assertTrue($usage->hasAds($category), "{$status->value}: counts");

            $ad->delete();
            $this->assertFalse($usage->hasAds($category), "{$status->value}: a soft-deleted ad does not count");
        }
    }

    public function test_an_ad_in_another_category_does_not_count(): void
    {
        Ad::factory()->live()->create();

        $this->assertFalse(app(CategoryUsage::class)->hasAds(Category::factory()->create()));
    }
}
