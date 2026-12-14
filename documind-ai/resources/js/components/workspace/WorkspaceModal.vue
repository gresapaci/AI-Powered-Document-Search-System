
<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({
    organization: {
        type: Object,
        default: null,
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

const emit = defineEmits(['close', 'submit']);

const name = ref('');

const isEditing = computed(() =>
    props.organization !== null
);

watch(
    () => props.organization,
    (organization) => {
        name.value = organization?.name || '';
    },
    { immediate: true }
);

function close() {
    if (!props.loading) {
        emit('close');
    }
}

function submit() {
    if (!name.value.trim() || props.loading) {
        return;
    }

    emit('submit', {
        name: name.value.trim(),
    });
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
                class="workspace-modal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="workspace-modal-title"
            >

                <div class="workspace-modal-header">

                    <h2 id="workspace-modal-title">
                        {{ isEditing
                            ? 'Edit workspace'
                            : 'Create workspace' }}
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
                    {{ isEditing
                        ? 'Update your workspace information.'
                        : 'Create an organization to manage your documents.' }}
                </p>

                <form @submit.prevent="submit">

                    <label for="workspace-name">
                        Organization name
                    </label>

                    <input
                        id="workspace-name"
                        v-model.trim="name"
                        placeholder="e.g. Acme Company"
                        maxlength="255"
                        :disabled="loading"
                        required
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
                            class="primary-button"
                            :disabled="loading || !name.trim()"
                        >
                            {{ loading
                                ? 'Saving...'
                                : isEditing
                                    ? 'Save changes'
                                    : 'Create workspace' }}
                        </button>

                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
