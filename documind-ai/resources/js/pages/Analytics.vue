<script setup>
import {
    ref,
    computed,
    watch,
    onMounted,
    onBeforeUnmount,
} from 'vue';

import { useTheme } from '../composables/useTheme';

const { resolvedTheme } = useTheme();

const isDarkMode = computed(() =>
    resolvedTheme.value === 'dark'
);

import {
    Chart as ChartJS,
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    BarElement,
    ArcElement,
    Tooltip,
    Legend,
    Filler,
} from 'chart.js';

import {
    Line,
    Bar,
    Doughnut,
} from 'vue-chartjs';

import { analyticsService } from '../services/analyticsService';

// Register Chart.js components.

ChartJS.register(
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    BarElement,
    ArcElement,
    Tooltip,
    Legend,
    Filler
);

const props = defineProps({
    organizationId: {
        type: Number,
        required: true,
    },
});

const selectedDays = ref(30);
const loading = ref(false);
const error = ref('');
const analytics = ref(null);

let requestId = 0;
let abortController = null;

const periods = [
    { label: 'Last 7 days', value: 7 },
    { label: 'Last 30 days', value: 30 },
    { label: 'Last 90 days', value: 90 },
];

const chartColors = [
    '#6366f1',
    '#a78bfa',
    '#14b8a6',
    '#f59e0b',
    '#3b82f6',
    '#ec4899',
];

const overview = computed(
    () => analytics.value?.overview ?? {}
);

const documents = computed(
    () => analytics.value?.documents ?? {}
);

const activity = computed(
    () => analytics.value?.activity ?? []
);

const models = computed(
    () => analytics.value?.models ?? []
);

const hasSearches = computed(
    () => Number(overview.value.total_searches ?? 0) > 0
);

const hasModelUsage = computed(
    () => models.value.some(
        model => Number(model.searches) > 0
    )
);

const modelTotal = computed(
    () => models.value.reduce(
        (total, model) =>
            total + Number(model.searches),
        0
    )
);

const totalTokens = computed(
    () =>
        Number(overview.value.total_input_tokens ?? 0)
        + Number(overview.value.total_output_tokens ?? 0)
);

const readyPercentage = computed(() => {

    const total = Number(
        documents.value.total_documents ?? 0
    );

    if (!total) {
        return 0;
    }

    return (
        Number(documents.value.ready_documents ?? 0)
        / total
    ) * 100;
});

// -----------------------------------------
// API REQUEST
// -----------------------------------------

async function loadAnalytics() {

    abortController?.abort();

    const controller = new AbortController();

    abortController = controller;

    const currentRequest = ++requestId;

    loading.value = true;
    error.value = '';

    try {

        const result = await analyticsService.getAnalytics(
            props.organizationId,
            selectedDays.value,
            controller.signal
        );

        if (currentRequest !== requestId) {
            return;
        }

        analytics.value = result;

    } catch (err) {

        if (
            currentRequest !== requestId
            || controller.signal.aborted
        ) {
            return;
        }

        analytics.value = null;

        error.value =
            err.response?.data?.message
            || 'Unable to load analytics. Please try again.';

    } finally {

        if (currentRequest === requestId) {

            loading.value = false;
        }
    }
}

function changePeriod(days) {

    if (selectedDays.value === days) {
        return;
    }

    selectedDays.value = days;

    loadAnalytics();
}

// -----------------------------------------
// FORMATTING
// -----------------------------------------

function formatNumber(value) {

    return Number(value ?? 0)
        .toLocaleString('en-US');
}

function formatTime(value) {

    if (
        value === null
        || value === undefined
    ) {
        return '—';
    }

    const milliseconds = Number(value);

    if (milliseconds >= 1000) {

        return `${(milliseconds / 1000).toFixed(2)}s`;
    }

    return `${Math.round(milliseconds)}ms`;
}

function formatDate(value) {

    if (!value) {
        return '—';
    }

    const date = new Date(
        `${value}T00:00:00`
    );

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
    }).format(date);
}

function modelPercentage(searches) {

    if (!modelTotal.value) {
        return '0%';
    }

    return (
        Number(searches)
        / modelTotal.value
        * 100
    ).toFixed(1) + '%';
}

