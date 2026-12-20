<?php

namespace Modules\Settings\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Time\BusinessTime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Ads\Services\MediaUploadService;
use Modules\Audit\Actions\AuditLogger;
use Modules\Settings\Enums\HomeSectionType;
use Modules\Settings\Models\HomeSection;
use Modules\Settings\Repositories\HomeSectionRepository;

/**
 * The Admin's home page sections (Epic 8 D10): add, edit, hide, reorder and delete, every change audited and followed by
 * a clear of the public home cache. The paid ads slider may exist once. A banner image is an upload of kind `banner`.
 */
class HomeSectionService
{
    public function __construct(
        private HomeSectionRepository $sections,
        private HomePageService $page,
        private MediaUploadService $uploads,
        private AuditLogger $audit,
        private BusinessTime $time,
    ) {}

    /**
     * @return Collection<int, HomeSection>
     */
    public function list(): Collection
    {
        return $this->sections->all();
    }

    /**
     * @param  array{size: int, mime: string}  $file
     * @return array{upload_id: int, method: string, url: string, headers: array<string, mixed>, expires_at: string}
     */
    public function issueBannerUpload(Admin $actor, array $file): array
    {
        return $this->uploads->issueBanner($actor, $file);
    }

    /**
     * @param  array<string, mixed>  $data  Validated input: `type` and the fields of that type.
     *
     * @throws ApiException 422 `validation.failed` for a second paid ads slider; 422 `media.invalid_upload`
     */
    public function create(Admin $actor, array $data): HomeSection
    {
        $section = DB::transaction(function () use ($actor, $data): HomeSection {
            $type = HomeSectionType::from($data['type']);

            if ($type === HomeSectionType::AdsSlider && $this->sections->typeExists($type->value)) {
                throw new ApiException(ErrorCode::ValidationFailed, ['type' => [__('errors.home.single_slider')]]);
            }

            $attributes = $this->attributes($actor, $data) + ['type' => $type->value, 'position' => $this->sections->nextPosition()];
            $attributes += ['single_type' => $type === HomeSectionType::AdsSlider ? $type->value : null];
            $section = $this->sections->create($attributes);
            $this->attachBanner($data, $section);
            $this->audit->log('home.section_created', $section, new: $this->snapshot($section), actor: $actor);

            return $section;
        });

        $this->page->forget();

        return $section;
    }

    /**
     * @param  array<string, mixed>  $data  Validated input: only the keys sent change.
     *
     * @throws ApiException 404 unknown section; 422 `validation.failed` when the end is not after the start
     */
    public function update(Admin $actor, int $id, array $data): HomeSection
    {
        $replaced = null;

        $section = DB::transaction(function () use ($actor, $id, $data, &$replaced): HomeSection {
            $section = $this->sections->findForUpdate($id) ?? throw new ApiException(ErrorCode::NotFound);
            $old = $this->snapshot($section);
            $replaced = $this->bannerToReplace($data, $section);
            $this->sections->update($section, $this->attributes($actor, $data, $section));
            $this->attachBanner($data, $section);
            $this->audit->log('home.section_updated', $section, $old, $this->snapshot($section), actor: $actor);

            return $section;
        });

        $this->discardUpload($replaced);
        $this->page->forget();

        return $section;
    }

    /**
     * @throws ApiException 404 unknown section
     */
    public function delete(Admin $actor, int $id): void
    {
        $upload = null;

        DB::transaction(function () use ($actor, $id, &$upload): void {
            $section = $this->sections->findForUpdate($id) ?? throw new ApiException(ErrorCode::NotFound);
            $upload = $section->mediaUpload;
            $this->audit->log('home.section_deleted', $section, $this->snapshot($section), actor: $actor);
            $this->sections->delete($section);
        });

        $this->discardUpload($upload);
        $this->page->forget();
    }

    /**
     * Sets the page order. The list must hold every section exactly once.
     *
     * @param  list<int>  $ids
     * @return Collection<int, HomeSection>
     *
     * @throws ApiException 409 `ads.invalid_state` when the list does not match the sections
     */
    public function reorder(Admin $actor, array $ids): Collection
    {
        DB::transaction(function () use ($actor, $ids): void {
            $current = $this->sections->all()->pluck('id')->all();

            if (count($ids) !== count(array_unique($ids)) || array_diff($ids, $current) !== [] || array_diff($current, $ids) !== []) {
                throw new ApiException(ErrorCode::AdsInvalidState);
            }

            $this->sections->setOrder($ids);
            $this->audit->log('home.sections_reordered', old: ['order' => $current], new: ['order' => $ids], actor: $actor);
        });

        $this->page->forget();

        return $this->sections->all();
    }

    /**
     * The columns the input changes: only keys that were sent. Hours come in as Cairo time and are stored in UTC.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(Admin $actor, array $data, ?HomeSection $section = null): array
    {
        $attributes = [];

        foreach (['starts_at', 'ends_at'] as $key) {
            if (array_key_exists($key, $data)) {
                $attributes[$key] = $data[$key] === null ? null : $this->time->fromCairoHour($data[$key]);
            }
        }

        $start = array_key_exists('starts_at', $attributes) ? $attributes['starts_at'] : $section?->starts_at;
        $end = array_key_exists('ends_at', $attributes) ? $attributes['ends_at'] : $section?->ends_at;

        if ($start !== null && $end !== null && $end <= $start) {
            throw new ApiException(ErrorCode::ValidationFailed, ['ends_at' => [__('errors.home.end_not_after_start')]]);
        }

        foreach (['is_hidden', 'link', 'category_ids'] as $key) {
            if (array_key_exists($key, $data)) {
                $attributes[$key] = $data[$key];
            }
        }

        if (array_key_exists('content', $data)) {
            // A missing English text is not stored, so it falls back to Arabic.
            $attributes['content'] = array_filter($data['content'], fn (?string $text): bool => $text !== null && $text !== '');
        }

        if (array_key_exists('upload_id', $data)) {
            $attributes['media_upload_id'] = $this->uploads->verifyBanner($actor, $data['upload_id'])->id;
        }

        return $attributes;
    }

    /**
     * Marks the banner file as used (the 24-hour cleanup then keeps it).
     *
     * @param  array<string, mixed>  $data
     */
    private function attachBanner(array $data, HomeSection $section): void
    {
        $upload = array_key_exists('upload_id', $data) ? $section->load('mediaUpload')->mediaUpload : null;

        if ($upload !== null) {
            $this->uploads->attach(new Collection([$upload]));
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function bannerToReplace(array $data, HomeSection $section): mixed
    {
        return array_key_exists('upload_id', $data) && $section->media_upload_id !== $data['upload_id'] ? $section->mediaUpload : null;
    }

    private function discardUpload(mixed $upload): void
    {
        if ($upload !== null) {
            $this->uploads->discard($upload);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(HomeSection $section): array
    {
        return [
            'type' => $section->type->value,
            'position' => $section->position,
            'is_hidden' => $section->is_hidden,
            'starts_at' => $section->starts_at === null ? null : $this->time->toCairoHour($section->starts_at),
            'ends_at' => $section->ends_at === null ? null : $this->time->toCairoHour($section->ends_at),
            'link' => $section->link,
            'content' => ['ar' => $section->getTranslation('content', 'ar', false), 'en' => $section->getTranslation('content', 'en', false)],
            'category_ids' => $section->category_ids,
        ];
    }
}
