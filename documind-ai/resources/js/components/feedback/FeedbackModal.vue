<script setup>
import { computed, nextTick, reactive, ref, watch } from 'vue';
import api from '../../services/api';

const props = defineProps({
    open: { type: Boolean, default: false },
    defaultName: { type: String, default: '' },
    defaultEmail: { type: String, default: '' },
});

const emit = defineEmits(['close']);

const MESSAGE_MAX = 2000;
const MESSAGE_MIN = 10;

const categories = [
    { value: 'general', label: 'General Feedback' },
    { value: 'bug', label: 'Bug Report' },
    { value: 'feature', label: 'Feature Request' },
    { value: 'ai_quality', label: 'AI Answer Quality' },
    { value: 'ux', label: 'User Experience' },
    { value: 'performance', label: 'Performance' },
    { value: 'other', label: 'Other' },
];

const starLabels = ['Very poor', 'Poor', 'Okay', 'Good', 'Excellent'];

const form = reactive({
    name: '',
    email: '',
    rating: 0,
    category: '',
    message: '',
    website: '', // honeypot, never shown to people
});

const hover = ref(0);
const loading = ref(false);
const done = ref(false);
const errors = ref({});
const formError = ref('');
const dialogRef = ref(null);
const firstFieldRef = ref(null);
const starRefs = ref([]);
let previouslyFocused = null;

const remaining = computed(() => MESSAGE_MAX - form.message.length);
const shownRating = computed(() => hover.value || form.rating);

function reset() {
    form.name = props.defaultName || '';
    form.email = props.defaultEmail || '';
    form.rating = 0;
    form.category = '';
    form.message = '';
    form.website = '';
    hover.value = 0;
    errors.value = {};
    formError.value = '';
    done.value = false;
    loading.value = false;
}

watch(() => props.open, async (isOpen) => {
    if (isOpen) {
        previouslyFocused = document.activeElement;
        reset();
        document.documentElement.classList.add('fb-lock');
        await nextTick();
        firstFieldRef.value?.focus();
    } else {
        document.documentElement.classList.remove('fb-lock');
        previouslyFocused?.focus?.();
    }
});

// Clear a field's error as soon as the person edits it.
for (const field of ['name', 'email', 'category', 'message']) {
    watch(() => form[field], () => {
        if (errors.value[field]) {
            const { [field]: _removed, ...rest } = errors.value;
            errors.value = rest;
        }
    });
}

function close() {
    if (loading.value) return;
    emit('close');
}

function setRating(value) {
    form.rating = value;
    delete errors.value.rating;
}

function onStarKey(event, index) {
    const keys = {
        ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1,
    };

    if (event.key in keys) {
        event.preventDefault();
        const next = Math.min(5, Math.max(1, (form.rating || index + 1) + keys[event.key]));
        setRating(next);
        nextTick(() => starRefs.value[next - 1]?.focus());
    } else if (event.key === 'Home' || event.key === 'End') {
        event.preventDefault();
        const next = event.key === 'Home' ? 1 : 5;
        setRating(next);
        nextTick(() => starRefs.value[next - 1]?.focus());
    }
}

function trapFocus(event) {
    if (event.key === 'Escape') {
        close();
        return;
    }

    if (event.key !== 'Tab' || !dialogRef.value) return;

    const focusable = dialogRef.value.querySelectorAll(
        'button:not([disabled]), input:not([disabled]):not([tabindex="-1"]), select, textarea, a[href]'
    );
    const visible = [...focusable].filter(el => el.offsetParent !== null);

    if (!visible.length) return;

    const first = visible[0];
    const last = visible[visible.length - 1];

    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}

function validate() {
    const found = {};

    if (!form.rating) found.rating = ['Please choose a rating from 1 to 5 stars.'];
    if (!form.category) found.category = ['Please choose a category.'];
    if (form.message.trim().length < MESSAGE_MIN) {
        found.message = [`Please write at least ${MESSAGE_MIN} characters.`];
    }
    if (form.email && !/^\S+@\S+\.\S+$/.test(form.email)) {
        found.email = ['Please enter a valid email address.'];
    }

    errors.value = found;

    return Object.keys(found).length === 0;
}

