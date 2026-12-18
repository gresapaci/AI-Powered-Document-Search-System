<script setup>
import DocumentComparison from '../components/advanced/DocumentComparison.vue';
import { computed, onMounted, onBeforeUnmount, ref, defineAsyncComponent } from 'vue';
import { advancedService as api, apiError } from '../services/advancedService';
import CitedAnswer from '../components/advanced/CitedAnswer.vue';
const CitationViewer = defineAsyncComponent(
    () => import('../components/advanced/CitationViewer.vue')
);

const props = defineProps({ organizationId: { type: Number, required: true } });
const org = props.organizationId; // Dashboard remounts on workspace change.
const chats = ref([]), active = ref(null), turns = ref([]), query = ref('');
const chatPage = ref(1), chatLast = ref(1);
const draft = ref(''), mode = ref('ask'), followUp = ref(true);
const selected = ref([]), collection = ref(null), collections = ref([]);
const choices = ref([]), docQuery = ref(''), docPage = ref(1), docLast = ref(1);
const summaryDoc = ref(null), summaryStyle = ref('detailed'), runs = ref([]);
const busy = ref(false), loadingChat = ref(false), summaryBusy = ref(false);
const tab = ref('chat'), status = ref(''), error = ref(''), viewer = ref(null);
let controller, disposed = false, interval, chatGeneration = 0, listGeneration = 0;
const scopeError = computed(() => {
    if (
        mode.value === 'compare' &&
        !collection.value &&
        selected.value.length < 2
    ) {
        return 'Select at least two AI Ready documents to compare.';
    }

    if (
        mode.value === 'suggest' &&
        !collection.value &&
        selected.value.length === 0
    ) {
        return 'Select a document or collection.';
    }

    return '';
});

const canSend = computed(() =>
    !busy.value &&
    !loadingChat.value &&
    !!active.value &&
    !scopeError.value &&
    (
        !!draft.value.trim() ||
        mode.value === 'suggest'
    )
);
const pending = computed(() => runs.value.some(r => ['pending', 'processing'].includes(r.status)));
const selectedTitle = computed(() => chats.value.find(c => c.id === active.value)?.title || 'New conversation');

