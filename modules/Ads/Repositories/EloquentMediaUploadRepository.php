<?php

namespace Modules\Ads\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Modules\Ads\Models\AdMedia;
use Modules\Ads\Models\AdRevision;
use Modules\Ads\Models\MediaUpload;

class EloquentMediaUploadRepository implements MediaUploadRepository
{
    public function create(array $attributes): MediaUpload
    {
        return MediaUpload::query()->create($attributes);
    }

    public function findMany(array $ids): Collection
    {
        return MediaUpload::query()->whereKey($ids)->get();
    }

    public function markAttached(array $ids, ?int $adId, ?int $adRevisionId): void
    {
        MediaUpload::query()->whereKey($ids)->update(['attached_at' => now(), 'ad_id' => $adId, 'ad_revision_id' => $adRevisionId]);
    }

    public function claimUnattached(array $ids, ?int $adId, ?int $adRevisionId): int
    {
        return MediaUpload::query()->whereKey($ids)->whereNull('attached_at')
            ->update(['attached_at' => now(), 'ad_id' => $adId, 'ad_revision_id' => $adRevisionId]);
    }

    public function delete(MediaUpload $upload): void
    {
        $upload->delete();
    }

    public function isReferenced(MediaUpload $upload): bool
    {
        if ($upload->ad_id !== null || AdMedia::query()->where('media_upload_id', $upload->id)->exists()) {
            return true;
        }

        return $upload->ad_revision_id !== null
            && AdRevision::query()->whereKey($upload->ad_revision_id)->where('status', 'open')->exists();
    }

    public function unattachedBefore(Carbon $before): Collection
    {
        return MediaUpload::query()->whereNull('attached_at')->where('created_at', '<', $before)->get();
    }

    public function ofClosedRevisionsDecidedBefore(Carbon $before): Collection
    {
        return MediaUpload::query()
            ->whereIn('ad_revision_id', AdRevision::query()->whereIn('status', ['rejected', 'cancelled', 'superseded'])->where('decided_at', '<', $before)->select('id'))
            ->get();
    }

    public function releaseFromAd(array $ids): void
    {
        MediaUpload::query()->whereKey($ids)->update(['ad_id' => null]);
    }
}
