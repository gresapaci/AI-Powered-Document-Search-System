
<script setup>
import { computed, ref, onMounted, onBeforeUnmount } from 'vue';
import UserAvatar from '../common/UserAvatar.vue';

const props = defineProps({
    organization: {
        type: Object,
        required: true,
    },
    selected: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['open', 'edit', 'delete']);

const menuOpen = ref(false);
const cardRef = ref(null);

// Workspace role
const role = computed(() =>
    props.organization.pivot?.role
);

// Owner and Admin can edit
const canEdit = computed(() =>
    ['owner', 'admin'].includes(role.value)
);

// Only Owner can delete
const canDelete = computed(() =>
    role.value === 'owner'
);

// Close menu when clicking outside
function handleOutsideClick(event) {
    if (!cardRef.value?.contains(event.target)) {
        menuOpen.value = false;
    }
}

// Close menu with Escape
function handleEscape(event) {
    if (event.key === 'Escape') {
        menuOpen.value = false;
    }
}

// Edit workspace
function editWorkspace() {
    if (!canEdit.value) return;

    menuOpen.value = false;
    emit('edit', props.organization);
}

// Delete workspace
function deleteWorkspace() {
    if (!canDelete.value) return;

    menuOpen.value = false;
    emit('delete', props.organization);
}

// Open workspace
function openWorkspace() {
    menuOpen.value = false;
    emit('open', props.organization.id);
}

onMounted(() => {
    document.addEventListener('click', handleOutsideClick);
    document.addEventListener('keydown', handleEscape);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleOutsideClick);
    document.removeEventListener('keydown', handleEscape);
});
</script>

<template>
    <div
        ref="cardRef"
        class="organization-card advanced-workspace-card"
        :class="{ selected }"
    >
        <div class="organization-card-top">

            <!-- Workspace icon -->
           <div class="organization-icon">

    <UserAvatar
        v-if="organization.logo_url"
        class="workspace-card-logo"
        :name="organization.name"
        :src="organization.logo_url"
    />

    <template v-else>
        {{ organization.name.charAt(0).toUpperCase() }}
    </template>

</div>

            <div class="workspace-card-actions">

                <!-- Role badge -->
                <span class="role-badge capitalize">
                    {{ role }}
                </span>

                <!-- Workspace actions menu -->
                <div
                    v-if="canEdit"
                    class="workspace-menu-container"
                >
                    <button
                        type="button"
                        class="workspace-menu-trigger"
                        aria-label="Workspace actions"
                        :aria-expanded="menuOpen"
                        @click.stop="menuOpen = !menuOpen"
                    >
                        <svg
                            width="20"
                            height="20"
                            viewBox="0 0 24 24"
                            fill="currentColor"
                            aria-hidden="true"
                        >
                            <circle cx="5" cy="12" r="1.8"/>
                            <circle cx="12" cy="12" r="1.8"/>
                            <circle cx="19" cy="12" r="1.8"/>
                        </svg>
                    </button>

                    <!-- Dropdown -->
                    <div
                        v-if="menuOpen"
                        class="workspace-dropdown"
                    >
                        <button
                            type="button"
                            @click="openWorkspace"
                        >
                            Open workspace
                        </button>

                        <button
                            v-if="canEdit"
                            type="button"
                            @click="editWorkspace"
                        >
                            Edit workspace
                        </button>

                        <!-- Only Owner can delete -->
                        <template v-if="canDelete">

                            <div class="workspace-menu-divider"></div>

                            <button
                                type="button"
                                class="workspace-delete-action"
                                @click="deleteWorkspace"
                            >
                                Delete workspace
                            </button>

                        </template>
                    </div>
                </div>

            </div>
        </div>

        <!-- Workspace information -->
        <h3>{{ organization.name }}</h3>

        <p
    class="muted workspace-card-description"
    :title="organization.description || ''"
>
    {{ organization.description || 'Organization workspace' }}
</p>

        <!-- Workspace footer -->
        <div class="workspace-card-footer">

            <span
                v-if="selected"
                class="workspace-current-label"
            >
                <span class="workspace-active-dot"></span>
                Current workspace
            </span>

            <button
                v-else
                type="button"
                class="text-button workspace-open-button"
                @click="openWorkspace"
            >
                Open workspace
                <span aria-hidden="true">→</span>
            </button>

        </div>
    </div>
</template>