async function loadChats(page = 1) {
    const token = ++listGeneration;
    const { data } = await api.listChats(org, { q: query.value, page });
    if (disposed || token !== listGeneration) return;
    chats.value = data.data; chatPage.value = data.current_page; chatLast.value = data.last_page;
}
async function openChat(id) {
    if (busy.value) return;
    const token = ++chatGeneration;
    loadingChat.value = true; error.value = '';
    try {
        const { data } = await api.chat(org, id);
        if (!disposed && token === chatGeneration) {
            active.value = id; turns.value = data.turns;
        }
    } catch (e) { if (!disposed) error.value = apiError(e); }
    finally { if (!disposed && token === chatGeneration) loadingChat.value = false; }
}
async function newChat() {
    if (busy.value || loadingChat.value) return;

    const token = ++chatGeneration;

    loadingChat.value = true;
    error.value = '';

    try {
        const { data } = await api.createChat(org);

        if (disposed || token !== chatGeneration) return;

        active.value = data.id;
        turns.value = [];
        query.value = '';
        draft.value = '';

        await loadChats();

    } catch (e) {
        if (!disposed && token === chatGeneration) {
            error.value = apiError(e);
        }
    } finally {
        if (!disposed && token === chatGeneration) {
            loadingChat.value = false;
        }
    }
}
async function rename() {
    if (!active.value || busy.value || loadingChat.value) return;
    const title = window.prompt('Conversation title', selectedTitle.value)?.trim();
    if (!title) return;
    try { await api.rename(org, active.value, title); await loadChats(chatPage.value); }
    catch (e) { error.value = apiError(e); }
}
async function remove() {
    if (!active.value || busy.value || !window.confirm('Delete this conversation?')) return;
    try { await api.deleteChat(org, active.value); active.value = null; turns.value = []; await loadChats(); }
    catch (e) { error.value = apiError(e); }
}
async function loadChoices(page = 1) {
    const { data } = await api.documents(org, { q: docQuery.value,
        status: 'ready', ai_status: 'ready', per_page: 50, page });
    if (!disposed) { choices.value = data.data; docPage.value = data.current_page; docLast.value = data.last_page; }
}
function toggleDocument(id) {
    if (busy.value) return;
    collection.value = null;
    if (selected.value.includes(id)) selected.value = selected.value.filter(x => x !== id);
    else if (selected.value.length < 5) selected.value = [...selected.value, id];
    else error.value = 'Select at most 5 documents.';
}
async function send(retry = null) {
    if (busy.value || loadingChat.value || !active.value) return;

    if (!retry && !canSend.value) {
        if (scopeError.value) {
            error.value = scopeError.value;
        }

        return;
    }

    const question = retry?.question || draft.value.trim() || 'Suggest questions about the selected sources.';
    const selectedMode = retry?.mode || mode.value;
    const ids = retry ? retry.scope : [...selected.value];
    const payload = { question, mode: selectedMode,
        request_id: crypto.randomUUID(), document_ids: ids,
        collection_id: retry ? null : collection.value,
        follow_up: retry ? false : followUp.value };
    busy.value = true; error.value = ''; status.value = 'Starting...';
    controller = new AbortController();
    try {
        const turn = await api.send(org, active.value, payload, controller.signal,
            message => { if (!disposed) status.value = message; });
        if (disposed) return;
        turns.value.push(turn); if (!retry) draft.value = '';
        await loadChats(chatPage.value);
    } catch (e) {
        if (!disposed) error.value = e.name === 'AbortError'
            ? 'Stopped. Reopen the chat to check whether it completed.' : apiError(e);
    } finally { if (!disposed) { busy.value = false; status.value = ''; } }
}
async function rate(turn, rating) {
    if (busy.value) return;
    try { const { data } = await api.feedback(org, active.value, turn.id,
        turn.feedback === rating ? null : rating);
        turns.value = turns.value.map(t => t.id === data.id ? data : t); }
    catch (e) { error.value = apiError(e); }
}
async function exportChat() {
    if (!active.value || busy.value) return;
    try {
        const { data } = await api.chat(org, active.value);
        const url = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)],
            { type: 'application/json' }));
        const a = document.createElement('a'); a.href = url;
        a.download = `documind-chat-${active.value}.json`; a.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (e) { error.value = apiError(e); }
}
async function loadRuns() {
    const { data } = await api.summaries(org); if (!disposed) runs.value = data;
}
async function summarize() {
    if (!summaryDoc.value || summaryBusy.value) return;
    summaryBusy.value = true; error.value = '';
    try { await api.summarize(org, { document_id: summaryDoc.value, style: summaryStyle.value });
        await loadRuns(); }
    catch (e) { if (!disposed) error.value = apiError(e); }
    finally { summaryBusy.value = false; }
}
async function refresh() {
    try { await Promise.all([loadChats(), loadChoices(), loadRuns()]);
        const { data } = await api.collections(org); if (!disposed) collections.value = data;
        if (chats.value.length) await openChat(chats.value[0].id);
    } catch (e) { if (!disposed) error.value = apiError(e); }
}
function suggestedQuestions(turn) {
    if (turn.mode !== 'suggest') return [];
    return turn.answer.split(/\r?\n/).map(line => line
        .replace(/\[\d+\]/g, '').replace(/^\s*(?:[-*]|\d+[.)])\s*/, '').trim())
        .filter(line => line.endsWith('?')).slice(0, 3);
}
function useSuggestion(question, turn) {
    if (busy.value) return;
    mode.value = 'ask'; draft.value = question;
    selected.value = [...turn.scope]; collection.value = null; followUp.value = false;
}
function stop() { controller?.abort(); }
function guard(promise) { promise.catch(e => { if (!disposed) error.value = apiError(e); }); }
onMounted(() => { refresh(); interval = setInterval(() => {
    if (pending.value) guard(loadRuns());
}, 4000); });
onBeforeUnmount(() => { disposed = true; controller?.abort(); clearInterval(interval); });
</script>

