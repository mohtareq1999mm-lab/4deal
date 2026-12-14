<?php

namespace Modules\Settings;

/**
 * Release 1 settings (E1-06) and the free ad allowance (Epic 3). The packages epic adds per-package limits on top.
 */
class SettingsRegistry
{
    /**
     * @return array<string, SettingDefinition>
     */
    public static function all(): array
    {
        $update = 'settings.update';

        $definitions = [
            new SettingDefinition('top_of_category_hours', 'int', 24, $update, 'placements that start after the change', 1, 720, true),
            new SettingDefinition('free_ad_slots', 'int', 2, $update, 'next time an ad is submitted; existing ads keep their slots', 0, 100, true),
            new SettingDefinition('free_ad_duration_days', 'int', 10, $update, 'ads published or renewed after the change', 1, 365, true),
            new SettingDefinition('free_allowance_renews_monthly', 'bool', true, $update, 'immediately', null, null, true),
            new SettingDefinition('default_max_images_per_ad', 'int', 4, $update, 'next time an ad is added or edited', 1, 30, true),
            new SettingDefinition('max_image_size_mb', 'int', 5, $update, 'next time an ad is added or edited', 1, 20, true),
            new SettingDefinition('default_max_videos_per_ad', 'int', 0, $update, 'next time an ad is added or edited', 0, 10, true),
            new SettingDefinition('max_video_size_mb', 'int', 50, $update, 'next time an ad is added or edited', 5, 200, true),
            new SettingDefinition('invoice_signature', 'image', null, $update, 'invoices issued after the change'),
            new SettingDefinition('payment_methods', 'array', [], 'settings.update_payment_methods', 'immediately'),
            new SettingDefinition('support_email', 'string', null, $update, 'immediately', null, 255, true),
            new SettingDefinition('support_whatsapp', 'string', null, $update, 'immediately', null, 20, true),
            new SettingDefinition('google_sign_in_enabled', 'bool', true, $update, 'immediately', null, null, true),
            new SettingDefinition('registrations_enabled', 'bool', true, $update, 'immediately', null, null, true),
        ];

        return array_column(array_map(fn ($d) => [$d->key, $d], $definitions), 1, 0);
    }

    public static function find(string $key): ?SettingDefinition
    {
        return self::all()[$key] ?? null;
    }
}
