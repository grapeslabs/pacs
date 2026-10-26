<script setup>
import { computed } from 'vue';

const props = defineProps({
    phone: { type: String, required: true },
});

defineEmits(['back']);

const formatted = computed(() => {
    const value = props.phone;

    if (value.length !== 10) {
        return '+7' + value;
    }

    return `+7 (${value.slice(0, 3)}) ${value.slice(3, 6)}-${value.slice(6, 8)}-${value.slice(8, 10)}`;
});
</script>

<template>
    <div class="terminal-screen notfound">
        <svg width="100" height="100" viewBox="0 0 24 24" fill="none" stroke="#b23b3b" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="9"></circle>
            <path d="M9 10c0-1.2 1.1-2.2 2.5-2.2S14 8.8 14 10c0 1.8-2 1.8-2 3.5"></path>
            <path d="M12 17v.01"></path>
        </svg>

        <div class="notfound__title">Гость с таким номером<br>не найден</div>
        <div class="notfound__phone">{{ formatted }}</div>

        <div class="notfound__hint">Попросите сотрудника добавить вас в список гостей в системе.</div>

        <button type="button" class="terminal-btn-primary notfound__back" @click="$emit('back')">Назад</button>
    </div>
</template>

<style scoped>
.notfound {
    align-items: center;
    justify-content: center;
    text-align: center;
}

.notfound__title {
    font-size: 30px;
    font-weight: 600;
    line-height: 1.35;
    color: #1e1e1e;
    margin-top: 18px;
}

.notfound__phone {
    font-size: 22px;
    color: #7f7f9d;
    margin-top: 10px;
}

.notfound__hint {
    font-size: 16px;
    line-height: 1.5;
    color: #9a9ab0;
    max-width: 340px;
    margin-top: 14px;
}

.notfound__back {
    margin-top: 32px;
    min-width: 240px;
}
</style>
