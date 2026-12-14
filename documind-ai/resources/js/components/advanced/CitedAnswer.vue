<script setup>
import { computed } from 'vue';

const props = defineProps({
    answer: {
        type: String,
        default: ''
    },

    sources: {
        type: Array,
        default: () => []
    },

    showSources: {
        type: Boolean,
        default: true
    }
});

const emit = defineEmits(['source']);

const byNumber = computed(() =>
    Object.fromEntries(
        props.sources.map(source => [
            Number(source.source_number),
            source
        ])
    )
);

const pieces = computed(() =>
    props.answer
        .split(/(\[\d+\])/g)
        .map(text => {
            const match = text.match(
                /^\[(\d+)\]$/
            );

            return {
                text,

                source: match
                    ? byNumber.value[
                        Number(match[1])
                    ]
                    : null
            };
        })
);
</script>

<template>

    <div class="dm-adv-answer">

        <p
            v-if="answer"
            class="dm-adv-text"
        >

            <template
                v-for="(part, i) in pieces"
                :key="i"
            >

                <button
                    v-if="part.source?.document_id"
                    class="dm-adv-citation"
                    type="button"
                    @click="emit('source', part.source)"
                >
                    {{ part.text }}
                </button>

                <template v-else>
                    {{ part.text }}
                </template>

            </template>

        </p>

        <div
            v-if="showSources && sources.length"
            class="dm-adv-sources"
        >

            <small>
                Retrieved sources
                (not all necessarily cited)
            </small>

            <button
                v-for="source in sources"
                :key="source.source_number"
                type="button"
                class="dm-adv-source"
                :disabled="!source.document_id"
                @click="emit('source', source)"
            >

                <strong>
                    [{{ source.source_number }}]
                    {{ source.title }}
                </strong>

                <span>
                    Page {{ source.page_number }}
                    · Open PDF
                </span>

            </button>

        </div>

    </div>

</template>
