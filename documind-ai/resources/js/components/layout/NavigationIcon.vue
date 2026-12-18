<script setup>
defineProps({
    name: {
        type: String,
        required: true,
    },
});
</script>

<template>
    <svg
        class="dm-navigation-icon"
        width="19"
        height="19"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.7"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        focusable="false"
    >
        <!-- Overview -->
        <template v-if="name === 'overview'">
            <rect x="3" y="3" width="7" height="9" rx="1.5"/>
            <rect x="14" y="3" width="7" height="5" rx="1.5"/>
            <rect x="14" y="12" width="7" height="9" rx="1.5"/>
            <rect x="3" y="16" width="7" height="5" rx="1.5"/>
        </template>

        <!-- Documents -->
        <template v-else-if="name === 'documents'">
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/>
            <path d="M14 2v6h6"/>
            <path d="M8 13h8"/>
            <path d="M8 17h6"/>
        </template>

        <!-- AI Search -->
        <template v-else-if="name === 'ai-search'">
            <circle cx="10.5" cy="10.5" r="6.5"/>
            <path d="m16 16 4 4"/>
            <path d="M10.5 7.5v6"/>
            <path d="M7.5 10.5h6"/>
        </template>

        <!-- AI Conversations -->
        <template v-else-if="name === 'ai-conversations'">
            <path d="M20 11.5a7.5 7.5 0 0 1-7.5 7.5H5l2-4a7.5 7.5 0 1 1 13-3.5Z"/>
            <path d="M10 10h5"/>
            <path d="M10 13h3"/>
        </template>

        <!-- Search History -->
        <template v-else-if="name === 'history'">
            <path d="M3 12a9 9 0 1 0 2.6-6.4"/>
            <path d="M3 4v5h5"/>
            <path d="M12 7v5l3 2"/>
        </template>

        <!-- Analytics -->
        <template v-else-if="name === 'analytics'">
            <path d="M4 19V5"/>
            <path d="M4 19h16"/>
            <rect x="7" y="12" width="3" height="4" rx=".5"/>
            <rect x="12" y="8" width="3" height="8" rx=".5"/>
            <rect x="17" y="4" width="3" height="12" rx=".5"/>
        </template>

        <!-- Members -->
        <template v-else-if="name === 'members'">
            <circle cx="9" cy="8" r="3"/>
            <path d="M3 20v-2a6 6 0 0 1 12 0v2"/>
            <path d="M16 5a3 3 0 0 1 0 6"/>
            <path d="M17 14a5 5 0 0 1 4 5v1"/>
        </template>

        <!-- Workspace Tools -->
        <template v-else-if="name === 'tools'">
            <rect x="3" y="3" width="7" height="7" rx="1.5"/>
            <rect x="14" y="3" width="7" height="7" rx="1.5"/>
            <rect x="3" y="14" width="7" height="7" rx="1.5"/>
            <path d="M17.5 14v7"/>
            <path d="M14 17.5h7"/>
        </template>

        <!-- Feedback -->
        <template v-else-if="name === 'feedback'">
            <path d="M21 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-4.6A8 8 0 1 1 21 12Z"/>
            <path d="M8.5 11h7M8.5 14h4"/>
        </template>

        <!-- Settings -->
        <template v-else-if="name === 'settings'">
            <circle cx="12" cy="12" r="4"/>
            <path d="M12 2v3m0 14v3M2 12h3m14 0h3"/>
            <path d="m5 5 2 2m10 10 2 2M5 19l2-2M17 7l2-2"/>
        </template>

        <!-- Sign out -->
        <template v-else-if="name === 'logout'">
            <path d="M10 17l5-5-5-5"/>
            <path d="M15 12H3"/>
            <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/>
        </template>

        <!-- Chevron -->
        <template v-else-if="name === 'chevron-right'">
            <path d="m9 6 6 6-6 6"/>
        </template>
    </svg>
</template>
