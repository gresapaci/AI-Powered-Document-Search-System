
<script setup>
import {
    computed,
    ref,
    watch,
    onBeforeUnmount,
} from 'vue';

import UserAvatar from '../components/common/UserAvatar.vue';
import { organizationService } from '../services/organizationService';
import MemberModal from '../components/members/MemberModal.vue';
import ToastNotification from '../components/common/ToastNotification.vue';

const props = defineProps({
    organizationId: {
        type: Number,
        required: true,
    },
    organizationName: {
        type: String,
        default: '',
    },
    currentRole: {
        type: String,
        required: true,
    },
    currentUserId: {
        type: Number,
        required: true,
    },
});

const members = ref([]);
const loading = ref(true);
const error = ref('');

const searchQuery = ref('');
const roleFilter = ref('all');

const modalMode = ref(null);
const selectedMember = ref(null);
const modalLoading = ref(false);
const modalError = ref('');

const toast = ref({
    message: '',
    type: 'success',
});

let controller = null;
let requestId = 0;
let disposed = false;

const canAddMember = computed(() =>
    ['owner', 'admin'].includes(props.currentRole)
);

const canManageMembers = computed(() =>
    props.currentRole === 'owner'
);

const statistics = computed(() => [
    {
        label: 'Total Members',
        value: members.value.length,
        type: 'total',
    },
    {
        label: 'Administrators',
        value: members.value.filter(
            member => member.role === 'admin'
        ).length,
        type: 'admin',
    },
    {
        label: 'Members',
        value: members.value.filter(
            member => member.role === 'member'
        ).length,
        type: 'member',
    },
    {
        label: 'Viewers',
        value: members.value.filter(
            member => member.role === 'viewer'
        ).length,
        type: 'viewer',
    },
]);

const roleOrder = {
    owner: 0,
    admin: 1,
    member: 2,
    viewer: 3,
};

const filteredMembers = computed(() => {
    const query = searchQuery.value.trim().toLowerCase();

    return [...members.value]
        .filter(member => {
            const matchesSearch =
                member.name.toLowerCase().includes(query)
                || member.email.toLowerCase().includes(query);

            const matchesRole =
                roleFilter.value === 'all'
                || member.role === roleFilter.value;

            return matchesSearch && matchesRole;
        })
        .sort((a, b) => {
            return (
                (roleOrder[a.role] ?? 99)
                - (roleOrder[b.role] ?? 99)
            ) || a.name.localeCompare(b.name);
        });
});

function notify(message, type = 'success') {
    toast.value = { message, type };
}

function getInitials(name) {
    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map(part => part.charAt(0).toUpperCase())
        .join('');
}

function formatDate(value) {
    if (!value) return '—';

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(date);
}

function canManage(member) {
    return canManageMembers.value
        && member.role !== 'owner'
        && member.id !== props.currentUserId;
}

async function loadMembers() {
    if (disposed) return;

    controller?.abort();
    controller = new AbortController();

    const currentRequest = ++requestId;

    loading.value = true;
    error.value = '';

    try {
        const response = await organizationService.getMembers(
            props.organizationId,
            {
                signal: controller.signal,
            }
        );

        if (disposed || currentRequest !== requestId) {
            return;
        }

        members.value = response.data;

    } catch (err) {

        if (
            disposed
            || currentRequest !== requestId
            || err.code === 'ERR_CANCELED'
        ) {
            return;
        }

        members.value = [];

        error.value = err.response?.status === 403
            ? 'You do not have access to these members.'
            : 'Unable to load workspace members.';

    } finally {

        if (!disposed && currentRequest === requestId) {
            loading.value = false;
        }
    }
}

function openAddModal() {
    if (!canAddMember.value) return;

    selectedMember.value = null;
    modalError.value = '';
    modalMode.value = 'add';
}

function openEditModal(member) {
    if (!canManage(member)) return;

    selectedMember.value = member;
    modalError.value = '';
    modalMode.value = 'edit';
}

function openRemoveModal(member) {
    if (!canManage(member)) return;

    selectedMember.value = member;
    modalError.value = '';
    modalMode.value = 'remove';
}

function closeModal() {
    if (modalLoading.value) return;

    modalMode.value = null;
    selectedMember.value = null;
    modalError.value = '';
}

