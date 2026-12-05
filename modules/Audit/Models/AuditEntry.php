<?php

namespace Modules\Audit\Models;

use LogicException;
use Spatie\Activitylog\Models\Activity;

/**
 * Audit entry. Immutable in application code (ADR 0004). Query-builder
 * bulk updates and deletes are not guarded; no code may use them.
 */
class AuditEntry extends Activity
{
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit entries cannot be updated.'));
        static::deleting(fn () => throw new LogicException('Audit entries cannot be deleted.'));
    }
}
