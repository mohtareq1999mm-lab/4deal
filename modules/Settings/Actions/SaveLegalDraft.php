<?php

namespace Modules\Settings\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Settings\Models\LegalDocument;
use Modules\Settings\Models\LegalDocumentVersion;

/**
 * Edits the one draft of a legal document, creating it when none exists. Published versions are never touched.
 */
class SaveLegalDraft
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array{ar: string, en: string}  $content
     */
    public function handle(Admin $actor, string $type, array $content): LegalDocumentVersion
    {
        return DB::transaction(function () use ($actor, $type, $content): LegalDocumentVersion {
            $document = LegalDocument::where('type', $type)->lockForUpdate()->firstOrFail();
            $draft = $document->versions()->where('status', 'draft')->first()
                ?? $document->versions()->make(['status' => 'draft', 'number' => (int) $document->versions()->max('number') + 1]);

            $draft->setTranslations('content', $content)->save();
            $this->audit->log('legal.draft_saved', $draft, new: ['type' => $type, 'number' => $draft->number], actor: $actor);

            return $draft;
        });
    }
}
