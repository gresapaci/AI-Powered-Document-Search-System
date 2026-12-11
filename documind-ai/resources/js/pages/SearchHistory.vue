<script setup>
import {
    ref,
    reactive,
    onMounted,
    watch,
    onBeforeUnmount,
} from 'vue';

import { historyService } from '../services/historyService';

const props = defineProps({
    organizationId: {
        type: Number,
        required: true,
    },
});

const emit = defineEmits(['ask-again']);

const loading = ref(false);
const error = ref('');
const history = ref([]);
const expandedId = ref(null);
const copiedId = ref(null);

const statistics = ref({
    total_searches: 0,
    average_response_ms: null,
    average_retrieval_ms: null,
    average_ttft_ms: null,
    total_input_tokens: 0,
    total_output_tokens: 0,
});

const pagination = ref({
    current_page: 1,
    last_page: 1,
    total: 0,
    from: null,
    to: null,
});

const filters = reactive({
    search: '',
    date_from: '',
    date_to: '',
});

let requestId = 0;
let copyTimeout = null;

async function loadHistory(page = 1) {

    if (
        filters.date_from
        && filters.date_to
        && filters.date_from > filters.date_to
    ) {
        error.value =
            'The end date must be after or equal to the start date.';

        return;
    }

    const currentRequest = ++requestId;

    loading.value = true;
    error.value = '';
    expandedId.value = null;

    try {

        const params = {
            page,
        };

        if (filters.search.trim()) {

            params.search = filters.search.trim();
        }

        if (filters.date_from) {

            params.date_from = filters.date_from;
        }

        if (filters.date_to) {

            params.date_to = filters.date_to;
        }

        const result = await historyService.getHistory(
            props.organizationId,
            params
        );

        if (currentRequest !== requestId) {
            return;
        }

        const data = result.history;

        history.value = data.data ?? [];

        statistics.value = result.statistics;

        pagination.value = {
            current_page: data.current_page,
            last_page: data.last_page,
            total: data.total,
            from: data.from,
            to: data.to,
        };

    } catch (err) {

        if (currentRequest !== requestId) {
            return;
        }

        history.value = [];

        error.value =
            err.response?.data?.message
            || 'Unable to load your search history.';

    } finally {

        if (currentRequest === requestId) {

            loading.value = false;
        }
    }
}

function applyFilters() {

    loadHistory(1);
}

function clearFilters() {

    filters.search = '';
    filters.date_from = '';
    filters.date_to = '';

    loadHistory(1);
}

function formatTime(milliseconds) {

    if (
        milliseconds === null
        || milliseconds === undefined
    ) {
        return '—';
    }

    const value = Number(milliseconds);

    if (value >= 1000) {

        return `${(value / 1000).toFixed(2)}s`;
    }

    return `${Math.round(value)}ms`;
}

function formatNumber(value) {

    return Number(value ?? 0).toLocaleString();
}

function formatDate(value) {

    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(date);
}

function toggleDetails(itemId) {

    expandedId.value =
        expandedId.value === itemId
            ? null
            : itemId;
}

async function copyQuestion(item) {

    try {

        await navigator.clipboard.writeText(
            item.query
        );

        copiedId.value = item.id;

        clearTimeout(copyTimeout);

        copyTimeout = setTimeout(() => {

            copiedId.value = null;

        }, 1800);

    } catch {

        error.value = 'Unable to copy the question.';
    }
}

function askAgain(item) {

    emit('ask-again', item.query);
}

function changePage(page) {

    if (
        page < 1
        || page > pagination.value.last_page
        || loading.value
    ) {
        return;
    }

    loadHistory(page);
}

watch(
    () => props.organizationId,
    () => {

        history.value = [];

        statistics.value = {
            total_searches: 0,
            average_response_ms: null,
            average_retrieval_ms: null,
            average_ttft_ms: null,
            total_input_tokens: 0,
            total_output_tokens: 0,
        };

        clearFilters();
    }
);

onMounted(() => {

    loadHistory();
});

onBeforeUnmount(() => {

    requestId++;
    clearTimeout(copyTimeout);
});
</script>

