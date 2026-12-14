<script setup>
import { ref } from 'vue';
import { documentService } from '../../services/documentService';
const props = defineProps({
    organizationId: { type: Number, required: true },
    collections: { type: Array, default: () => [] },
    canEdit: Boolean,
});
const emit = defineEmits(['changed', 'notify']);
const showForm = ref(false);
const editingId = ref(null);
const name = ref('');
const description = ref('');
const loading = ref(false);
const error = ref('');
function reset() {
    name.value = ''; description.value = ''; editingId.value = null;
    error.value = ''; showForm.value = false;
}
function openCreate() { reset(); showForm.value = true; }
function edit(collection) {
    editingId.value = collection.id;
    name.value = collection.name;
    description.value = collection.description || '';
    error.value = ''; showForm.value = true;
}
async function save() {
    if (!props.canEdit || loading.value || !name.value.trim()) return;
    loading.value = true; error.value = '';
    const data = { name: name.value.trim(), description: description.value.trim() || null };
    try {
        if (editingId.value) {
            await documentService.updateCollection(props.organizationId, editingId.value, data);
        } else {
            await documentService.createCollection(props.organizationId, data);
        }
        emit('notify', 'Collection saved successfully.');
        reset(); emit('changed');
    } catch (err) {
        error.value = err.response?.data?.errors?.name?.[0]
            || err.response?.data?.errors?.description?.[0]
            || 'Unable to save collection.';
    } finally { loading.value = false; }
}
async function remove(collection) {
    if (!props.canEdit || loading.value) return;
    if (!window.confirm(`Delete "${collection.name}"? Documents will not be deleted.`)) return;
    loading.value = true; error.value = '';
    try {
        await documentService.removeCollection(props.organizationId, collection.id);
        emit('notify', 'Collection deleted successfully.'); emit('changed');
    } catch { error.value = 'Unable to delete collection.'; }
    finally { loading.value = false; }
}
</script>
<template>
    <section class="dm-collections-panel">
        <div class="dm-collections-heading">
            <div>
                <h3>Collections</h3>
                <p class="dm-secondary">Organize your workspace documents.</p>
            </div>
            <button v-if="canEdit" type="button" class="primary-button"
                :disabled="loading" @click="openCreate">+ New collection</button>
        </div>
        <form v-if="showForm" class="dm-collection-form" @submit.prevent="save">
            <div class="dm-management-field">
                <label>Collection name</label>
                <input v-model="name" placeholder="Collection name" maxlength="100"
                    :disabled="loading" required />
            </div>
            <div class="dm-management-field">
                <label>Description</label>
                <textarea v-model="description" maxlength="1000"
                    placeholder="Optional description" :disabled="loading"></textarea>
            </div>
            <div class="dm-management-footer">
                <button type="button" class="secondary-button" :disabled="loading"
                    @click="reset">Cancel</button>
                <button type="submit" class="primary-button" :disabled="loading">
                    {{ loading ? 'Saving...' : 'Save collection' }}</button>
            </div>
        </form>
        <p v-if="error" class="dm-management-error" role="alert">{{ error }}</p>
        <div class="dm-collections-grid">
            <div v-for="collection in collections" :key="collection.id"
                class="dm-collection-card">
                <span class="dm-folder-icon">▰</span>
                <strong>{{ collection.name }}</strong>
                <small class="dm-secondary">{{ collection.documents_count || 0 }} documents</small>
                <p class="dm-secondary">{{ collection.description || 'Collection' }}</p>
                <div v-if="canEdit" class="dm-collection-actions">
                    <button type="button" :disabled="loading" @click="edit(collection)">Edit</button>
                    <button type="button" class="danger" :disabled="loading"
                        @click="remove(collection)">Delete</button>
                </div>
            </div>
        </div>
        <p v-if="!collections.length && !showForm" class="dm-secondary">
            No collections created yet.
        </p>
    </section>
</template>
