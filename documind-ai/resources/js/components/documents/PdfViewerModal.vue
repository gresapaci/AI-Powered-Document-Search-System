<script setup>
import { computed, defineAsyncComponent } from 'vue';
const CitationViewer = defineAsyncComponent(
    () => import('../advanced/CitationViewer.vue')
);

const props = defineProps({
    document: { type: Object, required: true },
    organizationId: { type: Number, required: true },
    page: { type: Number, default: 1 },
});
const emit = defineEmits(['close']);
const source = computed(() => ({
    document_id: props.document.id,
    title: props.document.title,
    page_number: props.page,
    content: '',
}));
</script>
<template>
    <CitationViewer :organization-id="organizationId"
        :source="source" @close="emit('close')" />
</template>
