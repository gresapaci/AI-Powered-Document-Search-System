<script setup>
import { ref } from 'vue';
const props = defineProps({
    document: { type: Object, required: true },
    collections: { type: Array, default: () => [] },
    loading: Boolean,
    error: { type: String, default: '' },
});
const emit = defineEmits(['close', 'submit']);
const collectionId = ref(props.document.collection_id || null);
const tags = ref([...(props.document.tags || [])]);
const newTag = ref('');
const tagError = ref('');
function addTag() {
    const value = newTag.value.trim();
    tagError.value = '';
    if (!value) return;
    if (value.length > 40) { tagError.value = 'Maximum 40 characters per tag.'; return; }
    if (tags.value.length >= 20) {
        tagError.value = 'Maximum 20 tags per document.'; return;
    }
    if (tags.value.some(tag => tag.toLowerCase() === value.toLowerCase())) {
        tagError.value = 'Tag already exists.'; return;
    }
    tags.value.push(value);
    newTag.value = '';
}
function removeTag(index) { tags.value.splice(index, 1); }
function close() { if (!props.loading) emit('close'); }
function submit() {
    if (props.loading) return;
    if (newTag.value.trim()) { addTag(); if (tagError.value) return; }
    emit('submit', { collection_id: collectionId.value, tags: tags.value });
}
</script>
<template>
    <Teleport to="body">
        <div class="dm-management-overlay" @click.self="close" @keydown.esc="close">
            <section class="dm-management-modal" role="dialog" aria-modal="true"
                aria-label="Organize document">
                <h2>Organize document</h2>
                <p class="dm-secondary">{{ document.title }}</p>
                <div class="dm-management-field">
                    <label for="organize-collection">Collection</label>
                    <select id="organize-collection" v-model="collectionId" :disabled="loading">
                        <option :value="null">Uncategorized</option>
                        <option v-for="collection in collections" :key="collection.id"
                            :value="collection.id">{{ collection.name }}</option>
                    </select>
                </div>
                <div class="dm-management-field">
                    <label for="new-document-tag">Tags</label>
                    <div class="dm-tag-input">
                        <input id="new-document-tag" v-model="newTag"
                            placeholder="Add a tag..." maxlength="40" :disabled="loading"
                            @keydown.enter.prevent="addTag" />
                        <button type="button" class="secondary-button" :disabled="loading"
                            @click="addTag">Add</button>
                    </div>
                    <small v-if="tagError" class="dm-management-error">{{ tagError }}</small>
                </div>
                <div class="dm-tags">
                    <span v-for="(tag, index) in tags" :key="tag" class="dm-tag">
                        {{ tag }}
                        <button type="button" :aria-label="'Remove tag ' + tag"
                            :disabled="loading" @click="removeTag(index)">×</button>
                    </span>
                </div>
                <p v-if="error" class="dm-management-error" role="alert">{{ error }}</p>
                <div class="dm-management-footer">
                    <button type="button" class="secondary-button" :disabled="loading"
                        @click="close">Cancel</button>
                    <button type="button" class="primary-button" :disabled="loading"
                        @click="submit">{{ loading ? 'Saving...' : 'Save changes' }}</button>
                </div>
            </section>
        </div>
    </Teleport>
</template>
