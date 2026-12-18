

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
    ref,
    watch,
} from 'vue';

import { documentService }
    from '../services/documentService';

import DocumentDetailsModal from '../components/documents/DocumentDetailsModal.vue';

import EditDocumentModal from '../components/documents/EditDocumentModal.vue';

import ToastNotification from '../components/common/ToastNotification.vue';
import NavigationIcon from '../components/layout/NavigationIcon.vue';

import DocumentActionsMenu from '../components/documents/DocumentActionsMenu.vue';
import DocumentBulkToolbar from '../components/documents/DocumentBulkToolbar.vue';
import DocumentConfirmModal from '../components/documents/DocumentConfirmModal.vue';
import PdfViewerModal from '../components/documents/PdfViewerModal.vue';
import DocumentOrganizeModal from '../components/documents/DocumentOrganizeModal.vue';
import CollectionsPanel from '../components/documents/CollectionsPanel.vue';

const props = defineProps({
    organizationId: {
        type: Number,
        required: true
    },
    role: {
        type: String,
        required: true
    },
    autoOpenUpload: {
        type: Boolean,
        default: false
    }
});

const documents = ref([]);

const selectedIds = ref([]);
const previewDocument = ref(null);
const organizingDocument = ref(null);
const organizeLoading = ref(false);
const organizeError = ref('');
const confirmAction = ref(null);
const actionLoading = ref(false);
const actionError = ref('');
const collections = ref([]);
const collectionsError = ref('');
const showCollections = ref(false);
const collectionFilter = ref('all');
const tagFilter = ref('all');

const selectedDocumentId = ref(null);
const editingDocument = ref(null);

const metadataLoading = ref(false);
const metadataErrors = ref({});

const toast = ref({
    message: '',
    type: 'success',
});

const search = ref('');
const statusFilter = ref('all');
const aiStatusFilter = ref('all');
const authorFilter = ref('all');

const dateFrom = ref('');
const dateTo = ref('');

const sortBy = ref('newest');

const showAdvancedFilters = ref(false);
const loadingDocuments = ref(false);

const currentPage = ref(1);
const pageSize = ref(10);

let disposed = false;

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

const canEditMetadata = computed(() =>
    ['owner', 'admin'].includes(props.role)
);

