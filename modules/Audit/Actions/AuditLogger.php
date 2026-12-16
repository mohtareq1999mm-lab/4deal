<?php

namespace Modules\Audit\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Audit\Enums\ActorType;
use Modules\Audit\Models\AuditEntry;
use Modules\Audit\Repositories\AuditEntryRepository;
use Modules\Audit\Support\AuditMasker;
use Modules\Identity\Models\User;

/**
 * Writes one audit entry. Call it inside the same DB::transaction as the
 * audited action so a rollback removes the entry too. No actor means a system job.
 */
class AuditLogger
{
    public function __construct(private AuditMasker $masker, private AuditEntryRepository $entries) {}

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function log(
        string $action,
        ?Model $target = null,
        array $old = [],
        array $new = [],
        ?string $reason = null,
        (Authenticatable&Model)|null $actor = null,
    ): AuditEntry {
        $entry = new AuditEntry;
        $entry->description = $action;
        $entry->event = $action;
        $entry->actor_type = ($actor instanceof User ? ActorType::User : ($actor ? ActorType::Admin : ActorType::System))->value;
        $entry->actor_id = $actor?->getAuthIdentifier();
        $entry->actor_name = $actor?->getAttribute('name');
        $entry->actor_email = $actor?->getAttribute('email');
        $entry->reason = $reason;
        $entry->ip = request()->ip();
        $entry->device = mb_substr((string) request()->userAgent(), 0, 255) ?: null;
        $entry->properties = collect(['old' => $this->prepare($old), 'new' => $this->prepare($new)]);

        if ($target) {
            $entry->subject()->associate($target);
        }

        return $this->entries->save($entry);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function prepare(array $values): array
    {
        $arabic = [];

        foreach ($this->masker->mask($values) as $field => $value) {
            $arabic[$this->arabicFieldName($field)] = $value;
        }

        return $arabic;
    }

    private function arabicFieldName(string $field): string
    {
        $key = "audit.fields.$field";
        $name = trans($key, [], 'ar');

        return $name === $key ? $field : $name;
    }
}
