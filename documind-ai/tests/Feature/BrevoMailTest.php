<?php

namespace Tests\Feature;

use App\Mail\BrevoTransport;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The Brevo HTTPS transport. Every external request is faked and stray
 * requests fail the test, so nothing here can reach Brevo or an SMTP server.
 */
class BrevoMailTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://api.brevo.com/v3/smtp/email';

    private Organization $org;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'mail.default' => 'brevo',
            'mail.mailers.brevo.key' => 'test-api-key-123',
            'mail.from.address' => 'noreply@docs.test',
            'mail.from.name' => 'DocuMind AI',
            'app.debug' => false,
        ]);
        Mail::purge();

        $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
        $this->org = Organization::create(['name' => 'Acme']);
        $this->org->users()->attach($this->owner->id, ['role' => 'owner']);
    }

    private function invite(string $email = 'Real.Person@Gmail.com', string $role = 'viewer')
    {
        return $this->actingAs($this->owner)->postJson(
            "/organizations/{$this->org->id}/advanced/invitations",
            ['email' => $email, 'role' => $role]
        );
    }

    private function sent(): array
    {
        return Http::recorded()->map(fn (array $pair) => $pair[0])->all();
    }

    public function test_the_invitation_is_delivered_through_the_brevo_https_api(): void
    {
        Http::fake([self::ENDPOINT => Http::response(['messageId' => '<abc@brevo>'], 201)]);

        $this->invite()->assertCreated();

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $request->url() === self::ENDPOINT
                && $request->method() === 'POST'
                && $request->header('api-key') === ['test-api-key-123']
                && $body['sender'] === ['email' => 'noreply@docs.test', 'name' => 'DocuMind AI']
                && $body['to'] === [['email' => 'real.person@gmail.com']]
                && ! isset($body['cc'], $body['bcc'])
                && $body['subject'] === 'You are invited to join Acme | DocuMind AI'
                && str_contains($body['htmlContent'], 'Olivia Owner')
                && str_contains($body['htmlContent'], 'Acme')
                && preg_match('~/dashboard#invite=([A-Za-z0-9]{64})~', $body['htmlContent'], $link) === 1
                // The emailed token is the one whose hash is stored.
                && DB::table('workspace_invitations')->where('token_hash', hash('sha256', $link[1]))->exists();
        });
    }

    public function test_the_invitation_link_still_works_after_a_brevo_delivery(): void
    {
        Http::fake([self::ENDPOINT => Http::response(['messageId' => 'x'], 201)]);
        $guest = User::factory()->create(['email' => 'guest@gmail.com']);

        $this->invite('guest@gmail.com', 'member')->assertCreated();
        preg_match('~#invite=([A-Za-z0-9]{64})~', $this->sent()[0]['htmlContent'] ?? $this->sent()[0]->data()['htmlContent'], $m);

        $this->actingAs($guest)->postJson('/invitations/accept', ['token' => $m[1]])->assertOk();
        $this->assertSame('member', $this->org->roleFor($guest));
    }

    public function test_an_api_failure_revokes_the_invitation_without_leaking_details(): void
    {
        Http::fake([self::ENDPOINT => Http::response(
            ['code' => 'unauthorized', 'message' => 'Key test-api-key-123 is invalid for real.person@gmail.com'],
            401
        )]);
        Log::spy();

        $response = $this->invite()->assertStatus(503);

        $this->assertNotNull(DB::table('workspace_invitations')->first()->revoked_at);

        foreach (['test-api-key-123', 'real.person@gmail.com', 'brevo', 'unauthorized'] as $secret) {
            $this->assertStringNotContainsStringIgnoringCase($secret, $response->getContent());
        }

        Log::shouldHaveReceived('warning')->withArgs(
            fn (string $message, array $context) => $message === 'mail.brevo_failed'
                && $context === ['http_status' => 401, 'code' => 'unauthorized']
        )->once();
    }

    public function test_a_transient_rate_limit_is_retried_once(): void
    {
        Http::fake([self::ENDPOINT => Http::sequence()
            ->push(['code' => 'too_many_requests'], 429)
            ->push(['messageId' => 'ok'], 201)]);

        $this->invite()->assertCreated();

        Http::assertSentCount(2);
        $this->assertNull(DB::table('workspace_invitations')->first()->revoked_at);
    }

    public function test_an_unreachable_api_fails_cleanly_after_a_bounded_retry(): void
    {
        $attempts = 0;
        Http::fake([self::ENDPOINT => function () use (&$attempts) {
            $attempts++;

            throw new ConnectionException('cURL error 6: could not resolve host api.brevo.com');
        }]);

        $response = $this->invite()->assertStatus(503);

        $this->assertSame(2, $attempts);
        $this->assertStringNotContainsString('cURL', $response->getContent());
        $this->assertNotNull(DB::table('workspace_invitations')->first()->revoked_at);
    }

    public function test_a_missing_api_key_never_sends_a_request(): void
    {
        config(['mail.mailers.brevo.key' => null]);
        Mail::purge();
        Http::fake();

        $this->invite()->assertStatus(503);

        Http::assertNothingSent();
        $this->assertNotNull(DB::table('workspace_invitations')->first()->revoked_at);
    }

    public function test_other_mail_and_notifications_use_the_same_transport(): void
    {
        Http::fake([self::ENDPOINT => Http::response(['messageId' => 'x'], 201)]);

        // A framework-style notification, as password reset or verification use.
        $notification = new class extends Notification
        {
            public function via(): array
            {
                return ['mail'];
            }

            public function toMail(): MailMessage
            {
                return (new MailMessage)->subject('Reset your password')
                    ->line('Click the button.')->action('Reset', 'https://app.test/reset/abc');
            }
        };

        \Illuminate\Support\Facades\Notification::route('mail', 'user@gmail.com')->notify($notification);

        Http::assertSent(fn (Request $r) => $r->data()['to'] === [['email' => 'user@gmail.com']]
            && $r->data()['subject'] === 'Reset your password'
            && str_contains($r->data()['htmlContent'], 'https://app.test/reset/abc')
            && isset($r->data()['textContent']));
    }

    public function test_cc_bcc_reply_to_and_attachments_are_mapped(): void
    {
        Http::fake([self::ENDPOINT => Http::response(['messageId' => 'x'], 201)]);

        Mail::raw('Plain body', function ($message) {
            $message->to('a@gmail.com', 'Ann')->cc('b@gmail.com')->bcc('c@gmail.com')
                ->replyTo('r@gmail.com')->subject('Hello')
                ->attachData('file-bytes', 'note.txt', ['mime' => 'text/plain']);
        });

        Http::assertSent(function (Request $r) {
            $d = $r->data();

            return $d['to'] === [['email' => 'a@gmail.com', 'name' => 'Ann']]
                && $d['cc'] === [['email' => 'b@gmail.com']]
                && $d['bcc'] === [['email' => 'c@gmail.com']]
                && $d['replyTo'] === ['email' => 'r@gmail.com']
                && $d['textContent'] === 'Plain body'
                && $d['attachment'] === [['name' => 'note.txt', 'content' => base64_encode('file-bytes')]];
        });
    }

    public function test_smtp_stays_available_for_local_development(): void
    {
        $this->assertSame('smtp', config('mail.mailers.smtp.transport'));
        $this->assertSame('brevo', config('mail.mailers.brevo.transport'));
        $this->assertInstanceOf(BrevoTransport::class, Mail::mailer('brevo')->getSymfonyTransport());

        $example = str_replace("\r\n", "\n", file_get_contents(base_path('.env.example')));
        $this->assertStringContainsString('# MAIL_HOST=smtp.gmail.com', $example);
        $this->assertStringContainsString('# BREVO_API_KEY=', $example);
        $this->assertDoesNotMatchRegularExpression('/xkeysib-[A-Za-z0-9-]{20,}/', $example);

        $production = str_replace("\r\n", "\n", file_get_contents(base_path('../.env.production.example')));
        $this->assertMatchesRegularExpression('/^MAIL_MAILER=brevo$/m', $production);
        $this->assertMatchesRegularExpression('/^BREVO_API_KEY=$/m', $production);
    }

    public function test_the_default_test_mailer_is_still_the_array_driver(): void
    {
        // Brevo is enabled only inside this class; everything else stays offline.
        $this->assertSame('array', file_exists(base_path('phpunit.xml'))
            ? (preg_match('/MAIL_MAILER" value="(\w+)"/', file_get_contents(base_path('phpunit.xml')), $m) ? $m[1] : null)
            : null);
    }
}
