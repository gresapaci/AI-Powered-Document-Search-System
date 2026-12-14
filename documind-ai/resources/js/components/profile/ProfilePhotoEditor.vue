
<script setup>
import {
    ref,
    computed,
    onBeforeUnmount,
} from 'vue';

import UserAvatar from '../common/UserAvatar.vue';
import { profileService } from '../../services/profileService';

const props = defineProps({
    user: {
        type: Object,
        required: true,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits([
    'profile-updated',
    'busy-change',
    'notify',
]);

const fileInput = ref(null);
const selectedFile = ref(null);
const previewUrl = ref(null);
const loading = ref(false);
const error = ref('');

let disposed = false;

const allowedTypes = [
    'image/jpeg',
    'image/png',
    'image/webp',
];

const maxSize = 2 * 1024 * 1024;

const avatarSource = computed(() =>
    previewUrl.value || props.user.profile_photo_url || null
);

function choosePhoto() {
    if (loading.value || props.disabled) return;

    fileInput.value?.click();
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

function cancelSelection() {
    if (loading.value) return;

    clearPreview();
    error.value = '';
}

function handleFileChange(event) {

    if (loading.value || props.disabled) return;

    const file = event.target.files?.[0];

    if (!file) return;

    clearPreview();

    error.value = '';

    if (!allowedTypes.includes(file.type)) {
        error.value = 'Please select a JPG, PNG or WebP image.';
        return;
    }

    if (file.size > maxSize) {
        error.value = 'The photo must not exceed 2 MB.';
        return;
    }

    selectedFile.value = file;
    previewUrl.value = URL.createObjectURL(file);
}

function setLoading(value) {
    loading.value = value;
    emit('busy-change', value);
}

function getErrorMessage(err) {

    const status = err.response?.status;

    if (status === 422) {
        return err.response?.data?.errors?.photo?.[0]
            || 'Please select a valid image.';
    }

    if (status === 413) {
        return 'The selected image is too large.';
    }

    if (status === 401 || status === 419) {
        return 'Your session has expired. Please refresh the page.';
    }

    if (status === 429) {
        return 'Too many requests. Please try again later.';
    }

    return 'Unable to update your photo. Please try again.';
}

async function uploadPhoto() {

    if (
        !selectedFile.value
        || loading.value
        || props.disabled
    ) {
        return;
    }

    setLoading(true);
    error.value = '';

    try {

        const response = await profileService.uploadPhoto(
            selectedFile.value
        );

        if (disposed) return;

        emit('profile-updated', response.data.user);

        clearPreview();

        emit('notify', 'Profile photo updated successfully.');

    } catch (err) {

        if (!disposed) {
            error.value = getErrorMessage(err);
        }

    } finally {

        if (!disposed) {
            setLoading(false);
        }
    }
}

async function removePhoto() {

    if (
        !props.user.profile_photo_url
        || loading.value
        || props.disabled
    ) {
        return;
    }

    setLoading(true);
    error.value = '';

    try {

        const response = await profileService.removePhoto();

        if (disposed) return;

        emit('profile-updated', response.data.user);

        clearPreview();

        emit('notify', 'Profile photo removed successfully.');

    } catch (err) {

        if (!disposed) {
            error.value = getErrorMessage(err);
        }

    } finally {

        if (!disposed) {
            setLoading(false);
        }
    }
}

onBeforeUnmount(() => {
    disposed = true;
    clearPreview();
    emit('busy-change', false);
});
</script>

<template>
    <div class="profile-photo-editor">

        <div class="profile-photo-heading">
            <h3>Profile picture</h3>

            <p>
                Personalize your DocuMind AI account.
            </p>
        </div>

        <div class="profile-photo-content">

            <UserAvatar
                class="profile-photo-avatar"
                :name="user.name"
                :src="avatarSource"
            />

            <div class="profile-photo-details">

                <strong>{{ user.name }}</strong>

                <span class="profile-photo-email">
                    {{ user.email }}
                </span>

                <input
                    ref="fileInput"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    hidden
                    :disabled="loading || disabled"
                    @change="handleFileChange"
                />

                <div class="profile-photo-actions">

                    <template v-if="selectedFile">

                        <button
                            type="button"
                            class="primary-button"
                            :disabled="loading || disabled"
                            @click="uploadPhoto"
                        >
                            {{ loading
                                ? 'Uploading...'
                                : 'Save photo' }}
                        </button>

                        <button
                            type="button"
                            class="secondary-button"
                            :disabled="loading"
                            @click="cancelSelection"
                        >
                            Cancel
                        </button>

                    </template>

                    <template v-else>

                        <button
                            type="button"
                            class="secondary-button"
                            :disabled="loading || disabled"
                            @click="choosePhoto"
                        >
                            {{ user.profile_photo_url
                                ? 'Change photo'
                                : 'Upload photo' }}
                        </button>

                        <button
                            v-if="user.profile_photo_url"
                            type="button"
                            class="profile-photo-remove"
                            :disabled="loading || disabled"
                            @click="removePhoto"
                        >
                            {{ loading
                                ? 'Please wait...'
                                : 'Remove' }}
                        </button>

                    </template>

                </div>

                <small class="profile-photo-help">
                    JPG, PNG or WebP. Maximum 2 MB.
                </small>

                <small
                    v-if="selectedFile"
                    class="profile-photo-preview-label"
                >
                    Preview — photo not saved yet.
                </small>

            </div>

        </div>

        <p
            v-if="error"
            class="profile-photo-error"
            role="alert"
        >
            {{ error }}
        </p>

    </div>
</template>
