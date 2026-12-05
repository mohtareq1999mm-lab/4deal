<?php

namespace Tests\Integration\Support;

use App\Support\Time\BusinessTime;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * E1-08 criterion 5 with a small stand-in model and job; the real expiring items arrive in later epics.
 * Not wrapped in a test transaction because the stand-in table is created by DDL.
 */
class ScheduledExpiryTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('probe_items', function ($table): void {
            $table->id();
            $table->timestamp('expires_at');
            $table->timestamp('expired_at')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('probe_items');
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function itemDueOn(string $cairoDate): ProbeItem
    {
        return ProbeItem::create(['expires_at' => app(BusinessTime::class)->endOfDay(Carbon::parse($cairoDate, 'Africa/Cairo'))->utc()]);
    }

    public function test_t_c_e1_08_05_job_run_twice_changes_nothing(): void
    {
        $item = $this->itemDueOn('2026-06-01');
        Carbon::setTestNow(Carbon::parse('2026-06-02 00:05:00', 'Africa/Cairo'));

        ExpireProbeItemsJob::dispatchSync();
        $first = $item->fresh()->expired_at;
        Carbon::setTestNow(now()->addMinute());
        ExpireProbeItemsJob::dispatchSync();

        $this->assertNotNull($first);
        $this->assertEquals($first, $item->fresh()->expired_at);
        $this->assertSame(1, ProbeItem::whereNotNull('expired_at')->count());
    }

    public function test_t_c_e1_08_06_expired_item_hidden_when_job_is_late(): void
    {
        $item = $this->itemDueOn('2026-06-01');

        Carbon::setTestNow(Carbon::parse('2026-06-01 23:59:00', 'Africa/Cairo'));
        $this->assertTrue(ProbeItem::visible()->whereKey($item->id)->exists());

        // The job has not run yet, but the item is already past 23:59:59 Cairo time.
        Carbon::setTestNow(Carbon::parse('2026-06-02 00:00:01', 'Africa/Cairo'));
        $this->assertNull($item->fresh()->expired_at);
        $this->assertFalse(ProbeItem::visible()->whereKey($item->id)->exists());
    }
}

class ProbeItem extends Model
{
    protected $table = 'probe_items';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'expired_at' => 'datetime'];
    }

    /**
     * @param  Builder<ProbeItem>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('expires_at', '>=', now());
    }
}

class ExpireProbeItemsJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(): void
    {
        ProbeItem::whereNull('expired_at')->where('expires_at', '<', now())->update(['expired_at' => now()]);
    }
}
