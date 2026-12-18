
<script setup>

import WorkspaceStats from '../components/workspace/WorkspaceStats.vue';
import QuickActions from '../components/workspace/QuickActions.vue';

import {
    computed,
    onMounted,
    onBeforeUnmount,
    ref,
    watch,
    defineAsyncComponent,
} from 'vue';
import DeleteWorkspaceModal from '../components/workspace/DeleteWorkspaceModal.vue';

import ProfileDropdown from '../components/layout/ProfileDropdown.vue';
import NavigationIcon from '../components/layout/NavigationIcon.vue';
import UserAvatar from '../components/common/UserAvatar.vue';

import NotificationBell from '../components/advanced/NotificationBell.vue';

import WorkspaceCard from '../components/workspace/WorkspaceCard.vue';
import WorkspaceModal from '../components/workspace/WorkspaceModal.vue';
import ToastNotification from '../components/common/ToastNotification.vue';
import FeedbackModal from '../components/feedback/FeedbackModal.vue';

import api from '../services/api';
import { organizationService } from '../services/organizationService';

import { useTheme } from '../composables/useTheme';

const Settings = defineAsyncComponent(
    () => import('./Settings.vue')
);

const AiSearch = defineAsyncComponent(
    () => import('./AiSearch.vue')
);

const AiConversations = defineAsyncComponent(
    () => import('./AiConversations.vue')
);

const WorkspaceTools = defineAsyncComponent(
    () => import('./WorkspaceTools.vue')
);

const Analytics = defineAsyncComponent(
    () => import('./Analytics.vue')
);

const SearchHistory = defineAsyncComponent(
    () => import('./SearchHistory.vue')
);

const Documents = defineAsyncComponent(
    () => import('./Documents.vue')
);

const Members = defineAsyncComponent(
    () => import('./Members.vue')
);

const FeedbackAdmin = defineAsyncComponent(
    () => import('./FeedbackAdmin.vue')
);

const { loadThemePreference } = useTheme();

const activePage = ref('overview');
const historyQuestion = ref('');
const autoOpenUpload = ref(false);
const settingsTab = ref('profile');
const toolsTab = ref('preferences');
const workspaceSettingsBusy = ref(false);
const feedbackOpen = ref(false);

const user = ref(null);
const organizations = ref([]);
const selectedId = ref(null);

const showModal = ref(false);
const editingOrganization = ref(null);

const deletingOrganization = ref(null);
const deleteLoading = ref(false);
const deleteError = ref('');

const loading = ref(false);
const initialLoading = ref(true);
const error = ref('');
const modalError = ref('');

const toast = ref({
    message: '',
    type: 'success',
});

const navigation = [
    { id: 'overview', label: 'Overview' },
    { id: 'documents', label: 'Documents' },
    { id: 'ai-search', label: 'AI Search' },
    { id: 'ai-conversations', label: 'AI Conversations' },
    { id: 'history', label: 'Search History' },
    { id: 'analytics', label: 'Analytics' },
    { id: 'members', label: 'Members' },
    { id: 'tools', label: 'Workspace Tools' },
];

// Only the configured platform administrator ever sees this entry; the
// server enforces the same rule on every request.
const navigationItems = computed(() =>
    user.value?.is_platform_admin
        ? [...navigation, { id: 'feedback', label: 'Feedback' }]
        : navigation
);

// Browser tab titles per page.
const documentTitles = {
    overview: 'Dashboard',
    documents: 'Documents',
    'ai-search': 'AI Search',
    'ai-conversations': 'AI Conversations',
    history: 'Search History',
    analytics: 'Analytics',
    members: 'Members',
    tools: 'Workspace Tools',
    settings: 'Settings',
    feedback: 'Feedback',
};

watch(activePage, (page) => {
    document.title = `${documentTitles[page] || 'Dashboard'} | DocuMind AI`;
}, { immediate: true });

const pageTitles = {
    feedback: 'Feedback',
    overview: 'Workspace Overview',
    documents: 'Documents',
    'ai-search': 'AI Search',
    'ai-conversations': 'AI Conversations',
    history: 'Search History',
    analytics: 'Analytics',
    members: 'Team Members',
    settings: 'Settings',
    tools: 'Workspace Tools',
};

