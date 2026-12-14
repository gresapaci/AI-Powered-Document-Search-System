
<script setup>
import {
    computed,
    reactive,
    ref,
    watch,
    onMounted,
    onBeforeUnmount,
} from 'vue';

import { organizationService } from '../../services/organizationService';
import UserAvatar from '../common/UserAvatar.vue';

const props = defineProps({
    organization: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits([
    'updated',
    'delete',
    'manage-members',
    'notify',
    'busy-change',
]);

const form = reactive({
    name: '',
    description: '',
});

const saving = ref(false);
const logoLoading = ref(false);

const errors = ref({});
const logoError = ref('');

const stats = ref(null);
const statsLoading = ref(true);
const statsError = ref('');

const fileInput = ref(null);
const selectedFile = ref(null);
const previewUrl = ref(null);

let disposed = false;

const statsController = new AbortController();

const allowedTypes = [
    'image/jpeg',
    'image/png',
    'image/webp',
];

const role = computed(() =>
    props.organization.pivot?.role
);

const canEdit = computed(() =>
    ['owner', 'admin'].includes(role.value)
);

const canDelete = computed(() =>
    role.value === 'owner'
);

const busy = computed(() =>
    saving.value || logoLoading.value
);

const hasChanges = computed(() =>
    form.name.trim() !== props.organization.name
    || form.description.trim()
        !== (props.organization.description || '')
);

const canSave = computed(() =>
    canEdit.value
    && hasChanges.value
    && form.name.trim()
    && !busy.value
);

const logoSource = computed(() =>
    previewUrl.value
    || props.organization.logo_url
    || null
);

const createdDate = computed(() => {

    if (!props.organization.created_at) {
        return '—';
    }

    const date = new Date(
        props.organization.created_at
    );

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(date);
});

function resetForm() {

    form.name = props.organization.name;
    form.description = props.organization.description || '';

    errors.value = {};
}

function getErrorMessage(err) {

    const status = err.response?.status;

    if (status === 403) {
        return 'You do not have permission to perform this action.';
    }

    if (status === 404) {
        return 'This workspace could not be found.';
    }

    if (status === 401 || status === 419) {
        return 'Your session has expired. Please refresh the page.';
    }

    if (status === 429) {
        return 'Too many requests. Please try again later.';
    }

    if (status === 413) {
        return 'The selected file is too large.';
    }

    return 'Unable to complete the action. Please try again.';
}

async function loadStats() {

    statsLoading.value = true;
    statsError.value = '';

    try {

        const response = await organizationService.getStats(
            props.organization.id,
            {
                signal: statsController.signal,
            }
        );

        if (disposed) return;

        stats.value = response.data;

    } catch (err) {

        if (disposed || err.code === 'ERR_CANCELED') {
            return;
        }

        statsError.value =
            'Unable to load workspace statistics.';

    } finally {

        if (!disposed) {
            statsLoading.value = false;
        }
    }
}

async function saveSettings() {

    if (!canSave.value) return;

    saving.value = true;
    errors.value = {};

    try {

        const response = await organizationService.update(
            props.organization.id,
            {
                name: form.name.trim(),
                description: form.description.trim() || null,
            }
        );

        if (disposed) return;

        emit('updated', response.data);

        emit(
            'notify',
            'Workspace settings saved successfully.'
        );

    } catch (err) {

        if (disposed) return;

        errors.value = err.response?.status === 422
            ? err.response.data.errors
            : {
                general: [getErrorMessage(err)],
            };

    } finally {

        if (!disposed) {
            saving.value = false;
        }
    }
}

function clearPreview() {

    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
    }

    previewUrl.value = null;
    selectedFile.value = null;

    if (fileInput.value) {
        fileInput.value.value = '';
    }
}

function chooseLogo() {

    if (!canEdit.value || busy.value) {
        return;
    }

    fileInput.value?.click();
}

function handleFileChange(event) {

    if (!canEdit.value || busy.value) {
        return;
    }

    const file = event.target.files?.[0];

    if (!file) return;

    clearPreview();

    logoError.value = '';

    if (!allowedTypes.includes(file.type)) {

        logoError.value =
            'Please select a JPG, PNG or WebP image.';

        return;
    }

    if (file.size > 2 * 1024 * 1024) {

        logoError.value =
            'The logo must not exceed 2 MB.';

        return;
    }

    selectedFile.value = file;
    previewUrl.value = URL.createObjectURL(file);
}

function cancelLogo() {

    if (busy.value) return;

    clearPreview();

    logoError.value = '';
}

async function uploadLogo() {

    if (
        !canEdit.value
        || !selectedFile.value
        || busy.value
    ) {
        return;
    }

    logoLoading.value = true;
    logoError.value = '';

    try {

        const response = await organizationService.uploadLogo(
            props.organization.id,
            selectedFile.value
        );

        if (disposed) return;

        emit('updated', response.data.organization);

        clearPreview();

        emit(
            'notify',
            'Workspace logo updated successfully.'
        );

    } catch (err) {

        if (disposed) return;

        logoError.value =
            err.response?.data?.errors?.logo?.[0]
            || getErrorMessage(err);

    } finally {

        if (!disposed) {
            logoLoading.value = false;
        }
    }
}

async function removeLogo() {

    if (
        !canEdit.value
        || !props.organization.logo_url
        || busy.value
    ) {
        return;
    }

    logoLoading.value = true;
    logoError.value = '';

    try {

        const response = await organizationService.removeLogo(
            props.organization.id
        );

        if (disposed) return;

        emit('updated', response.data.organization);

        clearPreview();

        emit(
            'notify',
            'Workspace logo removed successfully.'
        );

    } catch (err) {

        if (disposed) return;

        logoError.value = getErrorMessage(err);

    } finally {

        if (!disposed) {
            logoLoading.value = false;
        }
    }
}

watch(
    () => [
        props.organization.name,
        props.organization.description,
    ],
    resetForm,
    { immediate: true }
);

watch(
    busy,
    value => emit('busy-change', value),
    { flush: 'sync' }
);

onMounted(loadStats);

onBeforeUnmount(() => {
    disposed = true;
    statsController.abort();
    clearPreview();

    emit('busy-change', false);
});
</script>

<template>
    <div class="workspace-settings">

        <!-- General Settings -->

        <section class="settings-panel">

            <div class="settings-panel-heading">
                <h2>General settings</h2>

                <p>
                    Manage your workspace identity
                    and information.
                </p>
            </div>

            <div
                v-if="!canEdit"
                class="workspace-readonly-notice"
            >
                You have read-only access to workspace settings.
                Contact an owner or administrator to make changes.
            </div>

            <!-- Workspace Logo -->

            <div class="workspace-logo-editor">

                <h3>Workspace logo</h3>

                <p class="muted">
                    Personalize the identity of your workspace.
                </p>

                <div class="workspace-logo-content">

                    <UserAvatar
                        class="workspace-logo-avatar"
                        :name="organization.name"
                        :src="logoSource"
                    />

                    <div class="workspace-logo-details">

                        <strong>
                            {{ organization.name }}
                        </strong>

                        <template v-if="canEdit">

                            <input
                                ref="fileInput"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                hidden
                                :disabled="busy"
                                @change="handleFileChange"
                            />

                            <div class="workspace-logo-actions">

                                <template v-if="selectedFile">

                                    <button
                                        type="button"
                                        class="primary-button"
                                        :disabled="busy"
                                        @click="uploadLogo"
                                    >
                                        {{ logoLoading
                                            ? 'Uploading...'
                                            : 'Save logo' }}
                                    </button>

                                    <button
                                        type="button"
                                        class="secondary-button"
                                        :disabled="busy"
                                        @click="cancelLogo"
                                    >
                                        Cancel
                                    </button>

                                </template>

                                <template v-else>

                                    <button
                                        type="button"
                                        class="secondary-button"
                                        :disabled="busy"
                                        @click="chooseLogo"
                                    >
                                        {{ organization.logo_url
                                            ? 'Change logo'
                                            : 'Upload logo' }}
                                    </button>

                                    <button
                                        v-if="organization.logo_url"
                                        type="button"
                                        class="profile-photo-remove"
                                        :disabled="busy"
                                        @click="removeLogo"
                                    >
                                        {{ logoLoading
                                            ? 'Please wait...'
                                            : 'Remove' }}
                                    </button>

                                </template>

                            </div>

                            <small class="settings-field-help">
                                JPG, PNG or WebP. Maximum 2 MB.
                            </small>

                            <small
                                v-if="selectedFile"
                                class="profile-photo-preview-label"
                            >
                                Preview — logo not saved yet.
                            </small>

                        </template>

                    </div>

                </div>

                <p
                    v-if="logoError"
                    class="settings-error"
                    role="alert"
                >
                    {{ logoError }}
                </p>

            </div>

            <!-- General Form -->

            <form
                class="settings-form"
                @submit.prevent="saveSettings"
            >

                <div class="settings-field">

                    <label for="workspace-name">
                        Workspace name
                    </label>

                    <input
                        id="workspace-name"
                        v-model="form.name"
                        type="text"
                        maxlength="255"
                        :disabled="!canEdit || busy"
                        required
                    />

                    <small
                        v-if="errors.name"
                        class="settings-field-error"
                    >
                        {{ errors.name[0] }}
                    </small>

                </div>

                <div class="settings-field">

                    <label for="workspace-description">
                        Description
                    </label>

                    <textarea
                        id="workspace-description"
                        v-model="form.description"
                        maxlength="1000"
                        rows="4"
                        placeholder="Describe your workspace..."
                        :disabled="!canEdit || busy"
                    ></textarea>

                    <div class="workspace-description-help">
                        <small>
                            A short description of your workspace.
                        </small>

                        <small>
                            {{ form.description.length }}/1000
                        </small>
                    </div>

                    <small
                        v-if="errors.description"
                        class="settings-field-error"
                    >
                        {{ errors.description[0] }}
                    </small>

                </div>

                <p
                    v-if="errors.general"
                    class="settings-error"
                    role="alert"
                >
                    {{ errors.general[0] }}
                </p>

                <div
                    v-if="canEdit"
                    class="settings-form-actions"
                >

                    <button
                        type="button"
                        class="secondary-button"
                        :disabled="busy"
                        @click="resetForm"
                    >
                        Cancel
                    </button>

                    <button
                        type="submit"
                        class="primary-button settings-save-button"
                        :disabled="!canSave"
                    >
                        {{ saving
                            ? 'Saving...'
                            : 'Save changes' }}
                    </button>

                </div>

            </form>

        </section>

        <!-- Workspace Information -->

        <section class="settings-panel">

            <div class="settings-panel-heading">

                <h2>Workspace information</h2>

                <p>
                    View your workspace details and membership.
                </p>

            </div>

            <div class="workspace-info-content">

                <div class="workspace-info-row">

                    <span>Your role</span>

                    <span
                        class="member-role-badge"
                        :class="`member-role-${role}`"
                    >
                        {{ role || 'Unknown' }}
                    </span>

                </div>

                <div class="workspace-info-row">

                    <span>Team members</span>

                    <strong>
                        {{ statsLoading || statsError
                            ? '—'
                            : stats?.team_members ?? '—' }}
                    </strong>

                </div>

                <div class="workspace-info-row">

                    <span>Total documents</span>

                    <strong>
                        {{ statsLoading || statsError
                            ? '—'
                            : stats?.total_documents ?? '—' }}
                    </strong>

                </div>

                <div class="workspace-info-row">

                    <span>AI-ready documents</span>

                    <strong>
                        {{ statsLoading || statsError
                            ? '—'
                            : stats?.ai_ready ?? '—' }}
                    </strong>

                </div>

                <div class="workspace-info-row">

                    <span>Created</span>

                    <strong>
                        {{ createdDate }}
                    </strong>

                </div>

                <p
                    v-if="statsError"
                    class="settings-error"
                    role="alert"
                >
                    {{ statsError }}
                </p>

                <button
                    type="button"
                    class="workspace-manage-members"
                    :disabled="busy"
                    @click="emit('manage-members')"
                >

                    <svg
                        width="20"
                        height="20"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        aria-hidden="true"
                    >
                        <circle cx="9" cy="7" r="3"/>
                        <path d="M3 21v-3a6 6 0 0 1 12 0v3"/>
                        <path d="M17 4a3 3 0 0 1 0 6"/>
                        <path d="M17 14a5 5 0 0 1 4 5v2"/>
                    </svg>

                    <span>View team members</span>

                    <span aria-hidden="true">→</span>

                </button>

            </div>

        </section>

        <!-- Danger Zone -->

        <section
            v-if="canDelete"
            class="settings-panel workspace-danger-panel"
        >

            <div class="settings-panel-heading">

                <h2>Danger Zone</h2>

                <p>
                    Destructive actions for this workspace.
                </p>

            </div>

            <div class="workspace-danger-content">

                <div>

                    <h3>Delete this workspace</h3>

                    <p>
                        Permanently delete this workspace,
                        its documents, AI data and memberships.
                        This action cannot be undone.
                    </p>

                </div>

                <button
                    type="button"
                    class="member-danger-button"
                    :disabled="busy"
                    @click="emit('delete', organization)"
                >
                    Delete workspace
                </button>

            </div>

        </section>

    </div>
</template>
