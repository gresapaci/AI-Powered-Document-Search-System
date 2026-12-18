<script setup>
import {
    ref,
    computed,
    onMounted,
    onBeforeUnmount,
    watch,
} from 'vue';

import { searchService }
    from '../services/searchService';

import { documentService }
    from '../services/documentService';

const props = defineProps({
    organizationId: {
        type: Number,
        required: true,
    },

    initialQuestion: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['question-loaded']);

const query = ref(props.initialQuestion || '');
watch(
    () => props.initialQuestion,
    (question) => {

        if (question) {

            query.value = question;

            emit('question-loaded');
        }
    },
    {
        immediate: true,
    }
);

const submittedQuery = ref('');
const topK = ref(3);
const loading = ref(false);
const error = ref('');
const result = ref(null);

// Which provider produced the answer, as reported by the server.
const providerLabel = computed(() => ({
    gemini: 'Gemini Cloud',
    ollama: 'Local Ollama',
})[result.value?.provider] || '');

const streamingAnswer = ref('');

const streamingStatus = ref('');

const isStreaming = ref(false);

const wasStopped = ref(false);

let abortController = null;

const stopGeneration = () => {

    if (abortController) {

        wasStopped.value = true;

        abortController.abort();
    }
};

onBeforeUnmount(() => {

    abortController?.abort();

});


const showFilters = ref(false);

const documents = ref([]);

const filterError = ref('');

const submittedFilters = ref({});

const filters = ref({
    date_from: '',
    date_to: '',
    author: '',
    document_id: '',
});

const authors = computed(() => {

    return [
        ...new Set(
            documents.value
                .map(document => document.author)
                .filter(Boolean)
        ),
    ].sort();
});

const activeFilterCount = computed(() => {

    return Object.values(filters.value)
        .filter(value => value !== '' && value != null)
        .length;
});

const loadDocuments = async () => {

    filterError.value = '';

    try {

        const response = await documentService.getAll(
            props.organizationId
        );

        const payload = response.data;

        const items = Array.isArray(payload)
            ? payload
            : payload.documents ?? payload.data ?? [];

        documents.value = Array.isArray(items)
            ? items.filter(document =>
                document.status === 'ready'
                && document.embedding_status === 'ready'
            )
            : [];

    } catch (err) {

        if (import.meta.env.DEV) {
    console.error(
        'Unable to load filter options.'
    );
}

        filterError.value =
            'Unable to load document filter options.';
    }
};

const clearFilters = () => {

    filters.value = {
        date_from: '',
        date_to: '',
        author: '',
        document_id: '',
    };
};

const buildFilters = () => {

    const selected = {};

    if (filters.value.date_from) {
        selected.date_from = filters.value.date_from;
    }

    if (filters.value.date_to) {
        selected.date_to = filters.value.date_to;
    }

    if (filters.value.author) {
        selected.author = filters.value.author;
    }

    if (filters.value.document_id) {
        selected.document_id =
            Number(filters.value.document_id);
    }

    return selected;
};

onMounted(loadDocuments);


const suggestions = [
    'Summarize the main information in my documents.',
    'What are the key policies?',
    'What important dates are mentioned?',
    'What responsibilities are described?',
];



const askAI = async () => {

    if (!query.value.trim() || loading.value) {
        return;
    }

    error.value = '';

    if (
        filters.value.date_from
        && filters.value.date_to
        && filters.value.date_from
            > filters.value.date_to
    ) {

        error.value =
            'Date from must be before or equal to date to.';

        return;
    }

    loading.value = true;

    isStreaming.value = false;

    wasStopped.value = false;

    streamingAnswer.value = '';

    streamingStatus.value =
        'Retrieving relevant documents...';

    result.value = null;

    submittedQuery.value = query.value.trim();

    submittedFilters.value = buildFilters();

    abortController = new AbortController();

    const timeoutId = setTimeout(() => {

        abortController?.abort();

    }, 320000);

    try {

        await searchService.askStream(

            props.organizationId,

            submittedQuery.value,

            topK.value,

            submittedFilters.value,

            (event) => {

                switch (event.type) {

                    case 'status':

                        streamingStatus.value =
                            event.message;

                        break;

                    case 'sources':

                        result.value = {

                            answer: '',

                            sources:
                                event.sources ?? [],

                            model: null,

                            metrics: null,

                        };

                        break;

                    case 'token':

                        isStreaming.value = true;

                        streamingAnswer.value +=
                            event.content ?? '';

                        if (!result.value) {

                            result.value = {
                                answer: '',
                                sources: [],
                                model: null,
                                metrics: null,
                            };
                        }

                        result.value.answer =
                            streamingAnswer.value;

                        break;

                    case 'done':

                        result.value = {
                            answer: event.answer,

                            sources:
                                event.sources ?? [],

                            model: event.model,

                            provider: event.provider ?? null,

                            metrics:
                                event.metrics ?? null,
                        };

                        streamingAnswer.value =
                            event.answer;

                        isStreaming.value = false;

                        break;
                }
            },

            abortController.signal

        );

    } catch (err) {

        if (err.name === 'AbortError') {

            if (wasStopped.value) {

                streamingStatus.value =
                    'Generation stopped.';

            } else {

                error.value =
                    'AI generation timed out.';
            }

        } else {

    if (import.meta.env.DEV) {
        console.error(
            'AI streaming failed.'
        );
    }

    error.value =
        'Unable to generate an answer. Please try again.';
}

    } finally {

        clearTimeout(timeoutId);

        loading.value = false;

        isStreaming.value = false;

        abortController = null;
    }
};



const useSuggestion = (suggestion) => {
    query.value = suggestion;
};

const formatTime = (milliseconds) => {
    if (milliseconds == null) return '—';

    return `${(milliseconds / 1000).toFixed(2)}s`;
};

const formatHybridScore = (value) => {
    if (value == null) return '—';

    return Number(value).toFixed(5);
};

const formatRerankScore = (value) => {
    if (value == null) return '—';

    return `${(Number(value) * 100).toFixed(1)}%`;
};

const copyAnswer = async () => {

    if (!result.value?.answer) return;

    try {

        await navigator.clipboard.writeText(
            result.value.answer
        );

    } catch {

        error.value = 'Unable to copy answer.';

    }
};
</script>

<template>
    <section class="ai-search-page">

        <div class="ai-search-intro">

            <div class="dm-ai-hero-icon">
                <svg
                    width="30"
                    height="30"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.6"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M12 3l2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5L12 3Z"/>
                    <path d="M19 2v4M17 4h4"/>
                </svg>
            </div>

            <span class="ai-engine-label">
                INTELLIGENT DOCUMENT SEARCH
            </span>

            <h1>What would you like to discover?</h1>

            <p class="muted">
                Ask questions and find answers grounded
                in your workspace documents.
            </p>

        </div>

        <!-- Search form -->

        <form
            class="ai-query-card"
            @submit.prevent="askAI"
        >

            <textarea
                id="ai-query"
                name="query"
                aria-label="Ask your documents"
                v-model.trim="query"
                placeholder="Ask anything about your documents..."
                maxlength="500"
                rows="3"
                :disabled="loading"
                required
            />

            <div class="ai-query-actions">

                <div class="top-k-control">

                    <label for="ai-top-k">
                        Sources
                    </label>

                    <select
                        id="ai-top-k"
                        name="top_k"
                        v-model.number="topK"
                        :disabled="loading"
                    >
                        <option :value="3">Top 3</option>
                        <option :value="4">Top 4</option>
                        <option :value="5">Top 5</option>
                    </select>

                </div>

                <small class="muted">
                    {{ query.length }}/500
                </small>


<button
    type="button"
    class="filter-toggle-button"
    :class="{
        'filter-toggle-active':
            showFilters || activeFilterCount > 0
    }"
    :disabled="loading"
    :aria-expanded="showFilters"
    aria-controls="advanced-search-filters"
    @click="showFilters = !showFilters"