const currentOrganization = computed(() =>
    organizations.value.find(
        org => org.id === selectedId.value
    )
);

const canUploadDocuments = computed(() =>
    ['owner', 'admin', 'member'].includes(
        currentOrganization.value?.pivot?.role
    )
);

const pageTitle = computed(() =>
    pageTitles[activePage.value] || 'Workspace Overview'
);

// Persistent dashboard navigation

const validPages = [
    'overview',
    'documents',
    'ai-search',
    'ai-conversations',
    'history',
    'analytics',
    'members',
    'tools',
    'settings',
    'feedback'
];

const validSettingsTabs = [
    'profile',
    'security',
    'appearance',
    'workspace'
];

function getValidToolsTabs() {
    const tabs = ['preferences', 'join'];

    if (currentOrganization.value) {
        tabs.push('notifications', 'analytics', 'library');

        const role = currentOrganization.value.pivot?.role;

        if (['owner', 'admin'].includes(role)) {
            tabs.push('invitations', 'audit');
        }

        if (['owner', 'admin', 'member'].includes(role)) {
            tabs.push('import');
        }
    }

    return tabs;
}

function syncNavigationUrl(replace = false) {
    const url = new URL(window.location.href);

    url.searchParams.set('tab', activePage.value);
    url.searchParams.delete('section');

    if (activePage.value === 'tools') {
        url.searchParams.set('section', toolsTab.value);
    }

    if (activePage.value === 'settings') {
        url.searchParams.set('section', settingsTab.value);
    }

    if (url.href === window.location.href) {
        return;
    }

    const method = replace ? 'replaceState' : 'pushState';

    window.history[method](
        window.history.state,
        '',
        url.href
    );
}

function restoreNavigationFromUrl() {
    const url = new URL(window.location.href);

    let page = url.searchParams.get('tab') || 'overview';
    const section = url.searchParams.get('section');

    if (!validPages.includes(page)) {
        page = 'overview';
    }

    if (page === 'feedback' && !user.value?.is_platform_admin) {
        page = 'overview';
    }

    if (
        !currentOrganization.value &&
        !['overview', 'settings', 'tools', 'feedback'].includes(page)
    ) {
        page = 'overview';
    }

    autoOpenUpload.value = false;
    historyQuestion.value = '';

    if (page === 'tools') {
        toolsTab.value = getValidToolsTabs().includes(section)
            ? section
            : 'preferences';
    }

    if (page === 'settings') {
        settingsTab.value = validSettingsTabs.includes(section)
            ? section
            : 'profile';
    }

    // Preserve invitation navigation.
    if (/^#invite=[A-Za-z0-9]{64}$/.test(url.hash)) {
        toolsTab.value = 'join';
        page = 'tools';
    }

    activePage.value = page;
}

function handleBrowserNavigation() {
    if (workspaceSettingsBusy.value) {
        syncNavigationUrl(true);
        return;
    }

    restoreNavigationFromUrl();
    syncNavigationUrl(true);
}

watch(
    [activePage, settingsTab, toolsTab],
    () => {
        if (!initialLoading.value) {
            syncNavigationUrl();
        }
    }
);

onBeforeUnmount(() => {
    window.removeEventListener(
        'popstate',
        handleBrowserNavigation
    );
});

function notify(message, type = 'success') {
    toast.value = { message, type };
}

const mobileNavOpen = ref(false);

function navigate(page) {

    if (workspaceSettingsBusy.value) {
        return;
    }

    if (
        !['overview', 'settings', 'tools', 'feedback'].includes(page)
        && !currentOrganization.value
    ) {
        return;
    }

    if (page === 'feedback' && !user.value?.is_platform_admin) {
        return;
    }

    if (['settings', 'tools'].includes(page) && !user.value) {
        return;
    }

    autoOpenUpload.value = false;

    if (page === 'ai-search') {
        historyQuestion.value = '';
    }

    activePage.value = page;
    mobileNavOpen.value = false;
}

function openTools(tab = 'preferences') {

    if (workspaceSettingsBusy.value) {
        return;
    }

    toolsTab.value = tab;

    navigate('tools');
}

