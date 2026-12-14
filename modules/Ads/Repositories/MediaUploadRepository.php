<?php

namespace Modules\Ads\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Modules\Ads\Models\MediaUpload;

interface MediaUploadRepository
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): MediaUpload;

    /**
     * @param  list<int>  $ids
     * @return Collection<int, MediaUpload>
     */
    public function findMany(array $ids): Collection;

    /**
     * @param  list<int>  $ids
     */
    public function markAttached(array $ids, ?int $adId, ?int $adRevisionId): void;

    public function delete(MediaUpload $upload): void;

    /**
     * D39: true when the live ad (an `ad_media` row, or the upload attached to the ad) or an open revision uses the
     * file. The one check every delete goes through.
     */
    public function isReferenced(MediaUpload $upload): bool;

    /**
     * Uploads nobody attached, created before `$before`.
     *
     * @return Collection<int, MediaUpload>
     */
    public function unattachedBefore(Carbon $before): Collection;

    /**
     * Uploads of revisions that were rejected, cancelled or superseded before `$before`.
     *
     * @return Collection<int, MediaUpload>
     */
    public function ofClosedRevisionsDecidedBefore(Carbon $before): Collection;

    /**
     * Detaches uploads from their ad (their files are then deleted only if the reference check allows it).
     *
     * @param  list<int>  $ids
     */
    public function releaseFromAd(array $ids): void;
}
