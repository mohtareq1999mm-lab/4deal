<?php

namespace App\Support\Time;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Business-time questions in the one configured business time zone (Africa/Cairo).
 * Storage stays UTC; convert with ->utc() before saving or querying.
 */
class BusinessTime
{
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone());
    }

    /**
     * The same instant on the business clock, for showing it to people.
     */
    public function local(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone($this->timezone());
    }

    public function startOfDay(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone($this->timezone())->startOfDay();
    }

    public function endOfDay(CarbonInterface $at): CarbonImmutable
    {
        // One second before next midnight: on a fall-back day 23:59:59 happens twice, we want the last.
        $nextMidnight = $this->startOfDay($at)->addDay()->startOfDay();

        return $nextMidnight->utc()->subSecond()->setTimezone($this->timezone());
    }

    /**
     * Turn a Cairo calendar date (Y-m-d) into its first and last second, for UTC range filters.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function fromCairoDate(string $date): array
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $this->timezone());

        return [$this->startOfDay($day), $this->endOfDay($day)];
    }

    /**
     * The date $cycles months after activation. Always counted from the original day,
     * never chained; a missing day falls back to the last day of that month.
     */
    public function monthlyCycle(CarbonInterface $activatedAt, int $cycles): CarbonImmutable
    {
        return CarbonImmutable::instance($activatedAt)
            ->setTimezone($this->timezone())
            ->addMonthsNoOverflow($cycles);
    }

    /**
     * @return non-empty-string
     */
    private function timezone(): string
    {
        return config('app.business_timezone');
    }
}