<template>
    <section class="workspace-content dm-adv-page dm-ai-conversations-page">
        <header class="dm-adv-heading">

            <div>
                <small>DOCUMENT INTELLIGENCE</small>

                <h1>AI Conversations</h1>

                <p>
                    Ask questions, compare documents and
                    generate summaries with cited sources.
                </p>
            </div>

            <div class="dm-ai-mode-tabs">

                <button
                    type="button"
                    :class="{ selected: tab === 'chat' }"
                    :aria-pressed="tab === 'chat'"
                    @click="tab = 'chat'"
                >
                    Chats
                </button>

                <button
                    type="button"
                    :class="{ selected: tab === 'summary' }"
                    :aria-pressed="tab === 'summary'"
                    @click="tab = 'summary'"
                >
                    Summaries
                </button>

            </div>

        </header>
        <p v-if="error" class="dm-adv-error" role="alert">{{ error }}</p>
        <div class="dm-adv-panel dm-adv-scope">
            <h3>Source selection</h3>
            <div class="dm-adv-toolbar"><input v-model="docQuery" placeholder="Find AI Ready documents" @keyup.enter="guard(loadChoices())">
                <button @click="guard(loadChoices())">Search</button>
                <button :disabled="docPage <= 1" @click="guard(loadChoices(docPage - 1))">Previous</button>
                <span>{{ docPage }}/{{ docLast }}</span>
                <button :disabled="docPage >= docLast" @click="guard(loadChoices(docPage + 1))">Next</button></div>
            <template v-if="tab === 'chat'">
                <label>Collection <select v-model="collection" :disabled="busy" @change="selected = []">
                    <option :value="null">No collection filter</option><option v-for="c in collections" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select></label>
                <div class="dm-adv-choice-grid"><label v-for="doc in choices" :key="doc.id">
                    <input
                        type="checkbox"
                        :checked="selected.includes(doc.id)"
                        :disabled="
                            busy ||
                            (
                                selected.length >= 5 &&
                                !selected.includes(doc.id)
                            )
                        "
                        @change="toggleDocument(doc.id)"
                    > {{ doc.title }}
                </label></div>
                <div class="dm-adv-toolbar"><small class="dm-ai-scope-description">
                        {{
                            collection
                                ? 'Searching within the selected collection'
                                : selected.length
                                    ? `${selected.length} of 5 documents selected`
                                    : 'No selection — entire workspace for Ask mode'
                        }}
                    </small>
                    <button :disabled="busy" @click="selected = []; collection = null">Clear scope</button></div>
            </template>
            <template v-else><label>Document for summary <select v-model="summaryDoc"><option :value="null">Choose document</option>
                <option v-for="doc in choices" :key="doc.id" :value="doc.id">{{ doc.title }}</option></select></label></template>
        </div>
        <div v-if="tab === 'chat'" class="dm-adv-chat-layout">
            <aside class="dm-adv-panel dm-adv-chat-sidebar">
                <div class="dm-ai-sidebar-heading">
                    <h3>Conversations</h3>
                    <small>Your private AI chats</small>
                </div>
                <button class="primary-button" :disabled="busy || loadingChat" @click="newChat">+ New chat</button>
                <input v-model="query" placeholder="Search conversations" @keyup.enter="guard(loadChats())">
                <button @click="guard(loadChats())">Search</button>
                <button v-for="chat in chats" :key="chat.id" class="dm-ai-chat-item"
                    :class="{ selected: active === chat.id }"
                    :disabled="busy" @click="openChat(chat.id)">
                    <span class="dm-ai-chat-item-icon" aria-hidden="true">
                        <svg
                            width="17"
                            height="17"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path d="M20 11a8 8 0 0 1-8 8H4l2-4a8 8 0 1 1 14-4Z"/>
                        </svg>
                    </span>

                    <span class="dm-ai-chat-item-title">
                        {{ chat.title }}
                    </span>
                </button>
                <div class="dm-adv-toolbar"><button :disabled="chatPage <= 1" @click="guard(loadChats(chatPage - 1))">&lt;</button>
                    {{ chatPage }}/{{ chatLast }}<button :disabled="chatPage >= chatLast" @click="guard(loadChats(chatPage + 1))">&gt;</button></div>
            </aside>
            <main class="dm-adv-panel dm-adv-chat">
                <div class="dm-adv-toolbar"><strong>{{ selectedTitle }}</strong>
                    <button :disabled="!active || busy" @click="rename">Rename</button>
                    <button :disabled="!active || busy" @click="exportChat">Export JSON</button>
                    <button class="dm-adv-danger" :disabled="!active || busy" @click="remove">Delete</button></div>
                <div class="dm-adv-thread" aria-live="polite">
                    <p v-if="!active">Create a conversation to begin.</p>
                    <article v-for="turn in turns" :key="turn.id">
                        <div class="dm-adv-user-message">{{ turn.question }}</div>
                        <div class="dm-ai-message-identity">

                            <img class="dm-ai-answer-logo dm-ai-answer-logo-img" :src="'/images/documind-logo-256.png'" alt="" width="36" height="36" />

                            <div>
                                <strong>DocuMind AI</strong>

                                <small>
                                    {{ turn.mode }} · {{ turn.model }}
                                </small>
                            </div>

                        </div>
                        <DocumentComparison
    v-if="turn.mode === 'compare'"
    :turn="turn"
    @source="viewer = $event"
