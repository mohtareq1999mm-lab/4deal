<?php

namespace Modules\Audit\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Audit\Models\AuditEntry;

/**
 * @property AuditEntry $resource
 */
class AuditEntryResource extends JsonResource
{
    /**
     * Old and new values are returned as stored: already masked, with Arabic field names.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $entry = $this->resource;

        return [
            'id' => $entry->id,
            'action' => $entry->event,
            'actor' => [
                'type' => $entry->actor_type,
                'id' => $entry->actor_id,
                'name' => $entry->actor_name,
                'email' => $entry->actor_email,
            ],
            'target' => ['type' => $entry->subject_type, 'id' => $entry->subject_id],
            'old' => $entry->properties->get('old', []),
            'new' => $entry->properties->get('new', []),
            'reason' => $entry->reason,
            'ip' => $entry->ip,
            'device' => $entry->device,
            'created_at' => $entry->created_at,
        ];
    }
}
