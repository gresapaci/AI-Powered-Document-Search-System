<script setup>
defineProps({
    user: { type: Object, default: null },
    organizations: { type: Array, default: () => [] },
    selectedId: { type: Number, default: null },
    activePage: { type: String, required: true },
    hasWorkspace: { type: Boolean, default: false },
});

const emit = defineEmits([
    'update:selectedId',
    'navigate',
    'logout',
]);

const pages = [
    { id: 'overview', label: 'Overview', needsWorkspace: false },
    { id: 'documents', label: 'Documents', needsWorkspace: true },
    { id: 'ai-search', label: 'AI Search', needsWorkspace: true },
    { id: 'history', label: 'Search History', needsWorkspace: true },
    { id: 'analytics', label: 'Analytics', needsWorkspace: true },
];
</script>

<template>
    <aside class="workspace-sidebar">

        <div class="workspace-brand">
            <div class="brand-icon">D</div>
            <strong>DocuMind AI</strong>
        </div>

        <div class="workspace-selector">
            <label>Current workspace</label>

            <select
                :value="selectedId"
                @change="emit('update:selectedId', Number($event.target.value))"
            >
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
                v-for="page in pages"
                :key="page.id"
                type="button"
                :class="{ active: activePage === page.id }"
                :disabled="page.needsWorkspace && !hasWorkspace"
                @click="emit('navigate', page.id)"
            >
                {{ page.label }}
            </button>

            <button disabled>Members</button>
            <button disabled>Settings</button>
        </nav>

        <div class="sidebar-bottom">
            <strong>{{ user?.name }}</strong>
            <small>{{ user?.email }}</small>
            <button @click="emit('logout')">Sign out</button>
        </div>

    </aside>
</template>
