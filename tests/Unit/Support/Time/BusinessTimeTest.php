<?php

namespace Tests\Unit\Support\Time;

use App\Support\Time\BusinessTime;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class BusinessTimeTest extends TestCase
{
    public function test_t_c_e1_08_02_business_timezone_comes_from_one_config_value(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('Africa/Cairo', config('app.business_timezone'));
        $this->assertSame('Africa/Cairo', (new BusinessTime)->now()->timezoneName);

        config(['app.business_timezone' => 'Asia/Tokyo']);
        $this->assertSame('Asia/Tokyo', (new BusinessTime)->now()->timezoneName);
    }

    public function test_cairo_hour_round_trips_to_utc(): void
    {
        $time = new BusinessTime;

        $this->assertSame('2026-12-25 12:00:00', $time->fromCairoHour('2026-12-25T14:00')->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $time->fromCairoHour('2026-12-25T14:00')->timezoneName);
        $this->assertSame('2026-12-25T14:00', $time->toCairoHour(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC')));
    }

    public function test_t_c_e1_08_04_end_of_cairo_day_near_midnight(): void
    {
        $time = new BusinessTime;

        // 22:30 UTC on 10 Jan is 00:30 on 11 Jan in Cairo (+02:00).
        $at = CarbonImmutable::parse('2027-01-10 22:30:00', 'UTC');

        $this->assertSame('2027-01-11 21:59:59', $time->endOfDay($at)->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-10 22:00:00', $time->startOfDay($at)->utc()->format('Y-m-d H:i:s'));

        // 21:59:59 UTC is still 23:59:59 Cairo on the 10th.
        $before = CarbonImmutable::parse('2027-01-10 21:59:59', 'UTC');
        $this->assertSame('2027-01-10 21:59:59', $time->endOfDay($before)->utc()->format('Y-m-d H:i:s'));
    }

    public function test_t_c_e1_08_04_cairo_dates_convert_to_utc_range(): void
    {
        [$from, $to] = (new BusinessTime)->fromCairoDate('2027-01-11');

        $this->assertSame('2027-01-10 22:00:00', $from->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-11 21:59:59', $to->utc()->format('Y-m-d H:i:s'));
    }

    public function test_optional_cairo_date_filters_become_a_utc_range(): void
    {
        $time = new BusinessTime;

        $this->assertSame(['2027-01-10 22:00:00', '2027-01-12 21:59:59'], $time->utcRangeOfCairoDates('2027-01-11', '2027-01-12'));
        $this->assertSame([null, '2027-01-12 21:59:59'], $time->utcRangeOfCairoDates(null, '2027-01-12'));
        $this->assertSame(['2027-01-10 22:00:00', null], $time->utcRangeOfCairoDates('2027-01-11', null));
        $this->assertSame([null, null], $time->utcRangeOfCairoDates(null, null));
    }

    public function test_t_c_e1_08_07_cycle_from_31st_clamps_to_month_end(): void
    {
        $time = new BusinessTime;
        $activated = CarbonImmutable::parse('2026-01-31 10:00:00', 'Africa/Cairo');

        $this->assertSame('2026-02-28', $time->monthlyCycle($activated, 1)->format('Y-m-d'));
        $this->assertSame('2026-03-31', $time->monthlyCycle($activated, 2)->format('Y-m-d'));
        $this->assertSame('2026-04-30', $time->monthlyCycle($activated, 3)->format('Y-m-d'));
        $this->assertSame('2026-05-31', $time->monthlyCycle($activated, 4)->format('Y-m-d'));

        $leap = CarbonImmutable::parse('2028-01-31 10:00:00', 'Africa/Cairo');
        $this->assertSame('2028-02-29', $time->monthlyCycle($leap, 1)->format('Y-m-d'));
    }

    public function test_t_c_e1_08_08_clock_change_day(): void
    {
        $time = new BusinessTime;

        // Egypt clock springs forward on 24 Apr 2026 (+02:00 to +03:00), back on 29 Oct 2026.
        $spring = $time->endOfDay(CarbonImmutable::parse('2026-04-24 12:00:00', 'UTC'));
        $this->assertSame('2026-04-24 20:59:59', $spring->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('+03:00', $spring->format('P'));

        $beforeSpring = $time->endOfDay(CarbonImmutable::parse('2026-04-23 12:00:00', 'UTC'));
        $this->assertSame('2026-04-23 21:59:59', $beforeSpring->utc()->format('Y-m-d H:i:s'));

        $fall = $time->endOfDay(CarbonImmutable::parse('2026-10-29 12:00:00', 'UTC'));
        $this->assertSame('2026-10-29 21:59:59', $fall->utc()->format('Y-m-d H:i:s'));

        // The spring day is 23 hours long.
        [$from, $to] = $time->fromCairoDate('2026-04-24');
        $this->assertSame(23, (int) round($from->diffInHours($to->addSecond(), true)));
    }
}
