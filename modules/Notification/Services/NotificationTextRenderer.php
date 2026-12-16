<?php

namespace Modules\Notification\Services;

use Illuminate\Support\Arr;

/**
 * Builds the app text of a stored notification in the reader's locale, so a language change applies to old rows.
 * A row with an `event` and `params` is rendered from `notifications.<event>` (`.<type>` when the params hold a type);
 * any other row keeps the `message` it was stored with.
 */
class NotificationTextRenderer
{
    /**
     * @param  array<string, mixed>  $data  The notification `data` column.
     */
    public function render(array $data, string $locale): ?string
    {
        if (! isset($data['event'], $data['params'])) {
            return $data['message'] ?? null;
        }

        $params = $data['params'];
        $key = 'notifications.'.$data['event'].(isset($params['type']) ? '.'.$params['type'] : '');
        $replace = array_map(fn (mixed $value): mixed => is_array($value) ? ($value[$locale] ?? $value['ar'] ?? Arr::first($value, default: '')) : $value, $params);

        if (isset($params['mode'])) {
            $replace['mode'] = __('mail.ad_suspended.mode_'.$params['mode'], [], $locale);
        }

        $text = __($key, $replace, $locale);

        return empty($params['final']) ? $text : $text.' '.__('mail.revision_rejected.suspension_final', [], $locale);
    }
}
