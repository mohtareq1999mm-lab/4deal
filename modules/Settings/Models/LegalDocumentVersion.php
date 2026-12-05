<?php

namespace Modules\Settings\Models;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

class LegalDocumentVersion extends Model
{
    use HasTranslations;

    /** @var list<string> */
    public array $translatable = ['content'];

    protected $fillable = ['legal_document_id', 'number', 'status', 'content', 'published_at'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // A published version is locked for good.
        static::updating(function (self $version): void {
            if ($version->getOriginal('status') === 'published') {
                throw new ApiException(ErrorCode::LegalVersionLocked);
            }
        });
    }
}
