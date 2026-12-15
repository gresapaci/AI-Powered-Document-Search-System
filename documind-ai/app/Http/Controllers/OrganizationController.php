<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use App\Services\DocumentStorage;
use App\Services\MediaStorage;
use App\Support\WorkspaceActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class OrganizationController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(
            $request->user()->organizations()->get()
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $organization = DB::transaction(
            function () use ($validated, $request) {

                $organization = Organization::create(
                    $validated
                );

                $organization->users()->attach(
                    $request->user()->id,
                    ['role' => 'owner']
                );

                return $organization;
            }
        );

        return response()->json($organization, 201);
    }

    public function show(
        Request $request,
        Organization $organization
    ) {
        Gate::authorize('view', $organization);

        return response()->json([
            'organization' => $organization,
            'role' => $organization->roleFor(
                $request->user()
            ),
        ]);
    }

    public function update(
        Request $request,
        Organization $organization
    ) {
        Gate::authorize('update', $organization);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => [
                'sometimes',
                'nullable',
                'string',
                'max:1000',
            ],
        ]);

        $workspace = DB::transaction(
            function () use ($organization, $validated) {

                $workspace = Organization::query()
                    ->lockForUpdate()
                    ->findOrFail($organization->id);

                Gate::authorize('update', $workspace);

                $workspace->update($validated);

                WorkspaceActivity::record(
                    $workspace->id, auth()->id(), 'workspace.settings.updated',
                    'organization', $workspace->id
                );

                return $workspace;
            }
        );

        return response()->json($workspace);
    }

    public function destroy(Organization $organization)
    {
        Gate::authorize('delete', $organization);

        $paths = DB::transaction(function () use ($organization) {

            $workspace = Organization::query()
                ->lockForUpdate()
                ->findOrFail($organization->id);

            Gate::authorize('delete', $workspace);

            $documents = $workspace->documents()
                ->lockForUpdate()
                ->get();

            $hasActiveDocuments = $documents->contains(
                fn ($document) => in_array(
                    $document->status,
                    ['pending', 'processing'],
                    true
                )
                    || (
                        $document->status === 'ready'
                        && in_array(
                            $document->embedding_status,
                            ['pending', 'processing'],
                            true
                        )
                    )
            );

            abort_if(
                $hasActiveDocuments,
                409,
                'This workspace contains documents that are still being processed.'
            );

            $paths = $documents
                ->pluck('file_path')
                ->filter()
                ->unique()
                ->map(fn ($path) => [
                    'disk' => DocumentStorage::diskName(),
                    'path' => $path,
                ])
                ->values()
                ->all();

            if ($workspace->logo_path) {
                $paths[] = [
                    'disk' => MediaStorage::diskName(),
                    'path' => $workspace->logo_path,
                ];
            }

            $workspace->delete();

            return $paths;
        });

        $cleanupFailed = false;
        foreach ($paths as $entry) {

            try {

                $path = $entry['path'];

                $disk = Storage::disk($entry['disk']);

                if (
                    $disk->exists($path)
                    && ! $disk->delete($path)
                ) {
                    throw new RuntimeException(
                        'Workspace file cleanup failed.'
                    );
                }

            } catch (Throwable $exception) {

                $cleanupFailed = true;

                report($exception);
            }
        }

        if ($cleanupFailed) {
            return response()->json([
                'cleanup_pending' => true,
                'message' => 'Workspace deleted, but some files require manual cleanup.',
            ]);
        }

        return response()->noContent();
    }

    public function members(Organization $organization)
    {
        Gate::authorize('view', $organization);

        $members = $organization->users()
            ->select([
                'users.id',
                'users.name',
                'users.email',
                'users.profile_photo_path',
            ])
            ->orderBy('users.name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->pivot->role,
                'joined_at' => $user->pivot->created_at,
                'profile_photo_url' => $user->profilePhotoUrl(),
            ])
            ->values();

        return response()->json($members);
    }

    public function addMember(
        Request $request,
        Organization $organization
    ) {
        Gate::authorize('addMember', $organization);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255', 'exists:users,email'],
            'role' => ['required', 'in:admin,member,viewer'],
        ]);

        $actor = $request->user();

        $user = User::where(
            'email',
            $validated['email']
        )->firstOrFail();

        DB::transaction(function () use (
            $organization,
            $actor,
            $user,
            $validated
        ) {
            $workspace = Organization::query()
                ->lockForUpdate()
                ->findOrFail($organization->id);

            $currentRole = $workspace->roleFor($actor);

            abort_unless(
                in_array($currentRole, ['owner', 'admin'], true),
                403,
                'You cannot add members to this workspace.'
            );

            abort_if(
                $currentRole === 'admin'
                && $validated['role'] === 'admin',
                403,
                'Only owners can add admins.'
            );

            abort_if(
                $workspace->users()
                    ->where('users.id', $user->id)
                    ->exists(),
                409,
                'User is already a member.'
            );

            $workspace->users()->attach(
                $user->id,
                ['role' => $validated['role']]
            );

            WorkspaceActivity::record(
                $workspace->id, auth()->id(), 'member.added', 'user', $user->id
            );
        });

        return response()->json([
            'message' => 'Member added successfully.',
        ], 201);
    }

    public function updateRole(
        Request $request,
        Organization $organization,
        User $user
    ) {
        Gate::authorize('manageRoles', $organization);

        $validated = $request->validate([
            'role' => ['required', 'in:admin,member,viewer'],
        ]);

        DB::transaction(function () use (
            $organization,
            $user,
            $validated
        ) {
            $workspace = Organization::query()
                ->lockForUpdate()
                ->findOrFail($organization->id);

            Gate::authorize('manageRoles', $workspace);

            $existingRole = $workspace->roleFor($user);

            abort_if($existingRole === null, 404);
            abort_if($existingRole === 'owner', 403);

            $workspace->users()->updateExistingPivot(
                $user->id,
                ['role' => $validated['role']]
            );

            WorkspaceActivity::record(
                $workspace->id, auth()->id(), 'member.role.updated', 'user', $user->id
            );
        });

        return response()->json([
            'message' => 'Role updated successfully.',
        ]);
    }

    public function removeMember(
        Request $request,
        Organization $organization,
        User $user
    ) {
        Gate::authorize('removeMember', $organization);

        DB::transaction(function () use (
            $request,
            $organization,
            $user
        ) {
            $workspace = Organization::query()
                ->lockForUpdate()
                ->findOrFail($organization->id);

            Gate::authorize('removeMember', $workspace);

            $existingRole = $workspace->roleFor($user);

            abort_if($existingRole === null, 404);

            abort_if(
                $existingRole === 'owner',
                403,
                'The workspace owner cannot be removed.'
            );

            abort_if(
                $request->user()->id === $user->id,
                403,
                'You cannot remove yourself.'
            );

            $workspace->users()->detach($user->id);

            WorkspaceActivity::record(
                $workspace->id, auth()->id(), 'member.removed', 'user', $user->id
            );
        });

        return response()->json([
            'message' => 'Member removed successfully.',
        ]);
    }
}
