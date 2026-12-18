<script setup>
import { computed, onMounted, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { advancedService as api, apiError } from '../services/advancedService';
import ServerDocumentLibrary from '../components/advanced/ServerDocumentLibrary.vue';
const props = defineProps({ organizationId: { type: Number, default: null },
    role: { type: String, default: '' }, initialTab: { type: String, default: 'preferences' } });
const emit = defineEmits([
    'joined',
    'documents',
    'tab-change'
]);
const org = props.organizationId;
const admin = computed(() => ['owner', 'admin'].includes(props.role));
const canUpload = computed(() => ['owner', 'admin', 'member'].includes(props.role));
const tab = ref(props.initialTab), busy = ref(false), error = ref(''), success = ref('');
const prefs = reactive({ language: 'en', answer_style: 'concise', page_size: 25, notifications: true, chat_model: 'qwen2.5:3b' });
const providerName = ref('Chat'), importAvailable = ref(true), models = ref([]), invite = reactive({ email: '', role: 'member' }), token = ref('');
const invitations = ref({ data: [], current_page: 1, last_page: 1 });
const notifications = ref({ unread: 0, items: [] });
const audit = ref({ data: [], current_page: 1, last_page: 1 }), event = ref('');
const analytics = ref(null), days = ref(30);
const file = ref(null), fileInput = ref(null), ocr = ref(false);
const metadata = reactive({ title: '', author: '', document_date: '' });
let disposed = false;
const tabs = computed(() => [ ['preferences', 'Preferences & AI model'], ['join', 'Join workspace'],
    ...(org ? [['notifications', 'Notifications'], ['analytics', 'AI analytics'], ['library', 'Large library']] : []),
    ...(org && admin.value ? [['invitations', 'Invitations'], ['audit', 'Audit log']] : []),
    ...(org && canUpload.value ? [['import', 'Import & OCR']] : []) ]);

async function run(fn) {
    if (busy.value || disposed) return; busy.value = true; error.value = ''; success.value = '';
    try { await fn(); } catch (e) { if (!disposed) error.value = apiError(e); }
    finally { if (!disposed) busy.value = false; }
}
async function loadPreferences() { const { data } = await api.preferences(); Object.assign(prefs, data.preferences); models.value = data.models; providerName.value = data.provider_label || 'Chat'; }
async function savePreferences() { await api.savePreferences({ ...prefs }); success.value = 'Preferences saved.'; }
async function loadInvites(page = 1) { const { data } = await api.invitations(org, page); invitations.value = data; }
async function sendInvite() { await api.invite(org, { ...invite }); invite.email = ''; await loadInvites(); success.value = 'Invitation sent.'; }
async function revokeInvite(id) { if (!window.confirm('Revoke this invitation?')) return; await api.revoke(org, id); await loadInvites(); }
async function acceptInvite() { const { data } = await api.accept(token.value.trim()); token.value = ''; success.value = 'Workspace joined.'; emit('joined', data.organization_id); }
async function loadNotifications() { const { data } = await api.notifications(org); notifications.value = data; }
async function markRead(id = null) { const { data } = await api.markRead(org, id); notifications.value = data; }
async function loadAudit(page = 1) { const { data } = await api.audit(org, { event: event.value, page }); audit.value = data; }
async function loadAnalytics() { const { data } = await api.analytics(org, days.value); analytics.value = data; }
async function loadImportStatus() { const { data } = await api.importStatus(org); importAvailable.value = !!data.available; }
async function importFile() {
    if (!file.value) return;
    const data = new FormData(); data.append('file', file.value); data.append('ocr', ocr.value ? '1' : '0');
    Object.entries(metadata).forEach(([key, value]) => { if (value) data.append(key, value); });
    await api.importFile(org, data); file.value = null;
    if (fileInput.value) fileInput.value.value = '';
    Object.assign(metadata, { title: '', author: '', document_date: '' });
    success.value = 'Derived PDF uploaded. Check Documents for processing status.';
}
function chooseTab(value) {
    if (
        busy.value ||
        !tabs.value.some(([id]) => id === value)
    ) {
        return;
    }

    if (value !== props.initialTab) {
        emit('tab-change', value);
        return;
    }

    tab.value = value;

    const actions = {
        preferences: loadPreferences,
        invitations: loadInvites,
        notifications: loadNotifications,
        audit: loadAudit,
        analytics: loadAnalytics,
        import: loadImportStatus
    };

    if (actions[value]) {
        run(actions[value]);
    }
}
watch(() => props.initialTab, value => chooseTab(value));
onMounted(() => {
    const hash = window.location.hash.match(/^#invite=([A-Za-z0-9]{64})$/);
    if (hash) { token.value = hash[1]; history.replaceState(null, '', location.pathname + location.search); chooseTab('join'); }
    else chooseTab(tabs.value.some(([id]) => id === tab.value) ? tab.value : 'preferences');
});
onBeforeUnmount(() => { disposed = true; });
</script>
<template>
    <section class="workspace-content dm-adv-page dm-tools-page">
        <header class="dm-adv-heading"><div><small>WORKSPACE MANAGEMENT</small><h1>Workspace Tools</h1><p>Manage import, preferences, access and activity.</p></div></header>
        <nav class="dm-adv-toolbar dm-adv-tabs"><button v-for="[id, label] in tabs" :key="id" :class="{ selected: tab === id }" :disabled="busy" @click="chooseTab(id)">{{ label }}</button></nav>
        <p v-if="error" class="dm-adv-error" role="alert">{{ error }}</p><p v-if="success" class="dm-adv-success" role="status">{{ success }}</p><p v-if="busy" role="status">Working...</p>

        <section v-if="tab === 'preferences'" class="dm-adv-panel"><h2>Preferences &amp; chat model</h2>
            <form class="dm-adv-filter-grid" @submit.prevent="run(savePreferences)">
                <label>Answer language<select v-model="prefs.language"><option value="en">English</option><option value="sq">Shqip</option></select></label>
                <label>Answer detail<select v-model="prefs.answer_style"><option value="concise">Concise</option><option value="detailed">Detailed</option></select></label>
                <label>Library rows per page<select v-model.number="prefs.page_size"><option :value="10">10</option><option :value="25">25</option><option :value="50">50</option></select></label>
                <label>{{ providerName }} chat model<select v-model="prefs.chat_model"><option v-for="model in models" :key="model">{{ model }}</option></select></label>
                <label><input v-model="prefs.notifications" type="checkbox"> Enable in-app notifications</label>
                <button class="primary-button" :disabled="busy || !models.length">Save preferences</button>
            </form><p>Applies to the new AI Conversations and summary module. Embedding model stays unchanged.</p>
        </section>
        <section v-else-if="tab === 'join'" class="dm-adv-panel"><h2>Accept invitation</h2><p>Sign in with the email that received the invitation.</p><form class="dm-adv-toolbar" @submit.prevent="run(acceptInvite)"><input v-model="token" type="password" maxlength="64" autocomplete="off" placeholder="Invitation code" required><button class="primary-button" :disabled="busy || token.length !== 64">Join workspace</button></form></section>
        <section v-else-if="tab === 'invitations' && admin" class="dm-adv-panel"><h2>Email invitations</h2><p>Invite a member or viewer. Codes expire after 72 hours.</p>
            <form class="dm-adv-toolbar" @submit.prevent="run(sendInvite)"><input v-model="invite.email" type="email" placeholder="Email address" required><select v-model="invite.role"><option value="member">Member</option><option value="viewer">Viewer</option></select><button class="primary-button" :disabled="busy">Send invitation</button></form>
            <div class="dm-adv-table-scroll"><table class="dm-adv-table"><thead><tr><th>Email</th><th>Role</th><th>Expires</th><th>Status</th><th>Action</th></tr></thead><tbody><tr v-for="item in invitations.data" :key="item.id"><td>{{ item.email }}</td><td>{{ item.role }}</td><td>{{ item.expires_at }}</td><td>{{ item.accepted_at ? 'Accepted' : item.revoked_at ? 'Revoked' : 'Pending / expires as shown' }}</td><td><button v-if="!item.accepted_at && !item.revoked_at" :disabled="busy" @click="run(() => revokeInvite(item.id))">Revoke</button></td></tr></tbody></table></div>
            <div class="dm-adv-toolbar"><button :disabled="busy || invitations.current_page <= 1" @click="run(() => loadInvites(invitations.current_page - 1))">Previous</button>{{ invitations.current_page }}/{{ invitations.last_page }}<button :disabled="busy || invitations.current_page >= invitations.last_page" @click="run(() => loadInvites(invitations.current_page + 1))">Next</button></div>
        </section>
        <section v-else-if="tab === 'notifications' && org" class="dm-adv-panel"><div class="dm-adv-toolbar"><h2>Notifications ({{ notifications.unread }})</h2><button :disabled="busy" @click="run(loadNotifications)">Refresh</button><button :disabled="busy || !notifications.unread" @click="run(() => markRead())">Mark all read</button></div>
            <div v-for="item in notifications.items" :key="item.id" class="dm-adv-event"><strong>{{ item.message }}</strong><small>{{ item.created_at }}</small><button v-if="!item.read_at" :disabled="busy" @click="run(() => markRead(item.id))">Mark read</button></div><p v-if="!notifications.items.length">No notifications.</p>
        </section>
        <section v-else-if="tab === 'audit' && admin" class="dm-adv-panel"><h2>Workspace audit log</h2><form class="dm-adv-toolbar" @submit.prevent="run(() => loadAudit())"><input v-model="event" placeholder="Exact event, e.g. document.created"><button :disabled="busy">Filter</button></form>
            <div class="dm-adv-table-scroll"><table class="dm-adv-table"><thead><tr><th>Event</th><th>Actor ID</th><th>Subject</th><th>Time</th></tr></thead><tbody><tr v-for="item in audit.data" :key="item.id"><td>{{ item.event }}</td><td>{{ item.actor_id || 'System' }}</td><td>{{ item.subject_type }} #{{ item.subject_id }}</td><td>{{ item.created_at }}</td></tr></tbody></table></div>
            <div class="dm-adv-toolbar"><button :disabled="busy || audit.current_page <= 1" @click="run(() => loadAudit(audit.current_page - 1))">Previous</button>{{ audit.current_page }}/{{ audit.last_page }}<button :disabled="busy || audit.current_page >= audit.last_page" @click="run(() => loadAudit(audit.current_page + 1))">Next</button></div>
        </section>
        <section v-else-if="tab === 'analytics' && org" class="dm-adv-panel"><div class="dm-adv-toolbar"><h2>My AI conversation analytics</h2><select v-model.number="days" :disabled="busy" @change="run(loadAnalytics)"><option :value="7">7 days</option><option :value="30">30 days</option><option :value="90">90 days</option></select></div>
            <template v-if="analytics"><div class="dm-adv-stat-grid"><div><small>Answers</small><strong>{{ analytics.answers }}</strong></div><div><small>Average latency</small><strong>{{ analytics.avg_ms }} ms</strong></div><div><small>Positive feedback</small><strong>{{ analytics.positive }}</strong></div><div><small>Negative feedback</small><strong>{{ analytics.negative }}</strong></div><div><small>Rated helpful</small><strong>{{ analytics.satisfaction == null ? '--' : analytics.satisfaction + '%' }}</strong></div><div><small>Input / output tokens</small><strong>{{ analytics.input_tokens }} / {{ analytics.output_tokens }}</strong></div></div><h3>Model usage</h3><div v-for="m in analytics.models" :key="m.model" class="dm-adv-event"><span>{{ m.model || 'Unknown' }}</span><progress :value="m.total" :max="analytics.answers || 1"></progress><strong>{{ m.total }}</strong></div></template>
        </section>
        <section v-else-if="tab === 'import' && canUpload" class="dm-adv-panel"><h2>Import &amp; OCR</h2><p>PDF, DOCX, XLSX or TXT; maximum 10 MB. A derived PDF will enter the existing AI processing pipeline. Keep your original file.</p>
            <p v-if="!importAvailable" class="dm-adv-error" role="status">Import &amp; OCR is not available in this deployment because no document converter is connected. You can still upload PDF files directly from the Documents page.</p>
            <form v-else class="dm-adv-filter-grid" @submit.prevent="run(importFile)"><label>Source file<input ref="fileInput" type="file" accept=".pdf,.docx,.xlsx,.txt" required :disabled="busy" @change="file = $event.target.files?.[0] || null"></label><label>Title<input v-model="metadata.title" maxlength="255"></label><label>Author<input v-model="metadata.author" maxlength="255"></label><label>Document date<input v-model="metadata.document_date" type="date"></label><label><input v-model="ocr" type="checkbox"> OCR scanned pages (English + Albanian)</label><button class="primary-button" :disabled="busy || !file">Import document</button></form><button @click="emit('documents')">View documents</button>
        </section>
        <ServerDocumentLibrary v-else-if="tab === 'library' && org" :organization-id="org" @documents="emit('documents')" />
    </section>
</template>
