<?php

namespace Modules\Settings\Models;

use Illuminate\Database\Eloquent\Model;

class LegalAcceptance extends Model
{
    protected $fillable = ['user_id', 'legal_document_id', 'legal_document_version_id', 'accepted_at', 'language'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }
}