async function onWorkspaceJoined(id) {
    await loadOrganizations();

    if (organizations.value.some(org => org.id === Number(id))) {
        selectedId.value = Number(id);
    }

    notify('Workspace joined.');
    activePage.value = 'overview';
}

function openSettings(tab = 'profile') {

    if (workspaceSettingsBusy.value) {
        return;
    }

    settingsTab.value = tab;

    navigate('settings');
}

function handleProfileUpdated(updatedUser) {
    user.value = updatedUser;
}

function handleWorkspaceUpdated(updatedOrganization) {

    organizations.value = organizations.value.map(org =>
        org.id === updatedOrganization.id
            ? {
                ...org,
                ...updatedOrganization,
                pivot: org.pivot,
            }
            : org
    );
}

function openUploadFromOverview() {
    if (
        !currentOrganization.value ||
        !canUploadDocuments.value
    ) {
        return;
    }

    autoOpenUpload.value = true;
    activePage.value = 'documents';
}

function askAgainFromHistory(question) {
    historyQuestion.value = question;
    activePage.value = 'ai-search';
}

async function loadOrganizations() {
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

    if (!selectedId.value && !['settings', 'tools', 'feedback'].includes(activePage.value)) {
        activePage.value = 'overview';
    }
}

watch(selectedId, (id) => {
    if (!user.value) return;

    historyQuestion.value = '';
    autoOpenUpload.value = false;

    const key = `workspace_${user.value.id}`;

    if (id !== null) {
        localStorage.setItem(key, String(id));
    } else {
        localStorage.removeItem(key);

        if (!['settings', 'tools', 'feedback'].includes(activePage.value)) {
            activePage.value = 'overview';
        }
    }
});

onMounted(async () => {
    try {
        const response = await api.get('/auth/user');

        user.value = response.data;

        await loadThemePreference();

        await loadOrganizations();

        restoreNavigationFromUrl();

        syncNavigationUrl(true);

        window.addEventListener(
            'popstate',
            handleBrowserNavigation
        );

    } catch (err) {
        if (err.response?.status === 401) {
            window.location.href = '/login';
        } else {
            error.value = 'Unable to load workspaces.';
        }
    } finally {
        initialLoading.value = false;
    }
});

function openWorkspace(id) {
    selectedId.value = id;
    activePage.value = 'overview';
}

function openCreateModal() {
    editingOrganization.value = null;
    modalError.value = '';
    showModal.value = true;
}

function openEditModal(organization) {
    if (!['owner', 'admin'].includes(
        organization.pivot?.role
    )) {
        return;
    }

    editingOrganization.value = organization;
    modalError.value = '';
    showModal.value = true;
}

function closeModal() {
    if (loading.value) return;

    showModal.value = false;
    editingOrganization.value = null;
    modalError.value = '';
}

async function saveOrganization(data) {
    if (loading.value) return;

    loading.value = true;
    modalError.value = '';

    const target = editingOrganization.value;
    let savedId = null;

    try {
        if (target) {
            const response = await organizationService.update(
                target.id,
                data
            );

            organizations.value = organizations.value.map(org =>
                org.id === target.id
                    ? {
                        ...org,
                        ...response.data,
                        pivot: org.pivot,
                    }
                    : org
            );

        } else {
            const response = await organizationService.create(data);

            savedId = response.data.id;

            organizations.value.push({
                ...response.data,
                pivot: { role: 'owner' },
            });

            selectedId.value = savedId;
        }

    } catch (err) {

        const status = err.response?.status;

        if (status === 422) {
            modalError.value =
                err.response.data.errors?.name?.[0]
                || 'Please enter a valid workspace name.';
        } else if (status === 403) {
            modalError.value =
                'You do not have permission to perform this action.';
        } else {
            modalError.value =
                'Unable to save workspace. Please try again.';
        }

        loading.value = false;
        return;
    }

    loading.value = false;
    closeModal();

    notify(
        target
            ? 'Workspace updated successfully.'
            : 'Workspace created successfully.'
    );

    try {
        await loadOrganizations();

        if (
            savedId &&
            organizations.value.some(org => org.id === savedId)
        ) {
            selectedId.value = savedId;
        }
    } catch {
        notify(
            'Workspace saved, but the list could not be refreshed.',
            'error'
        );
    }
}


