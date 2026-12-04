
<script setup>
import { onMounted, ref } from 'vue';
import api from '../services/api';

const user = ref(null);
const errorMessage = ref('');

onMounted(async () => {
    try {
        const response = await api.get('/auth/user');

        user.value = response.data;
    } catch (error) {
        if (error.response?.status === 401) {
            window.location.href = '/login';
        } else {
            errorMessage.value = 'Unable to load user.';
        }
    }
});

const logout = async () => {
    try {
        await api.post('/logout');

        window.location.href = '/login';
    } catch (error) {
        errorMessage.value = 'Unable to sign out.';
    }
};
</script>

<template>
    <div class="dashboard">

        <header class="dashboard-header">
            <h2>DocuMind AI</h2>
            <button @click="logout">Sign out</button>
        </header>

        <main class="dashboard-content">

            <span class="eyebrow">YOUR WORKSPACE</span>

            <h1>
                Welcome, {{ user?.name || '...' }}
            </h1>

            <p>{{ user?.email }}</p>

            <p v-if="errorMessage" class="error">
                {{ errorMessage }}
            </p>

            <div class="dashboard-card">
                <h2>AI-Powered Document Search</h2>
                <p>
                    Your workspace is ready.
                    Document management is coming next.
                </p>
            </div>

        </main>

    </div>
</template>
