<?php

namespace Tests\Integration\Reviews;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Services\ReviewModerationService;
use Modules\Reviews\Services\ReviewService;
use Tests\Support\UsesSearchEngine;
use Tests\TestCase;

/**
 * TC-E9-03-06: a decision or an edit sends the new numbers to the search index (D9). Runs against the real Meilisearch.
 */
class ReviewReindexTest extends TestCase
{
    use RefreshDatabase, UsesSearchEngine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootSearchEngine();
    }

    protected function tearDown(): void
    {
        $this->tearDownSearchEngine();

        parent::tearDown();
    }

    public function test_t_c_e9_03_06_approval_reindexes_the_ad(): void
    {
        $ad = Ad::factory()->live()->create();
        $this->assertSame(0, $this->indexedDocument($ad->id)['good_review_count']);
        $review = Review::factory()->create(['ad_id' => $ad->id, 'ad_stars' => 5]);
        $other = Review::factory()->create(['ad_id' => $ad->id, 'ad_stars' => 3]);

        app(ReviewModerationService::class)->bulkApprove(Admin::factory()->create(), [$review->id, $other->id]);

        $document = $this->indexedDocument($ad->id);
        $this->assertSame(1, $document['good_review_count']);
        $this->assertEquals(4.0, $document['rating_average']);

        app(ReviewService::class)->update($review->user_id, $ad->id, ['ad_stars' => 5]);

        $document = $this->indexedDocument($ad->id);
        $this->assertSame(0, $document['good_review_count']);
        $this->assertEquals(3.0, $document['rating_average']);
    }
}
