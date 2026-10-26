<script setup>
defineEmits(['retry']);
</script>

<template>
    <button type="button" class="disabled-screen" @click="$emit('retry')">
        <svg width="110" height="110" viewBox="0 0 24 24" fill="none" stroke="#b23b3b" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="9"></circle>
            <path d="M5.6 5.6l12.8 12.8"></path>
        </svg>

        <div class="disabled-screen__title">Терминал отключён<br>администратором</div>
        <div class="disabled-screen__subtitle">Обратитесь к администратору</div>

        <div class="disabled-screen__hint">Проверка доступности - каждые 5 секунд</div>
    </button>
</template>

<style scoped>
.disabled-screen {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
    border: none;
    background: #fff;
    font-family: inherit;
    cursor: pointer;
}

.disabled-screen__title {
    font-size: 30px;
    font-weight: 600;
    line-height: 1.35;
    color: #1e1e1e;
    text-align: center;
}

.disabled-screen__subtitle {
    font-size: 20px;
    color: #7f7f9d;
}

.disabled-screen__hint {
    font-size: 14px;
    color: #9a9ab0;
    margin-top: 20px;
}
</style>
