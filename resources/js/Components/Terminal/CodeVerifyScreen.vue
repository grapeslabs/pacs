<script setup>
import { ref, watch, onBeforeUnmount } from 'vue';

import NumPad from './NumPad.vue';

const props = defineProps({
    phone: { type: String, required: true },
    errorNonce: { type: Number, default: 0 },
    restartNonce: { type: Number, default: 0 },
    sending: { type: Boolean, default: false },
});

const emit = defineEmits(['capture', 'submit', 'recall', 'back']);

const code = ref('');
const secondsLeft = ref(59);
const timerRunning = ref(false);
const errorActive = ref(false);

let timer = null;
let errorTimer = null;
let errorClearTimer = null;

const startTimer = () => {
    stopTimer();
    secondsLeft.value = 59;
    timerRunning.value = true;

    timer = setInterval(() => {
        secondsLeft.value--;

        if (secondsLeft.value <= 0) {
            stopTimer();
        }
    }, 1000);
};

const stopTimer = () => {
    timerRunning.value = false;

    if (timer) {
        clearInterval(timer);
        timer = null;
    }
};

const resetCode = () => {
    code.value = '';
};

const showError = () => {
    errorActive.value = true;

    if (errorClearTimer) {
        clearTimeout(errorClearTimer);
    }

    errorClearTimer = setTimeout(() => {
        errorActive.value = false;
        resetCode();
    }, 900);
};

const onKey = (digit) => {
    if (code.value.length >= 4) {
        return;
    }

    code.value += digit;
    emit('capture');

    if (code.value.length === 4) {
        if (errorTimer) {
            clearTimeout(errorTimer);
        }

        errorTimer = setTimeout(() => {
            if (code.value.length === 4) {
                emit('submit', code.value);
            }
        }, 150);
    }
};

const onBackspace = () => {
    code.value = code.value.slice(0, -1);
};

const timerText = () => {
    const seconds = String(Math.max(0, secondsLeft.value)).padStart(2, '0');

    return `Запрос нового звонка через 00:${seconds}`;
};

watch(
    () => props.errorNonce,
    () => {
        if (props.errorNonce > 0) {
            showError();
        }
    }
);

watch(
    () => props.restartNonce,
    () => {
        if (props.restartNonce > 0) {
            resetCode();
            startTimer();
        }
    }
);

startTimer();

onBeforeUnmount(() => {
    stopTimer();

    if (errorTimer) {
        clearTimeout(errorTimer);
    }

    if (errorClearTimer) {
        clearTimeout(errorClearTimer);
    }
});
</script>

<template>
    <div class="terminal-screen">
        <div class="terminal-screen__title">Вам поступит звонок</div>
        <div class="terminal-screen__subtitle">Введите 4 последние цифры входящего номера.</div>

        <div class="code-cells" :class="{ 'code-cells--error': errorActive }">
            <span
                v-for="(_, index) in 4"
                :key="index"
                class="code-cells__cell"
                :class="{ 'code-cells__cell--filled': index < code.length }"
            >{{ code[index] || '' }}</span>
        </div>

        <button
            type="button"
            class="code-timer"
            :class="{ 'code-timer--link': !timerRunning && !sending }"
            :disabled="sending"
            @click="!timerRunning && !sending && $emit('recall')"
        >{{ sending ? 'Запрашиваем звонок…' : timerRunning ? timerText() : 'Повторный звонок' }}</button>

        <NumPad home @key="onKey" @backspace="onBackspace" @home="$emit('back')" />
    </div>
</template>

<style scoped>
.code-cells {
    display: flex;
    justify-content: center;
    gap: 20px;
    margin-top: 28px;
    transition: transform 0.1s ease;
}

.code-cells--error {
    animation: code-shake 0.4s ease;
}

.code-cells__cell {
    width: 72px;
    height: 60px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #f9fafc;
    border: 2px solid #b0c4de;
    border-radius: 14px;
    font-size: 26px;
    font-weight: 600;
    color: #222;
}

.code-cells__cell--filled {
    background: #eef1f8;
}

.code-cells--error .code-cells__cell {
    border-color: #ff0000;
    background: #ffe6e6;
}

.code-timer {
    border: none;
    background: transparent;
    font-family: inherit;
    font-size: 14px;
    color: #666;
    margin-top: 16px;
    padding: 6px;
    cursor: default;
}

.code-timer--link {
    color: #0078d7;
    text-decoration: underline;
    cursor: pointer;
}

@keyframes code-shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-6px); }
    50% { transform: translateX(6px); }
    75% { transform: translateX(-4px); }
}
</style>