<template>
    <section class="search-history-page">

        <!-- Page Header -->

        <header class="history-header">

            <div>

                <span class="history-eyebrow">
                    WORKSPACE ACTIVITY
                </span>

                <h1>Search History</h1>

                <p>
                    Review your previous AI searches,
                    retrieved sources and response performance.
                </p>

            </div>

            <button
                type="button"
                class="history-refresh-button"
                :disabled="loading"
                @click="loadHistory(pagination.current_page)"
            >
                <span aria-hidden="true">↻</span>
                Refresh
            </button>

        </header>

        <!-- Statistics -->

        <div class="history-stats-grid">

            <article class="history-stat-card">

                <span class="history-stat-label">
                    Total Searches
                </span>

                <strong>
                    {{ formatNumber(statistics.total_searches) }}
                </strong>

                <small>Matching search records</small>

            </article>

            <article class="history-stat-card">

                <span class="history-stat-label">
                    Avg. Response Time
                </span>

                <strong>
                    {{ formatTime(statistics.average_response_ms) }}
                </strong>

                <small>End-to-end processing</small>

            </article>

            <article class="history-stat-card">

                <span class="history-stat-label">
                    Avg. Retrieval Time
                </span>

                <strong>
                    {{ formatTime(statistics.average_retrieval_ms) }}
                </strong>

                <small>Document retrieval</small>

            </article>

            <article class="history-stat-card">

                <span class="history-stat-label">
                    Avg. TTFT
                </span>

                <strong>
                    {{ formatTime(statistics.average_ttft_ms) }}
                </strong>

                <small>Time to first token</small>

            </article>

        </div>

        <!-- History Filters -->

        <form
            class="history-filters"
            @submit.prevent="applyFilters"
        >

            <div class="history-filter-field history-search-field">

                <label for="history-search">
                    Search questions
                </label>

                <input
                    id="history-search"
                    v-model="filters.search"
                    type="search"
                    maxlength="500"
                    placeholder="Search previous questions..."
                />

            </div>

            <div class="history-filter-field">

                <label for="history-date-from">
                    From
                </label>

                <input
                    id="history-date-from"
                    v-model="filters.date_from"
                    type="date"
                    :max="filters.date_to || undefined"
                />

            </div>

            <div class="history-filter-field">

                <label for="history-date-to">
                    To
                </label>

                <input
                    id="history-date-to"
                    v-model="filters.date_to"
                    type="date"
                    :min="filters.date_from || undefined"
                />

            </div>

            <div class="history-filter-actions">

                <button
                    type="submit"
                    class="history-primary-button"
                    :disabled="loading"
                >
                    Apply filters
                </button>

                <button
                    type="button"
                    class="history-secondary-button"
                    @click="clearFilters"
                >
                    Clear
                </button>

            </div>

        </form>

        <!-- Error State -->

        <div
            v-if="error"
            class="history-error"
            role="alert"
        >
            {{ error }}
        </div>

        <!-- Loading State -->

        <div
            v-if="loading"
            class="history-empty-state"
            role="status"
        >

            <div class="history-spinner"></div>

            <h3>Loading search history...</h3>

            <p>Retrieving your previous searches.</p>

        </div>

        <!-- Empty State -->

        <div
            v-else-if="!history.length && !error"
            class="history-empty-state"
        >

            <div class="history-empty-icon">
                ↶
            </div>

            <h3>No searches found</h3>

            <p>
                Start asking questions in AI Search,
                or try changing your filters.
            </p>

        </div>

        <!-- History List -->

        <section
            v-else-if="history.length"
            class="history-results"
        >

            <div class="history-results-heading">

                <div>

                    <h2>Recent searches</h2>

                    <p>
                        {{ pagination.total }} matching searches
                    </p>

                </div>

                <span class="history-sort-label">
                    Newest first
                </span>

            </div>

            <article
                v-for="item in history"
                :key="item.id"
                class="history-item"
            >

                <button
                    type="button"
                    class="history-item-summary"
                    :aria-expanded="expandedId === item.id"
                    @click="toggleDetails(item.id)"
                >

                    <div class="history-question-icon">
                        AI
                    </div>

                    <div class="history-item-content">

                        <h3>{{ item.query }}</h3>

                        <div class="history-item-meta">

                            <span class="history-model-tag">
                                {{ item.model || 'No model' }}
                            </span>

                            <span>
                                {{ item.sources_count }}
                                sources
                            </span>

                            <span>
                                {{ formatTime(item.total_ms) }}
                            </span>

                            <span>
                                {{ formatDate(item.created_at) }}
                            </span>

                        </div>

                    </div>

                    <span
                        class="history-expand-icon"
                        :class="{
                            'is-expanded': expandedId === item.id
                        }"
                        aria-hidden="true"
                    >
                        ›
                    </span>

                </button>

                <!-- Expandable Details -->

                <div
                    v-if="expandedId === item.id"
                    class="history-item-details"
                >

                    <div class="history-details-heading">

                        <h4>Search performance</h4>

                        <span>Search #{{ item.id }}</span>

                    </div>

                    <div class="history-details-grid">

                        <div class="history-detail-card">

                            <span>Retrieval</span>

                            <strong>
                                {{ formatTime(item.retrieval_ms) }}
                            </strong>

                        </div>

                        <div class="history-detail-card">

                            <span>Generation</span>

                            <strong>
                                {{ formatTime(item.generation_ms) }}
                            </strong>

                        </div>

                        <div class="history-detail-card">

                            <span>Total time</span>

                            <strong>
                                {{ formatTime(item.total_ms) }}
                            </strong>

                        </div>

                        <div class="history-detail-card">

                            <span>TTFT</span>

                            <strong>
                                {{ formatTime(item.ttft_ms) }}
                            </strong>

                        </div>

                        <div class="history-detail-card">

                            <span>Input tokens</span>

                            <strong>
                                {{ formatNumber(item.input_tokens) }}
                            </strong>

                        </div>

                        <div class="history-detail-card">

                            <span>Output tokens</span>

                            <strong>
                                {{ formatNumber(item.output_tokens) }}
                            </strong>

                        </div>

                    </div>

                    <div class="history-item-actions">

                        <button
                            type="button"
                            class="history-secondary-button"
                            @click="copyQuestion(item)"
                        >
                            {{
                                copiedId === item.id
                                    ? 'Copied!'
                                    : 'Copy question'
                            }}
                        </button>

                        <button
                            type="button"
                            class="history-primary-button"
                            @click="askAgain(item)"
                        >
                            Ask again →
                        </button>

                    </div>

                </div>

            </article>

            <!-- Pagination -->

            <footer class="history-pagination">

                <span>
                    Showing {{ pagination.from }}
                    – {{ pagination.to }}
                    of {{ pagination.total }}
                </span>

                <div class="history-pagination-buttons">

                    <button
                        type="button"
                        :disabled="pagination.current_page <= 1"
                        @click="changePage(pagination.current_page - 1)"
                    >
                        Previous
                    </button>

                    <span>
                        {{ pagination.current_page }}
                        /
                        {{ pagination.last_page }}
                    </span>

                    <button
                        type="button"
                        :disabled="
                            pagination.current_page
                            >= pagination.last_page
                        "
                        @click="changePage(pagination.current_page + 1)"
                    >
                        Next
                    </button>

                </div>

            </footer>

        </section>

    </section>
</template>

<style scoped src="../../css/searchHistory.css"></style>
