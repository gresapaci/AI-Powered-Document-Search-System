import { ref, computed } from 'vue';
import api from '../services/api';

const STORAGE_KEY = 'documind-theme';

const validThemes = ['light', 'dark', 'system'];

const systemTheme = window.matchMedia(
    '(prefers-color-scheme: dark)'
);

function getStoredTheme() {
    try {
        const saved = localStorage.getItem(STORAGE_KEY);

        return validThemes.includes(saved)
            ? saved
            : 'light';
    } catch {
        return 'light';
    }
}

const preference = ref(getStoredTheme());
const systemDark = ref(systemTheme.matches);
const saving = ref(false);
const loading = ref(false);

const resolvedTheme = computed(() => {
    if (preference.value === 'system') {
        return systemDark.value ? 'dark' : 'light';
    }

    return preference.value;
});

function applyTheme() {
    document.documentElement.dataset.theme =
        resolvedTheme.value;

    document.documentElement.style.colorScheme =
        resolvedTheme.value;
}

function setLocalTheme(theme) {
    if (!validThemes.includes(theme)) return;

    preference.value = theme;

    try {
        localStorage.setItem(STORAGE_KEY, theme);
    } catch {
        // Theme still works without localStorage.
    }

    applyTheme();
}

systemTheme.addEventListener('change', event => {
    systemDark.value = event.matches;

    if (preference.value === 'system') {
        applyTheme();
    }
});

async function loadThemePreference() {
    if (loading.value || saving.value) return;

    loading.value = true;

    try {
        const response = await api.get('/user/preferences');

        setLocalTheme(response.data.theme_preference);

    } catch (error) {

        if (error.response?.status !== 401) {
            console.warn('Unable to load appearance preference.');
        }

    } finally {
        loading.value = false;
    }
}

async function changeTheme(theme) {
    if (
        !validThemes.includes(theme)
        || saving.value
        || loading.value
    ) {
        return;
    }

    const previousTheme = preference.value;

    saving.value = true;

    // Apply immediately.
    setLocalTheme(theme);

    try {

        const response = await api.patch(
            '/user/preferences',
            {
                theme_preference: theme,
            }
        );

        setLocalTheme(response.data.theme_preference);

    } catch (error) {

        // Restore previous theme if saving fails.
        setLocalTheme(previousTheme);

        throw error;

    } finally {
        saving.value = false;
    }
}

applyTheme();

export function useTheme() {
    return {
        preference,
        resolvedTheme,
        saving,
        loading,
        changeTheme,
        loadThemePreference,
    };
}
