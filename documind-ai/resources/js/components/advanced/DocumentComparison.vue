<script setup>

import { computed } from 'vue';

import CitedAnswer from './CitedAnswer.vue';

const props = defineProps({
    turn: {
        type: Object,
        required: true
    }
});

const emit = defineEmits(['source']);

const comparison = computed(() =>
    props.turn.comparison || null
);

const sources = computed(() =>
    props.turn.sources || []
);

const groups = computed(() => [
    {
        id: 'differences',
        title: 'Key differences',
        icon: '↗',
        items: comparison.value
            ?.groups?.differences || []
    },
    {
        id: 'similarities',
        title: 'Similarities',
        icon: '=',
        items: comparison.value
            ?.groups?.similarities || []
    },
    {
        id: 'missing',
        title: 'Missing information',
        icon: '?',
        items: comparison.value
            ?.groups?.missing || []
    }
]);

const documents = computed(() => {
    const map = new Map();

    for (const source of sources.value) {

        if (!source.document_id) continue;

        if (!map.has(source.document_id)) {

            map.set(source.document_id, {
                id: source.document_id,
                title: source.title,
                sources: []
            });

        }

        map.get(source.document_id)
            .sources.push(source);
    }

    return [...map.values()];
});

const coverage = computed(() => {

    const total = comparison.value
        ?.selected_documents || 0;

    const cited = comparison.value
        ?.cited_documents || 0;

    return total
        ? Math.round((cited / total) * 100)
        : 0;

});

</script>

<template>

    <section class="dm-comparison">

        <header class="dm-comparison-header">

            <div>

                <small class="dm-comparison-eyebrow">
                    DOCUMENT INTELLIGENCE
                </small>

                <h3>Document comparison</h3>

                <p>
                    AI-generated analysis based on
                    retrieved document evidence.
                </p>

            </div>

            <span class="dm-comparison-model">
                {{ turn.model }}
            </span>

        </header>

        <template v-if="comparison">

            <div class="dm-comparison-stats">

                <div>

                    <small>Selected documents</small>

                    <strong>
                        {{ comparison.selected_documents }}
                    </strong>

                </div>

                <div>

                    <small>Cited documents</small>

                    <strong>
                        {{ comparison.cited_documents }}
                    </strong>

                </div>

                <div>

                    <small>Citation coverage</small>

                    <strong>{{ coverage }}%</strong>

                </div>

            </div>

            <div class="dm-comparison-coverage">

                <progress
                    :value="coverage"
                    max="100"
                ></progress>

                <small>

                    {{ comparison.cited_documents }}
                    of
                    {{ comparison.selected_documents }}
                    selected documents cited

                </small>

            </div>

            <p
                v-if="!comparison.coverage_complete"
                class="dm-comparison-warning"
                role="status"
            >
                Not every selected document was cited.
                The comparison may be incomplete.
                Review the retrieved sources.
            </p>

        </template>

        <div
            v-if="documents.length"
            class="dm-comparison-documents"
        >

            <div
                v-for="document in documents"
                :key="document.id"
                class="dm-comparison-document"
            >

                <span
                    class="dm-comparison-file-icon"
                    aria-hidden="true"
                >
                    PDF
                </span>

                <div>

                    <strong>
                        {{ document.title }}
                    </strong>

                    <small>
                        {{ document.sources.length }}
                        retrieved source(s)
                    </small>

                </div>

            </div>

        </div>

        <template v-if="comparison?.structured">

            <section
                v-for="group in groups.filter(
                    item => item.items.length
                )"
                :key="group.id"
                class="dm-comparison-section"
                :class="'group-' + group.id"
            >

                <h4>

                    <span aria-hidden="true">
                        {{ group.icon }}
                    </span>

                    {{ group.title }}

                </h4>

                <div
                    v-for="(point, index) in group.items"
                    :key="index"
                    class="dm-comparison-point"
                >

                    <span aria-hidden="true">•</span>

                    <CitedAnswer
                        :answer="point"
                        :sources="sources"
                        :show-sources="false"
                        @source="emit('source', $event)"
                    />

                </div>

            </section>

            <CitedAnswer
                answer=""
                :sources="sources"
                @source="emit('source', $event)"
            />

            <details class="dm-comparison-original">

                <summary>View original answer</summary>

                <CitedAnswer
                    :answer="turn.answer"
                    :sources="sources"
                    :show-sources="false"
                    @source="emit('source', $event)"
                />

            </details>

        </template>

        <template v-else>

            <p class="dm-comparison-notice">

                The answer could not be grouped into
                structured comparison categories.
                The original response is shown below.

            </p>

            <CitedAnswer
                :answer="turn.answer"
                :sources="sources"
                @source="emit('source', $event)"
            />

        </template>

        <footer class="dm-comparison-footer">

            Citation coverage measures references to
            selected documents, not factual accuracy.
            Verify important facts in the original sources.

        </footer>

    </section>

</template>
