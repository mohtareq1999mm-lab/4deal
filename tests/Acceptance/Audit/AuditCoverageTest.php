<?php

namespace Tests\Acceptance\Audit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Modules\Admin\Mail\AdminInvitationMail;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Identity\Models\User;
use Modules\Settings\Database\Seeders\LegalDocumentSeeder;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The audited actions of Epic 1, driven through the API like an Admin would.
 */
class AuditCoverageTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Brand#New#Pass99';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::fake(fn () => Http::response(['success' => true]));
        $this->seed(LegalDocumentSeeder::class);
    }

    private function actingAsAdmin(Admin $admin): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    /**
     * @return list<string> events, one per entry, in write order
     */
    private function events(): array
    {
        return AuditEntry::orderBy('id')->pluck('event')->all();
    }

    private function assertOneEntry(string $event, ?Admin $actor): void
    {
        $entries = AuditEntry::where('event', $event)->get();

        $this->assertCount(1, $entries, "$event should leave exactly one entry");
        $this->assertSame($actor?->id, $entries->first()->actor_id, "$event actor");
    }

    public function test_t_c_e1_05_01_each_existing_action_leaves_one_entry(): void
    {
        $this->artisan('permissions:sync')->assertSuccessful();
        $super = Admin::factory()->create(['must_change_password' => false])->assignRole('super-admin');
        $this->assertOneEntry('permissions.synced', null);

        $roleId = $this->actingAsAdmin($super)->postJson('/api/v1/admin/roles', ['name' => 'مشرف المحتوى'])->assertCreated()->json('data.id');
        $this->actingAsAdmin($super)->putJson("/api/v1/admin/roles/$roleId", ['name' => 'مشرف عام للمحتوى'])->assertOk();
        $this->actingAsAdmin($super)->putJson("/api/v1/admin/roles/$roleId/permissions", ['permissions' => ['audit.view']])->assertOk();

        $invitedId = $this->actingAsAdmin($super)->postJson('/api/v1/admin/admins/invitations', [
            'email' => 'new@example.com', 'name' => 'مشرف جديد', 'roles' => [$roleId],
        ])->assertCreated()->json('data.id');
        $mail = Mail::queued(AdminInvitationMail::class)->last();
        $this->postJson('/api/v1/admin/invitations/accept', [
            'invitation' => $mail->invitation, 'code' => $mail->code, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertSuccessful();

        $this->actingAsAdmin($super)->putJson("/api/v1/admin/admins/$invitedId/roles", ['roles' => []])->assertOk();
        $this->actingAsAdmin($super)->postJson("/api/v1/admin/admins/$invitedId/deactivate")->assertOk();
        $this->actingAsAdmin($super)->deleteJson("/api/v1/admin/roles/$roleId")->assertNoContent();

        $user = User::factory()->create(['mobile' => '+201012345678', 'status' => UserStatus::Active]);
        $this->actingAsAdmin($super)->postJson("/api/v1/admin/users/{$user->id}/suspend", ['reason' => 'مخالفة'])->assertOk();
        $this->actingAsAdmin($super)->postJson("/api/v1/admin/users/{$user->id}/reactivate")->assertOk();
        $this->actingAsAdmin($super)->postJson("/api/v1/admin/users/{$user->id}/release-mobile")->assertOk();

        $this->actingAsAdmin($super)->putJson('/api/v1/admin/legal-documents/terms/draft', ['content' => ['ar' => 'نص جديد']])->assertOk();
        $this->actingAsAdmin($super)->postJson('/api/v1/admin/legal-documents/terms/publish')->assertOk();
        $this->actingAsAdmin($super)->putJson('/api/v1/admin/settings/top_of_category_hours', ['value' => 30])->assertOk();

        $this->actingAsAdmin($super)->postJson('/api/v1/admin/auth/change-password', ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertOk();
        $this->actingAsAdmin($super)->postJson('/api/v1/admin/auth/backup-codes/regenerate')->assertOk();

        foreach ([
            'role.created', 'role.updated', 'role.permissions_changed', 'role.deleted', 'admin.invited', 'admin.roles_changed', 'admin.deactivated',
            'user.suspended', 'user.reactivated', 'user.mobile_released', 'legal.draft_saved', 'legal.published', 'setting.changed',
            'admin.password_changed', 'admin.backup_codes_regenerated',
        ] as $event) {
            $this->assertOneEntry($event, $super);
        }
        $this->assertSame(1, AuditEntry::where('event', 'admin.invitation_accepted')->count());
    }

    public function test_t_c_e1_05_11_admin_sign_in_and_role_changes_write_entries(): void
    {
        $this->artisan('permissions:sync')->assertSuccessful();
        $admin = Admin::factory()->create(['must_change_password' => false])->assignRole('super-admin');

        $this->postJson('/api/v1/admin/auth/login', ['email' => $admin->email, 'password' => 'wrong-password-1', 'captcha_token' => 't'])->assertUnauthorized();
        $challenge = $this->postJson('/api/v1/admin/auth/login', ['email' => $admin->email, 'password' => 'Password#12345', 'captcha_token' => 't'])->assertOk()->json('data.challenge_id');
        $this->postJson('/api/v1/admin/auth/verify', ['challenge_id' => $challenge, 'code' => Mail::queued(VerificationCodeMail::class)->last()->code])->assertOk();

        $this->assertOneEntry('admin.sign_in_failed', $admin);
        $this->assertOneEntry('admin.sign_in', $admin);

        $other = Admin::factory()->create();
        $this->actingAsAdmin($admin)->postJson('/api/v1/admin/roles', ['name' => 'مراجع'])->assertCreated();
        $roleId = Role::where('name', 'مراجع')->value('id');
        $this->actingAsAdmin($admin)->putJson("/api/v1/admin/admins/{$other->id}/roles", ['roles' => [$roleId]])->assertOk();

        $entry = AuditEntry::where('event', 'admin.roles_changed')->sole();
        $this->assertSame([$admin->id, $other->id], [$entry->actor_id, $entry->subject_id]);
        $this->assertContains('role.created', $this->events());
    }
}
