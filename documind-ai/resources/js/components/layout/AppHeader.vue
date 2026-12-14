<script setup>
defineProps({
    title: { type: String, required: true },
    user: { type: Object, default: null },
});
</script>

<template>
    <header class="workspace-header">
        <span>{{ title }}</span>

        <div class="user-avatar">
            {{ user?.name?.charAt(0) || '?' }}
        </div>
    </header>
</template>
