
<script setup>
import { computed, reactive, ref, watch } from 'vue';

import { profileService } from '../services/profileService';
import ToastNotification from '../components/common/ToastNotification.vue';
import ProfilePhotoEditor from '../components/profile/ProfilePhotoEditor.vue';
import WorkspaceSettings from '../components/workspace/WorkspaceSettings.vue';
import AppearanceSettings from '../components/settings/AppearanceSettings.vue';


const props = defineProps({
    user: {
        type: Object,
        required: true,
    },
    initialTab: {
        type: String,
        default: 'profile',
    },
    organization: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits([
    'profile-updated',
    'workspace-updated',
    'delete-workspace',
    'manage-members',
    'workspace-busy',
]);

const activeTab = ref('profile');

const tabs = [
    { id: 'profile', label: 'My Profile' },
    { id: 'security', label: 'Security' },
    { id: 'workspace', label: 'Workspace' },
    { id: 'appearance', label: 'Appearance' },
];

const profile = reactive({
    name: '',
    email: '',
    current_password: '',
});

const password = reactive({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const profileLoading = ref(false);
const passwordLoading = ref(false);
const photoLoading = ref(false);

const profileErrors = ref({});
const passwordErrors = ref({});

const showCurrentPassword = ref(false);
const showNewPassword = ref(false);
const showConfirmPassword = ref(false);

const toast = ref({
    message: '',
    type: 'success',
});

const initials = computed(() =>
    props.user.name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map(part => part.charAt(0).toUpperCase())
        .join('')
);

const emailChanged = computed(() =>
    profile.email.trim().toLowerCase()
    !== props.user.email
);

const profileChanged = computed(() =>
    profile.name.trim() !== props.user.name
    || emailChanged.value
);

const canSaveProfile = computed(() =>
    profileChanged.value
    && profile.name.trim()
    && profile.email.trim()
    && (!emailChanged.value || profile.current_password)
    && !profileLoading.value
    && !photoLoading.value
);

const workspaceLoading = ref(false);

function handleWorkspaceBusy(value) {
    workspaceLoading.value = value;
    emit('workspace-busy', value);
}

const passwordsMatch = computed(() =>
    password.password === password.password_confirmation
);

const canSavePassword = computed(() =>
    password.current_password
    && password.password
    && password.password_confirmation
    && passwordsMatch.value
    && !passwordLoading.value
);

function notify(message, type = 'success') {
    toast.value = { message, type };
}

function resetProfile() {
    profile.name = props.user.name;
    profile.email = props.user.email;
    profile.current_password = '';

    profileErrors.value = {};
}

function resetPassword() {
    password.current_password = '';
    password.password = '';
    password.password_confirmation = '';

    passwordErrors.value = {};

    showCurrentPassword.value = false;
    showNewPassword.value = false;
    showConfirmPassword.value = false;
}

function changeTab(tab) {
    if (
        profileLoading.value
        || passwordLoading.value
        || photoLoading.value
        || workspaceLoading.value
    ) {
        return;
    }

    if (!tabs.some(item => item.id === tab)) {
        return;
    }

    profile.current_password = '';

    resetPassword();

    activeTab.value = tab;
}

function getErrors(error) {
    if (error.response?.status === 422) {
        return error.response.data.errors || {
            general: ['Please check the provided information.'],
        };
    }

    if (error.response?.status === 401) {
        return {
            general: ['Your session has expired. Please sign in again.'],
        };
    }

    if (error.response?.status === 419) {
        return {
            general: ['Please refresh the page and try again.'],
        };
    }

    if (error.response?.status === 429) {
        return {
            general: ['Too many requests. Please try again later.'],
        };
    }

    return {
        general: ['Unable to save changes. Please try again.'],
    };
}

async function saveProfile() {
    if (!canSaveProfile.value) return;

    profileLoading.value = true;
    profileErrors.value = {};

    const data = {
        name: profile.name.trim(),
        email: profile.email.trim().toLowerCase(),
    };

    if (emailChanged.value) {
        data.current_password = profile.current_password;
    }

    try {
        await profileService.updateProfile(data);

        profile.current_password = '';

        try {
            const response = await profileService.getProfile();

            emit('profile-updated', response.data);

            notify('Profile updated successfully.');

        } catch {
            notify(
                'Profile saved. Please refresh to load your updated details.',
                'error'
            );
        }

    } catch (error) {

        profileErrors.value = getErrors(error);

    } finally {

        profileLoading.value = false;
    }
}

async function savePassword() {
    if (!canSavePassword.value) return;

    passwordLoading.value = true;
    passwordErrors.value = {};

    try {
        await profileService.updatePassword({
            current_password: password.current_password,
            password: password.password,
            password_confirmation: password.password_confirmation,
        });

        resetPassword();

        notify('Password changed successfully.');

    } catch (error) {

        passwordErrors.value = getErrors(error);

    } finally {

        passwordLoading.value = false;
    }
}

watch(
    () => [props.user.name, props.user.email],
    resetProfile,
    { immediate: true }
);

watch(
    () => props.initialTab,
    tab => changeTab(tab),
    { immediate: true }
);
</script>

<template>
    <section class="workspace-content settings-page">

        <div class="settings-page-heading">
            <div class="settings-eyebrow">
                ACCOUNT MANAGEMENT
            </div>

            <h1>Settings</h1>

            <p class="muted">
                Manage your personal information
                and account security.
            </p>
        </div>

        <!-- Settings navigation -->

        <nav
            class="settings-tabs"
            aria-label="Account settings"
        >
            <button
                v-for="tab in tabs"
                :key="tab.id"
                type="button"
                :class="{ active: activeTab === tab.id }"
                :aria-current="activeTab === tab.id ? 'page' : undefined"
                :disabled="
    profileLoading
    || passwordLoading
    || photoLoading
    || workspaceLoading
"
                @click="changeTab(tab.id)"
            >
                <svg
                    width="18"
                    height="18"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                ><template v-if="tab.id === 'profile'">
    <circle cx="12" cy="7" r="4"/>
    <path d="M4 21v-2a8 8 0 0 1 16 0v2"/>
</template>

<template v-else-if="tab.id === 'security'">
    <path d="M12 3 4 6v6c0 5 8 9 8 9s8-4 8-9V6Z"/>
    <path d="m9 12 2 2 4-4"/>
</template>

<template v-else-if="tab.id === 'workspace'">
    <rect x="4" y="3" width="16" height="18" rx="2"/>
    <path d="M9 21v-4h6v4"/>
    <path d="M9 7h.01M15 7h.01M9 11h.01M15 11h.01"/>
</template>

<template v-else>
    <path d="M20.9 13.35A9 9 0 0 1 10.65 3.1
             9 9 0 1 0 20.9 13.35Z"/>
</template>
                </svg>

                {{ tab.label }}
            </button>
        </nav>

        <!-- My Profile -->

        <div
            v-if="activeTab === 'profile'"
            class="settings-panel"
        >
            <div class="settings-panel-heading">
                <h2>Personal information</h2>

                <p>
                    Update your personal account details.
                </p>
            </div>

            <ProfilePhotoEditor
    :user="user"
    :disabled="profileLoading || passwordLoading"
    @busy-change="photoLoading = $event"
    @profile-updated="emit('profile-updated', $event)"
    @notify="notify"
/>

            <form
                class="settings-form"
                @submit.prevent="saveProfile"
            >
                <div class="settings-field">

                    <label for="profile-name">
                        Full name
                    </label>

                    <input
                        id="profile-name"
                        v-model="profile.name"
                        type="text"
                        maxlength="255"
                        autocomplete="name"
                        :disabled="profileLoading"
                        required
                    />

                    <small
                        v-if="profileErrors.name"
                        class="settings-field-error"
                    >
                        {{ profileErrors.name[0] }}
                    </small>

                </div>

                <div class="settings-field">

                    <label for="profile-email">
                        Email address
                    </label>

                    <input
                        id="profile-email"
                        v-model="profile.email"
                        type="email"
                        maxlength="255"
                        autocomplete="email"
                        :disabled="profileLoading"
                        required
                    />

                    <small
                        v-if="profileErrors.email"
                        class="settings-field-error"
                    >
                        {{ profileErrors.email[0] }}
                    </small>

                    <small v-else class="settings-field-help">
                        This email is used to sign in
                        to your account.
                    </small>

                </div>

                <div
                    v-if="emailChanged"
                    class="settings-field"
                >

                    <div class="settings-info-box">
                        For security reasons, confirm your
                        current password to change your email.
                    </div>

                    <label for="profile-current-password">
                        Current password
                    </label>

                    <input
                        id="profile-current-password"
                        v-model="profile.current_password"
                        type="password"
                        autocomplete="current-password"
                        :disabled="profileLoading"
                        required
                    />

                    <small
                        v-if="profileErrors.current_password"
                        class="settings-field-error"
                    >
                        {{ profileErrors.current_password[0] }}
                    </small>

                </div>

                <p
                    v-if="profileErrors.general"
                    class="settings-error"
                    role="alert"
                >
                    {{ profileErrors.general[0] }}
                </p>

                <div class="settings-form-actions">

                    <button
                        type="button"
                        class="secondary-button"
                        :disabled="profileLoading"
                        @click="resetProfile"
                    >
                        Cancel
                    </button>

                    <button
                        type="submit"
                        class="primary-button settings-save-button"
                        :disabled="!canSaveProfile"
                    >
                        {{ profileLoading
                            ? 'Saving...'
                            : 'Save changes' }}
                    </button>

                </div>
            </form>
        </div>

        <!-- Security -->

       <!-- Security -->

<div
    v-else-if="activeTab === 'security'"
    class="settings-panel"
>

            <div class="settings-panel-heading">
                <h2>Change password</h2>

                <p>
                    Update your password to keep
                    your account secure.
                </p>
            </div>

            <form
                class="settings-form"
                @submit.prevent="savePassword"
            >
                <div class="settings-field">

                    <label for="current-password">
                        Current password
                    </label>

                    <div class="settings-password-input">

                        <input
                            id="current-password"
                            v-model="password.current_password"
                            :type="showCurrentPassword ? 'text' : 'password'"
                            autocomplete="current-password"
                            :disabled="passwordLoading"
                            required
                        />

                        <button
                            type="button"
                            :aria-pressed="showCurrentPassword"
                            @click="showCurrentPassword = !showCurrentPassword"
                        >
                            {{ showCurrentPassword ? 'Hide' : 'Show' }}
                        </button>

                    </div>

                    <small
                        v-if="passwordErrors.current_password"
                        class="settings-field-error"
                    >
                        {{ passwordErrors.current_password[0] }}
                    </small>

                </div>

                <div class="settings-field">

                    <label for="new-password">
                        New password
                    </label>

                    <div class="settings-password-input">

                        <input
                            id="new-password"
                            v-model="password.password"
                            :type="showNewPassword ? 'text' : 'password'"
                            autocomplete="new-password"
                            :disabled="passwordLoading"
                            required
                        />

                        <button
                            type="button"
                            :aria-pressed="showNewPassword"
                            @click="showNewPassword = !showNewPassword"
                        >
                            {{ showNewPassword ? 'Hide' : 'Show' }}
                        </button>

                    </div>

                    <small
                        v-if="passwordErrors.password"
                        class="settings-field-error"
                    >
                        {{ passwordErrors.password[0] }}
                    </small>

                    <small v-else class="settings-field-help">
                        Choose a strong, unique password.
                    </small>

                </div>

                <div class="settings-field">

                    <label for="confirm-password">
                        Confirm new password
                    </label>

                    <div class="settings-password-input">

                        <input
                            id="confirm-password"
                            v-model="password.password_confirmation"
                            :type="showConfirmPassword ? 'text' : 'password'"
                            autocomplete="new-password"
                            :disabled="passwordLoading"
                            required
                        />

                        <button
                            type="button"
                            :aria-pressed="showConfirmPassword"
                            @click="showConfirmPassword = !showConfirmPassword"
                        >
                            {{ showConfirmPassword ? 'Hide' : 'Show' }}
                        </button>

                    </div>

                    <small
                        v-if="
                            password.password_confirmation
                            && !passwordsMatch
                        "
                        class="settings-field-error"
                    >
                        Passwords do not match.
                    </small>

                </div>

                <p
                    v-if="passwordErrors.general"
                    class="settings-error"
                    role="alert"
                >
                    {{ passwordErrors.general[0] }}
                </p>

                <div class="settings-form-actions">

                    <button
                        type="button"
                        class="secondary-button"
                        :disabled="passwordLoading"
                        @click="resetPassword"
                    >
                        Cancel
                    </button>

                    <button
                        type="submit"
                        class="primary-button settings-save-button"
                        :disabled="!canSavePassword"
                    >
                        {{ passwordLoading
                            ? 'Updating...'
                            : 'Change password' }}
                    </button>

                </div>
            </form>
        </div>


        <template v-else-if="activeTab === 'workspace'">

    <WorkspaceSettings
        v-if="organization"
        :key="'workspace-settings-' + organization.id"
        :organization="organization"
        @updated="emit('workspace-updated', $event)"
        @delete="emit('delete-workspace', $event)"
        @manage-members="emit('manage-members')"
        @notify="notify"
        @busy-change="handleWorkspaceBusy"
    />

    <div
        v-else
        class="settings-panel workspace-settings-empty"
    >
        <h3>No workspace selected</h3>

        <p class="muted">
            Create or select a workspace to manage its settings.
        </p>
    </div>

</template>


    <AppearanceSettings
    v-else-if="activeTab === 'appearance'"
    @notify="notify"
/>

        <ToastNotification
            :message="toast.message"
            :type="toast.type"
            @close="toast.message = ''"
        />

    </section>
</template>
