<?php

namespace Modules\Locations\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;

/**
 * Rules other modules use when they store a location: an account's area (Identity) and an ad's location (Epic 3).
 */
class LocationRules
{
    public function __construct(private LocationTree $tree) {}

    /**
     * Only a visible area counts: not a governorate, not hidden, and not under a hidden governorate.
     */
    public function assertArea(int $locationId): void
    {
        foreach ($this->tree->visible('ar') as $governorate) {
            foreach ($governorate['areas'] as $area) {
                if ($area['id'] === $locationId) {
                    return;
                }
            }
        }

        throw new ApiException(ErrorCode::LocationsMustBeArea, ['area_id' => [ErrorCode::LocationsMustBeArea->message()]]);
    }

    /**
     * The area with its governorate in the language (Arabic when missing), hidden ones included; null when there is no such area.
     *
     * @return array{id: int, name: string, governorate: array{id: int, name: string}}|null
     */
    public function describeArea(?int $areaId, string $language): ?array
    {
        if ($areaId === null) {
            return null;
        }

        $name = fn (array $names): string => (string) (($names[$language] ?? null) ?: $names['ar']);

        foreach ($this->tree->all() as $governorate) {
            foreach ($governorate['areas'] as $area) {
                if ($area['id'] === $areaId) {
                    return [
                        'id' => $area['id'],
                        'name' => $name($area['name']),
                        'governorate' => ['id' => $governorate['id'], 'name' => $name($governorate['name'])],
                    ];
                }
            }
        }

        return null;
    }
}
