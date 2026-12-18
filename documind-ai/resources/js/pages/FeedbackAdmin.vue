<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import api from '../services/api';

const loading = ref(true);
const error = ref('');
const items = ref([]);
const meta = ref({ current_page: 1, last_page: 1, total: 0 });
const stats = ref(null);
const selected = ref(null);
const saving = ref(false);
const actionError = ref('');

const filters = reactive({ q: '', category: '', rating: '', status: '' });
const page = ref(1);

const statuses = [
    { value: 'new', label: 'New' },
    { value: 'reviewed', label: 'Reviewed' },
    { value: 'resolved', label: 'Resolved' },
];

const hasFilters = computed(() =>
    Object.values(filters).some(value => value !== '')
);

const maxRating = computed(() =>
    Math.max(1, ...(stats.value?.ratings || []).map(r => r.count))
);

const maxCategory = computed(() =>
    Math.max(1, ...(stats.value?.categories || []).map(c => c.count))
);

async function load() {
    loading.value = true;
    error.value = '';

    try {
        const params = { page: page.value };

        Object.entries(filters).forEach(([key, value]) => {
            if (value !== '') params[key] = value;
        });

        const { data } = await api.get('/platform/feedback', { params });

        items.value = data.data;
        meta.value = data.meta;
        stats.value = data.stats;

        if (selected.value) {
            selected.value = items.value.find(i => i.id === selected.value.id) || null;
        }
    } catch (e) {
        error.value = e.response?.status === 403
            ? 'You do not have access to this page.'
            : 'Feedback could not be loaded. Please try again.';
    } finally {
        loading.value = false;
    }
}

let timer = null;

watch(() => filters.q, () => {
    clearTimeout(timer);
    timer = setTimeout(() => { page.value = 1; load(); }, 300);
});

watch(
    () => [filters.category, filters.rating, filters.status],
    () => { page.value = 1; load(); }
);

function resetFilters() {
    filters.q = '';
    filters.category = '';
    filters.rating = '';
    filters.status = '';
}

function go(delta) {
    const next = page.value + delta;

    if (next < 1 || next > meta.value.last_page) return;

    page.value = next;
    load();
}

async function setStatus(item, status) {
    if (saving.value || item.status === status) return;

    saving.value = true;
    actionError.value = '';

    try {
        const { data } = await api.patch(`/platform/feedback/${item.id}`, { status });

        item.status = data.status;
        stats.value = data.stats;
    } catch {
        actionError.value = 'The status could not be updated. Please try again.';
    } finally {
        saving.value = false;
    }
}

function formatDate(iso) {
    return new Date(iso).toLocaleString(undefined, {
        year: 'numeric', month: 'short', day: 'numeric',
        hour: '2-digit', minute: '2-digit',
    });
}

function excerpt(text) {
    return text.length > 110 ? text.slice(0, 110).trimEnd() + '…' : text;
}

