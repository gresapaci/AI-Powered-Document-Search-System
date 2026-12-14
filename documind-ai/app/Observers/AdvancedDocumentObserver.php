<?php

namespace App\Observers;

use App\Models\Document;
use App\Support\WorkspaceActivity;
use Illuminate\Support\Facades\DB;

class AdvancedDocumentObserver
{
    public function created(Document $doc): void
    {
        WorkspaceActivity::record($doc->organization_id, auth()->id(),
            'document.created', 'document', $doc->id);
    }

    public function updated(Document $doc): void
    {
        if ($doc->wasChanged(['title', 'author', 'document_date', 'tags', 'collection_id'])) {
            WorkspaceActivity::record($doc->organization_id, auth()->id(),
                'document.metadata.updated', 'document', $doc->id);
        }
        if ($doc->wasChanged('status') && $doc->status === 'pending') {
            WorkspaceActivity::record($doc->organization_id, auth()->id(),
                'document.reprocess.queued', 'document', $doc->id);
        }
    }

    public function deleting(Document $doc): void
    {
        // Call all document deletions inside the existing organization lock/transaction.
        $turns = DB::table('ai_turn_documents')->where('document_id', $doc->id)
            ->pluck('turn_id');
        DB::table('ai_turns')->whereIn('id', $turns)->delete();
        WorkspaceActivity::record($doc->organization_id, auth()->id(),
            'document.deleted', 'document', $doc->id);
    }
}
