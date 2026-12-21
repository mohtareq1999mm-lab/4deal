<?php

namespace Modules\Audit\Support;

/**
 * The old and new values of only the fields that changed, for an "updated" audit entry. Loose comparison by default, so
 * JSON objects whose keys came back reordered (MySQL) do not count as changed; `strict` for plain string fields, where
 * `'010'` and `'10'` differ.
 */
final class ChangedFields
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after  the same keys as `$before`
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} the old and the new values of the changed fields
     */
    public static function between(array $before, array $after, bool $strict = false): array
    {
        $changed = array_filter($after, fn (mixed $value, string $field): bool => $strict ? $value !== $before[$field] : $value != $before[$field], ARRAY_FILTER_USE_BOTH);

        return [array_intersect_key($before, $changed), $changed];
    }
}
