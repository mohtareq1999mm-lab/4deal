<?php

namespace Tests\Feature\Search;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ads\Jobs\ReindexAds;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdFieldValue;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;
use Modules\Catalog\Services\CategoryTree;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use Tests\Support\UsesSearchEngine;
use Tests\TestCase;

/**
 * Epic 7, E7-03 filters on `GET /api/v1/ads`. Runs against the real Meilisearch.
 */
class FilterTest extends TestCase
{
    use RefreshDatabase, UsesSearchEngine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootSearchEngine();
        app(LocationTree::class)->forget();
        app(CategoryTree::class)->forget();
    }

    protected function tearDown(): void
    {
        $this->tearDownSearchEngine();

        parent::tearDown();
    }

    private function leaf(?Category $parent = null): Category
    {
        return Category::factory()->childOf($parent ?? Category::factory()->create())->create();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<int>
     */
    private function ids(array $query): array
    {
        $this->waitForSearch();

        $ids = $this->getJson('/api/v1/ads?'.http_build_query($query))->assertOk()->json('data.*.id') ?? [];
        sort($ids);

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function assertUnprocessable(array $query, string $errorKey): void
    {
        $this->waitForSearch();

        $this->getJson('/api/v1/ads?'.http_build_query($query))
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation.failed')
            ->assertJsonStructure(['errors' => [$errorKey]]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function adWith(Category $category, CategoryField $field, array $values = [], array $attributes = []): Ad
    {
        $ad = Ad::factory()->live()->create(['category_id' => $category->id, ...$attributes]);

        if ($values !== []) {
            AdFieldValue::query()->create(['ad_id' => $ad->id, 'category_field_id' => $field->id, ...$values]);
        }

        ReindexAds::dispatchSync(adIds: [$ad->id]);

        return $ad;
    }

    private function field(Category $category, string $type, bool $filterable = true): CategoryField
    {
        return CategoryField::factory()->ofType($type)->create(['category_id' => $category->id, 'is_filterable' => $filterable]);
    }

    public function test_t_c_e7_03_01_category_filter_includes_every_leaf_below_it(): void
    {
        $main = Category::factory()->create();
        $middle = $this->leaf($main);
        $leafA = Category::factory()->childOf($middle)->create();
        $leafB = $this->leaf($main);
        $elsewhere = $this->leaf();
        $inA = Ad::factory()->live()->create(['category_id' => $leafA->id]);
        $inB = Ad::factory()->live()->create(['category_id' => $leafB->id]);
        $other = Ad::factory()->live()->create(['category_id' => $elsewhere->id]);

        $this->assertSame([$inA->id, $inB->id], $this->ids(['category' => $main->id]));
        $this->assertSame([$inA->id], $this->ids(['category' => $middle->id]));
        $this->assertSame([$inB->id], $this->ids(['category' => $leafB->id]));
        $this->assertNotContains($other->id, $this->ids(['category' => $main->id]));
    }

    public function test_t_c_e7_03_02_governorate_filter_includes_its_areas(): void
    {
        $leaf = $this->leaf();
        $cairo = Location::factory()->create();
        $maadi = Location::factory()->areaOf($cairo)->create();
        $nasr = Location::factory()->areaOf($cairo)->create();
        $giza = Location::factory()->create();
        $dokki = Location::factory()->areaOf($giza)->create();
        $inMaadi = Ad::factory()->live()->create(['category_id' => $leaf->id, 'area_id' => $maadi->id]);
        $inNasr = Ad::factory()->live()->create(['category_id' => $leaf->id, 'area_id' => $nasr->id]);
        $inDokki = Ad::factory()->live()->create(['category_id' => $leaf->id, 'area_id' => $dokki->id]);

        $this->assertSame([$inMaadi->id, $inNasr->id], $this->ids(['area' => $cairo->id]));
        $this->assertSame([$inMaadi->id], $this->ids(['area' => $maadi->id]));
        $this->assertSame([$inDokki->id], $this->ids(['area' => $giza->id]));
        $this->assertSame([$inMaadi->id, $inNasr->id], $this->ids(['area' => $cairo->id, 'category' => $leaf->id]));
    }

    public function test_t_c_e7_03_03_number_and_date_fields_filter_by_range_with_arabic_digits(): void
    {
        $leaf = $this->leaf();
        $rooms = $this->field($leaf, 'number');
        $built = $this->field($leaf, 'date');
        $two = $this->adWith($leaf, $rooms, ['value_number' => 2]);
        $four = $this->adWith($leaf, $rooms, ['value_number' => 4.5]);
        $nine = $this->adWith($leaf, $rooms, ['value_number' => 9]);
        $old = $this->adWith($leaf, $built, ['value_date' => '2015-06-01']);
        $mid = $this->adWith($leaf, $built, ['value_date' => '2020-01-15']);
        $new = $this->adWith($leaf, $built, ['value_date' => '2024-12-31']);

        $this->assertSame([$four->id, $nine->id], $this->ids(['category' => $leaf->id, 'filters' => [$rooms->id => ['min' => '3']]]));
        $this->assertSame([$two->id, $four->id], $this->ids(['category' => $leaf->id, 'filters' => [$rooms->id => ['max' => '4.5']]]));
        $this->assertSame([$four->id], $this->ids(['category' => $leaf->id, 'filters' => [$rooms->id => ['min' => '٣', 'max' => '٦']]]));
        $this->assertSame([$four->id, $nine->id], $this->ids(['category' => $leaf->id, 'filters' => [$rooms->id => ['min' => '۳']]]));

        $this->assertSame([$mid->id, $new->id], $this->ids(['category' => $leaf->id, 'filters' => [$built->id => ['min' => '2020-01-15']]]));
        $this->assertSame([$old->id, $mid->id], $this->ids(['category' => $leaf->id, 'filters' => [$built->id => ['max' => '2020-01-15']]]));
        $this->assertSame([$mid->id], $this->ids(['category' => $leaf->id, 'filters' => [$built->id => ['min' => '2016-01-01', 'max' => '2024-01-01']]]));
    }

    public function test_t_c_e7_03_04_single_and_multi_choice_fields_filter_by_option(): void
    {
        $leaf = $this->leaf();
        $color = $this->field($leaf, 'single_choice');
        $red = CategoryFieldOption::factory()->create(['category_field_id' => $color->id]);
        $blue = CategoryFieldOption::factory()->create(['category_field_id' => $color->id]);
        $green = CategoryFieldOption::factory()->create(['category_field_id' => $color->id]);
        $extras = $this->field($leaf, 'multi_choice');
        $ac = CategoryFieldOption::factory()->create(['category_field_id' => $extras->id]);
        $gps = CategoryFieldOption::factory()->create(['category_field_id' => $extras->id]);
        $roof = CategoryFieldOption::factory()->create(['category_field_id' => $extras->id]);

        $redAd = $this->adWith($leaf, $color, ['option_id' => $red->id]);
        $blueAd = $this->adWith($leaf, $color, ['option_id' => $blue->id]);
        $greenAd = $this->adWith($leaf, $color, ['option_id' => $green->id]);
        $acGps = $this->adWith($leaf, $extras, ['option_id' => $ac->id]);
        AdFieldValue::query()->create(['ad_id' => $acGps->id, 'category_field_id' => $extras->id, 'option_id' => $gps->id]);
        ReindexAds::dispatchSync(adIds: [$acGps->id]);
        $roofOnly = $this->adWith($leaf, $extras, ['option_id' => $roof->id]);

        $this->assertSame([$redAd->id], $this->ids(['category' => $leaf->id, 'filters' => [$color->id => $red->id]]));
        $this->assertSame([$redAd->id, $blueAd->id], $this->ids(['category' => $leaf->id, 'filters' => [$color->id => [$red->id, $blue->id]]]));
        $this->assertSame([$acGps->id], $this->ids(['category' => $leaf->id, 'filters' => [$extras->id => [$ac->id]]]));
        $this->assertSame([$acGps->id], $this->ids(['category' => $leaf->id, 'filters' => [$extras->id => [$gps->id]]]));
        $this->assertSame([$acGps->id, $roofOnly->id], $this->ids(['category' => $leaf->id, 'filters' => [$extras->id => [$ac->id, $roof->id]]]));
        $this->assertNotContains($greenAd->id, $this->ids(['category' => $leaf->id, 'filters' => [$color->id => [$red->id, $blue->id]]]));
    }

    public function test_t_c_e7_03_05_yes_or_no_fields_filter_by_value(): void
    {
        $leaf = $this->leaf();
        $furnished = $this->field($leaf, 'boolean');
        $yes = $this->adWith($leaf, $furnished, ['value_boolean' => true]);
        $no = $this->adWith($leaf, $furnished, ['value_boolean' => false]);
        $none = $this->adWith($leaf, $furnished);

        $this->assertSame([$yes->id], $this->ids(['category' => $leaf->id, 'filters' => [$furnished->id => '1']]));
        $this->assertSame([$yes->id], $this->ids(['category' => $leaf->id, 'filters' => [$furnished->id => 'true']]));
        $this->assertSame([$no->id], $this->ids(['category' => $leaf->id, 'filters' => [$furnished->id => '0']]));
        $this->assertSame([$no->id], $this->ids(['category' => $leaf->id, 'filters' => [$furnished->id => 'false']]));
        $this->assertNotContains($none->id, $this->ids(['category' => $leaf->id, 'filters' => [$furnished->id => '0']]));
    }

    public function test_t_c_e7_03_06_filters_combine_with_each_other_and_the_keyword(): void
    {
        $leaf = $this->leaf();
        $cairo = Location::factory()->create();
        $maadi = Location::factory()->areaOf($cairo)->create();
        $giza = Location::factory()->areaOf(Location::factory()->create())->create();
        $rooms = $this->field($leaf, 'number');
        $furnished = $this->field($leaf, 'boolean');

        $match = $this->adWith($leaf, $rooms, ['value_number' => 3], ['title' => 'شقة مفروشة', 'area_id' => $maadi->id]);
        AdFieldValue::query()->create(['ad_id' => $match->id, 'category_field_id' => $furnished->id, 'value_boolean' => true]);
        $wrongKeyword = $this->adWith($leaf, $rooms, ['value_number' => 3], ['title' => 'فيلا', 'area_id' => $maadi->id]);
        AdFieldValue::query()->create(['ad_id' => $wrongKeyword->id, 'category_field_id' => $furnished->id, 'value_boolean' => true]);
        $wrongArea = $this->adWith($leaf, $rooms, ['value_number' => 3], ['title' => 'شقة بعيدة', 'area_id' => $giza->id]);
        AdFieldValue::query()->create(['ad_id' => $wrongArea->id, 'category_field_id' => $furnished->id, 'value_boolean' => true]);
        $wrongRooms = $this->adWith($leaf, $rooms, ['value_number' => 8], ['title' => 'شقة كبيرة', 'area_id' => $maadi->id]);
        AdFieldValue::query()->create(['ad_id' => $wrongRooms->id, 'category_field_id' => $furnished->id, 'value_boolean' => true]);
        $wrongFurnished = $this->adWith($leaf, $rooms, ['value_number' => 3], ['title' => 'شقة فاضية', 'area_id' => $maadi->id]);
        AdFieldValue::query()->create(['ad_id' => $wrongFurnished->id, 'category_field_id' => $furnished->id, 'value_boolean' => false]);
        ReindexAds::dispatchSync(adIds: [$match->id, $wrongKeyword->id, $wrongArea->id, $wrongRooms->id, $wrongFurnished->id]);

        $this->assertSame([$match->id], $this->ids([
            'q' => 'شقة',
            'category' => $leaf->id,
            'area' => $cairo->id,
            'filters' => [$rooms->id => ['min' => 2, 'max' => 5], $furnished->id => 1],
        ]));
        $this->assertSame([$match->id, $wrongKeyword->id], $this->ids([
            'category' => $leaf->id,
            'area' => $maadi->id,
            'filters' => [$rooms->id => ['max' => 5], $furnished->id => 'true'],
        ]));
    }

    public function test_t_c_e7_03_07_ad_without_a_value_does_not_match_including_ads_added_before_the_field_existed(): void
    {
        $leaf = $this->leaf();
        $before = Ad::factory()->live()->create(['category_id' => $leaf->id]);
        $rooms = $this->field($leaf, 'number');
        $furnished = $this->field($leaf, 'boolean');
        $color = $this->field($leaf, 'single_choice');
        $red = CategoryFieldOption::factory()->create(['category_field_id' => $color->id]);
        $built = $this->field($leaf, 'date');
        $withValue = $this->adWith($leaf, $rooms, ['value_number' => 0]);
        $emptyValue = $this->adWith($leaf, $rooms);

        $this->assertSame([$withValue->id], $this->ids(['category' => $leaf->id, 'filters' => [$rooms->id => ['min' => 0]]]));
        $this->assertSame([$withValue->id], $this->ids(['category' => $leaf->id, 'filters' => [$rooms->id => ['max' => 100]]]));
        $this->assertSame([], $this->ids(['category' => $leaf->id, 'filters' => [$furnished->id => 1]]));
        $this->assertSame([], $this->ids(['category' => $leaf->id, 'filters' => [$furnished->id => 0]]));
        $this->assertSame([], $this->ids(['category' => $leaf->id, 'filters' => [$color->id => $red->id]]));
        $this->assertSame([], $this->ids(['category' => $leaf->id, 'filters' => [$built->id => ['min' => '2000-01-01']]]));
        $this->assertNotContains($before->id, $this->ids(['category' => $leaf->id, 'filters' => [$rooms->id => ['min' => 0]]]));
        $this->assertContains($before->id, $this->ids(['category' => $leaf->id]));
        $this->assertContains($emptyValue->id, $this->ids(['category' => $leaf->id]));
    }

    public function test_t_c_e7_03_08_hidden_or_unfilterable_fields_and_hidden_category_or_area_answer_422(): void
    {
        $parent = Category::factory()->create();
        $leaf = $this->leaf($parent);
        $foreignLeaf = $this->leaf();
        $rooms = $this->field($leaf, 'number');
        $plain = $this->field($leaf, 'number', filterable: false);
        $text = $this->field($leaf, 'short_text');
        $hiddenField = CategoryField::factory()->ofType('number')->hidden()->create(['category_id' => $leaf->id, 'is_filterable' => true]);
        $foreign = $this->field($foreignLeaf, 'number');
        $inherited = $this->field($parent, 'number');
        $color = $this->field($leaf, 'single_choice');
        $visibleOption = CategoryFieldOption::factory()->create(['category_field_id' => $color->id]);
        $hiddenOption = CategoryFieldOption::factory()->create(['category_field_id' => $color->id, 'hidden_at' => now()]);
        $foreignOption = CategoryFieldOption::factory()->create(['category_field_id' => $foreign->id]);
        $hiddenCategory = Category::factory()->hidden()->create();
        $underHidden = $this->leaf($hiddenCategory);
        $hiddenArea = Location::factory()->hidden()->create();
        $underHiddenArea = Location::factory()->areaOf($hiddenArea)->create();
        $hiddenLeafArea = Location::factory()->areaOf(Location::factory()->create())->hidden()->create();
        $this->waitForSearch();

        // A filterable field of an ancestor counts for the leaf, and a visible option is accepted.
        $this->getJson('/api/v1/ads?'.http_build_query(['category' => $leaf->id, 'filters' => [$inherited->id => ['min' => 1], $color->id => $visibleOption->id]]))->assertOk();

        $this->assertUnprocessable(['category' => $leaf->id, 'filters' => [$plain->id => ['min' => 1]]], "filters.{$plain->id}");
        $this->assertUnprocessable(['category' => $leaf->id, 'filters' => [$text->id => 'abc']], "filters.{$text->id}");
        $this->assertUnprocessable(['category' => $leaf->id, 'filters' => [$hiddenField->id => ['min' => 1]]], "filters.{$hiddenField->id}");
        $this->assertUnprocessable(['category' => $leaf->id, 'filters' => [$foreign->id => ['min' => 1]]], "filters.{$foreign->id}");
        $this->assertUnprocessable(['category' => $leaf->id, 'filters' => [9999999 => ['min' => 1]]], 'filters.9999999');
        $this->assertUnprocessable(['category' => $leaf->id, 'filters' => [$color->id => $hiddenOption->id]], "filters.{$color->id}");
        $this->assertUnprocessable(['category' => $leaf->id, 'filters' => [$color->id => $foreignOption->id]], "filters.{$color->id}");
        $this->assertUnprocessable(['category' => $leaf->id, 'filters' => [$rooms->id => ['min' => 'abc']]], "filters.{$rooms->id}");
        $this->assertUnprocessable(['category' => $leaf->id, 'filters' => [$rooms->id => ['mid' => 3]]], "filters.{$rooms->id}");
        $this->assertUnprocessable(['filters' => [$rooms->id => ['min' => 1]]], 'category');
        $this->assertUnprocessable(['category' => $hiddenCategory->id], 'category');
        $this->assertUnprocessable(['category' => $underHidden->id], 'category');
        $this->assertUnprocessable(['category' => 9999999], 'category');
        $this->assertUnprocessable(['area' => $hiddenArea->id], 'area');
        $this->assertUnprocessable(['area' => $underHiddenArea->id], 'area');
        $this->assertUnprocessable(['area' => $hiddenLeafArea->id], 'area');
        $this->assertUnprocessable(['area' => 9999999], 'area');
    }
}
