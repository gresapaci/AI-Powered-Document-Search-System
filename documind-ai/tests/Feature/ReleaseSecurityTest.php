<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regression tests for the final security review: roles, tenant isolation,
 * private storage, upload validation, rate limiting and error responses.
 */
class ReleaseSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Organization $other;

    /** @var array<string, User> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['filesystems.document_disk' => 'local']);

        $this->org = Organization::create(['name' => 'Acme']);
        $this->other = Organization::create(['name' => 'Rival']);

        foreach (['owner', 'admin', 'member', 'viewer'] as $role) {
            $this->users[$role] = User::factory()->create();
            $this->org->users()->attach($this->users[$role]->id, ['role' => $role]);
        }

        $this->users['outsider'] = User::factory()->create();
        $this->users['rival'] = User::factory()->create();
        $this->other->users()->attach($this->users['rival']->id, ['role' => 'owner']);
    }

    private function document(Organization $org, string $title = 'Secret plan')
    {
        $path = "organizations/{$org->id}/documents/".Str::uuid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\nsecret content");

        return $org->documents()->create([
            'uploaded_by' => $this->users['owner']->id, 'title' => $title,
            'original_name' => 'plan.pdf', 'file_path' => $path, 'file_size' => 20,
            'mime_type' => 'application/pdf', 'status' => 'ready', 'embedding_status' => 'ready',
        ]);
    }

    public function test_roles_match_the_policy_for_every_document_action(): void
    {
        $document = $this->document($this->org);
        $base = "/organizations/{$this->org->id}/documents";

        // [role => [view, upload, update, delete]]
        $expected = [
            'owner' => [true, true, true, true],
            'admin' => [true, true, true, true],
            'member' => [true, true, false, false],
            'viewer' => [true, false, false, false],
            'outsider' => [false, false, false, false],
        ];

        foreach ($expected as $role => [$view, $upload, $update, $delete]) {
            $this->actingAs($this->users[$role]);

            $this->assertSame($view ? 200 : 403, $this->get("$base/{$document->id}/download")->getStatusCode(), "$role download");
            $this->assertSame($view ? 200 : 403, $this->getJson($base)->getStatusCode(), "$role list");
            $this->assertSame($update ? 200 : 403, $this->patchJson("$base/{$document->id}", ['title' => 'New'])->getStatusCode(), "$role update");
            $this->assertSame($upload ? 422 : 403, $this->postJson($base, [])->getStatusCode(), "$role upload");

            if (! $delete) {
                $this->assertSame(403, $this->deleteJson("$base/{$document->id}")->getStatusCode(), "$role delete");
            }
        }

        $this->assertDatabaseHas('documents', ['id' => $document->id]);

        $this->actingAs($this->users['admin'])->deleteJson("$base/{$document->id}")->assertSuccessful();
    }

    public function test_documents_of_another_workspace_are_never_reachable(): void
    {
        $secret = $this->document($this->other);
        $rival = $this->users['rival'];
        $mine = $this->org->id;

        // The rival owner is not a member of Acme: the whole workspace is closed.
        $this->actingAs($rival);
        $this->get("/organizations/$mine/documents/{$secret->id}/download")->assertForbidden();

        // A member of Acme asking for the rival's document through Acme's URL.
        $this->actingAs($this->users['owner']);
        foreach (['download', 'preview'] as $action) {
            $this->get("/organizations/$mine/documents/{$secret->id}/$action")->assertNotFound();
        }
        $this->getJson("/organizations/$mine/documents/{$secret->id}")->assertNotFound();
        $this->patchJson("/organizations/$mine/documents/{$secret->id}", ['title' => 'x'])->assertNotFound();
        $this->deleteJson("/organizations/$mine/documents/{$secret->id}")->assertNotFound();
        $this->postJson("/organizations/$mine/documents/{$secret->id}/reprocess")->assertNotFound();

        $this->assertDatabaseHas('documents', ['id' => $secret->id, 'title' => 'Secret plan']);
        Storage::disk('local')->assertExists($secret->file_path);
    }

    public function test_a_member_of_two_workspaces_cannot_mix_their_conversations(): void
    {
        $user = $this->users['owner'];
        $this->other->users()->attach($user->id, ['role' => 'owner']);
        $chat = DB::table('ai_conversations')->insertGetId([
            'organization_id' => $this->org->id, 'user_id' => $user->id, 'title' => 'Private',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson("/organizations/{$this->other->id}/advanced/chats/$chat")->assertNotFound();
        $this->postJson("/organizations/{$this->other->id}/advanced/chats/$chat/send", [
            'question' => 'x', 'mode' => 'ask', 'request_id' => (string) Str::uuid(),
        ])->assertNotFound();
        $this->actingAs($this->users['admin'])
            ->getJson("/organizations/{$this->org->id}/advanced/chats/$chat")->assertNotFound();
    }

    public function test_outsiders_cannot_search_ask_or_use_the_ai_tools(): void
    {
        $id = $this->org->id;
        $this->actingAs($this->users['outsider']);

        $this->postJson("/organizations/$id/search", ['query' => 'plan'])->assertForbidden();
        $this->postJson("/organizations/$id/ask", ['query' => 'plan'])->assertForbidden();
        $this->postJson("/organizations/$id/ask-stream", ['query' => 'plan'])->assertForbidden();
        $this->getJson("/organizations/$id/advanced/chats")->assertForbidden();
        $this->getJson("/organizations/$id/advanced/summaries")->assertForbidden();
        $this->postJson("/organizations/$id/advanced/summaries",
            ['document_id' => 1, 'style' => 'quick'])->assertForbidden();
    }

    public function test_a_viewer_cannot_import_or_see_the_import_tool(): void
    {
        $this->actingAs($this->users['viewer'])
            ->postJson("/organizations/{$this->org->id}/advanced/import", [
                'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
            ])->assertForbidden();
    }

    public function test_uploads_must_be_real_pdfs_within_the_size_limit(): void
    {
        $this->actingAs($this->users['member']);
        $url = "/organizations/{$this->org->id}/documents";

        // Script, executable and office files are not PDFs.
        foreach (['shell.php' => 'application/x-httpd-php', 'run.exe' => 'application/x-msdownload',
            'page.html' => 'text/html', 'notes.txt' => 'text/plain'] as $name => $mime) {
            $this->postJson($url, ['file' => UploadedFile::fake()->create($name, 5, $mime)])
                ->assertStatus(422)->assertJsonValidationErrors('file');
        }

        $this->postJson($url, ['file' => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')])
            ->assertStatus(422);

        $this->postJson($url, ['file' => UploadedFile::fake()->create('notes.docx', 10)])
            ->assertStatus(422);

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_registration_is_rate_limited(): void
    {
        $statuses = [];

        for ($i = 0; $i < 12; $i++) {
            $statuses[] = $this->postJson('/register', [])->status();
        }

        $this->assertContains(429, $statuses);
        $this->assertSame(422, $statuses[0]);
    }

    public function test_the_ai_endpoints_stay_rate_limited(): void
    {
        $this->actingAs($this->users['owner']);
        $limited = [
            ['/ask', 5], ['/ask-stream', 5], ['/search', 20],
            ['/advanced/summaries', 5], ['/advanced/import', 5],
        ];

        foreach ($limited as [$path]) {
            $route = collect(Route::getRoutes()->getRoutes())
                ->first(fn ($r) => str_ends_with($r->uri(), 'organizations/{organization}'.$path)
                    && in_array('POST', $r->methods(), true));

            $this->assertNotNull($route, $path);
            $this->assertNotEmpty(
                array_filter($route->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'throttle:')),
                "$path must be throttled"
            );
        }
    }

    public function test_production_errors_do_not_leak_internals(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_release_boom', fn () => throw new \RuntimeException('db password=hunter2'));

        $response = $this->getJson('/_release_boom');

        $response->assertStatus(500);
        $this->assertStringNotContainsString('hunter2', $response->getContent());
        $this->assertArrayNotHasKey('trace', $response->json());
        $this->assertArrayNotHasKey('file', $response->json());
    }

    public function test_the_production_template_keeps_debug_off_and_secrets_empty(): void
    {
        $template = str_replace("\r\n", "\n", file_get_contents(base_path('../.env.production.example')));

        $this->assertMatchesRegularExpression('/^APP_DEBUG=false$/m', $template);
        $this->assertMatchesRegularExpression('/^APP_ENV=production$/m', $template);
        $this->assertMatchesRegularExpression('/^SESSION_SECURE_COOKIE=true$/m', $template);
        $this->assertMatchesRegularExpression('/^APP_KEY=$/m', $template);
        $this->assertDoesNotMatchRegularExpression('/AIza[0-9A-Za-z_-]{20,}/', $template);
    }

    public function test_documents_are_stored_on_a_private_disk(): void
    {
        $this->assertSame('local', config('filesystems.document_disk'));
        $this->assertNotSame('public', config('filesystems.document_disk'));
        $this->assertDirectoryDoesNotExist(public_path('storage'));
    }
}
