<?php

namespace Tests\Feature\Coupons;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Authorization\Database\Seeders\AuthorizationSeeder;
use Modules\Coupons\Models\Partner;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * E6-01 Partners: the Admin adds, edits, hides and shows partners behind `coupons.view` and `coupons.manage`.
 */
class PartnersEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWith(array $permissions): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);
        $admin = Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    private function manager(): static
    {
        return $this->actingAsAdminWith(['coupons.view', 'coupons.manage']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function body(array $overrides = []): array
    {
        return $overrides + ['name' => 'KFC', 'contact_name' => 'Ahmed Ali', 'phone' => '+201012345678', 'email' => 'deals@kfc.example', 'note' => 'Summer deal'];
    }

    public function test_t_c_e6_01_01_admin_creates_a_partner_and_it_is_audited(): void
    {
        $id = $this->manager()->postJson('/api/v1/admin/partners', $this->body())
            ->assertCreated()
            ->assertJsonPath('data.name', 'KFC')
            ->assertJsonPath('data.contact_name', 'Ahmed Ali')
            ->assertJsonPath('data.phone', '+201012345678')
            ->assertJsonPath('data.email', 'deals@kfc.example')
            ->assertJsonPath('data.note', 'Summer deal')
            ->assertJsonPath('data.is_hidden', false)
            ->assertJsonPath('data.batches_count', 0)
            ->assertJsonPath('data.coupon_counts', ['unused' => 0, 'reserved' => 0, 'used' => 0, 'expired' => 0, 'disabled' => 0])
            ->json('data.id');

        $this->manager()->getJson("/api/v1/admin/partners/$id")->assertOk()->assertJsonPath('data.name', 'KFC');
        $this->manager()->getJson('/api/v1/admin/partners')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('meta.total', 1);

        $this->manager()->postJson('/api/v1/admin/partners', ['name' => 'Pizza Hut'])
            ->assertCreated()->assertJsonPath('data.contact_name', null)->assertJsonPath('data.email', null);

        $entry = AuditEntry::where('event', 'partner.created')->where('subject_id', $id)->sole();
        $this->assertSame('KFC', $entry->properties['new']['الاسم']);
    }

    public function test_t_c_e6_01_02_partner_name_is_required_and_unique_ignoring_case(): void
    {
        $admin = $this->manager();
        $kfc = $admin->postJson('/api/v1/admin/partners', ['name' => 'KFC'])->assertCreated()->json('data.id');
        $other = $admin->postJson('/api/v1/admin/partners', ['name' => 'Pizza Hut'])->assertCreated()->json('data.id');

        $admin->postJson('/api/v1/admin/partners', ['contact_name' => 'Ahmed'])
            ->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors('name');
        $admin->postJson('/api/v1/admin/partners', ['name' => 'kfc'])->assertStatus(422)->assertJsonValidationErrors('name');
        $admin->postJson('/api/v1/admin/partners', ['name' => str_repeat('a', 101)])->assertStatus(422)->assertJsonValidationErrors('name');
        $admin->putJson("/api/v1/admin/partners/$other", ['name' => 'Kfc'])->assertStatus(422)->assertJsonValidationErrors('name');

        $admin->putJson("/api/v1/admin/partners/$kfc", ['name' => 'kfc'])->assertOk()->assertJsonPath('data.name', 'kfc');
        $this->assertSame(2, AuditEntry::where('event', 'partner.created')->count());
    }

    public function test_t_c_e6_01_06_admin_without_coupon_permissions_gets_403(): void
    {
        $partner = Partner::factory()->create(['name' => 'KFC']);
        $routes = [
            ['getJson', '/api/v1/admin/partners'],
            ['getJson', "/api/v1/admin/partners/$partner->id"],
            ['postJson', '/api/v1/admin/partners'],
            ['putJson', "/api/v1/admin/partners/$partner->id"],
            ['postJson', "/api/v1/admin/partners/$partner->id/hide"],
            ['postJson', "/api/v1/admin/partners/$partner->id/show"],
        ];

        $other = $this->actingAsAdminWith(['payments.view', 'payments.approve', 'packages.manage']);
        foreach ($routes as [$method, $uri]) {
            $other->$method($uri, ['name' => 'Pizza Hut'])->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
        }

        $viewer = $this->actingAsAdminWith(['coupons.view']);
        $viewer->getJson('/api/v1/admin/partners')->assertOk();
        $viewer->getJson("/api/v1/admin/partners/$partner->id")->assertOk()->assertJsonPath('data.name', 'KFC');
        foreach (array_slice($routes, 2) as [$method, $uri]) {
            $viewer->$method($uri, ['name' => 'Pizza Hut'])->assertForbidden();
        }

        $this->assertSame(['KFC'], Partner::pluck('name')->all());
        $this->assertFalse($partner->fresh()->is_hidden);
        $this->assertSame(0, AuditEntry::where('event', 'like', 'partner.%')->count());
    }

    public function test_t_c_e6_01_07_permissions_sync_gives_payments_officer_coupon_permissions(): void
    {
        $coupons = ['coupons.view', 'coupons.manage'];
        Permission::whereIn('name', $coupons)->delete();
        $officer = Role::create(['name' => 'مسؤول مدفوعات', 'guard_name' => 'admin']);
        $officer->syncPermissions(['payments.view']);
        $reviewer = Role::create(['name' => 'مراجع إعلانات', 'guard_name' => 'admin']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->artisan('permissions:sync')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['payments.view', ...$coupons], $officer->fresh()->permissions->pluck('name')->all());
        $this->assertSame([], $reviewer->fresh()->permissions->pluck('name')->all());
        foreach ($coupons as $permission) {
            $this->assertTrue(Role::findByName('super-admin', 'admin')->hasPermissionTo($permission), $permission);
        }

        $officer->revokePermissionTo('coupons.manage');
        $this->artisan('permissions:sync')->assertSuccessful();
        $this->assertFalse($officer->fresh()->hasPermissionTo('coupons.manage'), 'A later sync keeps what the Admin removed.');

        $this->seed(AuthorizationSeeder::class);
        $this->assertTrue(Role::findByName('مسؤول مدفوعات', 'admin')->hasPermissionTo('coupons.manage'), 'A fresh seed gives the role both.');
    }

    /**
     * The hide and show part of TC-E6-01-04; the batch part (no new batch, coupons keep working) moves to #91.
     */
    public function test_admin_hides_and_shows_a_partner_and_it_is_audited(): void
    {
        $admin = $this->manager();
        $id = $admin->postJson('/api/v1/admin/partners', $this->body())->assertCreated()->json('data.id');

        $admin->postJson("/api/v1/admin/partners/$id/hide")->assertOk()->assertJsonPath('data.is_hidden', true);
        $admin->postJson("/api/v1/admin/partners/$id/hide")->assertOk()->assertJsonPath('data.is_hidden', true);
        $admin->getJson('/api/v1/admin/partners')->assertOk()->assertJsonPath('data.0.is_hidden', true);
        $admin->postJson("/api/v1/admin/partners/$id/show")->assertOk()->assertJsonPath('data.is_hidden', false);
        $admin->postJson("/api/v1/admin/partners/$id/show")->assertOk();

        $hidden = AuditEntry::where('event', 'partner.hidden')->sole();
        $this->assertEquals(['مخفي' => false], $hidden->properties['old']);
        $this->assertEquals(['مخفي' => true], $hidden->properties['new']);
        $this->assertSame(1, AuditEntry::where('event', 'partner.shown')->count(), 'Showing a shown partner is not audited.');
    }

    public function test_t_c_e6_01_03_admin_edits_a_partner_and_it_is_audited(): void
    {
        $admin = $this->manager();
        $id = $admin->postJson('/api/v1/admin/partners', $this->body())->assertCreated()->json('data.id');

        $admin->putJson("/api/v1/admin/partners/$id", $this->body(['name' => 'KFC Egypt', 'note' => 'Winter deal']))
            ->assertOk()
            ->assertJsonPath('data.name', 'KFC Egypt')
            ->assertJsonPath('data.note', 'Winter deal')
            ->assertJsonPath('data.contact_name', 'Ahmed Ali');
        $admin->putJson("/api/v1/admin/partners/$id", ['name' => 'KFC Egypt'])->assertOk()->assertJsonPath('data.phone', null)->assertJsonPath('data.note', null);
        $admin->putJson("/api/v1/admin/partners/$id", ['name' => 'KFC Egypt'])->assertOk();
        $admin->putJson('/api/v1/admin/partners/999999', ['name' => 'Ghost'])->assertNotFound()->assertJsonPath('code', 'http.not_found');

        $edits = AuditEntry::where('event', 'partner.updated')->where('subject_id', $id)->orderBy('id')->get();
        $this->assertCount(2, $edits, 'An edit that changes nothing is not audited.');
        $this->assertEquals(['الاسم' => 'KFC', 'ملاحظة' => 'Summer deal'], $edits[0]->properties['old']);
        $this->assertEquals(['الاسم' => 'KFC Egypt', 'ملاحظة' => 'Winter deal'], $edits[0]->properties['new']);
        $this->assertEqualsCanonicalizing(['اسم جهة الاتصال', 'الهاتف', 'البريد الإلكتروني', 'ملاحظة'], array_keys($edits[1]->properties['new']));
    }
}