// -----------------------------------------
// KPI CARDS
// -----------------------------------------

const kpiCards = computed(() => [
    {
        label: 'Total Searches',
        value: formatNumber(
            overview.value.total_searches
        ),
        description: 'Completed search records',
        icon: 'search',
    },
    {
        label: 'Avg. Response Time',
        value: formatTime(
            overview.value.average_response_ms
        ),
        description: 'End-to-end processing',
        icon: 'clock',
    },
    {
        label: 'Avg. Retrieval',
        value: formatTime(
            overview.value.average_retrieval_ms
        ),
        description: 'Document retrieval time',
        icon: 'zap',
    },
    {
        label: 'Avg. TTFT',
        value: formatTime(
            overview.value.average_ttft_ms
        ),
        description: 'Time to first token',
        icon: 'activity',
    },
]);

// -----------------------------------------
// SHARED CHART OPTIONS
// -----------------------------------------

const baseOptions = {

    responsive: true,

    maintainAspectRatio: false,

    interaction: {
        mode: 'index',
        intersect: false,
    },

    plugins: {

        legend: {
            display: false,
        },

        tooltip: {
            backgroundColor: '#1e293b',
            padding: 12,
            cornerRadius: 8,
            titleFont: {
                size: 12,
            },
            bodyFont: {
                size: 12,
            },
        },
    },

    scales: {

        x: {
            grid: {
                display: false,
            },

            ticks: {
                color: '#94a3b8',
                maxTicksLimit: 8,
                font: {
                    size: 11,
                },
            },
        },

        y: {
            beginAtZero: true,

            grid: {
                color: '#eef2f7',
            },

            ticks: {
                color: '#94a3b8',
                font: {
                    size: 11,
                },
            },
        },
    },
};

// -----------------------------------------
// SEARCH ACTIVITY CHART
// -----------------------------------------

const searchActivityData = computed(() => ({

    labels: activity.value.map(
        item => formatDate(item.date)
    ),

    datasets: [
        {
            label: 'Searches',

            data: activity.value.map(
                item => Number(item.searches)
            ),

            borderColor: '#6366f1',

            backgroundColor:
                'rgba(99, 102, 241, 0.10)',

            borderWidth: 2.5,

            pointRadius: 2,

            pointHoverRadius: 5,

            pointBackgroundColor: '#6366f1',

            tension: 0.3,

            fill: true,
        },
    ],
}));

const searchActivityOptions = {

    ...baseOptions,

    scales: {

        ...baseOptions.scales,

        y: {

            ...baseOptions.scales.y,

            ticks: {

                ...baseOptions.scales.y.ticks,

                precision: 0,
            },
        },
    },
};

// -----------------------------------------
// PERFORMANCE CHART
// -----------------------------------------

const performanceData = computed(() => ({

    labels: activity.value.map(
        item => formatDate(item.date)
    ),

    datasets: [
        {
            label: 'Total response',

            data: activity.value.map(
                item => item.average_response_ms
            ),

            borderColor: '#6366f1',

            backgroundColor: '#6366f1',

            borderWidth: 2,

            pointRadius: 2,

            tension: 0.3,

            spanGaps: false,
        },
        {
            label: 'Generation',

            data: activity.value.map(
                item => item.average_generation_ms
            ),

            borderColor: '#a78bfa',

            backgroundColor: '#a78bfa',

            borderWidth: 2,

            pointRadius: 2,

            tension: 0.3,

            spanGaps: false,
        },
        {
            label: 'Retrieval',

            data: activity.value.map(
                item => item.average_retrieval_ms
            ),

            borderColor: '#14b8a6',

            backgroundColor: '#14b8a6',

            borderWidth: 2,

            pointRadius: 2,

            tension: 0.3,

            spanGaps: false,
        },
        {
            label: 'TTFT',

            data: activity.value.map(
                item => item.average_ttft_ms
            ),

            borderColor: '#f59e0b',

            backgroundColor: '#f59e0b',

            borderWidth: 2,

            pointRadius: 2,

            tension: 0.3,

            spanGaps: false,
        },
    ],
}));

