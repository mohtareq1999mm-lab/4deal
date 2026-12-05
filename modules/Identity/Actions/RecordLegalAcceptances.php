<?php

namespace Modules\Identity\Actions;

use Modules\Identity\Models\User;
use Modules\Settings\Models\LegalAcceptance;
use Modules\Settings\Models\LegalDocument;

/**
 * Stores the user's acceptance of the currently published version of every legal document.
 */
class RecordLegalAcceptances
{
    public function handle(User $user): void
    {
        foreach (LegalDocument::all() as $document) {
            $version = $document->versions()->where('status', 'published')->orderByDesc('number')->first();

            if ($version) {
                LegalAcceptance::firstOrCreate(
                    ['user_id' => $user->id, 'legal_document_version_id' => $version->id],
                    ['legal_document_id' => $document->id, 'accepted_at' => now(), 'language' => $user->locale],
                );
            }
        }
    }
}
