<?php

namespace Modules\Ads\Services;

use Modules\Ads\Repositories\MediaUploadRepository;

/**
 * D39: deletes unattached uploads after 24 hours and files of rejected, cancelled or superseded revisions after 7
 * days. Every delete goes through `isReferenced`, so a file the live ad or an open revision uses is never deleted.
 */
class MediaCleanupService
{
    public const UNATTACHED_HOURS = 24;

    public const REVISION_DAYS = 7;

    public function __construct(private MediaUploadRepository $uploads, private MediaUploadService $service) {}

    /**
     * @return array{deleted: int, kept: int}
     */
    public function clean(): array
    {
        $candidates = $this->uploads->unattachedBefore(now()->subHours(self::UNATTACHED_HOURS))
            ->concat($this->uploads->ofClosedRevisionsDecidedBefore(now()->subDays(self::REVISION_DAYS)))
            ->unique('id');
        $deleted = 0;

        foreach ($candidates as $upload) {
            if (! $this->uploads->isReferenced($upload)) {
                $this->service->discard($upload);
                $deleted++;
            }
        }

        return ['deleted' => $deleted, 'kept' => $candidates->count() - $deleted];
    }

    /**
     * Deletes the given uploads that nothing refers to any more (files an approved edit dropped, D39).
     *
     * @param  list<int>  $ids
     */
    public function deleteIfUnreferenced(array $ids): void
    {
        foreach ($this->uploads->findMany($ids) as $upload) {
            if (! $this->uploads->isReferenced($upload)) {
                $this->service->discard($upload);
            }
        }
    }
}
