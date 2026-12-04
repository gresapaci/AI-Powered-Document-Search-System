
<script setup>
import Login from './pages/Login.vue';
import Register from './pages/Register.vue';
import Dashboard from './pages/Dashboard.vue';

const path = window.location.pathname;
</script>

<template>
    <Login v-if="path === '/login'" />

    <Register v-else-if="path === '/register'" />

    <Dashboard v-else-if="path === '/dashboard'" />
</template>
