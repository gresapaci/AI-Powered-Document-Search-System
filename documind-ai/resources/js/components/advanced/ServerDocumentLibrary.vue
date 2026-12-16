<script setup>
import { onMounted, onBeforeUnmount, reactive, ref, defineAsyncComponent } from 'vue';
import { advancedService as api, apiError } from '../../services/advancedService';
import { documentService } from '../../services/documentService';
const CitationViewer = defineAsyncComponent(
    () => import('./CitationViewer.vue')
);

const props = defineProps({ organizationId: { type: Number, required: true } });
const emit = defineEmits(['documents']);
const form = reactive({ q: '', author: '', status: '', ai_status: '', collection_id: '',
    tag: '', date_from: '', date_to: '', sort: 'newest', per_page: 25 });
const data = ref({ data: [], total: 0, current_page: 1, last_page: 1, from: null, to: null });
const collections = ref([]), viewer = ref(null), error = ref(''), loading = ref(false);
let request, disposed = false, generation = 0;
async function load(page = 1) {
    request?.abort(); request = new AbortController();
    const token = ++generation; loading.value = true; error.value = '';
    try {
        const params = Object.fromEntries(Object.entries({ ...form, page }).filter(([, v]) => v !== ''));
        const response = await api.documents(props.organizationId, params, request.signal);
        if (!disposed && token === generation) data.value = response.data;
    } catch (e) { if (!disposed && token === generation && e.code !== 'ERR_CANCELED') error.value = apiError(e); }
    finally { if (!disposed && token === generation) loading.value = false; }
}
function clear() {
    Object.assign(form, { q: '', author: '', status: '', ai_status: '', collection_id: '', tag: '',
        date_from: '', date_to: '', sort: 'newest' }); load();
}
function preview(doc) { viewer.value = { document_id: doc.id, title: doc.title, page_number: 1 }; }
onMounted(async () => {
    try {
        const [prefs, list] = await Promise.all([api.preferences(),
            api.collections(props.organizationId)]);
        if (disposed) return;
        form.per_page = prefs.data.preferences.page_size; collections.value = list.data;
    } catch (e) { if (!disposed) error.value = apiError(e); }
    if (!disposed) load();
});
onBeforeUnmount(() => { disposed = true; request?.abort(); });
</script>
<template>
    <section class="dm-adv-panel">
        <div class="dm-adv-toolbar"><h2>Large document library</h2><button @click="emit('documents')">Open document management</button></div>
        <p>Only the current page is fetched. Manage edits, tags, uploads and bulk actions in Documents.</p>
        <form class="dm-adv-filter-grid" @submit.prevent="load()">
            <label>Search<input v-model="form.q" placeholder="Title, filename, author"></label>
            <label>Author<input v-model="form.author" placeholder="Exact author"></label>
            <label>Processing status<select v-model="form.status"><option value="">All</option><option v-for="s in ['pending','processing','ready','failed']" :key="s">{{ s }}</option></select></label>
            <label>AI status<select v-model="form.ai_status"><option value="">All</option><option v-for="s in ['pending','processing','paused','ready','failed']" :key="s">{{ s }}</option></select></label>
            <label>Collection<select v-model="form.collection_id"><option value="">All</option><option v-for="c in collections" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
            <label>Tag<input v-model="form.tag" placeholder="Exact tag"></label>
            <label>Document date from<input v-model="form.date_from" type="date"></label>
            <label>Document date to<input v-model="form.date_to" type="date"></label>
            <label>Sort<select v-model="form.sort"><option value="newest">Newest</option><option value="oldest">Oldest</option><option value="name">Name</option><option value="size">Size</option><option value="pages">Pages</option></select></label>
            <label>Rows per page<select v-model.number="form.per_page"><option :value="10">10</option><option :value="25">25</option><option :value="50">50</option></select></label>
            <div class="dm-adv-toolbar"><button class="primary-button" :disabled="loading">Apply</button><button type="button" @click="clear">Clear</button></div>
        </form>
        <p v-if="error" class="dm-adv-error" role="alert">{{ error }}</p><p v-if="loading" role="status">Loading...</p>
        <div class="dm-adv-table-scroll"><table class="dm-adv-table"><thead><tr><th>Title</th><th>Author</th><th>Pages</th><th>AI status</th><th>Actions</th></tr></thead><tbody>
            <tr v-for="doc in data.data" :key="doc.id"><td>{{ doc.title }}</td><td>{{ doc.author || '--' }}</td><td>{{ doc.page_count }}</td><td>{{ doc.embedding_status }}</td><td><button @click="preview(doc)">Preview</button> <a :href="documentService.downloadUrl(organizationId, doc.id)">Download</a></td></tr>
            <tr v-if="!data.data.length"><td colspan="5">No matching documents.</td></tr></tbody></table></div>
        <div class="dm-adv-toolbar"><span>Showing {{ data.from || 0 }}-{{ data.to || 0 }} of {{ data.total }}</span>
            <button :disabled="loading || data.current_page <= 1" @click="load(data.current_page - 1)">Previous</button><span>{{ data.current_page }}/{{ data.last_page }}</span>
            <button :disabled="loading || data.current_page >= data.last_page" @click="load(data.current_page + 1)">Next</button></div>
        <CitationViewer v-if="viewer" :organization-id="organizationId" :source="viewer" @close="viewer = null" />
    </section>
</template>
