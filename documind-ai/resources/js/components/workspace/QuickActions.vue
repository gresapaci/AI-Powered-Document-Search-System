
<script setup>
defineProps({
    canUpload: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits([
    'upload',
    'ask-ai',
    'analytics',
]);
</script>

<template>
    <div class="overview-quick-actions">

        <div class="overview-section-heading">
            <h2>Quick Actions</h2>
        </div>

        <div class="overview-actions-grid">

            <button
                v-if="canUpload"
                type="button"
                class="overview-action-card"
                @click="emit('upload')"
            >
                <div class="overview-action-icon">
                    <svg
                        width="23"
                        height="23"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M12 16V3"/>
                        <path d="m7 8 5-5 5 5"/>
                        <path d="M4 15v5a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-5"/>
                    </svg>
                </div>

                <div class="overview-action-text">
                    <strong>Upload Document</strong>
                    <small>Add knowledge to your workspace</small>
                </div>

                <span class="overview-action-arrow">→</span>
            </button>

            <button
                type="button"
                class="overview-action-card"
                @click="emit('ask-ai')"
            >
                <div class="overview-action-icon">
                    <svg
                        width="23"
                        height="23"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="m12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5Z"/>
                    </svg>
                </div>

                <div class="overview-action-text">
                    <strong>Ask AI</strong>
                    <small>Find answers in your documents</small>
                </div>

                <span class="overview-action-arrow">→</span>
            </button>

            <button
                type="button"
                class="overview-action-card"
                @click="emit('analytics')"
            >
                <div class="overview-action-icon">
                    <svg
                        width="23"
                        height="23"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M3 3v18h18"/>
                        <path d="m7 15 4-5 4 3 5-7"/>
                    </svg>
                </div>

                <div class="overview-action-text">
                    <strong>View Analytics</strong>
                    <small>Explore performance and usage</small>
                </div>

                <span class="overview-action-arrow">→</span>
            </button>

        </div>
    </div>
</template>
