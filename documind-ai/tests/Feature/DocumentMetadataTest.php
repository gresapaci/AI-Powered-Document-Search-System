<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentMetadataTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    private User $member;

    private User $viewer;

    private User $outsider;

    private Organization $organization;

    private Document $document;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->admin = User::factory()->create();
        $this->member = User::factory()->create();
        $this->viewer = User::factory()->create();
        $this->outsider = User::factory()->create();

        $this->organization = Organization::create([
            'name' => 'Document Metadata Workspace',
        ]);

        $this->organization->users()->attach([
            $this->owner->id => ['role' => 'owner'],
            $this->admin->id => ['role' => 'admin'],
            $this->member->id => ['role' => 'member'],
            $this->viewer->id => ['role' => 'viewer'],
        ]);

        $this->document = $this->organization
            ->documents()
            ->create([
                'uploaded_by' => $this->owner->id,
                'title' => 'Original Title',
                'original_name' => 'original.pdf',
                'file_path' => 'documents/original.pdf',
                'mime_type' => 'application/pdf',
                'file_size' => 1024,
                'author' => 'Original Author',
                'document_date' => '2026-12-01',
                'status' => 'ready',
                'embedding_status' => 'ready',
            ]);
    }

    private function endpoint(): string
    {
        return "/organizations/{$this->organization->id}/documents/{$this->document->id}";
    }

    private function metadata(): array
    {
        return [
            'title' => 'Updated Title',
            'author' => 'Updated Author',
            'document_date' => '2026-12-10',
        ];
    }

    public function test_owner_can_update_metadata(): void
    {
        $this->actingAs($this->owner)
            ->patchJson(
                $this->endpoint(),
                $this->metadata()
            )
            ->assertOk()
            ->assertJsonPath(
                'title',
                'Updated Title'
            )
            ->assertJsonPath(
                'author',
                'Updated Author'
            )
            ->assertJsonPath(
                'document_date',
                '2026-12-10'
            );

        $this->assertDatabaseHas('documents', [
            'id' => $this->document->id,
            'title' => 'Updated Title',
            'author' => 'Updated Author',
        ]);
    }

    public function test_admin_can_update_metadata(): void
    {
        $this->actingAs($this->admin)
            ->patchJson(
                $this->endpoint(),
                $this->metadata()
            )
            ->assertOk();
    }

    public function test_member_cannot_update_metadata(): void
    {
        $this->actingAs($this->member)
            ->patchJson(
                $this->endpoint(),
                $this->metadata()
            )
            ->assertForbidden();
    }

    public function test_viewer_cannot_update_metadata(): void
    {
        $this->actingAs($this->viewer)
            ->patchJson(
                $this->endpoint(),
                $this->metadata()
            )
            ->assertForbidden();
    }

    public function test_outsider_cannot_update_metadata(): void
    {
        $this->actingAs($this->outsider)
            ->patchJson(
                $this->endpoint(),
                $this->metadata()
            )
            ->assertForbidden();
    }

    public function test_viewer_can_view_document_details(): void
    {
        $this->actingAs($this->viewer)
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath(
                'title',
                'Original Title'
            )
            ->assertJsonMissingPath('file_path')
            ->assertJsonMissingPath('extracted_text');
    }

    public function test_title_is_required(): void
    {
        $this->actingAs($this->owner)
            ->patchJson($this->endpoint(), [
                'title' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');
    }

    public function test_invalid_date_is_rejected(): void
    {
        $this->actingAs($this->owner)
            ->patchJson($this->endpoint(), [
                'title' => 'Valid Title',
                'document_date' => 'invalid-date',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document_date');
    }

    public function test_optional_metadata_can_be_removed(): void
    {
        $this->actingAs($this->owner)
            ->patchJson($this->endpoint(), [
                'title' => 'Original Title',
                'author' => null,
                'document_date' => null,
            ])
            ->assertOk();

        $document = $this->document->fresh();

        $this->assertNull($document->author);
        $this->assertNull($document->document_date);
    }

    public function test_metadata_update_preserves_file_and_ai_status(): void
    {
        $this->actingAs($this->owner)
            ->patchJson(
                $this->endpoint(),
                $this->metadata()
            )
            ->assertOk();

        $document = $this->document->fresh();

        $this->assertSame(
            'original.pdf',
            $document->original_name
        );

        $this->assertSame(
            'documents/original.pdf',
            $document->file_path
        );

        $this->assertSame(
            'ready',
            $document->status
        );

        $this->assertSame(
            'ready',
            $document->embedding_status
        );
    }

    public function test_protected_fields_cannot_be_modified(): void
    {
        $this->actingAs($this->owner)
            ->patchJson($this->endpoint(), [
                ...$this->metadata(),
                'organization_id' => 99999,
                'file_path' => 'unauthorized.pdf',
                'status' => 'failed',
                'embedding_status' => 'failed',
            ])
            ->assertOk();

        $document = $this->document->fresh();

        $this->assertEquals(
            $this->organization->id,
            $document->organization_id
        );

        $this->assertSame(
            'documents/original.pdf',
            $document->file_path
        );

        $this->assertSame(
            'ready',
            $document->status
        );

        $this->assertSame(
            'ready',
            $document->embedding_status
        );
    }

    public function test_cross_workspace_update_is_blocked(): void
    {
        $anotherWorkspace = Organization::create([
            'name' => 'Another Workspace',
        ]);

        $anotherWorkspace->users()->attach(
            $this->owner->id,
            ['role' => 'owner']
        );

        $this->actingAs($this->owner)
            ->patchJson(
                "/organizations/{$anotherWorkspace->id}/documents/{$this->document->id}",
                $this->metadata()
            )
            ->assertNotFound();
    }

    public function test_guest_cannot_update_metadata(): void
    {
        $this->patchJson(
            $this->endpoint(),
            $this->metadata()
        )->assertUnauthorized();
    }
}