const performanceOptions = {

    ...baseOptions,

    plugins: {

        ...baseOptions.plugins,

        legend: {
            display: true,
            position: 'bottom',

            labels: {
                usePointStyle: true,
                boxWidth: 8,
                padding: 18,
                font: {
                    size: 11,
                },
            },
        },

        tooltip: {

            ...baseOptions.plugins.tooltip,

            callbacks: {
                label: context =>
                    `${context.dataset.label}: ${
                        formatTime(context.raw)
                    }`,
            },
        },
    },

    scales: {

        ...baseOptions.scales,

        y: {

            ...baseOptions.scales.y,

            ticks: {

                ...baseOptions.scales.y.ticks,

                callback: value =>
                    formatTime(value),
            },
        },
    },
};

// -----------------------------------------
// TOKEN USAGE CHART
// -----------------------------------------

const tokenUsageData = computed(() => ({

    labels: activity.value.map(
        item => formatDate(item.date)
    ),

    datasets: [
        {
            label: 'Input tokens',

            data: activity.value.map(
                item => Number(item.input_tokens)
            ),

            backgroundColor: '#6366f1',

            borderRadius: 4,

            maxBarThickness: 24,
        },
        {
            label: 'Output tokens',

            data: activity.value.map(
                item => Number(item.output_tokens)
            ),

            backgroundColor: '#c4b5fd',

            borderRadius: 4,

            maxBarThickness: 24,
        },
    ],
}));

const tokenUsageOptions = {

    ...baseOptions,

    plugins: {

        ...baseOptions.plugins,

        legend: {
            display: true,
            position: 'bottom',

            labels: {
                usePointStyle: true,
                boxWidth: 8,
                padding: 18,
                font: {
                    size: 11,
                },
            },
        },
    },
};

// -----------------------------------------
// MODEL DISTRIBUTION
// -----------------------------------------

const modelDistributionData = computed(() => ({

    labels: models.value.map(
        item => item.model
    ),

    datasets: [
        {
            data: models.value.map(
                item => Number(item.searches)
            ),

            backgroundColor: models.value.map(
                (_, index) =>
                    chartColors[
                        index % chartColors.length
                    ]
            ),

            borderWidth: 3,

          borderColor: isDarkMode.value
    ? '#19191C'
    : '#ffffff',

            hoverOffset: 5,
        },
    ],
}));

const modelDistributionOptions = {

    responsive: true,

    maintainAspectRatio: false,

    cutout: '75%',

    plugins: {

        legend: {
            display: false,
        },

        tooltip: {

            ...baseOptions.plugins.tooltip,

            callbacks: {
                label: context =>
                    `${context.label}: ${
                        formatNumber(context.raw)
                    } searches`,
            },
        },
    },
};

// -----------------------------------------
// DOCUMENT PROCESSING
// -----------------------------------------

const documentStatuses = computed(() => [
    {
        label: 'AI Ready',
        count: documents.value.ready_documents ?? 0,
        color: '#16a34a',
    },
    {
        label: 'Pending / Processing',
        count: documents.value.pending_documents ?? 0,
        color: '#f59e0b',
    },
    {
        label: 'Failed',
        count: documents.value.failed_documents ?? 0,
        color: '#dc2626',
    },
]);

function documentPercentage(count) {

    const total = Number(
        documents.value.total_documents ?? 0
    );

    return total
        ? Number(count) / total * 100
        : 0;
}


function applyChartTheme(options) {

    if (!isDarkMode.value) {
        return options;
    }

    const themedOptions = {
        ...options,

        color: '#A1A1AA',

        plugins: {
            ...options.plugins,

            legend: {
                ...options.plugins?.legend,

                labels: {
                    ...options.plugins?.legend?.labels,
                    color: '#A1A1AA',
                },
            },

            tooltip: {
                ...options.plugins?.tooltip,

                backgroundColor: '#27272A',
                titleColor: '#FAFAFA',
                bodyColor: '#FAFAFA',
                footerColor: '#A1A1AA',
                borderColor: '#3F3F46',
                borderWidth: 1,
            },
        },
    };

    if (options.scales) {

        themedOptions.scales = Object.fromEntries(

            Object.entries(options.scales).map(
                ([key, scale]) => [
                    key,
                    {
                        ...scale,

                        ticks: {
                            ...scale.ticks,
                            color: '#A1A1AA',
                        },

                        grid: {
                            ...scale.grid,
                            color: '#2C2C30',
                        },

                        border: {
                            ...scale.border,
                            color: '#2C2C30',
                        },

                        title: {
                            ...scale.title,
                            color: '#A1A1AA',
                        },
                    },
                ]
            )
        );
    }

    return themedOptions;
}

