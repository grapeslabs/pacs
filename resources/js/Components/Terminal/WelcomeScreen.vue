<script setup>
defineEmits(['start']);
</script>

<template>
    <button type="button" class="welcome" @click="$emit('start')">
        <div class="welcome__title">Добрый день!</div>
        <div class="welcome__subtitle">Коснитесь экрана, чтобы<br>начать регистрацию</div>

        <div class="welcome__icon">
            <svg width="150" height="150" viewBox="0 0 24 24" fill="none" stroke="#768af4" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 10a2 2 0 0 0-2 2c0 1.02-.1 2.51-.26 4"></path>
                <path d="M14 13.12c0 2.38 0 6.38-1 8.88"></path>
                <path d="M17.29 21.02c.12-.6.43-2.3.5-3.02"></path>
                <path d="M2 12a10 10 0 0 1 18-6"></path>
                <path d="M2 16h.01"></path>
                <path d="M21.8 16c.2-2 .131-5.354 0-6"></path>
                <path d="M5 19.5C5.5 18 6 15 6 12a6 6 0 0 1 .34-2"></path>
                <path d="M8.65 22c.21-.66.45-1.32.57-2"></path>
                <path d="M9 6.8a6 6 0 0 1 9 5.2v2"></path>
            </svg>
        </div>
    </button>
</template>

<style scoped>
.welcome {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 14px;
    border: none;
    background:
        linear-gradient(rgba(255, 255, 255, 0.62), rgba(255, 255, 255, 0.62)),
        url('/images/terminal/background.jpg') center / cover no-repeat;
    font-family: inherit;
    cursor: pointer;
}

.welcome__title {
    font-size: 44px;
    font-weight: 600;
    color: #1e1e1e;
}

.welcome__subtitle {
    font-size: 26px;
    line-height: 1.35;
    color: #1e1e1e;
    text-align: center;
}

.welcome__icon {
    margin-top: 28px;
}
</style>
