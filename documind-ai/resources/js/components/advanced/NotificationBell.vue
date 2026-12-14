<script setup>
import { onMounted, onBeforeUnmount, ref } from 'vue';
import { advancedService as api } from '../../services/advancedService';
const props = defineProps({ organizationId: { type: Number, required: true } });
const emit = defineEmits(['open']);
const count = ref(0); let timer, disposed = false, busy = false;
async function load() {
    if (busy || disposed) return; busy = true;
    try { const { data } = await api.notifications(props.organizationId); if (!disposed) count.value = data.unread; }
    catch { if (!disposed) count.value = 0; }
    finally { busy = false; }
}
onMounted(() => { load(); timer = setInterval(load, 15000); });
onBeforeUnmount(() => { disposed = true; clearInterval(timer); });
</script>
<template>
    <button class="dm-adv-bell" type="button" :aria-label="`Notifications, ${count} unread`" @click="emit('open')">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
        <span v-if="count">{{ count > 99 ? '99+' : count }}</span>
    </button>
</template>