async function submitModal(data) {
    if (modalLoading.value || !modalMode.value) {
        return;
    }

    const mode = modalMode.value;
    const member = selectedMember.value;

    if (mode === 'add' && !canAddMember.value) {
        return;
    }

    if (
        mode !== 'add'
        && (!member || !canManage(member))
    ) {
        return;
    }

    modalLoading.value = true;
    modalError.value = '';

    let successMessage = '';

    try {
        if (mode === 'add') {

            await organizationService.addMember(
                props.organizationId,
                data
            );

            successMessage = 'Member added successfully.';

        } else if (mode === 'edit') {

            await organizationService.updateMemberRole(
                props.organizationId,
                member.id,
                data
            );

            successMessage = 'Member role updated successfully.';

        } else if (mode === 'remove') {

            await organizationService.removeMember(
                props.organizationId,
                member.id
            );

            successMessage = 'Member removed successfully.';
        }

        if (disposed) return;

        modalLoading.value = false;
        closeModal();

        notify(successMessage);

        await loadMembers();

    } catch (err) {

        if (disposed) return;

        const status = err.response?.status;

        if (status === 422) {

            modalError.value =
                err.response?.data?.errors?.email?.[0]
                || err.response?.data?.errors?.role?.[0]
                || 'Please check the provided information.';

        } else if (status === 409) {

            modalError.value =
                'This user is already a workspace member.';

        } else if (status === 403) {

            modalError.value =
                'You do not have permission to perform this action.';

        } else if (status === 404) {

            modalError.value =
                'The user or workspace could not be found.';

        } else {

            modalError.value =
                'Unable to complete the action. Please try again.';
        }

    } finally {

        modalLoading.value = false;
    }
}

function clearFilters() {
    searchQuery.value = '';
    roleFilter.value = 'all';
}

watch(
    () => props.organizationId,
    () => {
        members.value = [];
        clearFilters();
        loadMembers();
    },
    { immediate: true }
);

onBeforeUnmount(() => {
    disposed = true;
    requestId++;
    controller?.abort();
});
</script>

<template>
    <section class="workspace-content members-page">

        <div class="members-page-heading">

            <div>
                <div class="members-eyebrow">
                    WORKSPACE MANAGEMENT
                </div>

                <h1>Team Members</h1>

                <p class="muted">
                    Manage members and permissions in
                    {{ organizationName }}.
                </p>
            </div>

            <button
                v-if="canAddMember"
                type="button"
                class="primary-button members-add-button"
                @click="openAddModal"
            >
                <svg
                    width="19"
                    height="19"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    aria-hidden="true"
                >
                    <circle cx="9" cy="7" r="3"/>
                    <path d="M3 21v-3a6 6 0 0 1 12 0v3"/>
                    <path d="M19 8v6M16 11h6"/>
                </svg>

                Add member
            </button>

        </div>

        <!-- Statistics -->

        <div class="members-stats-grid">

            <div
                v-for="stat in statistics"
                :key="stat.type"
                class="members-stat-card"
            >
                <div
                    class="members-stat-icon"
                    :class="`members-icon-${stat.type}`"
                >
                    <svg
                        width="22"
                        height="22"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <template v-if="stat.type === 'total'">
                            <circle cx="9" cy="7" r="3"/>
                            <path d="M3 21v-3a6 6 0 0 1 12 0v3"/>
                            <path d="M17 4a3 3 0 0 1 0 6"/>
                            <path d="M17 14a5 5 0 0 1 4 5v2"/>
                        </template>

                        <template v-else-if="stat.type === 'admin'">
                            <path d="M12 3 4 6v6c0 5 8 9 8 9s8-4 8-9V6Z"/>
                            <path d="m9 12 2 2 4-4"/>
                        </template>

                        <template v-else-if="stat.type === 'member'">
                            <circle cx="12" cy="7" r="4"/>
                            <path d="M4 21v-2a8 8 0 0 1 16 0v2"/>
                        </template>

                        <template v-else>
                            <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </template>
                    </svg>
                </div>

                <strong class="members-stat-value">
                    {{ loading || error ? '—' : stat.value }}
                </strong>

                <span>{{ stat.label }}</span>
            </div>

        </div>

        <!-- Members table -->

        <div class="members-panel">

            <div class="members-panel-header">

                <div>
                    <h2>Workspace members</h2>

                    <p>
                        {{ members.length }} people
                        in this workspace
                    </p>
                </div>

                <button
                    type="button"
                    class="members-refresh"
                    :disabled="loading"
                    @click="loadMembers"
                >
                    ↻ Refresh
                </button>

            </div>

            <!-- Search and filters -->

            <div class="members-filters">

                <div class="members-search">
                    <svg
                        width="18"
                        height="18"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        aria-hidden="true"
                    >
                        <circle cx="11" cy="11" r="7"/>
                        <path d="m16 16 5 5"/>
                    </svg>

                    <input
                        v-model="searchQuery"
                        type="search"
                        aria-label="Search members"
                        placeholder="Search by name or email..."
                    />
                </div>

                <select
                    v-model="roleFilter"
                    class="members-role-filter"
                    aria-label="Filter by role"
                >
                    <option value="all">All roles</option>
                    <option value="owner">Owner</option>
                    <option value="admin">Admin</option>
                    <option value="member">Member</option>
                    <option value="viewer">Viewer</option>
                </select>

                <button
                    v-if="searchQuery || roleFilter !== 'all'"
                    type="button"
                    class="members-clear-filters"
                    @click="clearFilters"
                >
                    Clear filters
                </button>

            </div>

            <div
                v-if="loading"
                class="members-empty-state"
                role="status"
            >
                Loading workspace members...
            </div>

            <div
                v-else-if="error"
                class="members-empty-state"
                role="alert"
            >
                <h3>Unable to load members</h3>
                <p>{{ error }}</p>

                <button
                    type="button"
                    class="secondary-button"
                    @click="loadMembers"
                >
                    Try again
                </button>
            </div>

            <div
                v-else-if="!filteredMembers.length"
                class="members-empty-state"
            >
                <h3>No members found</h3>

                <p>
                    Try changing your search or role filter.
                </p>

                <button
                    type="button"
                    class="secondary-button"
                    @click="clearFilters"
                >
                    Clear filters
                </button>
            </div>

            <div v-else class="members-table-wrapper">

                <table class="members-table">

                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Role</th>
                            <th scope="col">Status</th>
                            <th scope="col">Joined</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                        <tr
                            v-for="member in filteredMembers"
                            :key="member.id"
                        >
                            <td>
                                <div class="member-identity">

                                   <UserAvatar
    class="member-avatar"
    :class="`member-avatar-${member.role}`"
    :name="member.name"
    :src="member.profile_photo_url"
