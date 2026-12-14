<script setup>
import { computed, ref, onMounted } from 'vue';

const props = defineProps({
    organization: {
        type: Object,
        required: true,
    },
    loading: {
        type: Boolean,
        default: false,
    },
    error: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['close', 'confirm']);

const confirmation = ref('');
const confirmationInput = ref(null);

const canDelete = computed(() =>
    confirmation.value === props.organization.name
    && !props.loading
);

onMounted(() => {
    confirmationInput.value?.focus();
});

function close() {
    if (!props.loading) {
        emit('close');
    }
}

function confirmDelete() {
    if (canDelete.value) {
        emit('confirm');
    }
}
</script>

<template>
    <Teleport to="body">

        <div
            class="modal-overlay"
            @click.self="close"
            @keydown.esc="close"
        >

            <div
                class="workspace-modal delete-workspace-modal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="delete-workspace-title"
            >

                <div class="delete-workspace-icon">
                    <svg
                        width="25"
                        height="25"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M3 6h18"/>
                        <path d="M19 6v14H5V6"/>
                        <path d="M9 6V3h6v3"/>
                        <path d="M10 10v6"/>
                        <path d="M14 10v6"/>
                    </svg>
                </div>

                <div class="workspace-modal-header">

                    <h2 id="delete-workspace-title">
                        Delete workspace
                    </h2>

                    <button
                        type="button"
                        class="modal-close-button"
                        aria-label="Close dialog"
                        :disabled="loading"
                        @click="close"
                    >
                        ×
                    </button>

                </div>

                <p class="muted">
                    Are you sure you want to delete
                    <strong>{{ organization.name }}</strong>?
                </p>

                <div class="delete-workspace-warning">
                    This action is permanent.
                    All associated documents, embeddings,
                    workspace memberships and search history
                    will be removed.
                </div>

                <form @submit.prevent="confirmDelete">

                    <label for="delete-confirmation">
                        Type
                        <strong>{{ organization.name }}</strong>
                        to confirm.
                    </label>

                    <input
                        id="delete-confirmation"
                        ref="confirmationInput"
                        v-model="confirmation"
                        placeholder="Enter workspace name"
                        autocomplete="off"
                        :disabled="loading"
                    />

                    <p
                        v-if="error"
                        class="workspace-error"
                        role="alert"
                    >
                        {{ error }}
                    </p>

                    <div class="modal-actions">

                        <button
                            type="button"
                            class="secondary-button"
                            :disabled="loading"
                            @click="close"
                        >
                            Cancel
                        </button>

                        <button
                            type="submit"
                            class="delete-workspace-button"
                            :disabled="!canDelete"
                        >
                            {{ loading
                                ? 'Deleting...'
                                : 'Delete workspace' }}
                        </button>

                    </div>

                </form>

            </div>

        </div>

    </Teleport>
</template>
