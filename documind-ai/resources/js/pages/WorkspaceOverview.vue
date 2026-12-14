<script setup>
import WorkspaceCard from '../components/workspace/WorkspaceCard.vue';
import WorkspaceStats from '../components/workspace/WorkspaceStats.vue';

defineProps({
    user: { type: Object, default: null },
    organizations: { type: Array, default: () => [] },
    selectedId: { type: Number, default: null },
    currentOrganization: { type: Object, default: null },
    error: { type: String, default: '' },
});

defineEmits(['select', 'create']);
</script>

<template>
    <section class="workspace-content">

        <h1>Welcome, {{ user?.name }}</h1>

        <p class="muted">
            Manage your organization's knowledge
            in one place.
        </p>

        <p v-if="error" class="workspace-error">
            {{ error }}
        </p>

        <WorkspaceStats
            :organization-count="organizations.length"
            :current-organization="currentOrganization"
        />

        <div class="section-heading">

            <h2>Your Workspaces</h2>

            <button
                class="primary-button"
                @click="$emit('create')"
            >
                + Create workspace
            </button>

        </div>

        <div class="organization-grid">

            <WorkspaceCard
                v-for="org in organizations"
                :key="org.id"
                :organization="org"
                :selected="selectedId === org.id"
                @select="$emit('select', $event)"
            />

            <button
                class="new-organization"
                @click="$emit('create')"
            >
                <span>+</span>
                Create a new workspace
            </button>

        </div>

    </section>
</template>
