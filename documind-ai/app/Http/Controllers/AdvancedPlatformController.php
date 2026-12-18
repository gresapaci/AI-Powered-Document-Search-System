<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use App\Support\AdvancedPreferences;
use App\Support\ProviderLabel;
use App\Support\WorkspaceActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class AdvancedPlatformController extends Controller
{
    public function preferences(Request $r)
    {
        return ['preferences' => AdvancedPreferences::get($r->user()),
            'models' => config('documind_advanced.chat_models'),
            'provider' => ProviderLabel::key(),
            'provider_label' => ProviderLabel::label()];
    }

    public function savePreferences(Request $r)
    {
        $v = $r->validate([
            'language' => ['required', Rule::in(['en', 'sq'])],
            'answer_style' => ['required', Rule::in(['concise', 'detailed'])],
            'page_size' => ['required', 'integer', Rule::in([10, 25, 50])],
            'notifications' => 'required|boolean',
            'chat_model' => ['required', Rule::in(config('documind_advanced.chat_models'))],
        ]);
        $r->user()->forceFill(['advanced_preferences' => $v])->save();

        return $this->preferences($r);
    }

    public function invitations(Organization $organization)
    {
        Gate::authorize('addMember', $organization);

        return DB::table('workspace_invitations')->where('organization_id', $organization->id)
            ->select('id', 'email', 'role', 'expires_at', 'accepted_at', 'revoked_at',
                'created_at')
            ->latest('id')->paginate(20);
    }

    public function invite(Request $r, Organization $organization)
    {
        Gate::authorize('addMember', $organization);
        $v = $r->validate(['email' => 'required|email|max:255',
            'role' => ['required', Rule::in(['member', 'viewer'])]]);
        $email = mb_strtolower(trim($v['email']));
        $token = Str::random(64);
        $id = DB::transaction(function () use ($r, $organization, $v, $email, $token) {
            $org = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            Gate::authorize('addMember', $org);
            abort_if($org->users()->whereRaw('LOWER(users.email) = ?', [$email])->exists(),
                409, 'Already a member.');
            DB::table('workspace_invitations')->where('organization_id', $org->id)
                ->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);
            $id = DB::table('workspace_invitations')->insertGetId([
                'organization_id' => $org->id, 'invited_by' => $r->user()->id,
                'email' => $email, 'role' => $v['role'],
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(3),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            WorkspaceActivity::record($org->id, $r->user()->id,
                'invitation.created', 'invitation', $id);

            return $id;
        });
        try {
            $link = url('/dashboard').'#invite='.$token;
            Mail::send(
                'emails.workspace-invitation',
                [
                    'inviterName' => $r->user()->name,
                    'workspaceName' => $organization->name,
                    'role' => $v['role'],
                    'invitationUrl' => $link,
                    'token' => $token,
                ],
                function ($message) use ($email, $organization) {
                    $message->to($email)
                        ->subject(
                            'You are invited to join '.$organization->name.' | DocuMind AI'
                        );
                }
            );
        } catch (Throwable $e) {
            DB::table('workspace_invitations')->where('id', $id)
                ->update(['revoked_at' => now(), 'updated_at' => now()]);
            report($e);
            abort(503, 'Invitation email could not be sent.');
        }

        return response()->json(['id' => $id, 'message' => 'Invitation sent.'], 201);
    }

    public function revoke(Request $r, Organization $organization, int $invitation)
    {
        Gate::authorize('addMember', $organization);
        DB::transaction(function () use ($r, $organization, $invitation) {
            $org = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            Gate::authorize('addMember', $org);
            $changed = DB::table('workspace_invitations')->where('organization_id', $org->id)
                ->where('id', $invitation)->whereNull('accepted_at')->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);
            abort_unless($changed, 404);
            WorkspaceActivity::record($org->id, $r->user()->id,
                'invitation.revoked', 'invitation', $invitation);
        });

        return response()->noContent();
    }

    public function accept(Request $r)
    {
        $v = $r->validate(['token' => ['required', 'string', 'size:64', 'alpha_num']]);
        $hash = hash('sha256', $v['token']);
        $candidate = DB::table('workspace_invitations')->where('token_hash', $hash)->first();
        abort_unless($candidate, 404, 'Invitation unavailable.');
        $id = DB::transaction(function () use ($r, $candidate, $hash) {
            $org = Organization::query()->lockForUpdate()->findOrFail($candidate->organization_id);
            $invite = DB::table('workspace_invitations')->where('token_hash', $hash)
                ->where('organization_id', $org->id)->whereNull('accepted_at')
                ->whereNull('revoked_at')->where('expires_at', '>', now())
                ->lockForUpdate()->first();
            abort_unless($invite && hash_equals($invite->email,
                mb_strtolower(trim($r->user()->email))), 404, 'Invitation unavailable.');
            $inviter = User::find($invite->invited_by);
            abort_unless($inviter && Gate::forUser($inviter)->allows('addMember', $org), 403);
            // Existing members are never elevated through an invitation.
            if (! $org->users()->where('users.id', $r->user()->id)->exists()) {
                $org->users()->attach($r->user()->id, ['role' => $invite->role]);
            }
            DB::table('workspace_invitations')->where('id', $invite->id)
                ->update(['accepted_at' => now(), 'updated_at' => now()]);
            WorkspaceActivity::record($org->id, $r->user()->id,
                'invitation.accepted', 'invitation', $invite->id);
            WorkspaceActivity::notify($org->id, $r->user(), 'You joined a workspace.');

            return $org->id;
        });

        return ['organization_id' => $id];
    }

    public function notifications(Request $r, Organization $organization)
    {
        Gate::authorize('view', $organization);
        $q = DB::table('workspace_notifications')->where('organization_id', $organization->id)
            ->where('user_id', $r->user()->id);

        return ['unread' => (clone $q)->whereNull('read_at')->count(),
            'items' => $q->latest('id')->limit(50)->get()];
    }

    public function markRead(Request $r, Organization $organization)
    {
        Gate::authorize('view', $organization);
        $v = $r->validate(['id' => 'nullable|integer|min:1']);
        DB::table('workspace_notifications')->where('organization_id', $organization->id)
            ->where('user_id', $r->user()->id)->whereNull('read_at')
            ->when($v['id'] ?? null, fn ($q, $id) => $q->where('id', $id))
            ->update(['read_at' => now()]);

        return $this->notifications($r, $organization);
    }

    public function audit(Request $r, Organization $organization)
    {
        Gate::authorize('updateDocuments', $organization);
        $v = $r->validate(['event' => 'nullable|string|max:100']);

        return DB::table('workspace_activity')->where('organization_id', $organization->id)
            ->when($v['event'] ?? null, fn ($q, $event) => $q->where('event', $event))
            ->latest('id')->paginate(30);
    }

    public function analytics(Request $r, Organization $organization)
    {
        Gate::authorize('view', $organization);
        $v = $r->validate(['days' => ['nullable', 'integer', Rule::in([7, 30, 90])]]);
        $days = (int) ($v['days'] ?? 30);
        $q = DB::table('ai_turns as t')->join('ai_conversations as c', 'c.id', '=',
            't.conversation_id')
            ->where('c.organization_id', $organization->id)
            ->where('c.user_id', $r->user()->id)->where('t.created_at', '>=',
                now()->subDays($days));

        $up = (clone $q)->where('t.feedback', 'up')->count();
        $down = (clone $q)->where('t.feedback', 'down')->count();

        return [
            'days' => $days, 'answers' => (clone $q)->count(),
            'positive' => $up, 'negative' => $down,
            'satisfaction' => $up + $down ? round(100 * $up / ($up + $down), 1) : null,
            'avg_ms' => round((float) (clone $q)->avg('t.duration_ms')),
            'input_tokens' => (int) (clone $q)->sum('t.input_tokens'),
            'output_tokens' => (int) (clone $q)->sum('t.output_tokens'),
            'models' => (clone $q)->select('t.model')->selectRaw('COUNT(*) as total')
                ->groupBy('t.model')->orderByDesc('total')->get(),
        ];
    }

    public function documentsPage(Request $r, Organization $organization)
    {
        Gate::authorize('view', $organization);
        $v = $r->validate([
            'q' => 'nullable|string|max:150', 'author' => 'nullable|string|max:255',
            'status' => ['nullable', Rule::in(['pending', 'processing', 'ready', 'failed'])],
            'ai_status' => ['nullable', Rule::in(['pending', 'processing', 'paused', 'ready', 'failed'])],
            'date_from' => 'nullable|date_format:Y-m-d', 'date_to' => 'nullable|date_format:Y-m-d',
            'collection_id' => 'nullable|integer|min:1', 'tag' => 'nullable|string|max:40',
            'sort' => ['nullable', Rule::in(['newest', 'oldest', 'name', 'size', 'pages'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50])],
            'page' => 'nullable|integer|min:1|max:100000',
        ]);
        abort_if(($v['date_from'] ?? null) && ($v['date_to'] ?? null)
            && $v['date_from'] > $v['date_to'], 422, 'Invalid date range.');
        $q = $organization->documents()->select([
            'id', 'organization_id', 'title', 'original_name', 'author', 'document_date',
            'file_size', 'page_count', 'word_count', 'chunk_count', 'status', 'embedding_status',
            'embedding_total', 'embedding_processed', 'embedding_resume_at', 'embedding_pause_reason',
            'embedding_model', 'embedding_tokens', 'processed_at', 'embedded_at', 'mime_type',
            'collection_id', 'tags', 'created_at', 'updated_at',
        ]);
        if (! empty($v['q'])) {
            $like = '%'.mb_strtolower($v['q']).'%';
            $q->where(fn ($sub) => $sub->whereRaw('LOWER(title) LIKE ?', [$like])
                ->orWhereRaw('LOWER(original_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(author) LIKE ?', [$like]));
        }
        foreach (['author' => 'author', 'status' => 'status',
            'ai_status' => 'embedding_status', 'collection_id' => 'collection_id'] as $key => $col) {
            if (isset($v[$key])) {
                $q->where($col, $v[$key]);
            }
        }
        if (! empty($v['tag'])) {
            $q->whereJsonContains('tags', $v['tag']);
        }
        if (! empty($v['date_from'])) {
            $q->whereDate('document_date', '>=', $v['date_from']);
        }
        if (! empty($v['date_to'])) {
            $q->whereDate('document_date', '<=', $v['date_to']);
        }
        [$column, $direction] = match ($v['sort'] ?? 'newest') {
            'oldest' => ['created_at', 'asc'], 'name' => ['title', 'asc'],
            'size' => ['file_size', 'desc'], 'pages' => ['page_count', 'desc'],
            default => ['created_at', 'desc'],
        };

        return $q->orderBy($column, $direction)->orderBy('id', 'desc')
            ->paginate((int) ($v['per_page'] ??
                AdvancedPreferences::get($r->user())['page_size']));
    }
}
