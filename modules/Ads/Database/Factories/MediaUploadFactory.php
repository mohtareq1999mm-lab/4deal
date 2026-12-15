<?php

namespace Modules\Ads\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Ads\Models\MediaUpload;
use Modules\Identity\Models\User;

/**
 * A planned image upload that nobody has attached yet.
 *
 * @extends Factory<MediaUpload>
 */
class MediaUploadFactory extends Factory
{
    protected $model = MediaUpload::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'path' => fn (array $attributes): string => 'uploads/'.$attributes['user_id'].'/'.Str::uuid().'.png',
            'kind' => 'image',
            'declared_size' => 2000,
            'declared_mime' => 'image/png',
            'expires_at' => now()->addMinutes(10),
        ];
    }
}
