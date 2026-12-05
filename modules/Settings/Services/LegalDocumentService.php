<?php

namespace Modules\Settings\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Settings\Models\LegalDocumentVersion;
use Modules\Settings\Repositories\LegalDocumentRepository;

/**
 * Terms and privacy: one draft at a time, published versions are locked. Drafting and publishing are audited.
 */
class LegalDocumentService
{
    public function __construct(private LegalDocumentRepository $documents, private AuditLogger $audit) {}

    public function published(string $type): LegalDocumentVersion
    {
        $document = $this->documents->findByTypeOrFail($type);

        return $this->documents->latestPublished($document)
            ?? throw (new ModelNotFoundException)->setModel(LegalDocumentVersion::class);
    }

    /**
     * @return array{published: LegalDocumentVersion|null, draft: LegalDocumentVersion|null}
     */
    public function overview(string $type): array
    {
        $document = $this->documents->findByTypeOrFail($type);

        return ['published' => $this->documents->latestPublished($document), 'draft' => $this->documents->draft($document)];
    }

    /**
     * @param  array<string, string|null>  $content  Language code to text. A missing English text is not stored.
     */
    public function saveDraft(Admin $actor, string $type, array $content): LegalDocumentVersion
    {
        $content = array_filter($content, fn (?string $text): bool => $text !== null && $text !== '');

        return DB::transaction(function () use ($actor, $type, $content): LegalDocumentVersion {
            $document = $this->documents->lockByTypeOrFail($type);
            $draft = $this->documents->draft($document) ?? $this->documents->newDraft($document);

            $this->documents->saveDraft($draft, $content);
            $this->audit->log('legal.draft_saved', $draft, new: ['type' => $type, 'number' => $draft->number], actor: $actor);

            return $draft;
        });
    }

    public function publish(Admin $actor, string $type): LegalDocumentVersion
    {
        return DB::transaction(function () use ($actor, $type): LegalDocumentVersion {
            $document = $this->documents->lockByTypeOrFail($type);
            $draft = $this->documents->draft($document)
                ?? throw new ApiException(ErrorCode::ValidationFailed, ['draft' => [__('errors.legal.no_draft')]]);

            $this->documents->publish($draft);
            $this->audit->log('legal.published', $draft, new: ['type' => $type, 'number' => $draft->number], actor: $actor);

            return $draft;
        });
    }
}