async function submit() {
    formError.value = '';

    if (!validate()) {
        await nextTick();
        dialogRef.value?.querySelector('[aria-invalid="true"], .fb-stars-invalid')?.focus?.();
        return;
    }

    loading.value = true;

    try {
        await api.post('/feedback', {
            name: form.name || null,
            email: form.email || null,
            rating: form.rating,
            category: form.category,
            message: form.message,
            website: form.website,
        });

        done.value = true;
    } catch (error) {
        const status = error.response?.status;

        if (status === 422) {
            errors.value = error.response.data.errors || {};
            formError.value = 'Please correct the highlighted fields.';
        } else if (status === 429) {
            formError.value = 'Too many submissions. Please wait a minute and try again.';
        } else if (status === 419) {
            formError.value = 'Your session expired. Please refresh the page and try again.';
        } else {
            formError.value = 'We could not send your feedback right now. Please try again shortly.';
        }
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fb-root"
            @keydown="trapFocus"
        >
            <div class="fb-backdrop" @click="close"></div>

            <div
                ref="dialogRef"
                class="fb-dialog"
                role="dialog"
                aria-modal="true"
                aria-labelledby="fb-title"
            >
                <button
                    type="button"
                    class="fb-close"
                    aria-label="Close feedback form"
                    @click="close"
                >
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                </button>

                <!-- Success -->
                <div v-if="done" class="fb-success" role="status">
                    <div class="fb-success-mark" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                    </div>
                    <h2 id="fb-title">Thank you for your feedback!</h2>
                    <p>Your input helps us improve DocuMind AI.</p>
                    <button type="button" class="fb-button fb-button-primary" @click="close">
                        Done
                    </button>
                </div>

                <!-- Form -->
                <form v-else novalidate @submit.prevent="submit">
                    <h2 id="fb-title">Share your feedback</h2>
                    <p class="fb-lead">Tell us what works and what could be better.</p>

                    <div class="fb-row">
                        <div class="fb-field">
                            <label for="fb-name">Full name <span class="fb-optional">(optional)</span></label>
                            <input
                                id="fb-name"
                                ref="firstFieldRef"
                                v-model="form.name"
                                type="text"
                                maxlength="100"
                                autocomplete="name"
                            />
                            <small v-if="errors.name" class="fb-error">{{ errors.name[0] }}</small>
                        </div>

                        <div class="fb-field">
                            <label for="fb-email">Email address <span class="fb-optional">(optional)</span></label>
                            <input
                                id="fb-email"
                                v-model="form.email"
                                type="email"
                                maxlength="190"
                                autocomplete="email"
                                :aria-invalid="errors.email ? 'true' : undefined"
                            />
                            <small v-if="errors.email" class="fb-error">{{ errors.email[0] }}</small>
                        </div>
                    </div>

                    <div class="fb-field">
                        <span id="fb-rating-label" class="fb-label">Overall experience</span>

                        <div
                            class="fb-stars"
                            :class="{ 'fb-stars-invalid': errors.rating }"
                            role="radiogroup"
                            aria-labelledby="fb-rating-label"
                            @mouseleave="hover = 0"
                        >
                            <button
                                v-for="n in 5"
                                :key="n"
                                :ref="el => (starRefs[n - 1] = el)"
                                type="button"
                                role="radio"
                                class="fb-star"
                                :class="{ 'fb-star-on': n <= shownRating }"
                                :aria-checked="form.rating === n"
                                :aria-label="`${n} star${n > 1 ? 's' : ''}, ${starLabels[n - 1]}`"
                                :tabindex="(form.rating ? form.rating === n : n === 1) ? 0 : -1"
                                @click="setRating(n)"
                                @mouseenter="hover = n"
                                @keydown="onStarKey($event, n - 1)"
                            >
                                <svg width="30" height="30" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="m12 2.8 2.78 5.63 6.22.9-4.5 4.39 1.06 6.2L12 16.99l-5.56 2.93 1.06-6.2L3 9.33l6.22-.9L12 2.8Z" stroke-width="1.6" stroke-linejoin="round"/>
                                </svg>
                            </button>

                            <span class="fb-star-caption" aria-live="polite">
                                {{ shownRating ? starLabels[shownRating - 1] : 'Select a rating' }}
                            </span>
                        </div>
                        <small v-if="errors.rating" class="fb-error">{{ errors.rating[0] }}</small>
                    </div>

                    <div class="fb-field">
                        <label for="fb-category">Feedback category</label>
                        <select
                            id="fb-category"
                            v-model="form.category"
                            :aria-invalid="errors.category ? 'true' : undefined"
                        >
                            <option value="" disabled>Choose a category</option>
                            <option v-for="c in categories" :key="c.value" :value="c.value">
                                {{ c.label }}
                            </option>
                        </select>
                        <small v-if="errors.category" class="fb-error">{{ errors.category[0] }}</small>
                    </div>

                    <div class="fb-field">
                        <label for="fb-message">Feedback message</label>
                        <textarea
                            id="fb-message"
                            v-model="form.message"
                            rows="4"
                            :maxlength="MESSAGE_MAX"
                            :aria-invalid="errors.message ? 'true' : undefined"
                            aria-describedby="fb-count"
                        ></textarea>
                        <div class="fb-meta">
                            <small v-if="errors.message" class="fb-error">{{ errors.message[0] }}</small>
                            <small
                                id="fb-count"
                                class="fb-count"
                                :class="{ 'fb-count-low': remaining < 100 }"
                            >{{ form.message.length }} / {{ MESSAGE_MAX }}</small>
                        </div>
                    </div>

                    <!-- Honeypot -->
                    <div class="fb-hp" aria-hidden="true">
                        <label>Website
                            <input v-model="form.website" type="text" tabindex="-1" autocomplete="off" />
                        </label>
                    </div>

                    <p class="fb-notice">
                        Please do not include confidential document content,
                        passwords or API keys.
                    </p>

                    <p v-if="formError" class="fb-form-error" role="alert">{{ formError }}</p>

                    <div class="fb-actions">
                        <button type="button" class="fb-button" :disabled="loading" @click="close">
                            Cancel
                        </button>
                        <button type="submit" class="fb-button fb-button-primary" :disabled="loading">
                            <span v-if="loading" class="fb-spinner" aria-hidden="true"></span>
                            {{ loading ? 'Sending…' : 'Send feedback' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