>

    Filters

    <span
        v-if="activeFilterCount"
        class="filter-count"
    >
        {{ activeFilterCount }}
    </span>

</button>


                <button
                    type="submit"
                    class="primary-button"
                    :disabled="loading || !query.trim()"
                >
                    {{ loading
                        ? 'Thinking...'
                        : 'Ask AI' }}
                </button>


<button
    v-if="loading"
    type="button"
    class="stop-generation-button"
    @click="stopGeneration"
>
    <span class="stop-generation-icon"></span>

    Stop generating
</button>


            </div>

            <!-- Advanced filters -->

            <div
                v-if="showFilters"
                id="advanced-search-filters"
                class="advanced-search-filters"
            >

                <div class="filter-panel-header">

                    <div>

                        <h3>Advanced filters</h3>

                        <p class="muted">
                            Narrow your search using document metadata.
                        </p>

                    </div>

                    <button
                        type="button"
                        class="clear-filters-button"
                        :disabled="loading"
                        @click="clearFilters"
                    >
                        Clear filters
                    </button>

                </div>

                <div class="search-filter-grid">

                    <!-- Date from -->

                    <div class="search-filter-field">

                        <label for="search-date-from">
                            Date from
                        </label>

                        <input
                            id="search-date-from"
                            name="date_from"
                            type="date"
                            v-model="filters.date_from"
                            :max="filters.date_to || undefined"
                            :disabled="loading"
                        />

                    </div>

                    <!-- Date to -->

                    <div class="search-filter-field">

                        <label for="search-date-to">
                            Date to
                        </label>

                        <input
                            id="search-date-to"
                            name="date_to"
                            type="date"
                            v-model="filters.date_to"
                            :min="filters.date_from || undefined"
                            :disabled="loading"
                        />

                    </div>

                    <!-- Author -->

                    <div class="search-filter-field">

                        <label for="search-author">
                            Author
                        </label>

                        <select
                            id="search-author"
                            name="author"
                            v-model="filters.author"
                            :disabled="loading"
                        >

                            <option value="">
                                All authors
                            </option>

                            <option
                                v-for="author in authors"
                                :key="author"
                                :value="author"
                            >
                                {{ author }}
                            </option>

                        </select>

                    </div>

                    <!-- Document -->

                    <div class="search-filter-field">

                        <label for="search-document">
                            Document
                        </label>

                        <select
                            id="search-document"
                            name="document_id"
                            v-model="filters.document_id"
                            :disabled="loading"
                        >

                            <option value="">
                                All documents
                            </option>

                            <option
                                v-for="document in documents"
                                :key="document.id"
                                :value="document.id"
                            >
                                {{ document.title }}
                            </option>

                        </select>

                    </div>

                </div>

                <p
                    v-if="filterError"
                    class="workspace-error"
                >
                    {{ filterError }}
                </p>

                <div
                    v-if="activeFilterCount"
                    class="active-filter-summary"
                >

                    {{ activeFilterCount }}
                    active filters will be applied to your search.

                </div>

            </div>

        </form>

        <!-- Suggested questions -->

        <div
            v-if="!result && !loading"
            class="ai-suggestions"
        >

            <span class="muted">Try asking</span>

            <div class="suggestion-grid">

                <button
                    v-for="suggestion in suggestions"
                    :key="suggestion"
                    type="button"
                    @click="useSuggestion(suggestion)"
                >
                    <span class="dm-ai-suggestion-icon">

                        <svg
                            width="21"
                            height="21"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="M20 11a8 8 0 0 1-8 8H4l2-4a8 8 0 1 1 14-4Z"/>
                            <path d="M9 10h6M9 13h4"/>
                        </svg>

                    </span>

                    <span class="dm-ai-suggestion-text">
                        {{ suggestion }}
                    </span>

                    <span
                        class="dm-ai-suggestion-arrow"
                        aria-hidden="true"
                    >
                        ↗
                    </span>

                </button>

            </div>

        </div>

        <!-- Loading state -->

        <div
            v-if="loading && !isStreaming"
            class="ai-loading"
            role="status"
        >

            <div class="ai-spinner"></div>

            <h3>{{ streamingStatus }}</h3>

            <p class="muted">
                DocuMind AI is processing your request.
            </p>

        </div>

        <!-- Error state -->

        <p
            v-if="error"
            class="workspace-error"
            role="alert"
        >
            {{ error }}
        </p>

        <!-- AI Results -->

        <div v-if="result" class="ai-results">

            <!-- AI Answer -->

            <div class="ai-answer-card">

                <div class="ai-answer-header">

                    <div class="dm-ai-answer-identity">

                        <img
                            class="dm-ai-answer-logo dm-ai-answer-logo-img"
                            :src="'/images/documind-logo-256.png'"
                            alt=""
                            width="36"
                            height="36"
                        />

                        <div>
                            <h2>AI-generated answer</h2>

                            <small>
                                DocuMind AI · Document intelligence
                            </small>
                        </div>

                    </div>

                    <button
                        type="button"
                        class="secondary-button"
                        :disabled="loading || wasStopped || !!error"
                        @click="copyAnswer"
                    >
                        Copy answer
                    </button>

                </div>

                <p class="muted">
                    {{ submittedQuery }}
                </p>

                <div class="ai-answer-text">

                    {{ result.answer }}

                    <span
                        v-if="isStreaming"
                        class="streaming-cursor"
                    ></span>

                </div>

                <div
                    v-if="isStreaming"
                    class="streaming-indicator"
                >
                    Generating answer...
                </div>

                <div
                    v-if="wasStopped"
                    class="generation-stopped"
                >
                    Generation stopped. This answer is incomplete.
                </div>

                <div
                    v-if="error && !loading && result.answer"
                    class="generation-stopped"
                >
                    Generation failed. This answer may be incomplete.
                </div>

                <div class="ai-answer-footer">

                    <span>
                        {{ result.sources.length }}
                        retrieved sources
                    </span>

                    <span>
                        {{ result.model || 'No generation' }}
                    </span>

                    <span v-if="providerLabel">{{ providerLabel }}</span>

                </div>

            </div>

            <!-- Performance Metrics -->

            <div
                v-if="result.metrics"
                class="ai-performance-metrics"
            >

                <div class="ai-metric-card">
                    <span class="muted">
                        Retrieval time
                    </span>

                    <strong>
                        {{ formatTime(
                            result.metrics.retrieval_ms
                        ) }}
                    </strong>
                </div>

                <div class="ai-metric-card">
                    <span class="muted">
                        Generation time
                    </span>

                    <strong>
                        {{ formatTime(
                            result.metrics.generation_ms
                        ) }}
                    </strong>
                </div>

                <div class="ai-metric-card">
                    <span class="muted">
                        Total time
                    </span>

                    <strong>
                        {{ formatTime(
                            result.metrics.total_ms
                        ) }}
                    </strong>
                </div>

                <div class="ai-metric-card">

                    <span class="muted">
                        Time to first token
                    </span>

                    <strong>
                        {{
                            formatTime(
                                result.metrics.ttft_ms
                            )
                        }}
                    </strong>

                </div>

            </div>

            <!-- Retrieved Sources -->

            <div
                v-if="result.sources.length"
                class="ai-sources"
            >

                <h2>Retrieved Sources</h2>

                <div class="source-grid">

                    <article
                        v-for="source in result.sources"
                        :key="source.chunk_id"
                        class="source-card"
                    >

                        <div class="source-card-heading">

                            <div class="pdf-icon">
                                PDF
                            </div>

                            <div>

                                <strong>
                                    [{{ source.source_number }}]
                                    {{ source.title }}
                                </strong>

                                <p class="muted">
                                    Page {{ source.page_number }}
                                </p>

                            </div>

                        </div>

                        <!-- Hybrid Score -->

                        
