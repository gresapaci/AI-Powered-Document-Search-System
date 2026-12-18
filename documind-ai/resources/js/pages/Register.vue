<script setup>
import { reactive, ref } from 'vue';
import api from '../services/api';

const form = reactive({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const errors = ref({});
const message = ref('');
const loading = ref(false);

const register = async () => {
    loading.value = true;
    errors.value = {};
    message.value = '';

    try {
        await api.post('/register', form);

        window.location.href = '/dashboard'
            + (/^#invite=[A-Za-z0-9]{64}$/.test(window.location.hash) ? window.location.hash : '');
    } catch (error) {
        errors.value = error.response?.data?.errors || {};
        message.value = error.response?.data?.message
            || 'Unable to register. Please try again.';
    } finally {
        loading.value = false;
    }
};
</script>

<template>
    <div class="auth-container">

        <div class="auth-brand">
            <img class="dm-logo" :src="'/images/documind-logo-256.png'" alt="" width="42" height="42" />
            <h2>DocuMind AI</h2>
        </div>

        <div class="auth-card">

            <span class="eyebrow">GET STARTED</span>

            <h1>Create your account</h1>

            <p class="subtitle">
                Unlock the intelligence inside your documents.
            </p>

            <form @submit.prevent="register">

                <label>Full name</label>

                <input
                    v-model="form.name"
                    type="text"
                    placeholder="Your full name"
                    autocomplete="name"
                    required
                />

                <small v-if="errors.name" class="error">
                    {{ errors.name[0] }}
                </small>

                <label>Email address</label>

                <input
                    v-model="form.email"
                    type="email"
                    placeholder="you@example.com"
                    autocomplete="email"
                    required
                />

                <small v-if="errors.email" class="error">
                    {{ errors.email[0] }}
                </small>

                <label>Password</label>

                <input
                    v-model="form.password"
                    type="password"
                    placeholder="Create a password"
                    autocomplete="new-password"
                    required
                />

                <small v-if="errors.password" class="error">
                    {{ errors.password[0] }}
                </small>

                <label>Confirm password</label>

                <input
                    v-model="form.password_confirmation"
                    type="password"
                    placeholder="Confirm your password"
                    autocomplete="new-password"
                    required
                />

                <p v-if="message" class="error">
                    {{ message }}
                </p>

                <button type="submit" :disabled="loading">
                    {{ loading
                        ? 'Creating account...'
                        : 'Create account' }}
                </button>

            </form>

            <p class="auth-footer">
                Already have an account?
                <a href="/login">Sign in</a>
            </p>

        </div>

        <p class="copyright">
            © DocuMind AI
        </p>

    </div>
</template>
