<?php

namespace Tests\Feature;

use App\Mail\WorkspaceInvitationMail;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Workspace invitations end to end. Mail is always faked: these tests must
 * never reach a real mail server.
 */
class InvitationFlowTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Organization $rival;

    private User $owner;

    private User $admin;

    private User $member;

    private User $rivalOwner;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->org = Organization::create(['name' => 'Acme']);
        $this->rival = Organization::create(['name' => 'Rival']);
        $this->owner = User::factory()->create();
        $this->admin = User::factory()->create();
        $this->member = User::factory()->create();
        $this->rivalOwner = User::factory()->create();
        $this->org->users()->attach([
            $this->owner->id => ['role' => 'owner'],
            $this->admin->id => ['role' => 'admin'],
            $this->member->id => ['role' => 'member'],
        ]);
        $this->rival->users()->attach($this->rivalOwner->id, ['role' => 'owner']);
    }

    private function url(string $suffix = '', ?Organization $org = null): string
    {
        return '/organizations/'.($org ?? $this->org)->id.'/advanced/invitations'.$suffix;
    }

    private function invite(string $email, string $role = 'member', ?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)
            ->postJson($this->url(), ['email' => $email, 'role' => $role]);
    }

    /** The token the invitee received, taken from the faked mail. */
    private function token(string $email): string
    {
        $sent = Mail::sent(WorkspaceInvitationMail::class, fn ($mail) => $mail->hasTo($email));

        return $sent->last()->token;
    }

    // --- Recipient ---------------------------------------------------

    public function test_the_invitation_goes_only_to_the_submitted_address(): void
    {
        $this->invite('  Real.Person@Gmail.com ')->assertCreated();

        Mail::assertSentCount(1);
        Mail::assertSent(WorkspaceInvitationMail::class, function (WorkspaceInvitationMail $mail) {
            return $mail->hasTo('real.person@gmail.com')
                && count($mail->to) === 1
                && $mail->cc === []
                && $mail->bcc === []
                && ! $mail->hasTo('invitee@example.test');
        });
    }

    public function test_the_mail_contains_the_workspace_role_and_a_working_link(): void
    {
        $this->invite('guest@gmail.com', 'viewer')->assertCreated();

        Mail::assertSent(WorkspaceInvitationMail::class, function (WorkspaceInvitationMail $mail) {
            $html = $mail->render();

            return $mail->workspaceName === 'Acme'
                && $mail->role === 'viewer'
                && preg_match('/^[A-Za-z0-9]{64}$/', $mail->token) === 1
                && str_ends_with($mail->invitationUrl, '/dashboard#invite='.$mail->token)
                && str_contains($html, 'Acme')
                && str_contains($html, $mail->invitationUrl)
                && $mail->envelope()->subject === 'You are invited to join Acme | DocuMind AI'
                // Only the hash is stored; the token itself never reaches the database.
                && DB::table('workspace_invitations')->where('token_hash', hash('sha256', $mail->token))->exists()
                && ! DB::table('workspace_invitations')->where('token_hash', $mail->token)->exists();
        });
    }

    public function test_no_recipient_override_or_test_address_exists_in_the_application(): void
    {
        $sources = [];

        foreach (['app', 'config', 'routes', 'bootstrap', 'resources/js', 'resources/views'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder))) as $file) {
                if ($file->isFile() && preg_match('/\.(php|vue|js)$/', $file->getFilename())) {
                    $sources[$file->getPathname()] = file_get_contents($file->getPathname());
                }
            }
        }

        $this->assertNotEmpty($sources);

        foreach ($sources as $path => $code) {
            $this->assertStringNotContainsString('alwaysTo', $code, $path);
            $this->assertStringNotContainsString('alwaysReplyTo', $code, $path);
            $this->assertDoesNotMatchRegularExpression('/example\.(test|invalid)/i', $code, $path);
        }
    }

    public function test_tests_cannot_use_a_real_mailer(): void
    {
        $this->assertContains(config('mail.default'), ['array', 'log', 'null']);
        $this->assertNotSame('smtp', config('mail.default'));

        foreach (['phpunit.xml', 'phpunit.pgsql.xml'] as $file) {
            $this->assertMatchesRegularExpression(
                '/<env name="MAIL_MAILER" value="array" force="true"\/>/',
                file_get_contents(base_path($file)),
                $file
            );
        }
    }

    public function test_a_mail_failure_revokes_the_invitation_and_reports_it(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

        $this->invite('guest@gmail.com')->assertStatus(503);

        $this->assertNotNull(DB::table('workspace_invitations')->first()->revoked_at);
    }

    // --- Roles and validation ---------------------------------------

    public function test_only_member_and_viewer_roles_can_be_granted_by_invitation(): void
    {
        foreach (['owner', 'admin', 'superuser'] as $role) {
            $this->invite('x@gmail.com', $role)->assertUnprocessable();
        }

        $this->invite('not-an-email')->assertUnprocessable();
        Mail::assertNothingSent();
    }

    public function test_only_owners_and_admins_can_invite_and_see_invitations(): void
    {
        $this->invite('a@gmail.com', 'member', $this->admin)->assertCreated();
        $this->invite('b@gmail.com', 'member', $this->member)->assertForbidden();
        $this->actingAs($this->member)->getJson($this->url())->assertForbidden();
        $this->actingAs($this->admin)->getJson($this->url())->assertOk()->assertJsonCount(1, 'data');
        Mail::assertSentCount(1);
    }

    public function test_existing_members_are_not_invited_again(): void
    {
        $this->invite($this->member->email)->assertStatus(409);
        Mail::assertNothingSent();
    }

    // --- Acceptance, role, expiration --------------------------------

    public function test_acceptance_assigns_the_invited_role_once(): void
    {
        $guest = User::factory()->create(['email' => 'guest@gmail.com']);
        $this->invite('guest@gmail.com', 'viewer')->assertCreated();
        $token = $this->token('guest@gmail.com');

        $this->actingAs($guest)->postJson('/invitations/accept', ['token' => $token])
            ->assertOk()->assertJsonPath('organization_id', $this->org->id);

        $this->assertSame('viewer', $this->org->roleFor($guest));
        $this->assertNotNull(DB::table('workspace_invitations')->first()->accepted_at);
        $this->postJson('/invitations/accept', ['token' => $token])->assertNotFound();
    }

    public function test_only_the_invited_account_can_accept(): void
    {
        $this->invite('guest@gmail.com')->assertCreated();
        $token = $this->token('guest@gmail.com');
        $other = User::factory()->create(['email' => 'someone.else@gmail.com']);

        $this->actingAs($other)->postJson('/invitations/accept', ['token' => $token])->assertNotFound();
        $this->assertNull($this->org->roleFor($other));
    }

    public function test_expired_revoked_and_unknown_tokens_are_rejected(): void
    {
        $guest = User::factory()->create(['email' => 'guest@gmail.com']);
        $this->invite('guest@gmail.com')->assertCreated();
        $token = $this->token('guest@gmail.com');

        $this->travel(73)->hours();
        $this->actingAs($guest)->postJson('/invitations/accept', ['token' => $token])->assertNotFound();
        $this->assertNull($this->org->roleFor($guest));
        $this->travelBack();

        $this->actingAs($guest)->postJson('/invitations/accept', ['token' => Str::random(64)])->assertNotFound();
        $this->postJson('/invitations/accept', ['token' => 'short'])->assertUnprocessable();
    }

    public function test_an_invitation_is_valid_for_three_days(): void
    {
        $guest = User::factory()->create(['email' => 'guest@gmail.com']);
        $this->invite('guest@gmail.com')->assertCreated();
        $token = $this->token('guest@gmail.com');

        $this->travel(71)->hours();
        $this->actingAs($guest)->postJson('/invitations/accept', ['token' => $token])->assertOk();
        $this->travelBack();
    }

    public function test_inviting_again_resends_and_invalidates_the_previous_link(): void
    {
        $guest = User::factory()->create(['email' => 'guest@gmail.com']);
        $this->invite('guest@gmail.com')->assertCreated();
        $first = $this->token('guest@gmail.com');
        $this->invite('guest@gmail.com')->assertCreated();

        Mail::assertSentCount(2);
        $second = Mail::sent(WorkspaceInvitationMail::class)->last()->token;
        $this->assertNotSame($first, $second);

        $this->actingAs($guest)->postJson('/invitations/accept', ['token' => $first])->assertNotFound();
        $this->postJson('/invitations/accept', ['token' => $second])->assertOk();
    }

    public function test_a_revoked_invitation_cannot_be_accepted(): void
    {
        $guest = User::factory()->create(['email' => 'guest@gmail.com']);
        $id = $this->invite('guest@gmail.com')->json('id');
        $token = $this->token('guest@gmail.com');

        $this->actingAs($this->owner)->deleteJson($this->url("/$id"))->assertNoContent();
        $this->actingAs($guest)->postJson('/invitations/accept', ['token' => $token])->assertNotFound();
    }

    public function test_an_invitation_from_a_removed_inviter_is_not_honoured(): void
    {
        $guest = User::factory()->create(['email' => 'guest@gmail.com']);
        $this->invite('guest@gmail.com', 'member', $this->admin)->assertCreated();
        $token = $this->token('guest@gmail.com');
        $this->org->users()->detach($this->admin->id);

        $this->actingAs($guest)->postJson('/invitations/accept', ['token' => $token])->assertForbidden();
        $this->assertNull($this->org->roleFor($guest));
    }

    public function test_accepting_never_elevates_an_existing_member(): void
    {
        $this->invite('guest@gmail.com', 'member', $this->owner)->assertCreated();
        $token = $this->token('guest@gmail.com');
        $this->member->forceFill(['email' => 'guest@gmail.com'])->save();

        $this->actingAs($this->member)->postJson('/invitations/accept', ['token' => $token]);

        $this->assertSame('member', $this->org->roleFor($this->member));
    }

    // --- Tenant isolation --------------------------------------------

    public function test_another_workspace_cannot_list_or_revoke_these_invitations(): void
    {
        $id = $this->invite('guest@gmail.com')->json('id');

        $this->actingAs($this->rivalOwner)->getJson($this->url())->assertForbidden();
        $this->deleteJson($this->url("/$id"))->assertForbidden();
        // Through the rival's own URL the invitation id does not exist.
        $this->deleteJson($this->url("/$id", $this->rival))->assertNotFound();
        $this->assertNull(DB::table('workspace_invitations')->find($id)->revoked_at);
        $this->getJson($this->url('', $this->rival))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_an_invitation_only_grants_access_to_its_own_workspace(): void
    {
        $guest = User::factory()->create(['email' => 'guest@gmail.com']);
        $this->invite('guest@gmail.com')->assertCreated();
        $token = $this->token('guest@gmail.com');

        $this->actingAs($guest)->postJson('/invitations/accept', ['token' => $token])->assertOk();

        $this->assertNull($this->rival->roleFor($guest));
        $this->getJson('/organizations/'.$this->rival->id.'/documents')->assertForbidden();
    }
}
