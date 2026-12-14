<script setup>
import { computed } from 'vue';
const props = defineProps({
    action: { type: String, required: true },
    count: { type: Number, default: 1 },
    loading: Boolean,
    error: { type: String, default: '' },
});
const emit = defineEmits(['close', 'confirm']);
const isDelete = computed(() => props.action === 'delete');
function close() { if (!props.loading) emit('close'); }
</script>
<template>
    <Teleport to="body">
        <div class="dm-management-overlay" @click.self="close" @keydown.esc="close">
            <section class="dm-management-modal" role="dialog" aria-modal="true"
                aria-label="Confirm document action">
                <div class="dm-confirm-icon" :class="{ danger: isDelete }">
                    {{ isDelete ? '!' : '↻' }}
                </div>
                <h2>{{ isDelete ? 'Delete documents?' : 'Reprocess documents?' }}</h2>
                <p class="dm-secondary">
                    <template v-if="isDelete">
                        {{ count }} selected document(s) and their AI data will be
                        permanently deleted. This action cannot be undone.
                    </template>
                    <template v-else>
                        {{ count }} selected document(s) will be processed again.
                        Existing embeddings will be regenerated.
                        The original PDF files will not be modified.
                    </template>
                </p>
                <p v-if="error" class="dm-management-error" role="alert">{{ error }}</p>
                <div class="dm-management-footer">
                    <button type="button" class="secondary-button" :disabled="loading"
                        autofocus @click="close">Cancel</button>
                    <button type="button"
                        :class="isDelete ? 'dm-danger-button' : 'primary-button'"
                        :disabled="loading" @click="emit('confirm')">
                        {{ loading ? 'Please wait...' : isDelete ? 'Delete' : 'Reprocess' }}
                    </button>
                </div>
            </section>
        </div>
    </Teleport>
</template>
