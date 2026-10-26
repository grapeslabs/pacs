<script setup>
defineProps({
    home: { type: Boolean, default: false },
});

defineEmits(['key', 'backspace', 'home']);
</script>

<template>
    <div class="numpad">
        <button
            v-for="digit in ['1', '2', '3', '4', '5', '6', '7', '8', '9']"
            :key="digit"
            type="button"
            class="numpad__key"
            @click="$emit('key', digit)"
        >{{ digit }}</button>

        <span v-if="!home"></span>

        <button v-else type="button" class="numpad__key" @click="$emit('home')" aria-label="Назад">
            <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"></path>
                <path d="M3 10a2 2 0 0 1 .709-1.528l7-5.999a2 2 0 0 1 2.582 0l7 5.999A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
            </svg>
        </button>

        <button type="button" class="numpad__key" @click="$emit('key', '0')">0</button>

        <button type="button" class="numpad__key" @click="$emit('backspace')" aria-label="Стереть">
            <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 5H10L4 12l6 7h10a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1z"></path>
                <path d="m17 9-5 6m0-6 5 6"></path>
            </svg>
        </button>
    </div>
</template>

<style scoped>
.numpad {
    display: grid;
    grid-template-columns: repeat(3, minmax(64px, 96px));
    justify-content: center;
    gap: 18px;
    margin-top: 24px;
}

.numpad__key {
    width: min(96px, 22vw);
    height: min(96px, 22vw);
    background: #f9fafc;
    border: 2px solid #c7d0d8;
    border-radius: 50%;
    font-family: inherit;
    font-size: 22px;
    color: #222;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.numpad__key:hover {
    background: #f0f0f0;
}

.numpad__key:active {
    background: #e8ebf3;
}
</style>
