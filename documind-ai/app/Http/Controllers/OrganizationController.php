<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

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
        ]);

        $organization->update($validated);

        return response()->json($organization);
    }

    public function destroy(Organization $organization)
    {
        Gate::authorize('delete', $organization);

        $organization->delete();

        return response()->noContent();
    }

    public function members(Organization $organization)
    {
        Gate::authorize('addMember', $organization);

        return response()->json(
            $organization->users()
                ->select('users.id', 'users.name', 'users.email')
                ->get()
        );
    }

    public function addMember(
        Request $request,
        Organization $organization
    ) {
        Gate::authorize('addMember', $organization);

        $validated = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'role' => ['required', 'in:admin,member,viewer'],
        ]);

        $currentRole = $organization->roleFor(
            $request->user()
        );

        if ($currentRole === 'admin'
            && $validated['role'] === 'admin') {
            abort(403, 'Only owners can add admins.');
        }

        $user = User::where(
            'email',
            $validated['email']
        )->firstOrFail();

        $added = DB::transaction(
            function () use ($organization, $user, $validated) {

                Organization::whereKey($organization->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($organization->users()
                    ->where('users.id', $user->id)
                    ->exists()) {
                    return false;
                }

                $organization->users()->attach(
                    $user->id,
                    ['role' => $validated['role']]
                );

                return true;
            }
        );

        if (! $added) {
            return response()->json([
                'message' => 'User is already a member.',
            ], 409);
        }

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

        $existingRole = $organization->roleFor($user);

        abort_if($existingRole === null, 404);
        abort_if($existingRole === 'owner', 403);

        $organization->users()->updateExistingPivot(
            $user->id,
            ['role' => $validated['role']]
        );

        return response()->json([
            'message' => 'Role updated successfully.',
        ]);
    }
}
