<script setup>
import { ref } from 'vue';
import { useTheme } from '../../composables/useTheme';

const emit = defineEmits(['notify']);

const {
    preference,
    resolvedTheme,
    saving,
    loading,
    changeTheme,
} = useTheme();

const error = ref('');

const options = [
    {
        id: 'light',
        label: 'Light',
        description: 'A clean and bright appearance.',
    },
    {
        id: 'dark',
        label: 'Midnight Black',
        description: 'A modern, neutral dark appearance.',
    },
    {
        id: 'system',
        label: 'System',
        description: 'Follow your device preferences.',
    },
];

async function selectTheme(theme) {

    if (
        saving.value
        || loading.value
        || preference.value === theme
    ) {
        return;
    }

    error.value = '';

    try {

        await changeTheme(theme);

        emit(
            'notify',
            'Appearance preference saved successfully.'
        );

    } catch {

        error.value =
            'Unable to save your preference. Please try again.';
    }
}
</script>

<template>
    <section class="settings-panel appearance-settings">

        <div class="settings-panel-heading">
            <h2>Appearance</h2>

            <p>
                Choose how DocuMind AI looks on your device.
            </p>
        </div>

        <div
            class="appearance-options"
            role="group"
            aria-label="Color theme"
        >

            <button
                v-for="option in options"
                :key="option.id"
                type="button"
                class="appearance-option"
                :class="{
                    selected: preference === option.id
                }"
                :aria-pressed="preference === option.id"
                :disabled="saving || loading"
                @click="selectTheme(option.id)"
            >

                <div
                    class="appearance-preview"
                    :class="option.id"
                    aria-hidden="true"
                >
                    <span></span>

                    <span>
                        <i></i>
                        <i></i>
                        <i></i>
                    </span>
                </div>

                <strong>
                    {{ option.label }}
                </strong>

                <small>
                    {{ option.description }}
                </small>

                <small v-if="preference === option.id">
                    ✓ Selected
                </small>

            </button>

        </div>

        <div class="appearance-status">

            <p class="muted" role="status">
                {{
                    saving
                        ? 'Saving preference...'
                        : loading
                            ? 'Loading preference...'
                            : 'Current appearance: ' + resolvedTheme
                }}
            </p>

            <p class="muted">
                Your preference is saved to your account.
            </p>

            <p
                v-if="error"
                class="settings-error"
                role="alert"
            >
                {{ error }}
            </p>

        </div>

    </section>
</template>
