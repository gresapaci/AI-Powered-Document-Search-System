<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    public function view(
        User $user,
        Organization $organization
    ): bool {
        return $organization->roleFor($user) !== null;
    }

    public function update(
        User $user,
        Organization $organization
    ): bool {
        return in_array(
            $organization->roleFor($user),
            ['owner', 'admin'],
            true
        );
    }

    public function delete(
        User $user,
        Organization $organization
    ): bool {
        return $organization->roleFor($user) === 'owner';
    }

    public function addMember(
        User $user,
        Organization $organization
    ): bool {
        return in_array(
            $organization->roleFor($user),
            ['owner', 'admin'],
            true
        );
    }

    public function manageRoles(
        User $user,
        Organization $organization
    ): bool {
        return $organization->roleFor($user) === 'owner';
    }

    public function removeMember(
        User $user,
        Organization $organization
    ): bool {
        return $organization->roleFor($user) === 'owner';
    }

    public function uploadDocuments(
        User $user,
        Organization $organization
    ): bool {
        return in_array(
            $organization->roleFor($user),
            ['owner', 'admin', 'member'],
            true
        );
    }

    public function deleteDocuments(
        User $user,
        Organization $organization
    ): bool {
        return in_array(
            $organization->roleFor($user),
            ['owner', 'admin'],
            true
        );
    }

    public function updateDocuments(
        User $user,
        Organization $organization
    ): bool {
        return in_array(
            $organization->roleFor($user),
            ['owner', 'admin'],
            true
        );
    }

    public function search(
        User $user,
        Organization $organization
    ): bool {
        return $this->view($user, $organization);
    }
}
