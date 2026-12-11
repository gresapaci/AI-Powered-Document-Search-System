<script setup>
import AiSearch from './AiSearch.vue';
import Analytics from './Analytics.vue';
import SearchHistory from './SearchHistory.vue';
import Documents from './Documents.vue';
import { computed, onMounted, ref, watch } from 'vue';
import api from '../services/api';
import { organizationService } from '../services/organizationService';

const activePage = ref('overview');
const historyQuestion = ref('');

function askAgainFromHistory(question) {

    historyQuestion.value = question;

    activePage.value = 'ai-search';
}

const user = ref(null);
const organizations = ref([]);
const selectedId = ref(null);
const organizationName = ref('');
const showModal = ref(false);
const loading = ref(false);
const error = ref('');

const currentOrganization = computed(() =>
    organizations.value.find(
        org => org.id === selectedId.value
    )
);

const loadOrganizations = async () => {
    const response = await organizationService.getAll();

    organizations.value = response.data;

    const savedId = Number(
        localStorage.getItem(`workspace_${user.value.id}`)
    );

    if (!organizations.value.some(
        org => org.id === selectedId.value
    )) {
        selectedId.value = organizations.value.some(
            org => org.id === savedId
        )
            ? savedId
            : organizations.value[0]?.id ?? null;
    }
};

watch(selectedId, (id) => {
    if (!user.value) return;

    if (id !== null) {
        localStorage.setItem(
            `workspace_${user.value.id}`,
            String(id)
        );
    }
});

onMounted(async () => {
    try {
        const response = await api.get('/auth/user');
        user.value = response.data;

        await loadOrganizations();

    } catch (err) {
        if (err.response?.status === 401) {
            window.location.href = '/login';
        } else {
            error.value = 'Unable to load workspace.';
        }
    }
});

const createOrganization = async () => {
    loading.value = true;
    error.value = '';

    try {
        const response = await organizationService.create({
            name: organizationName.value
        });

        showModal.value = false;
        organizationName.value = '';

        await loadOrganizations();

        selectedId.value = response.data.id;

    } catch (err) {
        error.value = err.response?.data?.message
            || 'Unable to create workspace.';
    } finally {
        loading.value = false;
    }
};

const logout = async () => {
    try {
        await api.post('/logout');
        window.location.href = '/login';
    } catch {
        error.value = 'Unable to sign out.';
    }
};
</script>

<template>
    <div class="workspace-layout">

        <aside class="workspace-sidebar">

            <div class="workspace-brand">
                <div class="brand-icon">D</div>
                <strong>DocuMind AI</strong>
            </div>

            <div class="workspace-selector">
                <label>Current workspace</label>

                <select v-model="selectedId">
                    <option :value="null" disabled>
                        Select workspace
                    </option>

                    <option
                        v-for="org in organizations"
                        :key="org.id"
                        :value="org.id"
                    >
                        {{ org.name }}
                    </option>
                </select>
            </div>

            <span class="sidebar-label">WORKSPACE</span>

            <nav class="workspace-navigation">
                
<button
    :class="{ active: activePage === 'overview' }"
    @click="activePage = 'overview'"
>
    Overview
</button>

<button
    :class="{ active: activePage === 'documents' }"
    :disabled="!currentOrganization"
    @click="activePage = 'documents'"
>
    Documents
</button>

                <button
    :class="{ active: activePage === 'ai-search' }"
    :disabled="!currentOrganization"
    @click="historyQuestion = ''; activePage = 'ai-search'"
>
    AI Search
</button>
                <button
                    type="button"
                    :class="{ active: activePage === 'history' }"
                    :disabled="!currentOrganization"
                    @click="activePage = 'history'"
                >
                    Search History
                </button>
                <button
                    type="button"
                    :class="{ active: activePage === 'analytics' }"
                    :disabled="!currentOrganization"
                    @click="activePage = 'analytics'"
                >
                    Analytics
                </button>
                <button disabled>Members</button>
                <button disabled>Settings</button>
            </nav>

            <div class="sidebar-bottom">
                <strong>{{ user?.name }}</strong>
                <small>{{ user?.email }}</small>
                <button @click="logout">Sign out</button>
            </div>

        </aside>

        <main class="workspace-main">

            <header class="workspace-header">
               <span>
    {{
        activePage === 'overview'
            ? 'Workspace Overview'
            : activePage === 'documents'
                ? 'Documents'
                : activePage === 'history'
                    ? 'Search History'
                    : activePage === 'analytics'
                        ? 'Analytics'
                        : 'AI Search'
    }}