const selectedDocument = computed(() =>
    documents.value.find(
        doc => doc.id === selectedDocumentId.value
    ) || null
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

// Embedding progress is only shown while a document is not yet searchable.
function embeddingProgress(doc) {
    if (!doc.embedding_total || !['processing', 'paused', 'failed'].includes(doc.embedding_status)) {
        return null;
    }

    const done = doc.embedding_processed || 0;
    const resumeAt = doc.embedding_resume_at ? new Date(doc.embedding_resume_at) : null;
    let note = '';

    if (doc.embedding_status === 'paused') {
        const reasons = {
            provider_daily: 'Gemini daily quota reached',
            provider_limit: 'Gemini is limiting requests',
        };
        const reason = reasons[doc.embedding_pause_reason] || 'Daily indexing limit reached';

        note = resumeAt ? `${reason}. Resumes ${resumeAt.toLocaleString()}` : reason;
    } else if (doc.embedding_stalled) {
        note = 'Stalled. Use Reprocess to resume.';
    } else if (doc.embedding_status === 'processing' && resumeAt > new Date()) {
        note = 'Waiting for the rate limit';
    }

    return {
        done,
        total: doc.embedding_total,
        percent: Math.floor((done / doc.embedding_total) * 100),
        note,
    };
}

const availableAuthors = computed(() =>
    [...new Set(
        documents.value
            .map(doc => doc.author)
            .filter(Boolean)
    )].sort((a, b) => a.localeCompare(b))
);

const invalidDateRange = computed(() =>
    Boolean(
        dateFrom.value
        && dateTo.value
        && dateFrom.value > dateTo.value
    )
);

const activeFilterCount = computed(() =>
    [
        search.value.trim() !== '',
        statusFilter.value !== 'all',
        aiStatusFilter.value !== 'all',
        authorFilter.value !== 'all',
        dateFrom.value !== '',
        dateTo.value !== '',
        collectionFilter.value !== 'all',
        tagFilter.value !== 'all',
    ].filter(Boolean).length
);

const filteredDocuments = computed(() => {

    if (invalidDateRange.value) {
        return [];
    }

    const query = search.value
        .trim()
        .toLowerCase();

    const result = documents.value.filter(doc => {

        const searchableText = [
            doc.title,
            doc.original_name,
            doc.author,
        ]
            .filter(Boolean)
            .join(' ')
            .toLowerCase();

        const matchesSearch =
            searchableText.includes(query);

        const matchesStatus =
            statusFilter.value === 'all'
            || doc.status === statusFilter.value;

        const matchesAiStatus =
            aiStatusFilter.value === 'all'
            || doc.embedding_status === aiStatusFilter.value;

        const matchesAuthor =
            authorFilter.value === 'all'
            || doc.author === authorFilter.value;

        const documentDate = doc.document_date
            ? String(doc.document_date).slice(0, 10)
            : '';

        const matchesDateFrom =
            !dateFrom.value
            || (
                documentDate
                && documentDate >= dateFrom.value
            );

        const matchesDateTo =
            !dateTo.value
            || (
                documentDate
                && documentDate <= dateTo.value
            );

        const matchesCollection = collectionFilter.value === 'all'
            || (collectionFilter.value === 'none' && !doc.collection_id)
            || doc.collection_id === collectionFilter.value;

        const matchesTag = tagFilter.value === 'all'
            || (doc.tags || []).includes(tagFilter.value);

        return (
            matchesSearch
            && matchesStatus
            && matchesAiStatus
            && matchesAuthor
            && matchesDateFrom
            && matchesDateTo
            && matchesCollection
            && matchesTag
        );
    });

    return result.sort((a, b) => {

        switch (sortBy.value) {

            case 'oldest':
                return new Date(a.created_at)
                    - new Date(b.created_at);

            case 'name-asc':
                return (a.title || '')
                    .localeCompare(b.title || '');

            case 'name-desc':
                return (b.title || '')
                    .localeCompare(a.title || '');

            case 'size-desc':
                return Number(b.file_size || 0)
                    - Number(a.file_size || 0);

            case 'size-asc':
                return Number(a.file_size || 0)
                    - Number(b.file_size || 0);

            case 'pages-desc':
                return Number(b.page_count || 0)
                    - Number(a.page_count || 0);

            case 'date-desc':
                return (b.document_date || '')
                    .localeCompare(a.document_date || '');

            case 'newest':
            default:
                return new Date(b.created_at)
                    - new Date(a.created_at);
        }
    });
});

const totalPages = computed(() =>
    Math.max(
        1,
        Math.ceil(
            filteredDocuments.value.length
            / pageSize.value
        )
    )
);

const paginatedDocuments = computed(() => {

    const start =
        (currentPage.value - 1) * pageSize.value;

    return filteredDocuments.value.slice(
        start,
        start + pageSize.value
    );
});

const selectedCount = computed(() => selectedIds.value.length);
const allPageSelected = computed(() =>
    paginatedDocuments.value.length > 0
    && paginatedDocuments.value.every(doc => selectedIds.value.includes(doc.id))
);
const availableTags = computed(() =>
    [...new Set(documents.value.flatMap(doc => doc.tags || []))]
        .sort((a, b) => a.localeCompare(b))
);
const collectionNames = computed(() => Object.fromEntries(
    collections.value.map(collection => [collection.id, collection.name])
));

const firstResult = computed(() =>
    filteredDocuments.value.length
        ? (currentPage.value - 1) * pageSize.value + 1
        : 0
);

const lastResult = computed(() =>
    Math.min(
        currentPage.value * pageSize.value,
        filteredDocuments.value.length
    )
);

function clearFilters() {

    search.value = '';
    statusFilter.value = 'all';
    aiStatusFilter.value = 'all';
    authorFilter.value = 'all';

    dateFrom.value = '';
    dateTo.value = '';

    collectionFilter.value = 'all';
    tagFilter.value = 'all';
    clearSelection();

    sortBy.value = 'newest';
    currentPage.value = 1;
}

function goToPage(page) {

    if (page >= 1 && page <= totalPages.value) {
        currentPage.value = page;
    }
}

watch(
    [
        search,
        statusFilter,
        aiStatusFilter,
        authorFilter,
        dateFrom,
        dateTo,
        sortBy,
        pageSize,
        collectionFilter,
        tagFilter,
    ],
    () => {
        currentPage.value = 1;
        clearSelection();
    }
);

watch(documents, items => {
    const existingIds = new Set(items.map(item => item.id));
    selectedIds.value = selectedIds.value.filter(id => existingIds.has(id));
});

watch(totalPages, pages => {
    if (currentPage.value > pages) {
        currentPage.value = pages;
    }
});

const loadDocuments = async () => {

    if (disposed || loadingDocuments.value) {
        return;
    }

    loadingDocuments.value = true;

    try {

        const response = await documentService.getAll(
            props.organizationId
        );

        if (disposed) return;

        documents.value = response.data;

    } catch (err) {

        if (disposed) return;

        error.value = err.response?.data?.message
            || 'Unable to load documents.';

    } finally {

        if (!disposed) {
            loadingDocuments.value = false;
        }
    }
};

async function refreshDocuments() {
    error.value = '';
    await loadDocuments();
}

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

function notify(message, type = 'success') {

    toast.value = {
        message,
        type,
    };
}

function openDocumentDetails(document) {

    if (metadataLoading.value) return;

    selectedDocumentId.value = document.id;
}

function closeDocumentDetails() {

    selectedDocumentId.value = null;
}

function openEditDocument(document) {

    if (
        !canEditMetadata.value
        || metadataLoading.value
    ) {
        return;
    }

    selectedDocumentId.value = null;

    editingDocument.value = { ...document };

    metadataErrors.value = {};
}

function closeEditDocument() {

    if (metadataLoading.value) return;

    editingDocument.value = null;

    metadataErrors.value = {};
}

async function saveDocumentMetadata(data) {

    if (
        !editingDocument.value
        || !canEditMetadata.value
        || metadataLoading.value
    ) {
        return;
    }

    metadataLoading.value = true;
    metadataErrors.value = {};

    const documentId = editingDocument.value.id;

    try {

        const response = await documentService.update(
            props.organizationId,
            documentId,
            data
        );

        if (disposed) return;

        documents.value = documents.value.map(doc =>
            doc.id === documentId
                ? {
                    ...doc,
                    ...response.data,
                }
                : doc
        );

        metadataLoading.value = false;

        closeEditDocument();

        notify('Document metadata updated successfully.');

        await loadDocuments();

    } catch (err) {

        if (disposed) return;

        const status = err.response?.status;

        if (status === 422) {

            metadataErrors.value =
                err.response?.data?.errors || {
                    general: ['Please check the provided information.'],
                };

        } else if (status === 403) {

            metadataErrors.value = {
                general: [
                    'You do not have permission to edit this document.',
                ],
            };

        } else if (status === 404) {

            metadataErrors.value = {
                general: [
                    'This document could not be found.',
                ],
            };

        } else {

            metadataErrors.value = {
                general: [
                    'Unable to update document metadata.',
                ],
            };
        }

    } finally {

        metadataLoading.value = false;
    }
}

function toggleSelection(id) {
    if (actionLoading.value) return;
    if (selectedIds.value.includes(id)) {
        selectedIds.value = selectedIds.value.filter(item => item !== id);
    } else {
        selectedIds.value = [...selectedIds.value, id];
    }
}

function toggleAllPage() {
    if (actionLoading.value) return;
    const ids = paginatedDocuments.value.map(doc => doc.id);
    if (allPageSelected.value) {
        selectedIds.value = selectedIds.value.filter(id => !ids.includes(id));
    } else {
        selectedIds.value = [...new Set([...selectedIds.value, ...ids])];
    }
}

function clearSelection() { selectedIds.value = []; }

function requestAction(action, ids) {
    if (!ids.length || actionLoading.value) return;
    if (action === 'delete' && !canDelete.value) return;
    if (action === 'reprocess' && !canEditMetadata.value) return;
    if (ids.length > 50) {
        notify('Select a maximum of 50 documents.', 'error');
        return;
    }
    actionError.value = '';
    confirmAction.value = { action, ids: [...ids] };
}

function closeConfirmation() {
    if (actionLoading.value) return;
    confirmAction.value = null;
    actionError.value = '';
}

async function executeAction() {
    if (!confirmAction.value || actionLoading.value) return;
    actionLoading.value = true;
    actionError.value = '';
    const action = confirmAction.value.action;
    const ids = confirmAction.value.ids;
    try {
        const response = await documentService.bulk(props.organizationId, action, ids);
        if (disposed) return;
        const successfulIds = response.data.results
            .filter(item => item.success).map(item => item.id);
        selectedIds.value = selectedIds.value.filter(id => !successfulIds.includes(id));
        confirmAction.value = null;
        const successful = response.data.successful;
        const failed = response.data.failed;
        if (failed) {
            notify(`${successful} completed, ${failed} failed.`, 'error');
        } else {
            notify(action === 'delete'
                ? `${successful} document(s) deleted.`
                : `${successful} document(s) queued for reprocessing.`);
        }
        await refreshDocuments();
        await loadCollections();
    } catch (err) {
        actionError.value = err.response?.data?.message
            || 'Unable to complete document action.';
    } finally { actionLoading.value = false; }
}

async function loadCollections() {
    collectionsError.value = '';
    try {
        const response = await documentService.getCollections(props.organizationId);
        if (disposed) return;
        collections.value = response.data;
        if (collectionFilter.value !== 'all' && collectionFilter.value !== 'none'
            && !collections.value.some(item => item.id === collectionFilter.value)) {
            collectionFilter.value = 'all';
        }
    } catch {
        if (!disposed) collectionsError.value = 'Unable to load collections.';
    }
}

async function refreshCollections() {
    await loadCollections();
    await refreshDocuments();
}

function openOrganize(document) {
    if (!canEditMetadata.value) return;
    organizeError.value = '';
    organizingDocument.value = { ...document };
}
function closeOrganize() {
    if (organizeLoading.value) return;
    organizingDocument.value = null;
    organizeError.value = '';
}

async function saveOrganizationData(data) {
    if (!organizingDocument.value || organizeLoading.value
        || !canEditMetadata.value) return;
    organizeLoading.value = true;
    organizeError.value = '';
    try {
        const response = await documentService.organize(
            props.organizationId, organizingDocument.value.id, data
        );
        if (disposed) return;
        documents.value = documents.value.map(doc =>
            doc.id === response.data.id ? { ...doc, ...response.data } : doc
        );
        organizingDocument.value = null;
        notify('Document organization updated.');
        await refreshCollections();
    } catch (err) {
        organizeError.value = err.response?.data?.errors?.collection_id?.[0]
            || err.response?.data?.message || 'Unable to organize document.';
    } finally { organizeLoading.value = false; }
}

function handleDocumentAction(action, document) {
    switch (action) {
        case 'details':
            openDocumentDetails(document); break;
        case 'edit':
            openEditDocument(document); break;
        case 'preview':
            previewDocument.value = document; break;
        case 'download':
            window.location.href = documentService.downloadUrl(
                props.organizationId, document.id
            );
            break;
        case 'reprocess':
            requestAction('reprocess', [document.id]); break;
        case 'delete':
            requestAction('delete', [document.id]); break;
        case 'organize':
            openOrganize(document); break;
    }
}

onMounted(async () => {

    if (props.autoOpenUpload && canUpload.value) {
        error.value = '';
        showUpload.value = true;
    }

    await loadDocuments();

    await loadCollections();

    if (disposed) return;

    polling = setInterval(() => {

        if (
            processingCount.value > 0
            && !uploading.value
            && !metadataLoading.value
            && !actionLoading.value
            && !organizeLoading.value
            && !disposed
        ) {
            loadDocuments();
        }

    }, 3000);
});

onUnmounted(() => {

    disposed = true;

    if (polling) {
        clearInterval(polling);
    }
});
</script>

<template>
    <section class="documents-page">

        <div class="documents-heading">

            <div>
                <span class="dm-documents-eyebrow">
                    KNOWLEDGE BASE
                </span>

                <h1>Documents</h1>

                <p class="muted">
                    Manage, organize and explore your knowledge base.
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

       
        <div class="workspace-stats dm-document-stats">

            <!-- Total documents -->
            <div class="stat-card">

                <div class="dm-doc-stat-icon dm-doc-stat-total">
                    <NavigationIcon name="documents" />
                </div>

                <span>Total documents</span>

                <h2>{{ documents.length }}</h2>

                <small>Documents in this workspace</small>

            </div>

            <!-- AI Ready -->
            <div class="stat-card">

                <div class="dm-doc-stat-icon dm-doc-stat-ready">
                    <svg width="21" height="21"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true">
                        <circle cx="12" cy="12" r="9"/>
                        <path d="m8 12 3 3 5-6"/>
                    </svg>
                </div>

                <span>AI Ready</span>

                <h2 class="ready-text">
                    {{ aiReadyCount }}
                </h2>

                <small>Available for AI search</small>

            </div>

            <!-- Total chunks -->
            <div class="stat-card">

                <div class="dm-doc-stat-icon dm-doc-stat-chunks">
                    <NavigationIcon name="tools" />
                </div>

                <span>Total chunks</span>

                <h2>{{ totalChunks }}</h2>

                <small>Extracted document chunks</small>

            </div>

            <!-- Processing -->
            <div class="stat-card">

                <div class="dm-doc-stat-icon dm-doc-stat-processing">
                    <svg width="21" height="21"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        aria-hidden="true">
                        <circle cx="12" cy="12" r="9"/>
                        <path d="M12 7v5l3 2"/>
                    </svg>
                </div>

                <span>Processing</span>

                <h2 class="processing-text">
                    {{ processingCount }}
                </h2>

                <small>Awaiting or undergoing processing</small>

            </div>

        </div>

        <p
            v-if="error && !showUpload"
            class="workspace-error"
        >
            {{ error }}
        </p>

        <div class="document-table-card">

            <div class="dm-document-library-heading">
                <div>
                    <h2>Document library</h2>
                    <p>Browse and manage your workspace documents.</p>
                </div>

                <span class="dm-library-count">
                    {{ documents.length }} documents
                </span>
            </div>

            <div class="advanced-document-toolbar">

                <div class="advanced-document-search">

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
                        <circle cx="11" cy="11" r="7"/>
                        <path d="m16 16 5 5"/>
                    </svg>

                    <input
                        v-model="search"
                        type="search"
                        aria-label="Search documents"
                        placeholder="Search documents..."
                    />

                </div>

                <select
                    v-model="statusFilter"
                    aria-label="Processing status"
                >
                    <option value="all">All statuses</option>
                    <option value="pending">Pending</option>
                    <option value="processing">Processing</option>
                    <option value="ready">Ready</option>
                    <option value="failed">Failed</option>
                </select>

                <select
                    v-model="sortBy"
                    aria-label="Sort documents"
                >
                    <option value="newest">Newest first</option>
                    <option value="oldest">Oldest first</option>
                    <option value="name-asc">Name: A–Z</option>
                    <option value="name-desc">Name: Z–A</option>
                    <option value="size-desc">Largest first</option>
                    <option value="size-asc">Smallest first</option>
                    <option value="pages-desc">Most pages</option>
                    <option value="date-desc">Document date</option>
                </select>

                <button
                    type="button"
                    class="document-toolbar-button"
                    :class="{ active: showAdvancedFilters }"
                    :aria-expanded="showAdvancedFilters"
                    @click="showAdvancedFilters = !showAdvancedFilters"
                >

                    <svg
                        width="17"
                        height="17"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        aria-hidden="true"
                    >
                        <path d="M4 7h16M7 12h10M10 17h4"/>
                    </svg>

                    Filters

                    <span
                        v-if="activeFilterCount"
                        class="document-filter-count"
                    >
                        {{ activeFilterCount }}
                    </span>

                </button>

                <button type="button" class="document-toolbar-button"
                    :class="{ active: showCollections }"
                    @click="showCollections = !showCollections">
                    Collections
                </button>

                <button
                    type="button"
                    class="document-toolbar-button"
                    :disabled="loadingDocuments"
                    @click="refreshDocuments"
                >
                    ↻ Refresh
                </button>

            </div>

            <CollectionsPanel v-if="showCollections"
                :organization-id="organizationId" :collections="collections"
                :can-edit="canEditMetadata" @changed="refreshCollections" @notify="notify" />
            <p v-if="collectionsError" class="dm-management-error">
                {{ collectionsError }}
            </p>

            <!-- Advanced filters -->

            <div
                v-if="showAdvancedFilters"
                class="advanced-document-filters"
            >

                <div class="document-filter-field">

                    <label for="document-ai-filter">
                        AI Status
                    </label>

                    <select
                        id="document-ai-filter"
                        v-model="aiStatusFilter"
                    >
                        <option value="all">All AI statuses</option>
                        <option value="ready">AI Ready</option>
                        <option value="pending">Pending</option>
                        <option value="processing">Processing</option>
                        <option value="paused">Paused</option>
                        <option value="failed">Failed</option>
                    </select>

                </div>

                <div class="document-filter-field">

                    <label for="document-author-filter">
                        Author
                    </label>

                    <select
                        id="document-author-filter"
                        v-model="authorFilter"
                    >
                        <option value="all">All authors</option>

                        <option
                            v-for="item in availableAuthors"
                            :key="item"
                            :value="item"
                        >
                            {{ item }}
                        </option>

                    </select>

                </div>

                <div class="document-filter-field">

                    <label for="document-date-from">
                        Document date from
                    </label>

                    <input
                        id="document-date-from"
                        v-model="dateFrom"
                        type="date"
                        :max="dateTo || undefined"
                    />

                </div>

                <div class="document-filter-field">

                    <label for="document-date-to">
                        Document date to
                    </label>

                    <input
                        id="document-date-to"
                        v-model="dateTo"
                        type="date"
                        :min="dateFrom || undefined"
                    />

                </div>

                <div class="document-filter-field">
                    <label for="collection-filter">Collection</label>
                    <select id="collection-filter" v-model="collectionFilter">
                        <option value="all">All collections</option>
                        <option value="none">Uncategorized</option>
                        <option v-for="collection in collections" :key="collection.id"
                            :value="collection.id">{{ collection.name }}</option>
                    </select>
                </div>
                <div class="document-filter-field">
                    <label for="tag-filter">Tag</label>
                    <select id="tag-filter" v-model="tagFilter">
                        <option value="all">All tags</option>
                        <option v-for="tag in availableTags" :key="tag" :value="tag">
                            {{ tag }}
                        </option>
                    </select>
                </div>

                <p
                    v-if="invalidDateRange"
                    class="document-filter-error"
                    role="alert"
                >
                    The start date must not be after the end date.
                </p>

            </div>

            <div class="document-results-bar">

                <span aria-live="polite">
                    {{ filteredDocuments.length }}
                    of {{ documents.length }} documents
                </span>

                <button
                    v-if="activeFilterCount || sortBy !== 'newest'"
                    type="button"
                    class="document-clear-filters"
                    @click="clearFilters"
                >
                    Clear all filters
                </button>

            </div>

            <DocumentBulkToolbar :count="selectedCount" :can-delete="canDelete"
                :can-edit="canEditMetadata" :loading="actionLoading"
                @clear="clearSelection" @delete="requestAction('delete', selectedIds)"
                @reprocess="requestAction('reprocess', selectedIds)" />

            <div class="table-scroll">

                <table class="document-table">

                    <thead>
                        <tr>
                            <th class="dm-checkbox-column">
                                <input v-if="canEditMetadata || canDelete" type="checkbox"
                                    aria-label="Select all documents on this page"
                                    :checked="allPageSelected" :disabled="actionLoading" @change="toggleAllPage" />
                            </th>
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
                            v-for="doc in paginatedDocuments"
                            :key="doc.id"
                        >

                            <td class="dm-checkbox-column">
                                <input v-if="canEditMetadata || canDelete" type="checkbox"
                                    :aria-label="'Select ' + doc.title" :checked="selectedIds.includes(doc.id)"
                                    :disabled="actionLoading" @change="toggleSelection(doc.id)" />
                            </td>

                            <td>
                                <div class="document-name">

                                    <div class="pdf-icon">
                                        PDF
                                    </div>

                                    <div>
                                        <button
                                            type="button"
                                            class="document-title-button"
                                            :title="doc.title"
                                            @click="openDocumentDetails(doc)"
                                        >
                                            {{ doc.title }}
                                        </button>

                                        <small
                                            class="document-original-filename"
                                            :title="doc.original_name"
                                        >
                                            {{ doc.original_name }}
                                        </small>

                                        <div v-if="doc.collection_id || doc.tags?.length" class="dm-document-labels">
                                            <span v-if="doc.collection_id" class="dm-collection-label">
                                                {{ collectionNames[doc.collection_id] || 'Collection' }}
                                            </span>
                                            <span v-for="tag in (doc.tags || []).slice(0, 3)" :key="tag" class="dm-tag">
                                                {{ tag }}
                                            </span>
                                            <small v-if="(doc.tags || []).length > 3">+{{ doc.tags.length - 3 }}</small>
                                        </div>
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

                                <template v-for="progress in [embeddingProgress(doc)]" :key="doc.id">
                                    <div v-if="progress" class="embedding-progress">
                                        <progress
                                            :value="progress.done"
                                            :max="progress.total"
                                            :aria-label="`Embedding progress for ${doc.title}`"
                                        />
                                        <small>{{ progress.done }} / {{ progress.total }} chunks ({{ progress.percent }}%)</small>
                                        <small v-if="progress.note">{{ progress.note }}</small>
                                    </div>
                                </template>
                            </td>

                            <td>
                                <div class="document-actions">
                                    <DocumentActionsMenu :document="doc" :can-edit="canEditMetadata"
                                        :can-delete="canDelete" :disabled="actionLoading"
                                        @action="handleDocumentAction" />
                                </div>
                            </td>

                        </tr>

                        <tr v-if="!filteredDocuments.length">

                            <td colspan="9">

                                <div class="empty-documents">

                                    <template v-if="loadingDocuments">

                                        <h3>Loading documents...</h3>

                                    </template>

                                    <template v-else-if="error">

                                        <h3>Unable to load documents</h3>

                                        <button
                                            type="button"
                                            class="secondary-button"
                                            @click="refreshDocuments"
                                        >
                                            Try again
                                        </button>

                                    </template>

                                    <template v-else-if="documents.length">

                                        <h3>No matching documents</h3>

                                        <p class="muted">
                                            Try changing your search or filters.
                                        </p>

                                        <button
                                            type="button"
                                            class="secondary-button"
                                            @click="clearFilters"
                                        >
                                            Clear filters
                                        </button>

                                    </template>

                                    <template v-else>

                                        <h3>No documents found</h3>

                                        <p class="muted">
                                            This workspace has no documents yet.
                                        </p>

                                        <button
                                            v-if="canUpload"
                                            type="button"
                                            class="primary-button"
                                            @click="error = ''; showUpload = true"
                                        >
                                            Upload document
                                        </button>

                                    </template>

                                </div>

                            </td>

                        </tr>

                    </tbody>

                </table>

            </div>

            <div class="document-pagination">

                <span class="document-pagination-info">

                    Showing {{ firstResult }}–{{ lastResult }}
                    of {{ filteredDocuments.length }} documents

                </span>

                <div class="document-pagination-controls">

                    <label for="document-page-size">
                        Rows per page
                    </label>

                    <select
                        id="document-page-size"
                        v-model.number="pageSize"
                    >
                        <option :value="10">10</option>
                        <option :value="25">25</option>
                        <option :value="50">50</option>
                    </select>

                    <button
                        type="button"
                        aria-label="Previous page"
                        :disabled="currentPage === 1"
                        @click="goToPage(currentPage - 1)"
                    >
                        ‹
                    </button>

                    <span>
                        {{ currentPage }} / {{ totalPages }}
                    </span>

                    <button
                        type="button"
                        aria-label="Next page"
                        :disabled="currentPage >= totalPages"
                        @click="goToPage(currentPage + 1)"
                    >
                        ›
                    </button>

                </div>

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

        <DocumentDetailsModal
            v-if="selectedDocument"
            :document="selectedDocument"
            :organization-id="organizationId"
            :can-edit="canEditMetadata"
            @close="closeDocumentDetails"
            @edit="openEditDocument"
        />

        <EditDocumentModal
            v-if="editingDocument"
            :key="editingDocument.id"
            :document="editingDocument"
            :loading="metadataLoading"
            :errors="metadataErrors"
            @close="closeEditDocument"
            @submit="saveDocumentMetadata"
        />

        <DocumentConfirmModal v-if="confirmAction" :action="confirmAction.action"
            :count="confirmAction.ids.length" :loading="actionLoading" :error="actionError"
            @close="closeConfirmation" @confirm="executeAction" />

        <PdfViewerModal v-if="previewDocument" :document="previewDocument"
            :organization-id="organizationId" @close="previewDocument = null" />

        <DocumentOrganizeModal v-if="organizingDocument" :key="organizingDocument.id"
            :document="organizingDocument" :collections="collections"
            :loading="organizeLoading" :error="organizeError"
            @close="closeOrganize" @submit="saveOrganizationData" />

        <ToastNotification
            :message="toast.message"
            :type="toast.type"
            @close="toast.message = ''"
        />

    </section>
</template>
