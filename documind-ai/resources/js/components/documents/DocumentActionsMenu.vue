<script setup>
import { computed, ref, onMounted, onBeforeUnmount, nextTick } from 'vue';

const props = defineProps({
    document: { type: Object, required: true },
    canEdit: { type: Boolean, default: false },
    canDelete: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
});
const emit = defineEmits(['action']);
const open = ref(false);
const trigger = ref(null);
const menu = ref(null);
const position = ref({ top: 0, left: 0 });

const processing = computed(() =>
    ['pending', 'processing'].includes(props.document.status)
    || (props.document.embedding_status === 'processing'
        && !props.document.embedding_stalled)
    || (props.document.status === 'ready'
        && props.document.embedding_status === 'pending')
);
const actions = computed(() => [
    { id: 'details', label: 'View details', icon: '▯', visible: true },
    { id: 'preview', label: 'Preview PDF', icon: '▤', visible: true },
    { id: 'edit', label: 'Edit metadata', icon: '✎', visible: props.canEdit },
    { id: 'download', label: 'Download', icon: '↓', visible: true },
    { id: 'reprocess', label: 'Reprocess document', icon: '↻',
        visible: props.canEdit, disabled: processing.value },
    { id: 'organize', label: 'Tags & collection', icon: '#', visible: props.canEdit },
    { id: 'delete', label: 'Delete document', icon: '×',
        visible: props.canDelete, disabled: processing.value, danger: true },
].filter(item => item.visible));

function close() { open.value = false; }

async function toggle() {
    if (props.disabled) return;
    if (open.value) { close(); return; }
    const rect = trigger.value.getBoundingClientRect();
    position.value = {
        left: Math.max(8, Math.min(rect.right - 230, window.innerWidth - 238)),
        top: rect.bottom + 8,
    };
    open.value = true;
    await nextTick();
    const height = menu.value?.offsetHeight || 320;
    if (position.value.top + height > window.innerHeight - 8) {
        position.value.top = Math.max(8, rect.top - height - 8);
    }
}
function selectAction(item) {
    if (item.disabled || props.disabled) return;
    close();
    emit('action', item.id, props.document);
}
function outsideClick(event) {
    if (!trigger.value?.contains(event.target)
        && !menu.value?.contains(event.target)) close();
}
function escape(event) {
    if (event.key === 'Escape') close();
}
onMounted(() => {
    document.addEventListener('click', outsideClick);
    document.addEventListener('keydown', escape);
    window.addEventListener('resize', close);
    window.addEventListener('scroll', close, true);
});
onBeforeUnmount(() => {
    document.removeEventListener('click', outsideClick);
    document.removeEventListener('keydown', escape);
    window.removeEventListener('resize', close);
    window.removeEventListener('scroll', close, true);
});
</script>

<template>
    <button ref="trigger" type="button" class="dm-actions-trigger"
        aria-label="Document actions" :aria-expanded="open"
        :disabled="disabled" @click.stop="toggle">
        <svg width="22" height="22" viewBox="0 0 24 24"
            fill="currentColor" aria-hidden="true">
            <circle cx="5" cy="12" r="1.8"/>
            <circle cx="12" cy="12" r="1.8"/>
            <circle cx="19" cy="12" r="1.8"/>
        </svg>
    </button>
    <Teleport to="body">
        <div v-if="open" ref="menu" class="dm-actions-menu"
            :style="{ top: position.top + 'px', left: position.left + 'px' }">
            <button v-for="item in actions" :key="item.id" type="button"
                :class="{ danger: item.danger }" :disabled="item.disabled"
                @click="selectAction(item)">
                <span class="dm-action-icon">{{ item.icon }}</span>
                {{ item.label }}
            </button>
        </div>
    </Teleport>
</template>
