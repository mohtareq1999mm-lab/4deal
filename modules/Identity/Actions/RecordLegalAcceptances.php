<?php

namespace Modules\Identity\Actions;

use Modules\Identity\Models\User;
use Modules\Settings\Repositories\LegalDocumentRepository;

/**
 * Stores the user's acceptance of the currently published version of every legal document.
 */
class RecordLegalAcceptances
{
    public function __construct(private LegalDocumentRepository $documents) {}

    public function handle(User $user): void
    {
        foreach ($this->documents->all() as $document) {
            $version = $this->documents->latestPublished($document);

            if ($version) {
                $this->documents->recordAcceptance($user->id, $document, $version, $user->locale);
            }
        }
    }
}
