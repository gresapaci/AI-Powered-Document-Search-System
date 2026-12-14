<script setup>
import { computed, onMounted, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import { getDocument, GlobalWorkerOptions, Util } from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';
import { documentService } from '../../services/documentService';

GlobalWorkerOptions.workerSrc = workerUrl;
const props = defineProps({ organizationId: { type: Number, required: true },
    source: { type: Object, required: true } });
const emit = defineEmits(['close']);
const host = ref(null);
const closeButton = ref(null);
const pdf = shallowRef(null);
const page = ref(Math.max(1, Number(props.source.page_number) || 1));
const scale = ref(1.15);
const busy = ref(true);
const error = ref('');
const matchStatus = ref('');
let loadingTask, renderTask, generation = 0, disposed = false;
const preview = computed(() => documentService.previewUrl(
    props.organizationId, props.source.document_id));
const download = computed(() => documentService.downloadUrl(
    props.organizationId, props.source.document_id));
const normalize = text => String(text || '').normalize('NFKC')
    .toLocaleLowerCase().replace(/\s+/g, ' ').trim();

function highlight(ctx, items, viewport, ratio) {
    const words = normalize(props.source.content).split(' ').filter(Boolean);
    if (!words.length || page.value !== Number(props.source.page_number)) return false;
    const needle = words.slice(0, Math.min(12, words.length)).join(' ');
    if (needle.length < 12) return false;
    let text = '';
    const spans = [];
    for (const item of items) {
        if (!('str' in item) || !normalize(item.str)) continue;
        if (text) text += ' ';
        const start = text.length;
        text += normalize(item.str);
        spans.push({ item, start, end: text.length });
    }
    const start = text.indexOf(needle);
    // A repeated or unmatched passage must not produce a fake highlight.
    if (start < 0 || text.indexOf(needle, start + 1) >= 0) return false;
    const end = start + needle.length;
    let painted = false;
    ctx.save();
    ctx.scale(ratio, ratio);
    ctx.fillStyle = 'rgba(250, 204, 21, 0.36)';
    for (const span of spans) {
        if (span.start >= end || span.end <= start) continue;
        const item = span.item;
        const tx = Util.transform(viewport.transform, item.transform);
        // Only horizontal text; rotated text remains unhighlighted.
        if (Math.abs(tx[1]) > 0.1 || Math.abs(tx[2]) > 0.1) continue;
        const height = Math.max(4, Math.hypot(tx[2], tx[3]));
        const width = Math.max(1, item.width * viewport.scale);
        ctx.fillRect(tx[4], tx[5] - height, width, height * 1.2);
        painted = true;
    }
    ctx.restore();
    return painted;
}

async function renderPage() {
    if (!pdf.value || disposed) return;
    const token = ++generation;
    renderTask?.cancel();
    busy.value = true; error.value = ''; matchStatus.value = '';
    try {
        const p = await pdf.value.getPage(page.value);
        if (disposed || token !== generation) return;
        const viewport = p.getViewport({ scale: scale.value });
        const ratio = Math.min(window.devicePixelRatio || 1, 2);
        if (viewport.width * viewport.height * ratio * ratio > 18000000)
            throw new Error('Page too large at this zoom.');
        // Detached canvas prevents concurrent rendering onto the same canvas.
        const canvas = document.createElement('canvas');
        canvas.width = Math.ceil(viewport.width * ratio);
        canvas.height = Math.ceil(viewport.height * ratio);
        canvas.style.width = `${viewport.width}px`;
        canvas.style.height = `${viewport.height}px`;
        const ctx = canvas.getContext('2d');
        renderTask = p.render({ canvas, canvasContext: ctx, viewport,
            transform: [ratio, 0, 0, ratio, 0, 0] });
        await renderTask.promise;
        const text = await p.getTextContent();
        if (disposed || token !== generation) return;
        const marked = highlight(ctx, text.items, viewport, ratio);
        host.value?.replaceChildren(canvas);
        matchStatus.value = marked ? 'Matching text runs highlighted.'
            : 'Page opened. Exact passage highlight is unavailable.';
    } catch (e) {
        if (!disposed && token === generation && e.name !== 'RenderingCancelledException')
            error.value = 'Unable to render this page.';
    } finally { if (!disposed && token === generation) busy.value = false; }
}
function changePage(delta) {
    if (!pdf.value) return;
    page.value = Math.max(1, Math.min(pdf.value.numPages, page.value + delta));
}
function zoom(delta) { scale.value = Math.max(.6, Math.min(2, scale.value + delta)); }
function keydown(e) { if (e.key === 'Escape') emit('close'); }
onMounted(async () => {
    closeButton.value?.focus();
    window.addEventListener('keydown', keydown);
    try {
        loadingTask = getDocument({ url: preview.value, isEvalSupported: false,
            enableXfa: false });
        const loaded = await loadingTask.promise;
        if (disposed) { await loaded.destroy(); return; }
        pdf.value = loaded;
        page.value = Math.min(page.value, loaded.numPages);
        await renderPage();
    } catch { if (!disposed) { error.value = 'PDF unavailable or access denied.'; busy.value = false; } }
});
watch([page, scale], renderPage);
onBeforeUnmount(() => {
    disposed = true; generation++; renderTask?.cancel();
    loadingTask?.destroy().catch(() => {});
    window.removeEventListener('keydown', keydown);
});
</script>

<template>
    <Teleport to="body">
        <div class="dm-adv-overlay" @click.self="emit('close')">
            <section
                class="dm-adv-viewer dm-pdf-polished"
                role="dialog"
                aria-modal="true"
                aria-label="PDF document viewer"
            >
                <header class="dm-adv-viewer-header">

                    <div class="dm-pdf-polished-identity">

                        <div class="dm-pdf-polished-icon">
                            PDF
                        </div>

                        <div class="dm-pdf-polished-title">

                            <strong>{{ source.title }}</strong>

                            <small>
                                {{ source.content
                                    ? 'Citation reference'
                                    : 'Document preview' }}
                            </small>

                        </div>

                    </div>

                    <div class="dm-pdf-polished-actions">

                        <a
                            :href="preview + '#page=' + page"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Open PDF ↗
                        </a>

                        <a :href="download">
                            Download
                        </a>

                        <button
                            ref="closeButton"
                            type="button"
                            aria-label="Close PDF viewer"
                            @click="emit('close')"
                        >
                            ×
                        </button>

                    </div>

                </header>
                <div class="dm-adv-toolbar dm-pdf-polished-toolbar">

                    <div class="dm-pdf-control-group">

                        <button
                            type="button"
                            aria-label="Previous page"
                            :disabled="busy || page <= 1"
                            @click="changePage(-1)"
                        >
                            ‹
                        </button>

                        <span class="dm-pdf-control-value">
                            {{ page }} / {{ pdf?.numPages || '--' }}
                        </span>

                        <button
                            type="button"
                            aria-label="Next page"
                            :disabled="busy || !pdf || page >= pdf.numPages"
                            @click="changePage(1)"
                        >
                            ›
                        </button>

                    </div>

                    <div class="dm-pdf-toolbar-divider"></div>

                    <div class="dm-pdf-control-group">

                        <button
                            type="button"
                            aria-label="Zoom out"
                            :disabled="busy || !pdf || scale <= .6"
                            @click="zoom(-.15)"
                        >
                            −
                        </button>

                        <span class="dm-pdf-control-value">
                            {{ Math.round(scale * 100) }}%
                        </span>

                        <button
                            type="button"
                            aria-label="Zoom in"
                            :disabled="busy || !pdf || scale >= 2"
                            @click="zoom(.15)"
                        >
                            +
                        </button>

                    </div>

                </div>
                <div class="dm-adv-pdf-scroll">
                    <p v-if="error" role="alert">{{ error }}</p>
                    <p v-else-if="busy" role="status">Loading PDF...</p>
                    <div ref="host" class="dm-adv-pdf-canvas"></div>
                </div>
                <footer
                    v-if="source.content"
                    class="dm-adv-viewer-footer dm-pdf-polished-footer"
                >
                    <small role="status">
                        {{ matchStatus }}
                    </small>

                    <details>
                        <summary>Original retrieved passage</summary>

                        <p>{{ source.content }}</p>
                    </details>
                </footer>
            </section>
        </div>
    </Teleport>
</template>
