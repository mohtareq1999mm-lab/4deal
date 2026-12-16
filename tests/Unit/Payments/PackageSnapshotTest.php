<?php

namespace Tests\Unit\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Payments\Services\PaymentRequestService;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;
use Tests\TestCase;

class PackageSnapshotTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e5_04_10_snapshot_keys_equal_the_copied_columns(): void
    {
        $snapshot = app(PaymentRequestService::class)->snapshotOf(Package::factory()->create());

        $this->assertEqualsCanonicalizing(Subscription::COPIED_FIELDS, array_keys($snapshot));
        $this->assertTrue(Schema::hasColumns('subscriptions', Subscription::COPIED_FIELDS));
    }
}
