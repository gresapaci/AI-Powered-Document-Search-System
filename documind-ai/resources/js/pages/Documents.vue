<script setup>
const aiReadyCount = computed(() =>
    documents.value.filter(
        doc => doc.embedding_status === 'ready'
    ).length
);

const totalChunks = computed(() =>
    documents.value.reduce(
        (total, doc) =>
            total + (doc.chunk_count || 0),
        0
    )
);


import {
    computed,
    onMounted,
    onUnmounted,
    ref
} from 'vue';

import { documentService }
    from '../services/documentService';

const props = defineProps({
    organizationId: {
        type: Number,
        required: true
    },
    role: {
        type: String,
        required: true
    }
});

const documents = ref([]);
const search = ref('');
const statusFilter = ref('all');

const showUpload = ref(false);
const uploading = ref(false);
const progress = ref(0);
const error = ref('');

const file = ref(null);
const title = ref('');
const author = ref('');
const documentDate = ref('');

let polling = null;

const canUpload = computed(() =>
    ['owner', 'admin', 'member'].includes(props.role)
);

const canDelete = computed(() =>
    ['owner', 'admin'].includes(props.role)
);

const readyCount = computed(() =>
    documents.value.filter(
        doc => doc.status === 'ready'
    ).length
);

const processingCount = computed(() =>
    documents.value.filter(doc =>

        ['pending', 'processing']
            .includes(doc.status)

        ||

        (
            doc.status === 'ready' &&
            ['pending', 'processing']
                .includes(doc.embedding_status)
        )

    ).length
);

const filteredDocuments = computed(() =>
    documents.value.filter(doc => {

        const query = search.value.toLowerCase();

        const matchesSearch =
            `${doc.title} ${doc.original_name} ${doc.author || ''}`
                .toLowerCase()
                .includes(query);

        const matchesStatus =
            statusFilter.value === 'all'
            || doc.status === statusFilter.value;

        return matchesSearch && matchesStatus;
    })
);

const loadDocuments = async () => {
    try {
        const response = await documentService.getAll(
            props.organizationId
        );

        documents.value = response.data;
    } catch (err) {
        error.value = err.response?.data?.message
            || 'Unable to load documents.';
    }
};

const selectFile = (event) => {
    error.value = '';

    const selected = event.target.files[0];

    if (!selected) {
        file.value = null;
        return;
    }

    if (selected.size > 10 * 1024 * 1024) {
        error.value = 'Maximum file size is 10 MB.';
        event.target.value = '';
        file.value = null;
        return;
    }

    file.value = selected;

    if (!title.value) {
        title.value = selected.name.replace(
            /\.pdf$/i,
            ''
        );
    }
};

const uploadDocument = async () => {
    if (!file.value || uploading.value) return;

    uploading.value = true;
    progress.value = 0;
    error.value = '';

    const data = new FormData();

    data.append('file', file.value);

    if (title.value) {
        data.append('title', title.value);
    }

    if (author.value) {
        data.append('author', author.value);
    }

    if (documentDate.value) {
        data.append('document_date', documentDate.value);
    }

    try {
        await documentService.upload(
            props.organizationId,
            data,
            event => {
                if (event.total) {
                    progress.value = Math.round(
                        event.loaded / event.total * 100
                    );
                }
            }
        );

        showUpload.value = false;

        file.value = null;
        title.value = '';
        author.value = '';
        documentDate.value = '';

        await loadDocuments();

    } catch (err) {
        error.value = err.response?.data?.message
            || 'Document upload failed.';
    } finally {
        uploading.value = false;
    }
};

const deleteDocument = async (document) => {
    if (!confirm(`Delete "${document.title}"?`)) return;

    error.value = '';

    try {
        await documentService.remove(
            props.organizationId,
            document.id
        );

        await loadDocuments();

    } catch (err) {
        error.value = err.response?.data?.message
            || 'Unable to delete document.';
    }
};

const formatSize = (bytes) => {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
};

onMounted(async () => {

    await loadDocuments();

    polling = setInterval(() => {
        if (processingCount.value > 0) {
            loadDocuments();
        }
    }, 3000);

});

onUnmounted(() => {
    if (polling) clearInterval(polling);
});
</script>

<template>
    <section class="documents-page">

        <div class="documents-heading">

            <div>
                <h1>Document Repository</h1>

                <p class="muted">
                    Manage your organization's knowledge.
                </p>
            </div>

            <button
                v-if="canUpload"
                class="primary-button"
                @click="error = ''; showUpload = true"
            >
                + Upload document
            </button>

        </div>

       
<div class="workspace-stats">

    <div class="stat-card">
        <span>Total documents</span>
        <h2>{{ documents.length }}</h2>
    </div>

    <div class="stat-card">
        <span>AI Ready</span>
        <h2 class="ready-text">
            {{ aiReadyCount }}
        </h2>
    </div>

    <div class="stat-card">
        <span>Total chunks</span>
        <h2>{{ totalChunks }}</h2>
    </div>

    <div class="stat-card">
        <span>Processing</span>
        <h2 class="processing-text">
            {{ processingCount }}
        </h2>
    </div>

