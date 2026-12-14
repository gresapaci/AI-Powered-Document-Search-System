<script setup>
import {
    computed,
    onMounted,
    onBeforeUnmount,
} from 'vue';

import { documentService } from '../../services/documentService';

const props = defineProps({
    document: {
        type: Object,
        required: true,
    },
    organizationId: {
        type: Number,
        required: true,
    },
    canEdit: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits([
    'close',
    'edit',
]);

function formatSize(bytes) {

    const size = Number(bytes || 0);

    if (size < 1024) {
        return `${size} B`;
    }

    if (size < 1024 * 1024) {
        return `${(size / 1024).toFixed(1)} KB`;
    }

    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
}

function formatNumber(value) {

    return value == null
        ? '—'
        : new Intl.NumberFormat('en-GB').format(value);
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

function formatDateTime(value) {

    if (!value) return '—';

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
}

const statistics = computed(() => [
    {
        label: 'File size',
        value: formatSize(props.document.file_size),
    },
    {
        label: 'Pages',
        value: formatNumber(props.document.page_count),
    },
    {
        label: 'Words',
        value: formatNumber(props.document.word_count),
    },
    {
        label: 'Chunks',
        value: formatNumber(props.document.chunk_count),
    },
]);

const information = computed(() => [
    {
        label: 'Document title',
        value: props.document.title,
    },
    {
        label: 'Original filename',
        value: props.document.original_name,
    },
    {
        label: 'Author',
        value: props.document.author || 'Not specified',
    },
    {
        label: 'Document date',
        value: formatDate(props.document.document_date),
    },
    {
        label: 'File type',
        value: props.document.mime_type,
    },
    {
        label: 'Uploaded',
        value: formatDateTime(props.document.created_at),
    },
    {
        label: 'Last updated',
        value: formatDateTime(props.document.updated_at),
    },
]);

const aiInformation = computed(() => [
    {
        label: 'Extraction status',
        value: props.document.status,
    },
    {
        label: 'AI status',
        value: props.document.embedding_status === 'ready'
            ? 'AI Ready'
            : props.document.embedding_status || 'Pending',
    },
    {
        label: 'Embedding model',
        value: props.document.embedding_model || '—',
    },
    {
        label: 'Embedding tokens',
        value: formatNumber(props.document.embedding_tokens),
    },
    {
        label: 'Processed at',
        value: formatDateTime(props.document.processed_at),
    },
    {
        label: 'Embedded at',
        value: formatDateTime(props.document.embedded_at),
    },
]);

function handleEscape(event) {

    if (event.key === 'Escape') {
        emit('close');
    }
}

onMounted(() => {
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
            @click.self="emit('close')"
        >

            <section
                class="dm-document-modal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="document-details-title"
            >

                <header class="dm-document-modal-header">

                    <div class="dm-document-modal-icon pdf-icon">

                        PDF

                    </div>

                    <div class="dm-document-modal-heading">

                        <h2 id="document-details-title">
                            Document details
                        </h2>

                        <p>
                            View document information and AI processing.
                        </p>

                    </div>

                    <button
                        type="button"
                        class="dm-document-modal-close"
                        aria-label="Close document details"
                        autofocus
                        @click="emit('close')"
                    >
                        ×
                    </button>

                </header>

                <div class="dm-document-modal-body">

                    <div class="dm-document-summary">

                        <h3>{{ document.title }}</h3>

                        <p>{{ document.original_name }}</p>

                        <div class="dm-document-statuses">

                            <span
                                class="document-status"
                                :class="document.status"
                            >
                                {{ document.status }}
                            </span>

                            <span
                                class="document-status"
                                :class="document.embedding_status"
                            >
                                {{
                                    document.embedding_status === 'ready'
                                        ? 'AI Ready'
                                        : document.embedding_status || 'Pending'
                                }}
                            </span>

                        </div>

                    </div>

                    <div class="dm-document-metrics">

                        <div
                            v-for="item in statistics"
                            :key="item.label"
                            class="dm-document-metric"
                        >

                            <span>{{ item.label }}</span>

                            <strong>{{ item.value }}</strong>

                        </div>

                    </div>

                    <div class="dm-document-info-section">

                        <h3>Document information</h3>

                        <div
                            v-for="item in information"
                            :key="item.label"
                            class="dm-document-info-row"
                        >
                            <span>{{ item.label }}</span>

                            <strong>{{ item.value }}</strong>
                        </div>

                    </div>

                    <div class="dm-document-info-section">

                        <h3>AI processing information</h3>

                        <div
                            v-for="item in aiInformation"
                            :key="item.label"
                            class="dm-document-info-row"
                        >
                            <span>{{ item.label }}</span>

                            <strong>{{ item.value }}</strong>
                        </div>

                    </div>

                </div>

                <footer class="dm-document-modal-footer">

                    <button
                        type="button"
                        class="secondary-button"
                        @click="emit('close')"
                    >
                        Close
                    </button>

                    <a
                        class="dm-document-download-button"
                        :href="documentService.downloadUrl(
                            organizationId,
                            document.id
                        )"
                    >
                        Download
                    </a>

                    <button
                        v-if="canEdit"
                        type="button"
                        class="primary-button"
                        @click="emit('edit', document)"
                    >
                        Edit metadata
                    </button>

                </footer>

            </section>

        </div>

    </Teleport>
</template>