/>

<CitedAnswer
    v-else
    :answer="turn.answer"
    :sources="turn.sources"
    @source="viewer = $event"
/>
                        <div v-if="suggestedQuestions(turn).length" class="dm-adv-sources">
                            <button v-for="question in suggestedQuestions(turn)" :key="question"
                                :disabled="busy" @click="useSuggestion(question, turn)">{{ question }}</button>
                        </div>
                        <div class="dm-adv-toolbar">
                            <button :disabled="busy" :class="{ selected: turn.feedback === 'up' }" @click="rate(turn, 'up')">Helpful</button>
                            <button :disabled="busy" :class="{ selected: turn.feedback === 'down' }" @click="rate(turn, 'down')">Not helpful</button>
                            <button :disabled="busy" @click="send(turn)">Regenerate</button>
                        </div>
                    </article>
                    <p v-if="busy" role="status">{{ status }} (validated answer will appear when ready)</p>
                </div>
                <form
                    class="dm-adv-composer"
                    @submit.prevent="send()"
                >

                    <div class="dm-ai-composer-top">

                        <label class="dm-ai-mode-control">

                            <span>Mode</span>

                            <select
                                v-model="mode"
                                :disabled="busy"
                                aria-label="Conversation mode"
                            >
                                <option value="ask">
                                    Ask
                                </option>

                                <option value="compare">
                                    Compare documents
                                </option>

                                <option value="suggest">
                                    Suggest questions
                                </option>
                            </select>

                        </label>

                        <label class="dm-ai-follow-up">
                            <input
                                v-model="followUp"
                                type="checkbox"
                                :disabled="busy || mode !== 'ask'"
                            />

                            Follow-up context
                        </label>

                    </div>

                    <textarea
                        v-model="draft"
                        maxlength="1000"
                        :disabled="busy || !active"
                        rows="3"
                        aria-label="Conversation question"
                        :placeholder="
                            mode === 'compare'
                                ? 'What would you like to compare?'
                                : mode === 'suggest'
                                    ? 'Optional instructions for suggested questions...'
                                    : 'Ask a question about your documents...'
                        "
                    ></textarea>

                    <p
                        v-if="scopeError && !busy"
                        class="dm-scope-validation"
                        role="status"
                    >
                        {{ scopeError }}
                    </p>

                    <p
                        v-if="error"
                        class="dm-adv-error"
                    >
                        {{ error }}
                    </p>

                    <div class="dm-ai-composer-bottom">

                        <small>
                            {{ draft.length }}/1000
                        </small>

                        <small class="dm-ai-composer-note">
                            Verify important answers with the original sources.
                        </small>

                        <button
                            v-if="busy"
                            type="button"
                            class="dm-ai-stop"
                            @click="stop"
                        >
                            <span
                                class="dm-ai-stop-icon"
                                aria-hidden="true"
                            ></span>

                            Stop
                        </button>

                        <button
                            v-else
                            type="submit"
                            class="primary-button dm-ai-send"
                            :disabled="!canSend"
                        >
                            Send

                            <svg
                                width="17"
                                height="17"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <path d="M12 19V5M5 12l7-7 7 7"/>
                            </svg>

                        </button>

                    </div>

                </form>
            </main>
        </div>
        <div v-else class="dm-adv-panel">
            <h2>Summarize document</h2><p>
    Generate cited document summaries with consolidated
    key points and access to the original sections.
    Very long documents cannot be summarized yet; they remain fully
    searchable and comparable.
