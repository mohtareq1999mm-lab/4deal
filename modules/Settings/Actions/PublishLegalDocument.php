<?php

namespace Modules\Settings\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Settings\Models\LegalDocument;
use Modules\Settings\Models\LegalDocumentVersion;

/**
 * Turns the draft into a new locked version.
 */
class PublishLegalDocument
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(Admin $actor, string $type): LegalDocumentVersion
    {
        return DB::transaction(function () use ($actor, $type): LegalDocumentVersion {
            $document = LegalDocument::where('type', $type)->lockForUpdate()->firstOrFail();
            $draft = $document->versions()->where('status', 'draft')->first()
                ?? throw new ApiException(ErrorCode::ValidationFailed, ['draft' => [__('errors.legal.no_draft')]]);

            $draft->update(['status' => 'published', 'published_at' => now()]);
            $this->audit->log('legal.published', $draft, new: ['type' => $type, 'number' => $draft->number], actor: $actor);

            return $draft;
        });
    }
}
