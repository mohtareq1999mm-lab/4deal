<?php

namespace Tests\Feature\Audit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Audit\Models\AuditEntry;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditLogEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/admin/audit-logs';

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
    }

    private function actingAsAdmin(Admin $admin): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    /**
     * @param  list<string>  $permissions
     */
    private function adminWith(array $permissions): Admin
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);

        return Admin::factory()->create()->assignRole($role);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function actions(Admin $viewer, array $query = []): array
    {
        return $this->actingAsAdmin($viewer)->getJson(self::URL.'?'.http_build_query($query))
            ->assertOk()->json('data.*.action');
    }

    public function test_t_c_e1_05_08_filters_by_actor_action_target(): void
    {
        $viewer = $this->adminWith(['audit.view']);
        $actorA = Admin::factory()->create();
        $actorB = Admin::factory()->create();
        $targetA = Admin::factory()->create();
        $targetB = Admin::factory()->create();
        $logger = app(AuditLogger::class);
        $logger->log('role.created', $targetA, actor: $actorA);
        $logger->log('role.deleted', $targetB, actor: $actorB);
        $logger->log('role.created', $targetB, actor: $actorB);

        $this->assertCount(4, $this->actions($viewer)); // three above and permissions.synced from setUp
        $this->assertCount(1, $this->actions($viewer, ['actor' => $actorA->id]));
        $this->assertSame(['role.deleted'], $this->actions($viewer, ['action' => 'role.deleted']));
        $this->assertCount(2, $this->actions($viewer, ['target_type' => $targetB::class, 'target_id' => $targetB->id]));
        $this->assertSame(['role.created'], $this->actions($viewer, ['actor' => $actorB->id, 'action' => 'role.created']));
    }

    public function test_t_c_e1_05_09_date_filter_uses_cairo_days(): void
    {
        $viewer = $this->adminWith(['audit.view']);
        $logger = app(AuditLogger::class);
        // 22:30 UTC on the 10th is 00:30 on the 11th in Cairo (UTC+2).
        $this->travelTo('2026-03-10 22:30:00');
        $logger->log('late.cairo.eleventh');
        $this->travelTo('2026-03-10 21:30:00');
        $logger->log('late.cairo.tenth');
        $this->travelBack();

        $this->assertSame(['late.cairo.eleventh'], $this->actions($viewer, ['from' => '2026-03-11', 'to' => '2026-03-11']));
        $this->assertSame(['late.cairo.tenth'], $this->actions($viewer, ['from' => '2026-03-10', 'to' => '2026-03-10']));
        $this->assertCount(2, $this->actions($viewer, ['from' => '2026-03-10', 'to' => '2026-03-11']));

        $this->actingAsAdmin($viewer)->getJson(self::URL.'?from=11-03-2026')
            ->assertStatus(422)->assertJsonPath('code', 'validation.failed');
    }

    public function test_t_c_e1_05_10_requires_audit_view_and_shows_arabic_field_names(): void
    {
        app(AuditLogger::class)->log(
            'account.suspended',
            null,
            ['status' => 'active', 'password' => 'x'],
            ['status' => 'suspended', 'email' => 'victim@gmail.com'],
            'spam',
        );

        $this->actingAsAdmin($this->adminWith(['roles.manage']))->getJson(self::URL)->assertForbidden();

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->flushHeaders()->getJson(self::URL)->assertUnauthorized();

        $this->actingAsAdmin($this->adminWith(['audit.view']))->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.0.action', 'account.suspended')
            ->assertJsonPath('data.0.actor.type', 'system')
            ->assertJsonPath('data.0.reason', 'spam')
            ->assertJsonPath('data.0.old.الحالة', 'active')
            ->assertJsonPath('data.0.new.الحالة', 'suspended')
            ->assertJsonPath('data.0.new.البريد الإلكتروني', 'v***@gmail.com')
            ->assertJsonMissingPath('data.0.old.password')
            ->assertJsonPath('meta.total', 2); // this entry and permissions.synced from setUp

        $this->assertSame(2, AuditEntry::count());
    }
}