const themedSearchActivityOptions = computed(() =>
    applyChartTheme(searchActivityOptions)
);

const themedPerformanceOptions = computed(() =>
    applyChartTheme(performanceOptions)
);

const themedTokenUsageOptions = computed(() =>
    applyChartTheme(tokenUsageOptions)
);

const themedModelDistributionOptions = computed(() =>
    applyChartTheme(modelDistributionOptions)
);


// -----------------------------------------
// LIFECYCLE
// -----------------------------------------

watch(
    () => props.organizationId,
    () => {

        analytics.value = null;

        selectedDays.value = 30;

        loadAnalytics();
    }
);

onMounted(loadAnalytics);

onBeforeUnmount(() => {

    requestId++;

    abortController?.abort();
});
</script>

<template>
    <section class="analytics-page">

        <!-- Header -->

        <header class="analytics-header">

            <div>

                <span class="analytics-eyebrow">
                    PERFORMANCE INTELLIGENCE
                </span>

                <h1>Analytics</h1>

                <p>
                    Monitor your AI search performance,
                    document processing and model usage.
                </p>

            </div>

            <div class="analytics-header-actions">

                <select
                    :value="selectedDays"
                    aria-label="Analytics date range"
                    class="analytics-period-select"
                    @change="changePeriod(
                        Number($event.target.value)
                    )"
                >

                    <option
                        v-for="period in periods"
                        :key="period.value"
                        :value="period.value"
                    >
                        {{ period.label }}
                    </option>

                </select>

                <button
                    type="button"
                    class="analytics-refresh"
                    :disabled="loading"
                    @click="loadAnalytics"
                >
                    ↻ Refresh
                </button>

            </div>

        </header>

        <!-- Error State -->

        <div
            v-if="error"
            class="analytics-error"
            role="alert"
        >
            {{ error }}
        </div>

        <!-- Loading State -->

        <div
            v-if="loading"
            class="analytics-loading"
            role="status"
        >

            <div class="analytics-spinner"></div>

            <h3>Loading analytics...</h3>

            <p>Calculating your performance metrics.</p>

        </div>

        <template v-else-if="analytics">

            <!-- Period -->

            <div class="analytics-period-info">

                <span>
                    {{ analytics.period.date_from }}
                    —
                    {{ analytics.period.date_to }}
                </span>

                <span>
                    Your search activity
                </span>

            </div>

            <!-- KPI Cards -->

            <div class="analytics-kpi-grid">

                <article
                    v-for="item in kpiCards"
                    :key="item.label"
                    class="analytics-kpi-card"
                >

                    <div class="analytics-kpi-top">

                        <span>{{ item.label }}</span>

                        <div class="analytics-kpi-icon">

                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.7"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >

                                <template v-if="item.icon === 'search'">
                                    <circle cx="10.5" cy="10.5" r="6.5"/>
                                    <path d="M16 16l4 4"/>
                                </template>

                                <template v-else-if="item.icon === 'clock'">
                                    <circle cx="12" cy="12" r="9"/>
                                    <path d="M12 7v5l3 2"/>
                                </template>

                                <template v-else-if="item.icon === 'zap'">
                                    <path d="M13 2L4 14h7l-1 8 10-12h-7z"/>
                                </template>

                                <template v-else>
                                    <path d="M3 12h4l3-8 4 16 3-8h4"/>
                                </template>

                            </svg>

                        </div>

                    </div>

                    <strong>{{ item.value }}</strong>

                    <small>{{ item.description }}</small>

                </article>

            </div>

            <!-- Search Activity and Model Distribution -->

            <div class="analytics-main-grid">

                <article class="analytics-panel">

                    <div class="analytics-panel-header">

                        <div>

                            <h2>Search Activity</h2>

                            <p>
                                Number of searches over time
                            </p>

                        </div>

                        <span class="analytics-panel-label">
                            Daily
                        </span>

                    </div>

                    <div
                        v-if="hasSearches"
                        class="analytics-chart"
                    >

                        <Line
                            :data="searchActivityData"
                          :options="themedSearchActivityOptions"
                            aria-label="Daily search activity"
                        />

                    </div>

                    <div
                        v-else
                        class="analytics-chart-empty"
                    >
                        No searches recorded in this period.
                    </div>

                </article>

                <article class="analytics-panel">

                    <div class="analytics-panel-header">

                        <div>
                            <h2>AI Models</h2>
                            <p>Model usage distribution</p>
                        </div>

                    </div>

                    <template v-if="hasModelUsage">

                        <div class="analytics-doughnut-wrapper">

                            <Doughnut
                                :data="modelDistributionData"
                                :options="themedModelDistributionOptions"
                                aria-label="AI model distribution"
                            />

                            <div class="analytics-doughnut-center">

                                <strong>
                                    {{ formatNumber(modelTotal) }}
                                </strong>

                                <span>Model uses</span>

                            </div>

                        </div>

                        <div class="analytics-model-legend">

                            <div
                                v-for="(model, index) in models"
                                :key="model.model"
                                class="analytics-model-row"
                            >

                                <span
                                    class="analytics-color-dot"
                                    :style="{
                                        background:
                                            chartColors[
                                                index % chartColors.length
                                            ]
                                    }"
                                ></span>

                                <span class="analytics-model-name">
                                    {{ model.model }}
                                </span>

                                <strong>
                                    {{ modelPercentage(model.searches) }}
                                </strong>

                            </div>

                        </div>

                    </template>

                    <div
                        v-else
                        class="analytics-chart-empty"
                    >
                        No model usage recorded.
                    </div>

                </article>

            </div>

            <!-- Performance Trends -->

            <article class="analytics-panel analytics-full-panel">

                <div class="analytics-panel-header">

                    <div>

                        <h2>Performance Trends</h2>

                        <p>
                            Response, generation, retrieval
                            and first-token latency
                        </p>

                    </div>

                    <span class="analytics-panel-label">
                        Average latency
                    </span>

                </div>

                <div
                    v-if="hasSearches"
                    class="analytics-chart analytics-performance-chart"
                >

                    <Line
                        :data="performanceData"
                        :options="themedPerformanceOptions"
                        aria-label="AI search performance trends"
                    />

                </div>

                <div
                    v-else
                    class="analytics-chart-empty"
                >
                    No performance data available.
                </div>

            </article>

            <!-- Token Usage and Documents -->

            <div class="analytics-main-grid">

                <article class="analytics-panel">

                    <div class="analytics-panel-header">

                        <div>

                            <h2>Token Usage</h2>

                            <p>Input and output token consumption</p>

                        </div>

                    </div>

                    <div class="analytics-token-summary">

                        <div>
                            <span>Total tokens</span>
                            <strong>
                                {{ formatNumber(totalTokens) }}
                            </strong>
                        </div>

                        <div>
                            <span>Input</span>
                            <strong>
                                {{
                                    formatNumber(
                                        overview.total_input_tokens
                                    )
                                }}
                            </strong>
                        </div>

                        <div>
                            <span>Output</span>
                            <strong>
                                {{
                                    formatNumber(
                                        overview.total_output_tokens
                                    )
                                }}
                            </strong>
                        </div>

                    </div>

                    <div
                        v-if="hasSearches"
                        class="analytics-chart"
                    >

                        <Bar
                            :data="tokenUsageData"
                            :options="themedTokenUsageOptions"
                            aria-label="Daily input and output token usage"
                        />

                    </div>

                    <div
                        v-else
                        class="analytics-chart-empty"
                    >
                        No token usage recorded.
                    </div>

                </article>

                <article class="analytics-panel">

                    <div class="analytics-panel-header">

                        <div>

                            <h2>Document Processing</h2>

                            <p>Current workspace · All time</p>

                        </div>

                    </div>

                    <div class="analytics-document-total">

                        <span>Total Documents</span>

                        <strong>
                            {{
                                formatNumber(
                                    documents.total_documents
                                )
                            }}
                        </strong>

                        <small>
                            {{ readyPercentage.toFixed(0) }}%
                            AI Ready
                        </small>

                    </div>

                    <div class="analytics-status-list">

                        <div
                            v-for="status in documentStatuses"
                            :key="status.label"
                            class="analytics-status-item"
                        >

                            <div class="analytics-status-heading">

                                <span>
                                    <i
                                        class="analytics-color-dot"
                                        :style="{
                                            background: status.color
                                        }"
                                    ></i>

                                    {{ status.label }}
                                </span>

                                <strong>{{ status.count }}</strong>

                            </div>

                            <div class="analytics-progress-track">

                                <div
                                    class="analytics-progress-fill"
                                    :style="{
                                        width:
                                            documentPercentage(
                                                status.count
                                            ) + '%',

                                        background: status.color
                                    }"
                                ></div>

                            </div>

                        </div>

                    </div>

                    <div class="analytics-document-details">

                        <div>
                            <span>Searchable chunks</span>
                            <strong>
                                {{
                                    formatNumber(
                                        documents.total_chunks
                                    )
                                }}
                            </strong>
                        </div>

                        <div>
                            <span>Total pages</span>
                            <strong>
                                {{
                                    formatNumber(
                                        documents.total_pages
                                    )
                                }}
                            </strong>
                        </div>

                        <div>
                            <span>Total words</span>
                            <strong>
                                {{
                                    formatNumber(
                                        documents.total_words
                                    )
                                }}
                            </strong>
                        </div>

                    </div>

                </article>

            </div>

            <!-- Model Performance Table -->

            <article class="analytics-panel analytics-full-panel">

                <div class="analytics-panel-header">

                    <div>

                        <h2>Model Performance</h2>

                        <p>
                            Compare recorded usage and latency
                            across AI models
                        </p>

                    </div>

                </div>

                <div
                    v-if="models.length"
                    class="analytics-table-wrapper"
                >

                    <table class="analytics-table">

                        <thead>
                            <tr>
                                <th>Model</th>
                                <th>Searches</th>
                                <th>Avg. Response</th>
                                <th>Avg. Generation</th>
                                <th>Avg. TTFT</th>
                                <th>Input Tokens</th>
                                <th>Output Tokens</th>
                            </tr>
                        </thead>

                        <tbody>

                            <tr
                                v-for="(model, index) in models"
                                :key="model.model"
                            >

                                <td>

                                    <div class="analytics-table-model">

                                        <span
                                            class="analytics-color-dot"
                                            :style="{
                                                background:
                                                    chartColors[
                                                        index % chartColors.length
                                                    ]
                                            }"
                                        ></span>

                                        {{ model.model }}

                                    </div>

                                </td>

                                <td>
                                    {{ formatNumber(model.searches) }}
                                </td>

                                <td>
                                    {{
                                        formatTime(
                                            model.average_response_ms
                                        )
                                    }}
                                </td>

                                <td>
                                    {{
                                        formatTime(
                                            model.average_generation_ms
                                        )
                                    }}
                                </td>

                                <td>
                                    {{
                                        formatTime(
                                            model.average_ttft_ms
                                        )
                                    }}
                                </td>

                                <td>
                                    {{
                                        formatNumber(
                                            model.input_tokens
                                        )
                                    }}
                                </td>

                                <td>
                                    {{
                                        formatNumber(
                                            model.output_tokens
                                        )
                                    }}
                                </td>

                            </tr>

                        </tbody>

                    </table>

                </div>

                <div
                    v-else
                    class="analytics-chart-empty"
                >
                    No model performance records available.
                </div>

            </article>

            <footer class="analytics-footer">

                Search metrics reflect your own recorded activity.
                Document statistics reflect the entire active workspace.

            </footer>

        </template>

    </section>
</template>

<style scoped src="./analytics.css"></style>