function openDeleteModal(organization) {

    if (organization.pivot?.role !== 'owner') {
        return;
    }

    deletingOrganization.value = organization;
    deleteError.value = '';
}

function closeDeleteModal() {

    if (deleteLoading.value) return;

    deletingOrganization.value = null;
    deleteError.value = '';
}

async function confirmDeleteWorkspace() {

    if (
        !deletingOrganization.value
        || deleteLoading.value
    ) {
        return;
    }

    const target = deletingOrganization.value;

    deleteLoading.value = true;
    deleteError.value = '';

    try {

        const response = await organizationService.remove(
            target.id
        );

        organizations.value = organizations.value.filter(
            org => org.id !== target.id
        );

        if (selectedId.value === target.id) {

            selectedId.value =
                organizations.value[0]?.id ?? null;

            activePage.value = 'overview';
            historyQuestion.value = '';
        }

        deletingOrganization.value = null;

        if (response.data?.cleanup_pending) {

            notify(
                'Workspace deleted, but file cleanup requires attention.',
                'error'
            );

        } else {

            notify(
                'Workspace deleted successfully.'
            );
        }

    } catch (err) {

        const status = err.response?.status;

        if (status === 409) {

            deleteError.value =
                'Some documents are still being processed. Please try again later.';

        } else if (status === 403) {

            deleteError.value =
                'You do not have permission to delete this workspace.';

        } else if (status === 404) {

            deleteError.value =
                'This workspace no longer exists. Please refresh the page.';

        } else {

            deleteError.value =
                'Unable to delete workspace. Please try again.';
        }

    } finally {

        deleteLoading.value = false;
    }
}


async function logout() {
    try {
        await api.post('/logout');
        window.location.href = '/login';
    } catch {
        notify('Unable to sign out. Please try again.', 'error');
    }
}
</script>

