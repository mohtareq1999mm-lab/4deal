<?php

namespace Tests\Unit\Ads;

use App\Support\Api\ApiException;
use Modules\Ads\Enums\AdStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * D23: every allowed move of an ad's status is listed in AdStatus; every other move is refused.
 */
class AdStatusTest extends TestCase
{
    /** @var array<string, list<string>> */
    private const ALLOWED = [
        'pending' => ['live', 'rejected'],
        'live' => ['paused', 'expired', 'suspended'],
        'paused' => ['live', 'expired', 'suspended'],
        'rejected' => ['pending'],
        'expired' => ['live'],
        'suspended' => ['live', 'paused', 'expired'],
    ];

    /**
     * @return array<string, array{AdStatus, AdStatus, bool}>
     */
    public static function everyMove(): array
    {
        $moves = [];

        foreach (AdStatus::cases() as $from) {
            foreach (AdStatus::cases() as $to) {
                $moves["{$from->value} to {$to->value}"] = [$from, $to, in_array($to->value, self::ALLOWED[$from->value], true)];
            }
        }

        return $moves;
    }

    #[DataProvider('everyMove')]
    public function test_every_move_is_allowed_or_refused(AdStatus $from, AdStatus $to, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canMoveTo($to));

        if ($allowed) {
            $from->assertCanMoveTo($to);

            return;
        }

        try {
            $from->assertCanMoveTo($to);
            $this->fail('A refused move must throw.');
        } catch (ApiException $exception) {
            $this->assertSame('ads.invalid_state', $exception->errorCode->value);
        }
    }

    public function test_the_table_covers_every_status_and_there_are_36_moves(): void
    {
        $this->assertCount(6, AdStatus::cases());
        $this->assertCount(36, self::everyMove());
        $this->assertCount(13, array_filter(self::everyMove(), fn (array $move): bool => $move[2]));
    }
}
