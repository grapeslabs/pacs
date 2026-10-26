<script setup>
import { computed, onMounted, onBeforeUnmount } from 'vue';

const props = defineProps({
    guest: { type: Object, required: true },
});

const emit = defineEmits(['done']);

const firstName = computed(() => {
    const parts = (props.guest.full_name || '').trim().split(/\s+/);

    return parts.length > 1 ? parts[1] : parts[0];
});

let doneTimer = null;

onMounted(() => {
    doneTimer = setTimeout(() => emit('done'), 10000);
});

onBeforeUnmount(() => {
    if (doneTimer) {
        clearTimeout(doneTimer);
    }
});
</script>

<template>
    <button type="button" class="granted" @click="emit('done')">
        <div class="granted__icon">
            <svg width="110" height="110" viewBox="0 0 52 52">
                <circle class="granted__circle" cx="26" cy="26" r="24" fill="none" stroke="#4caf50" stroke-width="2.5"></circle>
                <path class="granted__check" fill="none" stroke="#4caf50" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" d="M14 27l8 8 16-16"></path>
            </svg>
        </div>

        <div class="granted__title">Добро пожаловать,<br>{{ firstName }}!</div>
        <div class="granted__subtitle">Проходите к турникету</div>
    </button>
</template>

<style scoped>
.granted {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 14px;
    border: none;
    background: #fff;
    font-family: inherit;
    cursor: pointer;
}

.granted__icon {
    margin-bottom: 12px;
}

.granted__circle {
    stroke-dasharray: 151;
    stroke-dashoffset: 151;
    animation: granted-draw 0.5s ease-out forwards;
}

.granted__check {
    stroke-dasharray: 36;
    stroke-dashoffset: 36;
    animation: granted-draw 0.4s 0.35s ease-out forwards;
}

.granted__title {
    font-size: 32px;
    font-weight: 600;
    line-height: 1.3;
    color: #1e1e1e;
    text-align: center;
}

.granted__subtitle {
    font-size: 22px;
    color: #7f7f9d;
}

@keyframes granted-draw {
    to {
        stroke-dashoffset: 0;
    }
}
</style>