<template>
    <div class="workspace-layout" @keydown.esc="mobileNavOpen = false">

        <div
            v-if="mobileNavOpen"
            class="dm-mobile-nav-overlay"
            aria-hidden="true"
            @click="mobileNavOpen = false"
        ></div>

        <aside
            id="workspace-sidebar"
            class="workspace-sidebar"
            :class="{ 'dm-sidebar-open': mobileNavOpen }"
        >

            <div class="workspace-brand">
                <img class="dm-logo" :src="'/images/documind-logo-256.png'" alt="" width="38" height="38" />

                <div class="dm-brand-identity">
                    <strong>DocuMind AI</strong>
                    <small>Knowledge workspace</small>
                </div>
            </div>

            <div class="workspace-selector">
                <label for="current-workspace">
                    Current workspace
                </label>

                <select
                    id="current-workspace"
                    v-model="selectedId"
                    :disabled="initialLoading || workspaceSettingsBusy"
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

            <nav
                class="workspace-navigation"
                aria-label="Workspace navigation"
            >
                <button
                    v-for="item in navigationItems"
                    :key="item.id"
                    type="button"
                    :class="{ active: activePage === item.id }"
                    :aria-current="activePage === item.id ? 'page' : undefined"
                    :disabled="
                        initialLoading ||
                        workspaceSettingsBusy ||
                        (
                            !['overview', 'tools', 'feedback'].includes(item.id) &&
                            !currentOrganization
                        )
                    "
                    @click="navigate(item.id)"
                >
                    <NavigationIcon :name="item.id" />

                    <span class="dm-navigation-label">
                        {{ item.label }}
                    </span>

                    <span
                        v-if="activePage === item.id"
                        class="dm-navigation-indicator"
                        aria-hidden="true"
                    ></span>
                </button>

                <div class="dm-navigation-divider"></div>

                <button
                    type="button"
                    :class="{ active: activePage === 'settings' }"
                    :aria-current="activePage === 'settings' ? 'page' : undefined"
                    :disabled="initialLoading || workspaceSettingsBusy || !user"
                    @click="openSettings('profile')"
                >
                    <NavigationIcon name="settings" />

                    <span class="dm-navigation-label">
                        Settings
                    </span>

                    <span
                        v-if="activePage === 'settings'"
                        class="dm-navigation-indicator"
                        aria-hidden="true"
                    ></span>
                </button>
            </nav>

            <div v-if="user" class="sidebar-bottom">

                <div class="dm-sidebar-account">
                    <UserAvatar
                        class="dm-sidebar-avatar"
                        :name="user.name"
                        :src="user.profile_photo_url"
                    />

                    <div class="dm-sidebar-identity">
                        <strong>{{ user.name }}</strong>
                        <small>{{ user.email }}</small>
                    </div>
                </div>

                <button
                    type="button"
                    class="dm-sidebar-feedback"
                    @click="feedbackOpen = true"
                >
                    <NavigationIcon name="feedback" />
                    <span>Give Feedback</span>
                </button>

                <button
                    type="button"
                    class="dm-sidebar-logout"
                    @click="logout"
                >
                    <NavigationIcon name="logout" />
                    <span>Sign out</span>
                </button>

            </div>

        </aside>

        <main class="workspace-main">

            <header class="workspace-header">

                <button
                    type="button"
                    class="dm-mobile-menu-button"
                    :aria-label="mobileNavOpen ? 'Close navigation menu' : 'Open navigation menu'"
                    :aria-expanded="mobileNavOpen"
                    aria-controls="workspace-sidebar"
                    @click="mobileNavOpen = !mobileNavOpen"
                >
                    <svg
                        width="20"
                        height="20"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.9"
                        stroke-linecap="round"
                        aria-hidden="true"
                    >
                        <path d="M4 7h16M4 12h16M4 17h16"/>
                    </svg>
                </button>

                <div class="dm-header-breadcrumb">

                    <span class="dm-header-workspace">
                        {{ currentOrganization?.name || 'Workspace' }}
                    </span>

                    <NavigationIcon name="chevron-right" />

                    <span class="dm-header-current-page">
                        {{ pageTitle }}
                    </span>

                </div>

                <div class="dm-adv-header-actions">
                    <NotificationBell
                        v-if="currentOrganization"
                        :key="'bell-' + currentOrganization.id"
                        :organization-id="Number(currentOrganization.id)"
                        @open="openTools('notifications')"
                    />

                    <ProfileDropdown
                        v-if="user"
                        :user="user"
                        @profile="openSettings('profile')"
                        @security="openSettings('security')"
                        @appearance="openSettings('appearance')"
                        @logout="logout"
                    />
                </div>
            </header>

            <section
                v-if="initialLoading"
                class="workspace-content"
            >
                <div class="workspace-loading">
                    Loading workspaces...
                </div>
            </section>

            <section
                v-else-if="activePage === 'overview'"
                class="workspace-content dm-overview-page"
            >

                <div class="dm-overview-welcome">

                    <div class="dm-overview-welcome-content">

                        <span class="dm-overview-eyebrow">
                            YOUR KNOWLEDGE HUB
                        </span>

                        <h1>
                            Welcome back, {{ user?.name?.split(' ')[0] }}!
                        </h1>

                        <p class="dm-overview-welcome-description">
                            Manage your knowledge, explore documents
                            and discover insights.
                        </p>

                        <div
                            v-if="currentOrganization"
                            class="dm-overview-workspace-info"
                        >
                            <svg
                                width="17"
                                height="17"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.7"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <rect x="4" y="3" width="16" height="18" rx="2"/>
                                <path d="M9 21v-4h6v4M8 7h2m4 0h2M8 11h2m4 0h2"/>
                            </svg>

                            <span>
                                {{ currentOrganization.name }}
                            </span>

                            <span class="dm-overview-role">
                                {{ currentOrganization.pivot?.role }}
                            </span>
                        </div>

                    </div>

                    <div
                        class="dm-overview-decoration"
                        aria-hidden="true"
                    >
                        <div></div>
                        <div></div>
                        <div></div>
                    </div>

                </div>

                <p
                    v-if="error"
                    class="workspace-error"
                    role="alert"
                >
                    {{ error }}
                </p>

               