<div class="source-score">

    <span>Hybrid score</span>

    <strong>
        {{ formatHybridScore(source.hybrid_score) }}
    </strong>

</div>

<div class="source-score">

    <span>Rerank score</span>

    <strong class="rerank-score-value">
        {{ formatRerankScore(source.rerank_score) }}
    </strong>

</div>

<div
    v-if="source.rerank_score != null"
    class="rerank-progress"
>
    <div
        class="rerank-progress-fill"
        :style="{
            width: formatRerankScore(
                source.rerank_score
            )
        }"
    ></div>
</div>

<div
    v-if="source.keyword_coverage != null"
    class="source-score"
>

    <span>Keyword coverage</span>

    <strong>
        {{
            formatRerankScore(
                source.keyword_coverage
            )
        }}
    </strong>

</div>

                        <!-- Retrieval Methods -->

                        <div class="retrieval-methods">

                            <span
                                v-if="source.semantic_rank != null"
                                class="semantic-tag"
                            >
                                Semantic #{{ source.semantic_rank }}
                            </span>

                            <span
                                v-if="source.keyword_rank != null"
                                class="keyword-tag"
                            >
                                Keyword #{{ source.keyword_rank }}
                            </span>

                        </div>

                        <!-- Source Content -->


<div
    v-if="source.document_date || source.author"
    class="source-metadata"
>

    <div
        v-if="source.document_date"
        class="metadata-item"
    >

        <span>Document date</span>

        <strong>
            {{ source.document_date }}
        </strong>

    </div>

    <div
        v-if="source.author"
        class="metadata-item"
    >

        <span>Author</span>

        <strong>
            {{ source.author }}
        </strong>

    </div>

</div>


                        <p class="source-excerpt">
                            {{ source.content }}
                        </p>

                        <!-- Download Document -->

                        <a
                            :href="documentService.downloadUrl(
                                organizationId,
                                source.document_id
                            )"
                            class="source-link"
                        >
                            Download source document
                        </a>

                    </article>

                </div>

            </div>

        </div>

    </section>
</template>
