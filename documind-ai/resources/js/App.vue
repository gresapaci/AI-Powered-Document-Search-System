<script setup>
import { defineAsyncComponent } from 'vue';

const Login = defineAsyncComponent(
    () => import('./pages/Login.vue')
);

const Register = defineAsyncComponent(
    () => import('./pages/Register.vue')
);

const Dashboard = defineAsyncComponent(
    () => import('./pages/Dashboard.vue')
);

const path = window.location.pathname;
</script>

<template>
    <Login v-if="path === '/login'" />

    <Register v-else-if="path === '/register'" />

    <Dashboard v-else-if="path === '/dashboard'" />
</template>
