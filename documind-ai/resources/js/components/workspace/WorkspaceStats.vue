
<script setup>
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import api from '../../services/api';

const props = defineProps({
    organizationId: {
        type: Number,
        required: true,
    },
    organizationName: {
        type: String,
        default: '',
    },
});

const stats = ref(null);
const loading = ref(true);
const error = ref('');

let controller = null;
let requestId = 0;

const cards = computed(() => [
    {
        label: 'Total Documents',
        value: stats.value?.total_documents,
        type: 'documents',
        description: 'Documents in this workspace',
    },
    {
        label: 'AI Ready',
        value: stats.value?.ai_ready,
        type: 'ready',
        description: 'Processed and embedded',
    },
    {
        label: 'Team Members',
        value: stats.value?.team_members,
        type: 'members',
        description: 'Workspace members',
    },
    {
        label: 'My AI Searches',
        value: stats.value?.my_searches,
        type: 'searches',
        description: 'Your recorded searches',
    },
]);

async function loadStats() {
    controller?.abort();

    controller = new AbortController();

    const currentRequest = ++requestId;

    loading.value = true;
    error.value = '';
    stats.value = null;

    try {
        const response = await api.get(
            `/organizations/${props.organizationId}/stats`,
            {
                signal: controller.signal,
            }
        );

        if (currentRequest !== requestId) return;

        stats.value = response.data;

    } catch (err) {
        if (currentRequest !== requestId) return;

        if (err.code === 'ERR_CANCELED') return;

        error.value = 'Unable to load workspace statistics.';

    } finally {
        if (currentRequest === requestId) {
            loading.value = false;
        }
    }
}

watch(
    () => props.organizationId,
    loadStats,
    { immediate: true }
);

onBeforeUnmount(() => {
    requestId++;
    controller?.abort();
});
</script>

<template>
    <div class="overview-statistics">

        <div class="overview-section-heading">
            <div>
                <h2>Workspace statistics</h2>

                <p class="muted">
                    {{ organizationName }}
                </p>
            </div>

            <button
                type="button"
                class="overview-refresh-button"
                :disabled="loading"
                @click="loadStats"
                aria-label="Refresh workspace statistics"
            >
                <svg
                    width="17"
                    height="17"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    :class="{ 'overview-spinning': loading }"
                    aria-hidden="true"
                >
                    <path d="M20 11a8 8 0 1 0-2 6"/>
                    <path d="M20 4v7h-7"/>
                </svg>

                Refresh
            </button>
        </div>

        <p
            v-if="error"
            class="workspace-error"
            role="alert"
        >
            {{ error }}
        </p>

        <div
            class="overview-stats-grid"
            :aria-busy="loading"
        >
            <div
                v-for="card in cards"
                :key="card.type"
                class="overview-stat-card"
            >
                <div
                    class="overview-stat-icon"
                    :class="`overview-icon-${card.type}`"
                >
                    <svg
                        width="22"
                        height="22"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <template v-if="card.type === 'documents'">
                            <rect x="7" y="5" width="13" height="16" rx="2"/>
                            <path d="M4 17V5a3 3 0 0 1 3-3h9"/>
                            <path d="M10 10h7M10 14h7"/>
                        </template>

                        <template v-else-if="card.type === 'ready'">
                            <circle cx="12" cy="12" r="9"/>
                            <path d="m8 12 3 3 5-6"/>
                        </template>

                        <template v-else-if="card.type === 'members'">
                            <circle cx="9" cy="7" r="3"/>
                            <path d="M3 21v-3a6 6 0 0 1 12 0v3"/>
                            <path d="M17 4a3 3 0 0 1 0 6"/>
                            <path d="M17 14a5 5 0 0 1 4 5v2"/>
                        </template>

                        <template v-else>
                            <path d="m12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5Z"/>
                        </template>
                    </svg>
                </div>

                <div class="overview-stat-value">
                    <span
                        v-if="loading"
                        class="overview-skeleton"
                    ></span>

                    <span v-else>
                        {{ card.value ?? '—' }}
                    </span>
                </div>

                <h3>{{ card.label }}</h3>

                <p>{{ card.description }}</p>

            </div>
        </div>
    </div>
</template>
