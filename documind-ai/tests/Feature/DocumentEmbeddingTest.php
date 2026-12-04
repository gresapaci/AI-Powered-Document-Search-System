<?php

namespace Tests\Feature;

use App\Jobs\GenerateDocumentEmbeddings;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DocumentEmbeddingTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_job_marks_document_as_failed(): void
    {
        $organization = Organization::create(['name' => 'Test Workspace']);

        $document = $organization->documents()->create([
            'title' => 'Policy',
            'original_name' => 'policy.pdf',
            'file_path' => 'policy.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 11,
            'status' => 'ready',
            'embedding_status' => 'processing',
        ]);

        (new GenerateDocumentEmbeddings($document->id))
            ->failed(new RuntimeException('API unavailable'));

        $this->assertSame('failed', $document->fresh()->embedding_status);
    }
}
