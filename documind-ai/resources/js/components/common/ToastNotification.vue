
<script setup>
import { watch, onBeforeUnmount } from 'vue';

const props = defineProps({
    message: {
        type: String,
        default: '',
    },
    type: {
        type: String,
        default: 'success',
    },
    duration: {
        type: Number,
        default: 4000,
    },
});

const emit = defineEmits(['close']);

let timer = null;

watch(
    () => [props.message, props.type],
    () => {
        clearTimeout(timer);

        if (props.message) {
            timer = setTimeout(() => {
                emit('close');
            }, props.duration);
        }
    },
    { immediate: true }
);

onBeforeUnmount(() => {
    clearTimeout(timer);
});
</script>

<template>
    <Teleport to="body">
        <Transition name="workspace-toast">

            <div
                v-if="message"
                class="workspace-toast"
                :class="`workspace-toast-${type}`"
                :role="type === 'error' ? 'alert' : 'status'"
            >
                <div class="workspace-toast-icon">
                    {{ type === 'success' ? '✓' : '!' }}
                </div>

                <div class="workspace-toast-content">
                    <strong>
                        {{ type === 'success'
                            ? 'Success'
                            : 'Something went wrong' }}
                    </strong>

                    <span>{{ message }}</span>
                </div>

                <button
                    type="button"
                    class="toast-close-button"
                    aria-label="Close notification"
                    @click="emit('close')"
                >
                    ×
                </button>

            </div>
        </Transition>
    </Teleport>
</template>