/>

                                    <div class="member-identity-text">
                                        <strong>
                                            {{ member.name }}

                                            <span
                                                v-if="member.id === currentUserId"
                                                class="member-you-label"
                                            >
                                                You
                                            </span>
                                        </strong>

                                        <small>
                                            {{ member.email }}
                                        </small>
                                    </div>

                                </div>
                            </td>

                            <td>
                                <span
                                    class="member-role-badge"
                                    :class="`member-role-${member.role}`"
                                >
                                    {{ member.role }}
                                </span>
                            </td>

                            <td>
                                <span class="member-status">
                                    <span></span>
                                    Active
                                </span>
                            </td>

                            <td class="member-joined-date">
                                {{ formatDate(member.joined_at) }}
                            </td>

                            <td>
                                <div
                                    v-if="canManage(member)"
                                    class="member-row-actions"
                                >
                                    <button
                                        type="button"
                                        class="member-edit-action"
                                        @click="openEditModal(member)"
                                    >
                                        Edit role
                                    </button>

                                    <button
                                        type="button"
                                        class="member-remove-action"
                                        @click="openRemoveModal(member)"
                                    >
                                        Remove
                                    </button>
                                </div>

                                <span
                                    v-else-if="member.role === 'owner'"
                                    class="member-protected"
                                >
                                    Protected
                                </span>

                                <span
                                    v-else
                                    class="member-protected"
                                >
                                    —
                                </span>
                            </td>

                        </tr>
                    </tbody>

                </table>

            </div>

            <div
                v-if="!loading && !error"
                class="members-panel-footer"
            >
                Showing {{ filteredMembers.length }}
                of {{ members.length }} members
            </div>

        </div>

        <MemberModal
            v-if="modalMode"
            :mode="modalMode"
            :member="selectedMember"
            :current-role="currentRole"
            :loading="modalLoading"
            :error="modalError"
            @close="closeModal"
            @submit="submitModal"
        />

        <ToastNotification
            :message="toast.message"
            :type="toast.type"
            @close="toast.message = ''"
        />

    </section>
</template>
