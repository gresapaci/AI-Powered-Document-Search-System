<?php

namespace Tests\Feature;

use App\Support\DocumentSearchFilters;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DocumentSearchFiltersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create(
            'filter_test_documents',
            function (Blueprint $table) {

                $table->id();
                $table->unsignedBigInteger('organization_id');
                $table->string('title');
                $table->string('author')->nullable();
                $table->date('document_date')->nullable();
            }
        );

        DB::table('filter_test_documents')->insert([

            [
                'id' => 1,
                'organization_id' => 1,
                'title' => 'Policy 2025',
                'author' => 'HR',
                'document_date' => '2025-01-15',
            ],

            [
                'id' => 2,
                'organization_id' => 1,
                'title' => 'Policy 2026',
                'author' => 'HR',
                'document_date' => '2026-03-15',
            ],

            [
                'id' => 3,
                'organization_id' => 1,
                'title' => 'Management Policy',
                'author' => 'Management',
                'document_date' => '2026-06-01',
            ],

            [
                'id' => 4,
                'organization_id' => 2,
                'title' => 'Private Policy',
                'author' => 'HR',
                'document_date' => '2026-03-15',
            ],

            [
                'id' => 5,
                'organization_id' => 1,
                'title' => 'Undated Document',
                'author' => null,
                'document_date' => null,
            ],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(
            'filter_test_documents'
        );

        parent::tearDown();
    }

    private function findDocuments(
        array $filters = []
    ): array {

        $query = DB::table(
            'filter_test_documents as d'
        )->where(
            'd.organization_id',
            1
        );

        DocumentSearchFilters::apply(
            $query,
            $filters
        );

        return $query
            ->orderBy('d.id')
            ->pluck('d.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function test_no_filters_returns_all_organization_documents(): void
    {
        $this->assertSame(
            [1, 2, 3, 5],
            $this->findDocuments()
        );
    }

    public function test_date_from_filter(): void
    {
        $this->assertSame(
            [2, 3],
            $this->findDocuments([
                'date_from' => '2026-01-01',
            ])
        );
    }

    public function test_date_to_filter(): void
    {
        $this->assertSame(
            [1],
            $this->findDocuments([
                'date_to' => '2025-12-31',
            ])
        );
    }

    public function test_date_range_is_inclusive(): void
    {
        $this->assertSame(
            [2],
            $this->findDocuments([
                'date_from' => '2026-03-15',
                'date_to' => '2026-03-15',
            ])
        );
    }

    public function test_author_filter_ignores_case(): void
    {
        $this->assertSame(
            [1, 2],
            $this->findDocuments([
                'author' => 'hr',
            ])
        );
    }

    public function test_document_id_filter(): void
    {
        $this->assertSame(
            [2],
            $this->findDocuments([
                'document_id' => 2,
            ])
        );
    }

    public function test_filters_can_be_combined(): void
    {
        $this->assertSame(
            [2],
            $this->findDocuments([
                'date_from' => '2026-01-01',
                'date_to' => '2026-12-31',
                'author' => 'HR',
            ])
        );
    }

    public function test_filters_cannot_override_organization_scope(): void
    {
        $this->assertSame(
            [],
            $this->findDocuments([
                'document_id' => 4,
            ])
        );
    }

    public function test_no_matching_documents_returns_empty_array(): void
    {
        $this->assertSame(
            [],
            $this->findDocuments([
                'date_from' => '1900-01-01',
                'date_to' => '1900-12-31',
            ])
        );
    }
}
