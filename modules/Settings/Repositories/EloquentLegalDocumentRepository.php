<?php

namespace Modules\Settings\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Settings\Models\LegalAcceptance;
use Modules\Settings\Models\LegalDocument;
use Modules\Settings\Models\LegalDocumentVersion;

class EloquentLegalDocumentRepository implements LegalDocumentRepository
{
    public function all(): Collection
    {
        return LegalDocument::all();
    }

    public function findByTypeOrFail(string $type): LegalDocument
    {
        return LegalDocument::where('type', $type)->firstOrFail();
    }

    public function lockByTypeOrFail(string $type): LegalDocument
    {
        return LegalDocument::where('type', $type)->lockForUpdate()->firstOrFail();
    }

    public function latestPublished(LegalDocument $document): ?LegalDocumentVersion
    {
        return $document->versions()->where('status', 'published')->orderByDesc('number')->first();
    }

    public function draft(LegalDocument $document): ?LegalDocumentVersion
    {
        return $document->versions()->where('status', 'draft')->first();
    }

    public function newDraft(LegalDocument $document): LegalDocumentVersion
    {
        return $document->versions()->make(['status' => 'draft', 'number' => (int) $document->versions()->max('number') + 1]);
    }

    public function saveDraft(LegalDocumentVersion $draft, array $content): LegalDocumentVersion
    {
        $draft->setTranslations('content', $content)->save();

        return $draft;
    }

    public function publish(LegalDocumentVersion $draft): LegalDocumentVersion
    {
        $draft->update(['status' => 'published', 'published_at' => now()]);

        return $draft;
    }

    public function recordAcceptance(int $userId, LegalDocument $document, LegalDocumentVersion $version, string $language): void
    {
        LegalAcceptance::firstOrCreate(
            ['user_id' => $userId, 'legal_document_version_id' => $version->id],
            ['legal_document_id' => $document->id, 'accepted_at' => now(), 'language' => $language],
        );
    }
}
