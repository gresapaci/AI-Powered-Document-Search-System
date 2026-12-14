<script setup>
import {
    computed,
    reactive,
    ref,
    onMounted,
    onBeforeUnmount,
} from 'vue';

const props = defineProps({
    document: {
        type: Object,
        required: true,
    },
    loading: {
        type: Boolean,
        default: false,
    },
    errors: {
        type: Object,
        default: () => ({}),
    },
});

const emit = defineEmits([
    'close',
    'submit',
]);

const titleInput = ref(null);

const form = reactive({
    title: props.document.title || '',
    author: props.document.author || '',
    document_date: props.document.document_date
        ? String(props.document.document_date).slice(0, 10)
        : '',
});

const hasChanges = computed(() =>
    form.title.trim() !== (props.document.title || '')
    || form.author.trim() !== (props.document.author || '')
    || form.document_date !== (
        props.document.document_date
            ? String(props.document.document_date).slice(0, 10)
            : ''
    )
);

const canSave = computed(() =>
    hasChanges.value
    && form.title.trim()
    && !props.loading
);

function close() {

    if (!props.loading) {
        emit('close');
    }
}

function submit() {

    if (!canSave.value) return;

    emit('submit', {
        title: form.title.trim(),
        author: form.author.trim() || null,
        document_date: form.document_date || null,
    });
}

function handleEscape(event) {

    if (event.key === 'Escape') {
        close();
    }
}

onMounted(() => {

    titleInput.value?.focus();

    window.addEventListener('keydown', handleEscape);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleEscape);
});
</script>

<template>
    <Teleport to="body">

        <div
            class="dm-document-modal-overlay"
            @click.self="close"
        >

            <section
                class="dm-document-modal dm-document-edit-modal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="document-edit-title"
            >

                <header class="dm-document-modal-header">

                    <div class="dm-document-edit-icon">

                        <svg
                            width="23"
                            height="23"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="m16 3 5 5-13 13H3v-5Z"/>
                            <path d="m14 5 5 5"/>
                        </svg>

                    </div>

                    <div class="dm-document-modal-heading">

                        <h2 id="document-edit-title">
                            Edit metadata
                        </h2>

                        <p>
                            Update information about this document.
                        </p>

                    </div>

                    <button
                        type="button"
                        class="dm-document-modal-close"
                        aria-label="Close edit dialog"
                        :disabled="loading"
                        @click="close"
                    >
                        ×
                    </button>

                </header>

                <form @submit.prevent="submit">

                    <div class="dm-document-modal-body">

                        <div class="dm-document-edit-note">

                            <strong>
                                {{ document.original_name }}
                            </strong>

                            <p>
                                The original PDF file will not be modified.
                            </p>

                        </div>

                        <div class="dm-document-form-field">

                            <label for="edit-document-title">
                                Document title
                            </label>

                            <input
                                id="edit-document-title"
                                ref="titleInput"
                                v-model="form.title"
                                type="text"
                                maxlength="255"
                                :disabled="loading"
                                required
                            />

                            <small
                                v-if="errors.title"
                                class="dm-document-field-error"
                            >
                                {{ errors.title[0] }}
                            </small>

                        </div>

                        <div class="dm-document-form-field">

                            <label for="edit-document-author">
                                Author
                            </label>

                            <input
                                id="edit-document-author"
                                v-model="form.author"
                                type="text"
                                maxlength="255"
                                placeholder="Enter document author"
                                :disabled="loading"
                            />

                            <small
                                v-if="errors.author"
                                class="dm-document-field-error"
                            >
                                {{ errors.author[0] }}
                            </small>

                        </div>

                        <div class="dm-document-form-field">

                            <label for="edit-document-date">
                                Document date
                            </label>

                            <input
                                id="edit-document-date"
                                v-model="form.document_date"
                                type="date"
                                :disabled="loading"
                            />

                            <small
                                v-if="errors.document_date"
                                class="dm-document-field-error"
                            >
                                {{ errors.document_date[0] }}
                            </small>

                        </div>

                        <p
                            v-if="errors.general"
                            class="dm-document-field-error"
                            role="alert"
                        >
                            {{ errors.general[0] }}
                        </p>

                    </div>

                    <footer class="dm-document-modal-footer">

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
                            :disabled="!canSave"
                        >
                            {{
                                loading
                                    ? 'Saving...'
                                    : 'Save changes'
                            }}
                        </button>

                    </footer>

                </form>

            </section>

        </div>

    </Teleport>
</template>
