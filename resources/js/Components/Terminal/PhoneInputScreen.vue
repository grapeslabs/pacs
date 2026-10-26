<script setup>
import { ref, computed } from 'vue';

import NumPad from './NumPad.vue';

defineProps({
    error: { type: String, default: '' },
    sending: { type: Boolean, default: false },
});

const emit = defineEmits(['capture', 'submit']);

const digits = ref('');
const pressCount = ref(0);

const CAPTURE_AT = [3, 6, 9];

const formatted = computed(() => {
    const value = digits.value;

    if (!value) {
        return '';
    }

    if (value.length <= 3) {
        return '(' + value;
    }

    if (value.length <= 6) {
        return '(' + value.slice(0, 3) + ') ' + value.slice(3);
    }

    if (value.length <= 8) {
        return '(' + value.slice(0, 3) + ') ' + value.slice(3, 6) + '-' + value.slice(6);
    }

    return '(' + value.slice(0, 3) + ') ' + value.slice(3, 6) + '-' + value.slice(6, 8) + '-' + value.slice(8, 10);
});

const canSubmit = computed(() => digits.value.length === 10);

const onKey = (digit) => {
    if (digits.value.length >= 10) {
        return;
    }

    digits.value += digit;
    pressCount.value++;

    if (CAPTURE_AT.includes(pressCount.value)) {
        emit('capture');
    }
};

const onBackspace = () => {
    digits.value = digits.value.slice(0, -1);
};

const clearInput = () => {
    digits.value = '';
};

const submit = () => {
    if (canSubmit.value) {
        emit('submit', digits.value);
    }
};
</script>

<template>
    <div class="terminal-screen">
        <div class="terminal-screen__title">Введите номер телефона</div>
        <div class="terminal-screen__subtitle">Отправим звонок-сброс. Отвечать не нужно.</div>

        <div class="phone-row">
            <div class="phone-row__code">
                <svg width="30" height="20" viewBox="0 0 9 6">
                    <rect width="9" height="2" fill="#fff" stroke="#d5dae3" stroke-width="0.5" y="0.25"></rect>
                    <rect width="9" height="2" fill="#3a5fb0" y="2"></rect>
                    <rect width="9" height="2" fill="#e0455a" y="4"></rect>
                </svg>
                <span>+7</span>
            </div>

            <div class="phone-row__input">
                <span class="phone-row__value" :class="{ 'phone-row__value--empty': !formatted }">{{ formatted || '(XXX) XXX-XX-XX' }}</span>

                <button v-if="digits" type="button" class="phone-row__clear" aria-label="Очистить" @click="clearInput">×</button>
            </div>
        </div>

        <div v-if="error" class="phone-error">{{ error }}</div>

        <NumPad @key="onKey" @backspace="onBackspace" />

        <button type="button" class="terminal-btn-primary phone-submit" :disabled="!canSubmit || sending" @click="submit">Далее</button>

        <div class="terminal-bottom">
            <span></span>
        </div>
    </div>
</template>

<style scoped>
.phone-row {
    display: flex;
    gap: 12px;
    width: 100%;
    margin-top: 28px;
}

.phone-row__code,
.phone-row__input {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 68px;
    padding: 0 18px;
    background: #f9fafc;
    border-radius: 14px;
}

.phone-row__code {
    flex: 0 0 auto;
    font-size: 21px;
    color: #7f7f9d;
}

.phone-row__input {
    flex: 1;
    justify-content: space-between;
}

.phone-row__value {
    font-size: 22px;
    color: #222;
    letter-spacing: 0.02em;
    overflow: hidden;
    white-space: nowrap;
}

.phone-row__value--empty {
    color: #9a9ab0;
}

.phone-row__clear {
    width: 38px;
    height: 38px;
    border: none;
    border-radius: 50%;
    background: transparent;
    font-size: 26px;
    color: #666;
    cursor: pointer;
}

.phone-row__clear:hover {
    background: #e0e0e0;
}

.phone-error {
    text-align: center;
    font-size: 15px;
    color: #b23b3b;
    margin-top: 12px;
    min-height: 20px;
}

.phone-submit {
    margin-top: 26px;
}
</style>