</span>
                <div class="user-avatar">
                    {{ user?.name?.charAt(0) || '?' }}
                </div>
            </header>

            <section v-if="activePage === 'overview'" class="workspace-content">

                <h1>Welcome, {{ user?.name }}</h1>

                <p class="muted">
                    Manage your organization's knowledge
                    in one place.
                </p>

                <p v-if="error && !showModal" class="workspace-error">
                    {{ error }}
                </p>

                <div class="workspace-stats">

                    <div class="stat-card">
                        <span>Organizations</span>
                        <h2>{{ organizations.length }}</h2>
                    </div>

                    <div class="stat-card">
                        <span>Current workspace</span>
                        <h3>
                            {{ currentOrganization?.name || 'None' }}
                        </h3>
                    </div>

                    <div class="stat-card">
                        <span>Your role</span>
                        <h3 class="capitalize">
                            {{ currentOrganization?.pivot?.role || 'None' }}
                        </h3>
                    </div>

                </div>

                <div class="section-heading">

                    <h2>Your Workspaces</h2>

                    <button
                        class="primary-button"
                        @click="error = ''; showModal = true"
                    >
                        + Create workspace
                    </button>

                </div>

                <div class="organization-grid">

                    <div
                        v-for="org in organizations"
                        :key="org.id"
                        class="organization-card"
                        :class="{ selected: selectedId === org.id }"
                    >

                        <div class="organization-card-top">

                            <div class="organization-icon">
                                {{ org.name.charAt(0).toUpperCase() }}
                            </div>

                            <span class="role-badge">
                                {{ org.pivot.role }}
                            </span>

                        </div>

                        <h3>{{ org.name }}</h3>

                        <p class="muted">Organization workspace</p>

                        <button
                            class="text-button"
                            @click="selectedId = org.id"
                        >
                            {{ selectedId === org.id
                                ? 'Current workspace'
                                : 'Open workspace' }}
                        </button>

                    </div>

                    <button
                        class="new-organization"
                        @click="error = ''; showModal = true"
                    >
                        <span>+</span>
                        Create a new workspace
                    </button>

                </div>

            </section>



<Documents
    v-else-if="
        activePage === 'documents'
        && currentOrganization
    "
    :key="'documents-' + currentOrganization.id"
    :organization-id="currentOrganization.id"
    :role="currentOrganization.pivot.role"
/>

<AiSearch
    v-else-if="
        activePage === 'ai-search'
        && currentOrganization
    "
    :key="'ai-search-' + currentOrganization.id"
    :organization-id="currentOrganization.id"
    :initial-question="historyQuestion"
    @question-loaded="historyQuestion = ''"
/>

<SearchHistory
    v-else-if="activePage === 'history' && selectedId"
    :key="'history-' + selectedId"
    :organization-id="Number(selectedId)"
    @ask-again="askAgainFromHistory"
/>

<Analytics
    v-else-if="activePage === 'analytics' && selectedId"
    :key="'analytics-' + selectedId"
    :organization-id="Number(selectedId)"
/>



        </main>

        <div
            v-if="showModal"
            class="modal-overlay"
            @click.self="showModal = false"
        >

            <div class="workspace-modal">

                <h2>Create workspace</h2>

                <p class="muted">
                    Create an organization to manage your documents.
                </p>

                <form @submit.prevent="createOrganization">

                    <label>Organization name</label>

                    <input
                        v-model.trim="organizationName"
                        placeholder="e.g. Acme Company"
                        maxlength="255"
                        required
                    />

                    <p v-if="error" class="workspace-error">
                        {{ error }}
                    </p>

                    <div class="modal-actions">

                        <button
                            type="button"
                            class="secondary-button"
                            :disabled="loading"
                            @click="showModal = false"
                        >
                            Cancel
                        </button>

                        <button
                            type="submit"
                            class="primary-button"
                            :disabled="loading"
                        >
                            {{ loading
                                ? 'Creating...'
                                : 'Create workspace' }}
                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>
</template>
