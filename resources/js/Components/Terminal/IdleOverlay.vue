<script setup>
defineProps({
    seconds: { type: Number, default: 0 },
});
</script>

<template>
    <div class="idle-overlay">
        <div class="idle-overlay__card">
            <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="#768af4" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="9"></circle>
                <path d="M12 7v5l3 2"></path>
            </svg>

            <div class="idle-overlay__title">Долгое бездействие</div>
            <div class="idle-overlay__text">Возврат на главный экран через {{ seconds }} сек</div>

            <button type="button" class="terminal-btn-primary idle-overlay__btn">Продолжить</button>
        </div>
    </div>
</template>

<style scoped>
.idle-overlay {
    position: fixed;
    inset: 0;
    z-index: 50;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(30, 30, 46, 0.55);
}

.idle-overlay__card {
    width: min(420px, calc(100% - 48px));
    padding: 36px 32px 32px;
    background: #fff;
    border-radius: 24px;
    text-align: center;
    box-shadow: 0 20px 50px -12px rgba(30, 30, 46, 0.35);
}

.idle-overlay__title {
    margin-top: 14px;
    font-size: 24px;
    font-weight: 600;
    color: #1e1e1e;
}

.idle-overlay__text {
    margin-top: 6px;
    font-size: 16px;
    color: #666;
}

.idle-overlay__btn {
    margin-top: 24px;
    min-height: 56px;
}
</style>
