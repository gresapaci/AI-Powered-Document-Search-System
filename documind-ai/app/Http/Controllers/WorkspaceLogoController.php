<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\MediaStorage;
use App\Support\WorkspaceActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Throwable;

class WorkspaceLogoController extends Controller
{
    public function store(
        Request $request,
        Organization $organization
    ) {
        Gate::authorize('update', $organization);

        $request->validate([
            'logo' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
                'dimensions:max_width=4096,max_height=4096',
            ],
        ]);

        $path = $request->file('logo')->store(
            "workspace-logos/{$organization->id}",
            MediaStorage::diskName()
        );

        if (! $path) {
            throw new RuntimeException(
                'Unable to store workspace logo.'
            );
        }

        try {

            [$workspace, $oldPath] = DB::transaction(
                function () use ($organization, $path) {

                    $workspace = Organization::query()
                        ->lockForUpdate()
                        ->findOrFail($organization->id);

                    Gate::authorize('update', $workspace);

                    $oldPath = $workspace->logo_path;

                    $workspace->forceFill([
                        'logo_path' => $path,
                    ])->save();

                    WorkspaceActivity::record(
                        $workspace->id, auth()->id(), 'workspace.logo.updated',
                        'organization', $workspace->id
                    );

                    return [$workspace, $oldPath];
                }
            );

        } catch (Throwable $exception) {

            $this->deleteFile($path);

            throw $exception;
        }

        $this->deleteFile($oldPath);

        return response()->json([
            'message' => 'Workspace logo updated successfully.',
            'organization' => $workspace,
        ]);
    }

    public function show(Organization $organization)
    {
        Gate::authorize('view', $organization);

        $path = $organization->logo_path;

        abort_unless(
            $path && str_starts_with(
                $path,
                "workspace-logos/{$organization->id}/"
            ),
            404
        );

        $disk = MediaStorage::disk();

        abort_unless($disk->exists($path), 404);

        $mimeType = $disk->mimeType($path);

        abort_unless(
            in_array($mimeType, [
                'image/jpeg',
                'image/png',
                'image/webp',
            ], true),
            404
        );

        return $disk->response($path, null, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Organization $organization)
    {
        Gate::authorize('update', $organization);

        [$workspace, $oldPath] = DB::transaction(
            function () use ($organization) {

                $workspace = Organization::query()
                    ->lockForUpdate()
                    ->findOrFail($organization->id);

                Gate::authorize('update', $workspace);

                $oldPath = $workspace->logo_path;

                $workspace->forceFill([
                    'logo_path' => null,
                ])->save();

                WorkspaceActivity::record(
                    $workspace->id, auth()->id(), 'workspace.logo.removed',
                    'organization', $workspace->id
                );

                return [$workspace, $oldPath];
            }
        );

        $this->deleteFile($oldPath);

        return response()->json([
            'message' => 'Workspace logo removed successfully.',
            'organization' => $workspace,
        ]);
    }

    private function deleteFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        try {

            $disk = MediaStorage::disk();

            if ($disk->exists($path) && ! $disk->delete($path)) {
                throw new RuntimeException(
                    'Workspace logo cleanup failed.'
                );
            }

        } catch (Throwable $exception) {

            report($exception);
        }
    }
}
