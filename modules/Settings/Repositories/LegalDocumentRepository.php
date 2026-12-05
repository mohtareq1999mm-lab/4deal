<?php

namespace Modules\Settings\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Settings\Models\LegalDocument;
use Modules\Settings\Models\LegalDocumentVersion;

interface LegalDocumentRepository
{
    /**
     * @return Collection<int, LegalDocument>
     */
    public function all(): Collection;

    public function findByTypeOrFail(string $type): LegalDocument;

    /**
     * Locks the document row for the rest of the transaction.
     */
    public function lockByTypeOrFail(string $type): LegalDocument;

    public function latestPublished(LegalDocument $document): ?LegalDocumentVersion;

    public function draft(LegalDocument $document): ?LegalDocumentVersion;

    /**
     * An unsaved draft numbered after the highest existing version.
     */
    public function newDraft(LegalDocument $document): LegalDocumentVersion;

    /**
     * @param  array<string, string>  $content  Language code to text.
     */
    public function saveDraft(LegalDocumentVersion $draft, array $content): LegalDocumentVersion;

    public function publish(LegalDocumentVersion $draft): LegalDocumentVersion;

    /**
     * Stores the user's acceptance once per version. Repeating it changes nothing.
     */
    public function recordAcceptance(int $userId, LegalDocument $document, LegalDocumentVersion $version, string $language): void;
}
