
<script setup>
import { ref } from 'vue';

import { searchService }
    from '../services/searchService';

import { documentService }
    from '../services/documentService';

const props = defineProps({
    organizationId: {
        type: Number,
        required: true,
    },
});

const query = ref('');
const submittedQuery = ref('');
const topK = ref(3);
const loading = ref(false);
const error = ref('');
const result = ref(null);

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

    loading.value = true;
    error.value = '';
    result.value = null;
    submittedQuery.value = query.value.trim();

    try {

        const response = await searchService.ask(
            props.organizationId,
            submittedQuery.value,
            topK.value
        );

        result.value = {
            ...response.data,
            sources: Array.isArray(response.data.sources)
                ? response.data.sources
                : [],
        };

    } catch (err) {

        console.error('AI Search failed:', err);

        error.value = err.response?.data?.message
            || 'Unable to generate an answer.';

    } finally {

        loading.value = false;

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

            <span class="ai-engine-label">
                LOCAL AI ENGINE
            </span>

            <h1>Ask your documents</h1>

            <p class="muted">
                Discover answers inside your organization's
                knowledge base.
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
                    type="submit"
                    class="primary-button"
                    :disabled="loading || !query.trim()"
                >
                    {{ loading
                        ? 'Thinking...'
                        : 'Ask AI' }}
                </button>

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
                    {{ suggestion }}
                </button>

            </div>

        </div>

        <!-- Loading state -->

        <div
            v-if="loading"
            class="ai-loading"
            role="status"
        >

            <div class="ai-spinner"></div>

            <h3>Searching your knowledge base...</h3>

            <p class="muted">
                Retrieving relevant sources and
                generating an answer.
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

                    <h2>AI Answer</h2>

                    <button
                        type="button"
                        class="secondary-button"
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
                </div>

                <div class="ai-answer-footer">

                    <span>
                        {{ result.sources.length }}
                        retrieved sources
                    </span>

                    <span>
                        {{ result.model || 'No generation' }}
                    </span>

                    <span>Local AI</span>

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
                                {{ formatHybridScore(
                                    source.hybrid_score
                                ) }}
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
