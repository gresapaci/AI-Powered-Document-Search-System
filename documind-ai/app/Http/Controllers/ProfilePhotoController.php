<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\MediaStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ProfilePhotoController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'photo' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
                'dimensions:max_width=4096,max_height=4096',
            ],
        ]);

        $userId = $request->user()->id;

        $path = $request->file('photo')->store(
            "profile-photos/{$userId}",
            MediaStorage::diskName()
        );

        if (! $path) {
            throw new RuntimeException(
                'Unable to store profile photo.'
            );
        }

        try {
            [$user, $oldPath] = DB::transaction(
                function () use ($userId, $path) {

                    $user = User::query()
                        ->lockForUpdate()
                        ->findOrFail($userId);

                    $oldPath = $user->profile_photo_path;

                    $user->forceFill([
                        'profile_photo_path' => $path,
                    ])->save();

                    return [$user, $oldPath];
                }
            );
        } catch (Throwable $exception) {

            $this->deleteFile($path);

            throw $exception;
        }

        $this->deleteFile($oldPath);

        return response()->json([
            'message' => 'Profile photo updated successfully.',
            'user' => $this->profileData($user),
        ]);
    }

    public function show(Request $request, User $user)
    {
        $currentUser = $request->user();

        if ($currentUser->id !== $user->id) {

            $sharesWorkspace = DB::table(
                'organization_user as mine'
            )
                ->join(
                    'organization_user as theirs',
                    'mine.organization_id',
                    '=',
                    'theirs.organization_id'
                )
                ->where('mine.user_id', $currentUser->id)
                ->where('theirs.user_id', $user->id)
                ->exists();

            abort_unless($sharesWorkspace, 403);
        }

        $path = $user->profile_photo_path;

        abort_unless(
            $path && str_starts_with(
                $path,
                "profile-photos/{$user->id}/"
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

    public function destroy(Request $request)
    {
        [$user, $oldPath] = DB::transaction(
            function () use ($request) {

                $user = User::query()
                    ->lockForUpdate()
                    ->findOrFail($request->user()->id);

                $oldPath = $user->profile_photo_path;

                $user->forceFill([
                    'profile_photo_path' => null,
                ])->save();

                return [$user, $oldPath];
            }
        );

        $this->deleteFile($oldPath);

        return response()->json([
            'message' => 'Profile photo removed successfully.',
            'user' => $this->profileData($user),
        ]);
    }

    private function profileData(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'profile_photo_url' => $user->profilePhotoUrl(),
        ];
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
                    'Profile photo cleanup failed.'
                );
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
