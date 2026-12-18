<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import FeedbackModal from './FeedbackModal.vue';

// Public landing page host: any element with [data-open-feedback] opens it.
const open = ref(false);

function onClick(event) {
    const trigger = event.target.closest?.('[data-open-feedback]');

    if (trigger) {
        event.preventDefault();
        open.value = true;
    }
}

onMounted(() => document.addEventListener('click', onClick));
onBeforeUnmount(() => document.removeEventListener('click', onClick));
</script>

<template>
    <FeedbackModal :open="open" @close="open = false" />
</template>