onMounted(load);
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <section class="workspace-content fa-page">

        <header class="fa-header">
            <div>
                <h1>Feedback</h1>
                <p>Product feedback from visitors and users. Only you can see this page.</p>
            </div>
        </header>

        <p v-if="error" class="fa-alert" role="alert">{{ error }}</p>

        <template v-if="stats">
            <!-- Summary -->
            <div class="fa-stats">
                <div class="fa-card">
                    <span class="fa-label">Total feedback</span>
                    <strong class="fa-value">{{ stats.total }}</strong>
                </div>
                <div class="fa-card">
                    <span class="fa-label">Average rating</span>
                    <strong class="fa-value">
                        {{ stats.average_rating ?? '—' }}<small v-if="stats.average_rating"> / 5</small>
                    </strong>
                </div>
                <div class="fa-card">
                    <span class="fa-label">New</span>
                    <strong class="fa-value">{{ stats.new }}</strong>
                </div>
            </div>

            <!-- Distributions -->
            <div class="fa-dist">
                <div class="fa-card">
                    <h2>Rating distribution</h2>
                    <ul class="fa-bars">
                        <li v-for="r in stats.ratings" :key="r.rating">
                            <span class="fa-bar-label">{{ r.rating }} ★</span>
                            <span class="fa-bar"><i :style="{ width: (r.count / maxRating * 100) + '%' }"></i></span>
                            <span class="fa-bar-count">{{ r.count }}</span>
                        </li>
                    </ul>
                </div>
                <div class="fa-card">
                    <h2>Category distribution</h2>
                    <ul class="fa-bars">
                        <li v-for="c in stats.categories" :key="c.key">
                            <span class="fa-bar-label fa-bar-wide">{{ c.label }}</span>
                            <span class="fa-bar"><i :style="{ width: (c.count / maxCategory * 100) + '%' }"></i></span>
                            <span class="fa-bar-count">{{ c.count }}</span>
                        </li>
                    </ul>
                </div>
            </div>
        </template>

        <!-- Filters -->
        <div class="fa-filters">
            <label class="fa-search">
                <span class="fa-sr">Search feedback</span>
                <input v-model="filters.q" type="search" maxlength="100" placeholder="Search message, name or email" />
            </label>

            <label>
                <span class="fa-sr">Category</span>
                <select v-model="filters.category">
                    <option value="">All categories</option>
                    <option v-for="c in stats?.categories || []" :key="c.key" :value="c.key">{{ c.label }}</option>
                </select>
            </label>

            <label>
                <span class="fa-sr">Rating</span>
                <select v-model="filters.rating">
                    <option value="">All ratings</option>
                    <option v-for="n in [5, 4, 3, 2, 1]" :key="n" :value="n">{{ n }} star{{ n > 1 ? 's' : '' }}</option>
                </select>
            </label>

            <label>
                <span class="fa-sr">Status</span>
                <select v-model="filters.status">
                    <option value="">All statuses</option>
                    <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
                </select>
            </label>

            <button v-if="hasFilters" type="button" class="fa-btn" @click="resetFilters">Clear</button>
        </div>

        <!-- Table -->
        <div class="fa-card fa-table-card">
            <div class="fa-table-wrap">
                <table class="fa-table">
                    <thead>
                        <tr>
                            <th scope="col">Date</th>
                            <th scope="col">Rating</th>
                            <th scope="col">Category</th>
                            <th scope="col">Feedback</th>
                            <th scope="col">Status</th>
                            <th scope="col"><span class="fa-sr">Details</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="loading && !items.length">
                            <td colspan="6" class="fa-empty">Loading feedback…</td>
                        </tr>
                        <tr v-else-if="!items.length">
                            <td colspan="6" class="fa-empty">
                                {{ hasFilters ? 'No feedback matches these filters.' : 'No feedback yet.' }}
                            </td>
                        </tr>
                        <tr v-for="item in items" :key="item.id" :class="{ 'fa-row-new': item.status === 'new' }">
                            <td class="fa-nowrap" data-label="Date">{{ formatDate(item.created_at) }}</td>
                            <td class="fa-nowrap" data-label="Rating" :aria-label="item.rating + ' out of 5'">
                                <span class="fa-stars" aria-hidden="true">{{ '★'.repeat(item.rating) }}<span>{{ '★'.repeat(5 - item.rating) }}</span></span>
                            </td>
                            <td class="fa-nowrap" data-label="Category">{{ item.category_label }}</td>
                            <td class="fa-msg" data-label="Feedback">{{ excerpt(item.message) }}</td>
                            <td data-label="Status"><span class="fa-badge" :class="'fa-badge-' + item.status">{{ item.status }}</span></td>
                            <td class="fa-action"><button type="button" class="fa-btn fa-btn-sm" @click="selected = item; actionError = ''">View</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <footer class="fa-pager">
                <span>{{ meta.total }} result{{ meta.total === 1 ? '' : 's' }}</span>
                <div>
                    <button type="button" class="fa-btn fa-btn-sm" :disabled="page <= 1 || loading" @click="go(-1)">Previous</button>
                    <span class="fa-page-info">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
                    <button type="button" class="fa-btn fa-btn-sm" :disabled="page >= meta.last_page || loading" @click="go(1)">Next</button>
                </div>
            </footer>
        </div>

        <!-- Details -->
        <Teleport to="body">
            <div v-if="selected" class="fa-overlay" @click.self="selected = null" @keydown.esc="selected = null">
                <div class="fa-detail" role="dialog" aria-modal="true" aria-labelledby="fa-detail-title">
                    <header>
                        <div>
                            <h2 id="fa-detail-title">{{ selected.category_label }}</h2>
                            <span class="fa-stars" :aria-label="selected.rating + ' out of 5'">{{ '★'.repeat(selected.rating) }}<span>{{ '★'.repeat(5 - selected.rating) }}</span></span>
                        </div>
                        <button type="button" class="fa-btn fa-btn-sm" autofocus @click="selected = null">Close</button>
                    </header>

                    <dl>
                        <div><dt>Submitted</dt><dd>{{ formatDate(selected.created_at) }}</dd></div>
                        <div><dt>Status</dt><dd><span class="fa-badge" :class="'fa-badge-' + selected.status">{{ selected.status }}</span></dd></div>
                        <div><dt>Name</dt><dd>{{ selected.name || 'Not provided' }}</dd></div>
                        <div><dt>Email</dt><dd>{{ selected.email || 'Not provided' }}</dd></div>
                        <div><dt>Account</dt><dd>{{ selected.registered_user ? 'Signed-in user' : 'Visitor' }}</dd></div>
                    </dl>

                    <h3>Message</h3>
                    <p class="fa-full">{{ selected.message }}</p>

                    <p v-if="actionError" class="fa-alert" role="alert">{{ actionError }}</p>

                    <footer>
                        <button type="button" class="fa-btn" :disabled="saving || selected.status === 'reviewed'" @click="setStatus(selected, 'reviewed')">Mark as Reviewed</button>
                        <button type="button" class="fa-btn fa-btn-primary" :disabled="saving || selected.status === 'resolved'" @click="setStatus(selected, 'resolved')">Mark as Resolved</button>
                        <button v-if="selected.status !== 'new'" type="button" class="fa-btn" :disabled="saving" @click="setStatus(selected, 'new')">Reopen</button>
                    </footer>
                </div>
            </div>
        </Teleport>
    </section>
</template>
