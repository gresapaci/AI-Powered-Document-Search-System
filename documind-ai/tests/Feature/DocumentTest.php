<?php

namespace Tests\Feature;

use App\Jobs\GenerateDocumentEmbeddings;
use App\Jobs\ProcessDocument;
use App\Models\Document;
use App\Models\Organization;
use App\Models\User;
use App\Services\PdfExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use RefreshDatabase;

    private function workspace(
        User $user,
        string $role = 'owner'
    ): Organization {

        $organization = Organization::create([
            'name' => 'Test Workspace',
        ]);

        $organization->users()->attach(
            $user->id,
            ['role' => $role]
        );

        return $organization;
    }

    public function test_owner_can_upload_pdf(): void
    {
        Storage::fake('local');
        Queue::fake();

        $user = User::factory()->create();

        $organization = $this->workspace($user);

        $response = $this->actingAs($user)
            ->postJson(
                "/organizations/{$organization->id}/documents",
                [
                    'file' => UploadedFile::fake()
                        ->create(
                            'handbook.pdf',
                            100,
                            'application/pdf'
                        ),

                    'title' => 'Employee Handbook',
                ]
            );

        $response->assertCreated();

        $document = Document::findOrFail(
            $response->json('id')
        );

        $this->assertEquals(
            'pending',
            $document->status
        );

        Storage::disk('local')
            ->assertExists($document->file_path);

        Queue::assertPushed(ProcessDocument::class);
    }

    public function test_viewer_cannot_upload_documents(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();

        $organization = $this->workspace($owner);

        $organization->users()->attach($viewer->id, [
            'role' => 'viewer',
        ]);

        $this->actingAs($viewer)
            ->postJson(
                "/organizations/{$organization->id}/documents",
                []
            )
            ->assertForbidden();
    }

    public function test_non_pdf_file_is_rejected(): void
    {
        $user = User::factory()->create();

        $organization = $this->workspace($user);

        $this->actingAs($user)
            ->postJson(
                "/organizations/{$organization->id}/documents",
                [
                    'file' => UploadedFile::fake()
                        ->create(
                            'document.txt',
                            10,
                            'text/plain'
                        ),
                ]
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_outsider_cannot_list_documents(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();

        $organization = $this->workspace($owner);

        $this->actingAs($outsider)
            ->getJson(
                "/organizations/{$organization->id}/documents"
            )
            ->assertForbidden();
    }

    public function test_cross_organization_access_is_blocked(): void
    {
        Storage::fake('local');
        Queue::fake();

        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $organizationA = $this->workspace($userA);
        $organizationB = $this->workspace($userB);

        $response = $this->actingAs($userB)
            ->postJson(
                "/organizations/{$organizationB->id}/documents",
                [
                    'file' => UploadedFile::fake()
                        ->create(
                            'private.pdf',
                            100,
                            'application/pdf'
                        ),
                ]
            );

        $response->assertCreated();

        $documentId = $response->json('id');

        $this->actingAs($userA)
            ->getJson(
                "/organizations/{$organizationA->id}/documents/{$documentId}"
            )
            ->assertNotFound();

        $this->actingAs($userA)
            ->getJson(
                "/organizations/{$organizationA->id}/documents/{$documentId}/download"
            )
            ->assertNotFound();
    }

    public function test_job_saves_extracted_text(): void
    {
        Storage::fake('local');
        Queue::fake();

        $user = User::factory()->create();

        $organization = $this->workspace($user);

        $response = $this->actingAs($user)
            ->postJson(
                "/organizations/{$organization->id}/documents",
                [
                    'file' => UploadedFile::fake()
                        ->create(
                            'policy.pdf',
                            100,
                            'application/pdf'
                        ),
                ]
            );

        $response->assertCreated();

        $document = Document::findOrFail(
            $response->json('id')
        );

        $extractor = $this->mock(
            PdfExtractionService::class
        );

        $extractor->shouldReceive('extract')
            ->once()
            ->andReturn([
                'text' => 'Annual leave policy',
                'pages' => [
                    [
                        'page_number' => 1,
                        'content' => 'Annual leave policy',
                    ],
                ],
                'page_count' => 1,
                'word_count' => 3,
            ]);

        (new ProcessDocument($document->id))
            ->handle($extractor);

        $document->refresh();

        $this->assertSame(
            'ready',
            $document->status
        );

        $this->assertSame(
            'Annual leave policy',
            $document->extracted_text
        );

        $this->assertSame(1, $document->page_count);

        Queue::assertPushed(GenerateDocumentEmbeddings::class, 1);
    }

    public function test_document_cannot_be_deleted_while_embeddings_are_processing(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();

        $organization = $this->workspace($user);

        $path = "organizations/{$organization->id}/documents/policy.pdf";

        Storage::disk('local')->put($path, 'pdf content');

        // status is "ready", so only the embedding check can return 409.
        $document = $organization->documents()->create([
            'uploaded_by' => $user->id,
            'title' => 'Policy',
            'original_name' => 'policy.pdf',
            'file_path' => $path,
            'mime_type' => 'application/pdf',
            'file_size' => 11,
            'status' => 'ready',
            'embedding_status' => 'processing',
        ]);

        $this->actingAs($user)
            ->deleteJson(
                "/organizations/{$organization->id}/documents/{$document->id}"
            )
            ->assertConflict()
            ->assertJsonPath(
                'message',
                'Document embeddings are being generated.'
            );

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
        ]);

        Storage::disk('local')->assertExists($path);
    }
}