</p>
            <form class="dm-adv-toolbar" @submit.prevent="summarize"><select v-model="summaryStyle">
                <option value="quick">Quick summary</option><option value="detailed">Detailed summary</option>
                <option value="key-findings">Key findings</option><option value="executive">Executive summary</option>
                <option value="action-items">Action items</option></select>
                <button class="primary-button" :disabled="summaryBusy || !summaryDoc">Generate summary</button>
                <button type="button" @click="guard(loadRuns())">Refresh</button></form>

<article
    v-for="run in runs"
    :key="run.id"
    class="dm-adv-run dm-summary-run"
>

    <div class="dm-summary-header">

        <div>

            <small class="dm-summary-eyebrow">
                DOCUMENT SUMMARY
            </small>

            <h3>{{ run.document_title }}</h3>

            <p class="dm-summary-meta">
                {{ run.style }} · {{ run.model }}
            </p>

        </div>

        <span
            class="dm-summary-status"
            :class="'status-' + run.status"
        >
            {{ run.status }}
        </span>

    </div>

    <div class="dm-summary-progress">

        <progress
            :value="run.cursor"
            :max="run.total_chunks || 1"
        ></progress>

        <small>
            {{ run.cursor }} /
            {{ run.total_chunks }} chunks processed
        </small>

    </div>

    <p
        v-if="run.error"
        class="dm-adv-error"
        role="alert"
    >
        {{ run.error }}
    </p>

    <template
        v-if="run.status === 'ready' && run.consolidated"
    >

        <div class="dm-summary-stat-grid">

            <div>

                <small>Key points</small>

                <strong>
                    {{ run.consolidated.points_count }}
                </strong>

            </div>

            <div>

                <small>Sources</small>

                <strong>
                    {{ run.consolidated.sources.length }}
                </strong>

            </div>

            <div>

                <small>Duplicates removed</small>

                <strong>
                    {{ run.consolidated.duplicates_removed }}
                </strong>

            </div>

        </div>

        <div class="dm-summary-result">

            <h3>Consolidated summary</h3>

            <p class="dm-summary-meta">
                Cited points extracted from the generated
                document sections.
            </p>

            <CitedAnswer
                v-if="run.consolidated.answer"
                :answer="run.consolidated.answer"
                :sources="run.consolidated.sources"
                @source="viewer = $event"
            />

            <p
                v-else
                class="dm-summary-notice"
            >
                No cited points could be consolidated.
                Review the original sections below.
            </p>

            <p
                v-if="run.consolidated.sections_skipped > 0"
                class="dm-summary-notice"
            >
                {{ run.consolidated.sections_skipped }}
                section(s) did not provide usable cited points.
            </p>

        </div>

    </template>

    <details class="dm-summary-original">

        <summary>
            Original sections
            ({{ run.sections.length }})
        </summary>

        <p class="dm-summary-meta">
            Review the original generated answers and
            their individual sources.
        </p>

        <details
            v-for="(section, index) in run.sections"
            :key="index"
            class="dm-summary-section"
        >

            <summary>
                Section {{ index + 1 }}
            </summary>

            <CitedAnswer
                :answer="section.answer"
                :sources="section.sources"
                @source="viewer = $event"
            />

        </details>

    </details>

</article>

        </div>
        <CitationViewer v-if="viewer"
            :key="`${viewer.document_id}-${viewer.page_number}-${viewer.source_number}`"
            :organization-id="org" :source="viewer" @close="viewer = null" />
    </section>
</template>
