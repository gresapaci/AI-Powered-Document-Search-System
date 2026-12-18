<?php

namespace Tests\Feature;

use App\Jobs\SendFeedbackNotification;
use App\Mail\FeedbackReceivedMail;
use App\Models\Feedback;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FeedbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['queue.default' => 'sync']);
        config([
            'feedback.admin_user_ids' => [],
            'feedback.notification_email' => 'inbox@platform.test',
        ]);
        RateLimiter::clear('fb-m:127.0.0.1');
        RateLimiter::clear('fb-h:127.0.0.1');
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Ada Visitor',
            'email' => 'ada@visitor.test',
            'rating' => 5,
            'category' => 'general',
            'message' => 'The citations made it easy to verify every answer.',
        ], $override);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['email' => 'boss@platform.test']);
        config(['feedback.admin_user_ids' => [$user->id]]);

        return $user;
    }

    // ---- submission -------------------------------------------------

    public function test_guest_can_submit_feedback_and_it_is_persisted(): void
    {
        Mail::fake();

        $this->postJson('/feedback', $this->payload())
            ->assertCreated()
            ->assertJsonPath('message', 'Thank you for your feedback! Your input helps us improve DocuMind AI.');

        $this->assertDatabaseHas('feedback', [
            'user_id' => null,
            'name' => 'Ada Visitor',
            'email' => 'ada@visitor.test',
            'rating' => 5,
            'category' => 'general',
            'status' => 'new',
        ]);
    }

    public function test_name_and_email_are_optional(): void
    {
        $this->postJson('/feedback', $this->payload(['name' => '', 'email' => '']))
            ->assertCreated();

        $this->assertDatabaseHas('feedback', ['name' => null, 'email' => null]);
    }

    public function test_signed_in_user_feedback_is_linked_to_the_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/feedback', $this->payload())->assertCreated();

        $this->assertDatabaseHas('feedback', ['user_id' => $user->id]);
    }

    public function test_client_cannot_set_status_or_user_id(): void
    {
        $other = User::factory()->create();

        $this->postJson('/feedback', $this->payload(['status' => 'resolved', 'user_id' => $other->id]))
            ->assertCreated();

        $this->assertDatabaseHas('feedback', ['status' => 'new', 'user_id' => null]);
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_feedback_is_rejected_and_not_stored(array $override, string $field): void
    {
        $this->postJson('/feedback', $this->payload($override))
            ->assertStatus(422)
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('feedback', 0);
    }

    public static function invalidPayloads(): array
    {
        return [
            'missing rating' => [['rating' => null], 'rating'],
            'rating too high' => [['rating' => 6], 'rating'],
            'rating zero' => [['rating' => 0], 'rating'],
            'rating not a number' => [['rating' => 'five'], 'rating'],
            'missing category' => [['category' => null], 'category'],
            'unknown category' => [['category' => 'hacking'], 'category'],
            'missing message' => [['message' => ''], 'message'],
            'message too short' => [['message' => 'ok'], 'message'],
            'message too long' => [['message' => str_repeat('a', 2001)], 'message'],
            'bad email' => [['email' => 'not-an-email'], 'email'],
            'name too long' => [['name' => str_repeat('n', 101)], 'name'],
        ];
    }

    public function test_message_at_the_limit_is_accepted(): void
    {
        $this->postJson('/feedback', $this->payload(['message' => str_repeat('a', 2000)]))
            ->assertCreated();
    }

    // ---- XSS --------------------------------------------------------

    public function test_markup_is_stripped_before_storage(): void
    {
        $this->postJson('/feedback', $this->payload([
            'name' => '<script>alert(1)</script>Eve',
            'message' => 'Nice <img src=x onerror=alert(1)> product <b>really</b> good',
        ]))->assertCreated();

        $row = Feedback::first();
        $this->assertStringNotContainsString('<', $row->name);
        $this->assertStringNotContainsString('<', $row->message);
        $this->assertStringContainsString('product really good', $row->message);
    }

    // ---- spam -------------------------------------------------------

    public function test_honeypot_submission_looks_successful_but_is_discarded(): void
    {
        Mail::fake();

        $this->postJson('/feedback', $this->payload(['website' => 'http://spam.test']))
            ->assertCreated();

        $this->assertDatabaseCount('feedback', 0);
    }

    public function test_duplicate_submissions_are_stored_once(): void
    {
        Cache::flush();

        $this->postJson('/feedback', $this->payload())->assertCreated();
        $this->postJson('/feedback', $this->payload())->assertCreated();

        $this->assertDatabaseCount('feedback', 1);
    }

    public function test_rate_limit_blocks_rapid_submissions(): void
    {
        foreach (range(1, 3) as $i) {
            $this->postJson('/feedback', $this->payload(['message' => "Different message number {$i} here"]))
                ->assertCreated();
        }

        $this->postJson('/feedback', $this->payload(['message' => 'One more different message here']))
            ->assertStatus(429);

        $this->assertDatabaseCount('feedback', 3);
    }

    public function test_route_is_csrf_protected_and_throttled(): void
    {
        $route = Route::getRoutes()->match(
            Request::create('/feedback', 'POST')
        );
        $middleware = app('router')->gatherRouteMiddleware($route);

        $this->assertContains('throttle:feedback', $middleware);
        $this->assertContains('web', $middleware);
        $this->assertContains(
            PreventRequestForgery::class,
            app(Kernel::class)->getMiddlewareGroups()['web']
        );
    }

    // ---- notification -----------------------------------------------

    public function test_notification_is_emailed_with_minimal_personal_data(): void
    {
        Mail::fake();

        $this->postJson('/feedback', $this->payload(['rating' => 4, 'category' => 'bug']))
            ->assertCreated();

        Mail::assertSent(FeedbackReceivedMail::class, function ($mail) {
            $html = $mail->render();

            return $mail->hasTo('inbox@platform.test')
                && str_contains($html, 'Bug Report')
                && str_contains($html, 'The citations made it easy')
                && str_contains($html, '4/5')
                && ! str_contains($html, 'ada@visitor.test')
                && ! str_contains($html, 'Ada Visitor');
        });
    }

    public function test_notification_goes_through_brevo_over_https(): void
    {
        config([
            'mail.default' => 'brevo',
            'mail.mailers.brevo.key' => 'test-api-key-123',
            'mail.from.address' => 'sender@platform.test',
        ]);
        Mail::purge();
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => '<1@x>'], 201)]);

        $this->postJson('/feedback', $this->payload())->assertCreated();

        Http::assertSent(fn ($r) => $r->url() === 'https://api.brevo.com/v3/smtp/email'
            && $r->hasHeader('api-key', 'test-api-key-123')
            && $r['to'][0]['email'] === 'inbox@platform.test'
            && str_contains($r['htmlContent'], 'The citations made it easy'));
    }

    public function test_failed_notification_never_loses_feedback_or_breaks_the_response(): void
    {
        config([
            'mail.default' => 'brevo',
            'mail.mailers.brevo.key' => 'test-api-key-123',
            'mail.from.address' => 'sender@platform.test',
        ]);
        Mail::purge();
        Http::fake(['api.brevo.com/*' => Http::response(['code' => 'unauthorized', 'message' => 'Key not found'], 401)]);
        Log::spy();

        $this->postJson('/feedback', $this->payload())
            ->assertCreated()
            ->assertJsonMissing(['unauthorized'])
            ->assertJsonMissing(['Key not found']);

        $this->assertDatabaseCount('feedback', 1);
        Log::shouldHaveReceived('warning')->withArgs(
            fn ($message, $context = []) => $message === 'feedback.notification_failed'
                && ! str_contains(json_encode($context), 'ada@visitor.test')
        )->once();
    }

    public function test_queue_dispatch_failure_does_not_lose_feedback(): void
    {
        $this->app->bind(Dispatcher::class, fn () => throw new \RuntimeException('queue down'));
        Log::spy();

        $this->postJson('/feedback', $this->payload())->assertCreated();

        $this->assertDatabaseCount('feedback', 1);
    }

    public function test_no_notification_when_no_recipient_is_configured(): void
    {
        config(['feedback.notification_email' => null]);
        Mail::fake();

        $this->postJson('/feedback', $this->payload())->assertCreated();

        Mail::assertNothingSent();
        $this->assertDatabaseCount('feedback', 1);
    }

    public function test_notification_job_dispatched_on_submission(): void
    {
        Queue::fake();

        $this->postJson('/feedback', $this->payload())->assertCreated();

        Queue::assertPushed(SendFeedbackNotification::class);
    }

    // ---- administration ---------------------------------------------

    public function test_guest_cannot_access_feedback_administration(): void
    {
        $f = Feedback::factory()->create();

        $this->getJson('/platform/feedback')->assertUnauthorized();
        $this->patchJson("/platform/feedback/{$f->id}", ['status' => 'resolved'])->assertUnauthorized();
    }

    public function test_regular_user_is_forbidden(): void
    {
        $f = Feedback::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/platform/feedback')->assertForbidden();
        $this->actingAs($user)->patchJson("/platform/feedback/{$f->id}", ['status' => 'resolved'])->assertForbidden();
        $this->assertSame('new', $f->fresh()->status);
    }

    public function test_workspace_owners_and_admins_are_not_platform_admins(): void
    {
        $owner = User::factory()->create();
        $org = Organization::create(['name' => 'Acme', 'owner_id' => $owner->id]);
        $org->users()->attach($owner->id, ['role' => 'owner']);
        $admin = User::factory()->create();
        $org->users()->attach($admin->id, ['role' => 'admin']);

        foreach ([$owner, $admin] as $u) {
            $this->actingAs($u)->getJson('/platform/feedback')->assertForbidden();
            $this->getJson('/auth/user')->assertJsonPath('is_platform_admin', false);
        }
    }

    public function test_admin_is_decided_by_account_id_only(): void
    {
        $admin = $this->admin();

        $this->assertTrue($admin->fresh()->isPlatformAdmin());

        // Same email, different account: not an administrator.
        config(['feedback.admin_user_ids' => [$admin->id + 1000]]);
        $this->assertFalse($admin->fresh()->isPlatformAdmin());

        // An unsaved model can never be an administrator, whatever its id.
        config(['feedback.admin_user_ids' => [5]]);
        $this->assertFalse(User::factory()->make(['id' => 5])->isPlatformAdmin());
    }

    public function test_nobody_is_admin_when_not_configured(): void
    {
        $user = User::factory()->create(['email' => 'boss@platform.test']);
        config(['feedback.admin_user_ids' => []]);

        $this->actingAs($user)->getJson('/platform/feedback')->assertForbidden();
        $this->getJson('/auth/user')->assertJsonPath('is_platform_admin', false);
    }

    public function test_changing_the_email_neither_grants_nor_removes_admin(): void
    {
        $admin = $this->admin();
        $admin->update(['email' => 'renamed@platform.test']);
        $this->assertTrue($admin->fresh()->isPlatformAdmin());

        $other = User::factory()->create(['email' => 'other@platform.test']);
        $other->update(['email' => 'boss@platform.test']); // takes over the old address
        $this->assertFalse($other->fresh()->isPlatformAdmin());
    }

    public function test_registration_cannot_grant_platform_admin(): void
    {
        $admin = $this->admin();
        auth()->logout();

        $this->postJson('/register', [
            'name' => 'Mallory',
            'email' => 'mallory@platform.test',
            'password' => 'a-Strong-pass-123!',
            'password_confirmation' => 'a-Strong-pass-123!',
            // Attempts to claim the admin identity / privileges:
            'id' => $admin->id,
            'is_platform_admin' => true,
            'role' => 'admin',
        ])->assertSuccessful();

        $mallory = User::where('email', 'mallory@platform.test')->firstOrFail();
        $this->assertNotSame($admin->id, $mallory->id);
        $this->assertFalse($mallory->isPlatformAdmin());
        $this->getJson('/platform/feedback')->assertForbidden();
        $this->getJson('/auth/user')->assertJsonPath('is_platform_admin', false);
    }

    public function test_registering_the_admins_email_is_impossible_and_harmless(): void
    {
        $this->admin();
        auth()->logout();

        $this->postJson('/register', [
            'name' => 'Mallory',
            'email' => 'BOSS@platform.test',
            'password' => 'a-Strong-pass-123!',
            'password_confirmation' => 'a-Strong-pass-123!',
        ])->assertStatus(422);
    }

    public function test_profile_update_cannot_grant_platform_admin(): void
    {
        $this->admin();
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/user/profile-information', [
            'name' => 'Renamed',
            'email' => 'boss@platform.test.changed@example.test',
            'id' => 1,
            'is_platform_admin' => true,
        ]);
        $this->actingAs($user)->putJson('/user/profile-information', [
            'name' => 'Renamed',
            'email' => $user->email,
            'id' => 1,
            'is_platform_admin' => true,
        ]);

        $fresh = $user->fresh();
        $this->assertSame($user->id, $fresh->id);
        $this->assertFalse($fresh->isPlatformAdmin());
        $this->getJson('/platform/feedback')->assertForbidden();
    }

    public function test_workspace_roles_never_grant_platform_admin_even_for_the_owner_of_every_workspace(): void
    {
        $user = User::factory()->create();
        foreach (['Alpha', 'Beta'] as $name) {
            $org = Organization::create(['name' => $name, 'owner_id' => $user->id]);
            $org->users()->attach($user->id, ['role' => 'owner']);
        }

        $this->actingAs($user)->getJson('/platform/feedback')->assertForbidden();
        $this->patchJson('/platform/feedback/'.Feedback::factory()->create()->id, ['status' => 'resolved'])
            ->assertForbidden();
    }

    public function test_workspace_permissions_are_unchanged_for_a_platform_admin(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create();
        $org = Organization::create(['name' => 'Private', 'owner_id' => $owner->id]);
        $org->users()->attach($owner->id, ['role' => 'owner']);

        // Platform administrator status grants no access to others' workspaces.
        $this->actingAs($admin)->getJson("/organizations/{$org->id}")->assertForbidden();
        $this->getJson("/organizations/{$org->id}/documents")->assertForbidden();
    }

    public function test_admin_id_configuration_is_parsed_strictly(): void
    {
        $original = $_ENV['PLATFORM_ADMIN_USER_IDS'] ?? null;
        $_ENV['PLATFORM_ADMIN_USER_IDS'] = $_SERVER['PLATFORM_ADMIN_USER_IDS'] = ' 3, 07 ,abc,-1,0,4.5,,3,1e3,admin@x.test ';
        putenv('PLATFORM_ADMIN_USER_IDS= 3, 07 ,abc,-1,0,4.5,,3,1e3,admin@x.test ');

        try {
            $ids = (require config_path('feedback.php'))['admin_user_ids'];
            $this->assertSame([3, 7], $ids);

            foreach (['', '   ', ',', 'abc'] as $empty) {
                $_ENV['PLATFORM_ADMIN_USER_IDS'] = $_SERVER['PLATFORM_ADMIN_USER_IDS'] = $empty;
                putenv('PLATFORM_ADMIN_USER_IDS='.$empty);
                $this->assertSame([], (require config_path('feedback.php'))['admin_user_ids'], "'{$empty}'");
            }
        } finally {
            if ($original === null) {
                unset($_ENV['PLATFORM_ADMIN_USER_IDS'], $_SERVER['PLATFORM_ADMIN_USER_IDS']);
                putenv('PLATFORM_ADMIN_USER_IDS');
            } else {
                $_ENV['PLATFORM_ADMIN_USER_IDS'] = $_SERVER['PLATFORM_ADMIN_USER_IDS'] = $original;
                putenv('PLATFORM_ADMIN_USER_IDS='.$original);
            }
        }
    }

    public function test_default_configuration_has_no_platform_admins_and_no_email_based_setting(): void
    {
        $config = require config_path('feedback.php');

        $this->assertArrayNotHasKey('admin_emails', $config);
        $this->assertStringNotContainsString('PLATFORM_ADMIN_EMAILS', file_get_contents(base_path('.env.example')));
        $this->assertStringNotContainsString('PLATFORM_ADMIN_EMAILS', file_get_contents(base_path('../.env.production.example')));
    }

    public function test_notification_email_is_independent_of_admin_access(): void
    {
        config(['feedback.notification_email' => 'inbox@platform.test']);
        $inboxOwner = User::factory()->create(['email' => 'inbox@platform.test']);

        // Receiving notifications does not make an account an administrator.
        $this->actingAs($inboxOwner)->getJson('/platform/feedback')->assertForbidden();
    }

    public function test_platform_admin_sees_stats_and_paginated_list(): void
    {
        Feedback::factory()->create(['rating' => 5, 'category' => 'bug', 'message' => 'Alpha message long enough']);
        Feedback::factory()->create(['rating' => 3, 'category' => 'bug', 'message' => 'Beta message long enough']);
        Feedback::factory()->create(['rating' => 1, 'category' => 'ux', 'status' => 'resolved', 'message' => 'Gamma message long enough']);
        Feedback::factory()->count(14)->create();

        $r = $this->actingAs($this->admin())->getJson('/platform/feedback')->assertOk();

        $r->assertJsonPath('stats.total', 17)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(15, 'data')
            ->assertJsonStructure(['stats' => ['average_rating', 'new', 'ratings', 'categories']]);
        $this->assertEqualsWithDelta(
            round(Feedback::avg('rating'), 2),
            $r->json('stats.average_rating'),
            0.001
        );
        $this->assertSame(16, $r->json('stats.new'));
    }

    public function test_admin_filters_and_search(): void
    {
        Feedback::factory()->create(['rating' => 5, 'category' => 'bug', 'status' => 'new', 'name' => 'Zed', 'message' => 'Alpha findable text here']);
        Feedback::factory()->create(['rating' => 3, 'category' => 'ux', 'status' => 'reviewed', 'message' => 'Beta other text here']);

        $a = $this->actingAs($this->admin());

        $this->assertCount(1, $a->getJson('/platform/feedback?category=bug')->json('data'));
        $this->assertCount(1, $a->getJson('/platform/feedback?rating=3')->json('data'));
        $this->assertCount(1, $a->getJson('/platform/feedback?status=reviewed')->json('data'));
        $this->assertCount(1, $a->getJson('/platform/feedback?q=findable')->json('data'));
        $this->assertCount(1, $a->getJson('/platform/feedback?q=ZED')->json('data'));
        $this->assertCount(0, $a->getJson('/platform/feedback?q=%25')->json('data'));
        $a->getJson('/platform/feedback?category=nope')->assertStatus(422);
        // Stats stay global regardless of filters.
        $this->assertSame(2, $a->getJson('/platform/feedback?category=bug')->json('stats.total'));
    }

    public function test_admin_can_mark_reviewed_and_resolved_but_not_invalid(): void
    {
        $f = Feedback::factory()->create();
        $a = $this->actingAs($this->admin());

        $a->patchJson("/platform/feedback/{$f->id}", ['status' => 'reviewed'])->assertOk()->assertJsonPath('status', 'reviewed');
        $a->patchJson("/platform/feedback/{$f->id}", ['status' => 'resolved'])->assertOk();
        $this->assertSame('resolved', $f->fresh()->status);
        $a->patchJson("/platform/feedback/{$f->id}", ['status' => 'deleted'])->assertStatus(422);
        $a->patchJson("/platform/feedback/{$f->id}", ['status' => 'resolved', 'message' => 'tampered'])->assertOk();
        $this->assertNotSame('tampered', $f->fresh()->message);
    }

    public function test_feedback_is_not_publicly_readable(): void
    {
        Feedback::factory()->create();

        foreach (['/platform/feedback', '/feedback', '/feedback/1', '/admin/feedback'] as $url) {
            $expected = $url === '/feedback' ? 405 : (str_contains($url, 'platform') ? 302 : 404);
            $this->get($url)->assertStatus($expected);
        }
    }

    public function test_feedback_survives_user_deletion(): void
    {
        $user = User::factory()->create();
        $f = Feedback::factory()->create(['user_id' => $user->id]);

        $user->delete();

        $this->assertNull($f->fresh()->user_id);
    }
}
