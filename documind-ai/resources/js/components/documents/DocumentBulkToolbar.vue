<script setup>
defineProps({
    count: { type: Number, required: true },
    canDelete: Boolean,
    canEdit: Boolean,
    loading: Boolean,
});
const emit = defineEmits(['clear', 'delete', 'reprocess']);
</script>
<template>
    <div v-if="count > 0" class="dm-bulk-toolbar">
        <strong>{{ count }} selected</strong>
        <div class="dm-bulk-actions">
            <button type="button" class="secondary-button" :disabled="loading"
                @click="emit('clear')">Clear selection</button>
            <button v-if="canEdit" type="button" class="secondary-button"
                :disabled="loading" @click="emit('reprocess')">↻ Reprocess</button>
            <button v-if="canDelete" type="button" class="dm-danger-button"
                :disabled="loading" @click="emit('delete')">Delete selected</button>
        </div>
    </div>
</template>
