<script setup>
import { reactive, ref } from 'vue';
import api from '../services/api';

const form = reactive({
    email: '',
    password: '',
    remember: false,
});

const errors = ref({});
const message = ref('');
const loading = ref(false);

const login = async () => {
    loading.value = true;
    errors.value = {};
    message.value = '';

    try {
        await api.post('/login', form);

        window.location.href = '/dashboard'
            + (/^#invite=[A-Za-z0-9]{64}$/.test(window.location.hash) ? window.location.hash : '');
    } catch (error) {
        errors.value = error.response?.data?.errors || {};
        message.value = error.response?.data?.message
            || 'Unable to sign in. Please try again.';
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
            <span class="eyebrow">YOUR KNOWLEDGE WORKSPACE</span>

            <h1>Welcome back</h1>
            <p class="subtitle">
                Sign in to access your intelligent workspace.
            </p>

            <form @submit.prevent="login">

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
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                />

                <small v-if="errors.password" class="error">
                    {{ errors.password[0] }}
                </small>

                <label class="remember">
                    <input
                        v-model="form.remember"
                        type="checkbox"
                    />
                    Remember me
                </label>

                <p v-if="message" class="error">
                    {{ message }}
                </p>

                <button type="submit" :disabled="loading">
                    {{ loading ? 'Signing in...' : 'Sign in' }}
                </button>

            </form>

            <p class="auth-footer">
                Don't have an account?
                <a href="/register">Create account</a>
            </p>
        </div>

        <p class="copyright">
            © DocuMind AI
        </p>

    </div>
</template>
