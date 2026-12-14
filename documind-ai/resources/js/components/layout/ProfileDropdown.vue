
<script setup>
import {
    computed,
    ref,
    onMounted,
    onBeforeUnmount,
} from 'vue';

import UserAvatar from '../common/UserAvatar.vue';

const props = defineProps({
    user: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits([
    'profile',
    'security',
    'appearance',
    'logout',
]);

const menuOpen = ref(false);
const dropdownRef = ref(null);
const triggerRef = ref(null);

const initials = computed(() =>
    props.user.name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map(part => part.charAt(0).toUpperCase())
        .join('')
);

function closeMenu(event) {
    if (!dropdownRef.value?.contains(event.target)) {
        menuOpen.value = false;
    }
}

function handleEscape(event) {
    if (event.key === 'Escape' && menuOpen.value) {
        menuOpen.value = false;
        triggerRef.value?.focus();
    }
}

function selectAction(action) {
    menuOpen.value = false;
    emit(action);
}

onMounted(() => {
    document.addEventListener('click', closeMenu);
    document.addEventListener('keydown', handleEscape);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', closeMenu);
    document.removeEventListener('keydown', handleEscape);
});
</script>

<template>
    <div
        ref="dropdownRef"
        class="profile-dropdown-container"
    >
        <button
            ref="triggerRef"
            type="button"
            class="profile-dropdown-trigger"
            aria-label="Account options"
            :aria-expanded="menuOpen"
            @click="menuOpen = !menuOpen"
        >
           <UserAvatar
    class="profile-header-avatar"
    :name="user.name"
    :src="user.profile_photo_url"
/>
            <svg
                width="15"
                height="15"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="m6 9 6 6 6-6"/>
            </svg>
        </button>

        <Transition name="profile-menu">

            <div
                v-if="menuOpen"
                class="profile-dropdown-menu"
            >
                <div class="profile-dropdown-user">

                   <UserAvatar
    class="profile-header-avatar"
    :name="user.name"
    :src="user.profile_photo_url"
/>

                    <div class="profile-dropdown-identity">
                        <strong>{{ user.name }}</strong>
                        <small>{{ user.email }}</small>
                    </div>

                </div>

                <div class="profile-dropdown-divider"></div>

                <button
                    type="button"
                    @click="selectAction('profile')"
                >
                    <svg
                        width="18"
                        height="18"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        aria-hidden="true"
                    >
                        <circle cx="12" cy="7" r="4"/>
                        <path d="M4 21v-2a8 8 0 0 1 16 0v2"/>
                    </svg>

                    My Profile
                </button>

                <button
                    type="button"
                    @click="selectAction('security')"
                >
                    <svg
                        width="18"
                        height="18"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M12 3 4 6v6c0 5 8 9 8 9s8-4 8-9V6Z"/>
                        <path d="m9 12 2 2 4-4"/>
                    </svg>

                    Security
                </button>

                <button
    type="button"
    @click="selectAction('appearance')"
>
    <svg
        width="18"
        height="18"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <path d="M20.9 13.35A9 9 0 0 1 10.65 3.1
                 9 9 0 1 0 20.9 13.35Z"/>
    </svg>

    Appearance
</button>

                <div class="profile-dropdown-divider"></div>

                <button
                    type="button"
                    class="profile-logout-action"
                    @click="selectAction('logout')"
                >
                    <svg
                        width="18"
                        height="18"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M10 17l5-5-5-5"/>
                        <path d="M15 12H3"/>
                        <path d="M15 3h5a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1h-5"/>
                    </svg>

                    Sign out
                </button>

            </div>

        </Transition>
    </div>
</template>