</div>


        <p
            v-if="error && !showUpload"
            class="workspace-error"
        >
            {{ error }}
        </p>

        <div class="document-table-card">

            <div class="document-filters">

                <input
                    v-model="search"
                    class="document-search"
                    placeholder="Search documents..."
                />

                <select v-model="statusFilter">
                    <option value="all">All statuses</option>
                    <option value="pending">Pending</option>
                    <option value="processing">Processing</option>
                    <option value="ready">Ready</option>
                    <option value="failed">Failed</option>
                </select>

            </div>

            <div class="table-scroll">

                <table class="document-table">

                    <thead>
                        <tr>
                            <th>Document name</th>
                            <th>Size</th>
                            <th>Pages</th>
                            <th>Document date</th>
                            <th>Status</th>
                            <th>Chunks</th>
                            <th>AI Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <tr
                            v-for="doc in filteredDocuments"
                            :key="doc.id"
                        >

                            <td>
                                <div class="document-name">

                                    <div class="pdf-icon">
                                        PDF
                                    </div>

                                    <div>
                                        <strong>
                                            {{ doc.title }}
                                        </strong>

                                        <small>
                                            {{ doc.original_name }}
                                        </small>
                                    </div>

                                </div>
                            </td>

                            <td>
                                {{ formatSize(doc.file_size) }}
                            </td>

                            <td>
                                {{ doc.page_count || '—' }}
                            </td>

                            <td>
                                {{ doc.document_date || '—' }}
                            </td>

                            <td>
                                <span
                                    class="document-status"
                                    :class="doc.status"
                                >
                                    {{ doc.status }}
                                </span>
                            </td>

                            <td>
                                {{ doc.chunk_count || 0 }}
                            </td>

                            <td>
                                <span
                                    class="document-status"
                                    :class="doc.embedding_status"
                                >
                                    {{ doc.embedding_status === 'ready'
                                        ? 'AI Ready'
                                        : doc.embedding_status }}
                                </span>
                            </td>

                            <td>
                                <div class="document-actions">

                                    <a
                                        :href="documentService.downloadUrl(
                                            organizationId,
                                            doc.id
                                        )"
                                    >
                                        Download
                                    </a>

                                    <button
                                        v-if="canDelete"
                                        :disabled="
                                         ['pending', 'processing'].includes(doc.status)
                                       || doc.embedding_status === 'processing'
                                        "
                                        @click="deleteDocument(doc)"
                                    >
                                        Delete
                                    </button>

                                </div>
                            </td>

                        </tr>

                        <tr v-if="!filteredDocuments.length">
                            <td colspan="8">

                                <div class="empty-documents">
                                    <h3>No documents found</h3>

                                    <p class="muted">
                                        Upload a PDF to get started.
                                    </p>
                                </div>

                            </td>
                        </tr>

                    </tbody>

                </table>

            </div>

        </div>

        <div
            v-if="showUpload"
            class="modal-overlay"
            @click.self="!uploading && (showUpload = false)"
        >

            <div class="workspace-modal upload-modal">

                <h2>Upload document</h2>

                <p class="muted">
                    Add a PDF to your organization's
                    knowledge base.
                </p>

                <form @submit.prevent="uploadDocument">

                    <label>PDF document</label>

                    <div class="upload-area">
                        <input
                            type="file"
                            accept=".pdf,application/pdf"
                            :disabled="uploading"
                            @change="selectFile"
                            required
                        />

                        <small>PDF only · Max 10 MB</small>
                    </div>

                    <label>Document title</label>

                    <input
                        v-model.trim="title"
                        placeholder="Employee Handbook"
                        maxlength="255"
                    />

                    <label>Author (optional)</label>

                    <input
                        v-model.trim="author"
                        placeholder="HR Department"
                        maxlength="255"
                    />

                    <label>Document date (optional)</label>

                    <input
                        v-model="documentDate"
                        type="date"
                    />

                    <div
                        v-if="uploading"
                        class="upload-progress"
                    >
                        <progress
                            :value="progress"
                            max="100"
                        />

                        <small>
                            Uploading... {{ progress }}%
                        </small>
                    </div>

                    <p
                        v-if="error"
                        class="workspace-error"
                    >
                        {{ error }}
                    </p>

                    <div class="modal-actions">

                        <button
                            type="button"
                            class="secondary-button"
                            :disabled="uploading"
                            @click="showUpload = false"
                        >
                            Cancel
                        </button>

                        <button
                            type="submit"
                            class="primary-button"
                            :disabled="uploading || !file"
                        >
                            {{ uploading
                                ? 'Uploading...'
                                : 'Upload document' }}
                        </button>

                    </div>

                </form>

            </div>

        </div>

    </section>
</template>
