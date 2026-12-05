<?php

namespace Tests\Unit\Audit;

use LogicException;
use Modules\Audit\Models\AuditEntry;
use Tests\TestCase;

class AuditEntryImmutableTest extends TestCase
{
    public function test_t_c_e1_05_06_audit_model_refuses_update_and_delete(): void
    {
        $entry = new AuditEntry(['event' => 'x']);
        $entry->exists = true;
        $entry->id = 1;
        $entry->syncOriginal();
        $entry->event = 'changed';

        try {
            $entry->save();
            $this->fail('update allowed');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(LogicException::class);
        $entry->delete();
    }
}
