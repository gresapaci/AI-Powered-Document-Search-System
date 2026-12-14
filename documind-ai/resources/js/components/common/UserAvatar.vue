
<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({
    name: {
        type: String,
        default: '',
    },
    src: {
        type: String,
        default: null,
    },
});

const imageFailed = ref(false);

const initials = computed(() => {
    return props.name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map(part => part.charAt(0).toUpperCase())
        .join('') || '?';
});

watch(
    () => props.src,
    () => {
        imageFailed.value = false;
    }
);
</script>

<template>
    <span class="dm-user-avatar">

        <img
            v-if="src && !imageFailed"
            :src="src"
            :alt="`${name}'s profile photo`"
            @error="imageFailed = true"
        />

        <template v-else>
            {{ initials }}
        </template>

    </span>
</template>
