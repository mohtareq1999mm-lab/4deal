<?php

namespace Modules\Settings\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Markdown\SafeMarkdown;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Settings\Repositories\LegalDocumentRepository;
use Modules\Settings\Repositories\StaticPageRepository;

/**
 * The fixed static pages (Epic 8 D12): one draft and one published copy, drafting and publishing audited. Terms and
 * Privacy stay in the versioned legal documents; the Admin list shows all five.
 */
class StaticPageService
{
    public function __construct(private StaticPageRepository $pages, private LegalDocumentRepository $legal, private AuditLogger $audit, private SafeMarkdown $markdown) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $static = $this->pages->all()->map(fn ($page): array => [
            'key' => $page->key,
            'kind' => 'page',
            'has_draft' => $page->getTranslations('draft') !== [],
            'is_published' => $page->published_at !== null,
            'published_at' => $page->published_at,
        ]);
        $legal = $this->legal->all()->map(fn ($document): array => [
            'key' => $document->type,
            'kind' => 'legal',
            'has_draft' => $this->legal->draft($document) !== null,
            'is_published' => ($published = $this->legal->latestPublished($document)) !== null,
            'published_at' => $published?->published_at,
            'version' => $published?->number,
        ]);

        return $static->concat($legal)->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function show(string $key): array
    {
        return $this->forAdmin($this->pages->findByKeyOrFail($key));
    }

    /**
     * The published copy only, in the request language (Arabic when the English text is missing); a page never published is not found.
     *
     * @return array<string, mixed>
     */
    public function published(string $key, string $language): array
    {
        $page = $this->pages->findByKeyOrFail($key);

        if ($page->published_at === null) {
            throw new ModelNotFoundException;
        }

        $text = $page->getTranslation('published', in_array($language, ['ar', 'en'], true) ? $language : 'ar');

        return ['key' => $page->key, 'markdown' => $text, 'html' => $this->markdown->toHtml($text), 'published_at' => $page->published_at];
    }

    /**
     * @param  array<string, string|null>  $content  Language code to Markdown. A missing English text is not stored.
     * @return array<string, mixed>
     */
    public function saveDraft(Admin $actor, string $key, array $content): array
    {
        $content = array_filter($content, fn (?string $text): bool => $text !== null && $text !== '');

        return DB::transaction(function () use ($actor, $key, $content): array {
            $page = $this->pages->lockByKeyOrFail($key);
            $old = $this->snapshot($page);
            $page = $this->pages->saveDraft($page, $content);
            $this->audit->log('page.draft_saved', $page, $old, $this->snapshot($page), actor: $actor);

            return $this->forAdmin($page);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function publish(Admin $actor, string $key): array
    {
        return DB::transaction(function () use ($actor, $key): array {
            $page = $this->pages->lockByKeyOrFail($key);

            if ($page->getTranslations('draft') === []) {
                throw new ApiException(ErrorCode::ValidationFailed, ['draft' => [__('errors.legal.no_draft')]]);
            }

            $old = $this->snapshot($page);
            $this->pages->publish($page);
            $this->audit->log('page.published', $page, $old, $this->snapshot($page), actor: $actor);

            return $this->forAdmin($page);
        });
    }

    /**
     * The draft and published copies in both languages, for the audit entry.
     *
     * @return array<string, mixed>
     */
    private function snapshot($page): array
    {
        return ['key' => $page->key, 'draft' => $page->getTranslations('draft'), 'published' => $page->getTranslations('published')];
    }

    /**
     * @return array<string, mixed>
     */
    private function forAdmin($page): array
    {
        $copy = fn (string $field): ?array => ($texts = $page->getTranslations($field)) === [] ? null : ['ar' => $texts['ar'] ?? '', 'en' => $texts['en'] ?? null];

        return ['key' => $page->key, 'draft' => $copy('draft'), 'published' => $copy('published'), 'published_at' => $page->published_at];
    }
}
