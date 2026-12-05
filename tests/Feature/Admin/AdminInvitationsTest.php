<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Modules\Admin\Enums\AdminStatus;
use Modules\Admin\Mail\AdminInvitationMail;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Models\RefreshToken;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminInvitationsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Brand#New#Pass99';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::fake(fn () => Http::response(['success' => true]));
        $this->artisan('permissions:sync')->assertSuccessful();
    }

    /** The app instance is shared by all requests of a test; production gets fresh guards per request. */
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

    private function superAdmin(): Admin
    {
        return Admin::factory()->create()->assignRole('super-admin');
    }

    /**
     * @return array{0: int, 1: AdminInvitationMail}
     */
    private function invite(Admin $inviter, string $email = 'new@example.com'): array
    {
        $role = Role::create(['name' => 'محرر', 'guard_name' => 'admin']);

        $id = $this->actingAsAdmin($inviter)->postJson('/api/v1/admin/admins/invitations', [
            'email' => $email, 'name' => 'مشرف جديد', 'roles' => [$role->id],
        ])->assertCreated()->json('data.id');

        return [$id, Mail::queued(AdminInvitationMail::class)->last()];
    }

    /**
     * @return array<string, string>
     */
    private function accept(AdminInvitationMail $mail): array
    {
        return [
            'invitation' => $mail->invitation, 'code' => $mail->code,
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ];
    }

    public function test_t_c_e1_12_04_invitation_needs_admins_invite_permission(): void
    {
        $this->actingAsAdmin($this->adminWith(['roles.manage']))
            ->postJson('/api/v1/admin/admins/invitations', ['email' => 'a@example.com', 'name' => 'اسم', 'roles' => []])
            ->assertForbidden();

        $this->actingAsAdmin($this->adminWith(['admins.invite']))
            ->postJson('/api/v1/admin/admins/invitations', ['email' => 'a@example.com', 'name' => 'اسم', 'roles' => []])
            ->assertCreated();

        Mail::assertQueued(AdminInvitationMail::class, 1);
    }

    public function test_t_c_e1_12_04_inviter_cannot_grant_unheld_permissions(): void
    {
        $inviter = $this->adminWith(['admins.invite']);
        $role = Role::create(['name' => 'قوي', 'guard_name' => 'admin']);
        $role->syncPermissions(['roles.manage']);

        $this->actingAsAdmin($inviter)
            ->postJson('/api/v1/admin/admins/invitations', ['email' => 'a@example.com', 'name' => 'اسم', 'roles' => [$role->id]])
            ->assertForbidden()
            ->assertJsonPath('code', 'authz.cannot_grant_unheld_permission');

        $this->assertDatabaseMissing('admins', ['email' => 'a@example.com']);
    }

    public function test_t_c_e1_12_03_invitation_code_rules_10_minutes_and_new_code(): void
    {
        [, $mail] = $this->invite($this->superAdmin());

        $this->assertSame(10, config('identity.codes.ttl_minutes'));
        $this->assertSame(6, strlen($mail->code));

        // Expired after 10 minutes.
        $this->travel(11)->minutes();
        $this->postJson('/api/v1/admin/invitations/accept', $this->accept($mail))
            ->assertStatus(422)->assertJsonPath('code', 'auth.code_expired');

        // A new code can be requested; three wrong guesses burn it.
        $this->postJson('/api/v1/admin/invitations/code', ['invitation' => $mail->invitation])->assertNoContent();
        $fresh = Mail::queued(AdminInvitationMail::class)->last();
        $this->assertNotSame($mail->code, $fresh->code);

        foreach (['000001', '000002'] as $wrong) {
            $this->postJson('/api/v1/admin/invitations/accept', ['code' => $wrong] + $this->accept($fresh))
                ->assertStatus(422)->assertJsonPath('code', 'auth.code_invalid');
        }
        $this->postJson('/api/v1/admin/invitations/accept', ['code' => '000003'] + $this->accept($fresh))
            ->assertStatus(422)->assertJsonPath('code', 'auth.code_burned');

        // A newer code works: password set, 8 backup codes returned.
        $this->travel(2)->minutes();
        $this->postJson('/api/v1/admin/invitations/code', ['invitation' => $mail->invitation])->assertNoContent();
        $latest = Mail::queued(AdminInvitationMail::class)->last();
        $this->postJson('/api/v1/admin/invitations/accept', $this->accept($latest))
            ->assertOk()->assertJsonCount(8, 'data.backup_codes');

        $admin = Admin::where('email', 'new@example.com')->firstOrFail();
        $this->assertSame(AdminStatus::Active, $admin->status);
        $this->assertFalse($admin->must_change_password);

        // The invitation is single use.
        $this->postJson('/api/v1/admin/invitations/accept', $this->accept($latest))->assertStatus(422);
        $this->postJson('/api/v1/admin/invitations/code', ['invitation' => $mail->invitation])->assertStatus(422);
    }

    public function test_t_c_e1_12_03_unknown_invitation_is_refused(): void
    {
        $this->postJson('/api/v1/admin/invitations/code', ['invitation' => 'garbage'])
            ->assertStatus(422)->assertJsonPath('code', 'auth.challenge_invalid');
    }

    public function test_t_c_e1_12_05_deactivated_admin_refused_within_1_minute_and_tokens_revoked(): void
    {
        $actor = $this->adminWith(['admins.deactivate']);
        $target = $this->superAdmin();
        $this->superAdmin();
        $targetToken = JWTAuth::fromUser($target);
        $this->travel(2)->seconds();

        $this->actingAsAdmin($actor)->postJson("/api/v1/admin/admins/{$target->id}/deactivate")->assertOk();

        $this->assertSame(AdminStatus::Deactivated, $target->fresh()->status);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken($targetToken)->getJson('/api/v1/admin/me/permissions')->assertForbidden();
    }

    public function test_t_c_e1_12_05_deactivation_revokes_refresh_tokens(): void
    {
        $actor = $this->adminWith(['admins.deactivate']);
        $target = Admin::factory()->create();
        RefreshToken::create([
            'family_id' => fake()->uuid(), 'subject_type' => $target->getMorphClass(), 'subject_id' => $target->id,
            'token_hash' => str_repeat('a', 64), 'expires_at' => now()->addDay(),
        ]);

        $this->actingAsAdmin($actor)->postJson("/api/v1/admin/admins/{$target->id}/deactivate")->assertOk();

        $this->assertNotNull(RefreshToken::firstOrFail()->revoked_at);
    }

    public function test_t_c_e1_12_06_last_super_admin_cannot_be_deactivated(): void
    {
        $actor = $this->adminWith(['admins.deactivate']);
        $only = $this->superAdmin();

        $this->actingAsAdmin($actor)->postJson("/api/v1/admin/admins/{$only->id}/deactivate")
            ->assertStatus(409)->assertJsonPath('code', 'authz.last_super_admin');

        $this->assertSame(AdminStatus::Active, $only->fresh()->status);

        $this->superAdmin();
        $this->actingAsAdmin($actor)->postJson("/api/v1/admin/admins/{$only->id}/deactivate")->assertOk();
    }

    public function test_t_c_e1_12_06_deactivate_needs_permission(): void
    {
        $target = Admin::factory()->create();

        $this->actingAsAdmin($this->adminWith(['admins.view']))
            ->postJson("/api/v1/admin/admins/{$target->id}/deactivate")->assertForbidden();
    }

    public function test_t_c_e1_12_09_admins_list_shows_name_email_status_roles(): void
    {
        $viewer = $this->adminWith(['admins.view']);
        Admin::factory()->create(['name' => 'منى', 'email' => 'mona@example.com', 'status' => AdminStatus::Deactivated])
            ->assignRole(Role::create(['name' => 'مراجع', 'guard_name' => 'admin']));

        $this->actingAsAdmin($this->adminWith(['roles.manage']))->getJson('/api/v1/admin/admins')->assertForbidden();

        $response = $this->actingAsAdmin($viewer)->getJson('/api/v1/admin/admins')->assertOk();

        $response->assertJsonPath('meta.total', 3);
        $row = collect($response->json('data'))->firstWhere('email', 'mona@example.com');
        $this->assertSame(
            ['name' => 'منى', 'email' => 'mona@example.com', 'status' => 'deactivated', 'roles' => ['مراجع']],
            collect($row)->only(['name', 'email', 'status', 'roles'])->all(),
        );
    }

    public function test_t_c_e1_12_10_invitations_and_deactivations_are_audited(): void
    {
        $actor = $this->superAdmin();
        $other = $this->superAdmin();
        [$id, $mail] = $this->invite($actor);

        $this->postJson('/api/v1/admin/invitations/accept', $this->accept($mail))->assertOk();
        $this->actingAsAdmin($actor)->postJson("/api/v1/admin/admins/{$other->id}/deactivate")->assertOk();

        $invited = AuditEntry::where('event', 'admin.invited')->firstOrFail();
        $this->assertSame($actor->id, $invited->actor_id);
        $this->assertSame($id, $invited->subject_id);
        $this->assertNotNull(AuditEntry::where('event', 'admin.invitation_accepted')->first());

        $deactivated = AuditEntry::where('event', 'admin.deactivated')->firstOrFail();
        $this->assertSame($actor->id, $deactivated->actor_id);
        $this->assertSame($other->id, $deactivated->subject_id);
        $this->assertStringNotContainsString($mail->code, json_encode(AuditEntry::all()->toArray()));
    }
}
