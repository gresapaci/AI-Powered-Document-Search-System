<script setup>
import { computed, ref, onMounted } from 'vue';

const props = defineProps({
    mode: {
        type: String,
        required: true,
    },
    member: {
        type: Object,
        default: null,
    },
    currentRole: {
        type: String,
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

const emit = defineEmits(['close', 'submit']);

const email = ref('');
const role = ref(props.member?.role || 'member');
const firstInput = ref(null);

const isAdding = computed(() => props.mode === 'add');
const isRemoving = computed(() => props.mode === 'remove');

const availableRoles = computed(() => {
    if (props.currentRole === 'owner') {
        return ['admin', 'member', 'viewer'];
    }

    return ['member', 'viewer'];
});

const title = computed(() => ({
    add: 'Add member',
    edit: 'Change member role',
    remove: 'Remove member',
}[props.mode]));

const submitLabel = computed(() => ({
    add: 'Add member',
    edit: 'Save changes',
    remove: 'Remove member',
}[props.mode]));

const roleDescriptions = {
    admin: 'Can manage documents and add members.',
    member: 'Can upload documents and use AI Search.',
    viewer: 'Can view documents and use AI Search.',
};

function close() {
    if (!props.loading) {
        emit('close');
    }
}

function submit() {
    if (props.loading) return;

    if (isRemoving.value) {
        emit('submit');
        return;
    }

    if (!availableRoles.value.includes(role.value)) {
        return;
    }

    if (isAdding.value) {
        if (!email.value.trim()) return;

        emit('submit', {
            email: email.value.trim(),
            role: role.value,
        });

        return;
    }

    emit('submit', {
        role: role.value,
    });
}

onMounted(() => {
    firstInput.value?.focus();
});
</script>

<template>
    <Teleport to="body">
        <div
            class="member-modal-overlay"
            @click.self="close"
            @keydown.esc="close"
        >
            <section
                class="member-modal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="member-modal-title"
            >
                <div class="member-modal-header">
                    <div
                        class="member-modal-icon"
                        :class="{ danger: isRemoving }"
                    >
                        {{ isRemoving ? '−' : isAdding ? '+' : '✎' }}
                    </div>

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

                <h2 id="member-modal-title">
                    {{ title }}
                </h2>

                <p v-if="isAdding" class="muted">
                    Add a registered DocuMind AI user
                    to your workspace.
                </p>

                <p v-else-if="!isRemoving" class="muted">
                    Update permissions for
                    <strong>{{ member?.name }}</strong>.
                </p>

                <form @submit.prevent="submit">

                    <template v-if="isRemoving">

                        <div class="member-remove-warning">
                            <strong>
                                Remove {{ member?.name }}?
                            </strong>

                            <p>
                                This user will lose access to
                                this workspace. Their account
                                and uploaded documents will
                                not be deleted.
                            </p>
                        </div>

                    </template>

                    <template v-else>

                        <div
                            v-if="isAdding"
                            class="member-form-group"
                        >
                            <label for="member-email">
                                Email address
                            </label>

                            <input
                                id="member-email"
                                ref="firstInput"
                                v-model.trim="email"
                                type="email"
                                placeholder="name@example.com"
                                maxlength="255"
                                :disabled="loading"
                                required
                            />

                            <small>
                                The user must already have
                                a DocuMind AI account.
                            </small>
                        </div>

                        <div class="member-form-group">
                            <label for="member-role">
                                Workspace role
                            </label>

                            <select
                                id="member-role"
                                v-model="role"
                                :disabled="loading"
                                required
                            >
                                <option
                                    v-for="option in availableRoles"
                                    :key="option"
                                    :value="option"
                                >
                                    {{
                                        option.charAt(0).toUpperCase()
                                        + option.slice(1)
                                    }}
                                </option>
                            </select>

                            <small>
                                {{ roleDescriptions[role] }}
                            </small>
                        </div>

                    </template>

                    <p
                        v-if="error"
                        class="member-form-error"
                        role="alert"
                    >
                        {{ error }}
                    </p>

                    <div class="member-modal-actions">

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
                            :class="
                                isRemoving
                                    ? 'member-danger-button'
                                    : 'primary-button'
                            "
                            :disabled="loading"
                        >
                            {{ loading ? 'Please wait...' : submitLabel }}
                        </button>

                    </div>
                </form>
            </section>
        </div>
    </Teleport>
</template>