<template v-if="currentOrganization">

    <WorkspaceStats
        :key="currentOrganization.id"
        :organization-id="Number(currentOrganization.id)"
        :organization-name="currentOrganization.name"
    />

    <QuickActions
        :can-upload="canUploadDocuments"
        @upload="openUploadFromOverview"
        @ask-ai="navigate('ai-search')"
        @analytics="navigate('analytics')"
    />

</template>

<div
    v-else
    class="overview-no-workspace"
>
    <h3>Welcome to DocuMind AI</h3>

    <p class="muted">
        Create your first workspace to start
        managing documents and asking AI questions.
    </p>
</div>


                <div class="section-heading">

                    <h2>Your Workspaces</h2>

                    <button
                        type="button"
                        class="primary-button"
                        @click="openCreateModal"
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
    @open="openWorkspace"
    @edit="openEditModal"
    @delete="openDeleteModal"
/>

                    <button
                        type="button"
                        class="new-organization"
                        @click="openCreateModal"
                    >
                        <span>+</span>
                        Create a new workspace
                    </button>

                </div>

            </section>

           
<Documents
    v-else-if="
        activePage === 'documents' &&
        currentOrganization
    "
    :key="'documents-' + currentOrganization.id"
    :organization-id="currentOrganization.id"
    :role="currentOrganization.pivot.role"
    :auto-open-upload="autoOpenUpload"
/>


            <AiSearch
                v-else-if="
                    activePage === 'ai-search' &&
                    currentOrganization
                "
                :key="'ai-search-' + currentOrganization.id"
                :organization-id="currentOrganization.id"
                :initial-question="historyQuestion"
                @question-loaded="historyQuestion = ''"
            />

            <AiConversations
                v-else-if="
                    activePage === 'ai-conversations' &&
                    currentOrganization
                "
                :key="'ai-conversations-' + currentOrganization.id"
                :organization-id="Number(currentOrganization.id)"
            />

           <WorkspaceTools
    v-else-if="activePage === 'tools' && user"
    :key="'tools-' + (currentOrganization?.id ?? 'none') + '-' + toolsTab"
    :organization-id="currentOrganization ? Number(currentOrganization.id) : null"
    :role="currentOrganization?.pivot?.role || ''"
    :initial-tab="toolsTab"
    @tab-change="toolsTab = $event"
    @joined="onWorkspaceJoined"
    @documents="navigate('documents')"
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

            <Members
    v-else-if="
        activePage === 'members' &&
        currentOrganization &&
        user
    "
    :key="'members-' + currentOrganization.id"
    :organization-id="Number(currentOrganization.id)"
    :organization-name="currentOrganization.name"
    :current-role="currentOrganization.pivot.role"
    :current-user-id="Number(user.id)"
/>

            <FeedbackAdmin
                v-else-if="activePage === 'feedback' && user?.is_platform_admin"
            />

           <Settings
    v-else-if="activePage === 'settings' && user"
    :key="'settings-' + user.id + '-' + settingsTab"
    :user="user"
    :initial-tab="settingsTab"
    :organization="currentOrganization || null"
    @profile-updated="handleProfileUpdated"
    @workspace-updated="handleWorkspaceUpdated"
    @delete-workspace="openDeleteModal"
    @manage-members="navigate('members')"
    @workspace-busy="workspaceSettingsBusy = $event"
/>

        </main>

        <FeedbackModal
            :open="feedbackOpen"
            :default-name="user?.name || ''"
            :default-email="user?.email || ''"
            @close="feedbackOpen = false"
        />

        <WorkspaceModal
            v-if="showModal"
            :organization="editingOrganization"
            :loading="loading"
            :error="modalError"
            @close="closeModal"
            @submit="saveOrganization"
        />

        <DeleteWorkspaceModal
    v-if="deletingOrganization"
    :organization="deletingOrganization"
    :loading="deleteLoading"
    :error="deleteError"
    @close="closeDeleteModal"
    @confirm="confirmDeleteWorkspace"
/>

        <ToastNotification
            :message="toast.message"
            :type="toast.type"
            @close="toast.message = ''"
        />

    </div>
</template>
