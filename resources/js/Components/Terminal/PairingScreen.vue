<script setup>
import { ref, watch } from 'vue';
import axios from 'axios';

import NumPad from './NumPad.vue';

const emit = defineEmits(['paired']);

const code = ref('');
const error = ref('');
const loading = ref(false);

const submit = async () => {
    if (loading.value) {
        return;
    }

    loading.value = true;
    error.value = '';

    try {
        const { data } = await axios.post('/api/v1/guest-terminal/pairing', { code: code.value });

        emit('paired', data.token);
    } catch (e) {
        const status = e.response ? e.response.status : 0;

        if (status === 429) {
            error.value = 'Слишком много попыток. Попробуйте позже.';
        } else {
            error.value = 'Код не найден или истёк';
        }

        code.value = '';
    } finally {
        loading.value = false;
    }
};

const onKey = (digit) => {
    if (loading.value || code.value.length >= 8) {
        return;
    }

    error.value = '';
    code.value += digit;
};

const onBackspace = () => {
    if (!loading.value) {
        code.value = code.value.slice(0, -1);
    }
};

watch(code, (value) => {
    if (value.length === 8) {
        submit();
    }
});
</script>

<template>
    <div class="terminal-screen">
        <div class="terminal-screen__title">Введите код привязки</div>
        <div class="terminal-screen__subtitle">Код выдаёт администратор<br>в разделе «Оборудование → Гостевые терминалы»</div>

        <div class="pairing-cells">
            <span
                v-for="(_, index) in 8"
                :key="index"
                class="pairing-cells__cell"
                :class="{ 'pairing-cells__cell--filled': index < code.length }"
            >{{ code[index] || '' }}</span>
        </div>

        <div v-if="error" class="pairing-error">{{ error }}</div>

        <NumPad @key="onKey" @backspace="onBackspace" />
    </div>
</template>

<style scoped>
.pairing-cells {
    display: flex;
    justify-content: center;
    gap: 10px;
    margin-top: 28px;
    flex-wrap: wrap;
}

.pairing-cells__cell {
    width: 46px;
    height: 58px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #f9fafc;
    border: 2px solid #c7d0d8;
    border-radius: 12px;
    font-size: 24px;
    font-weight: 600;
    color: #222;
}

@media (max-width: 560px) {
    .pairing-cells__cell {
        width: calc(25% - 7.5px);
        max-width: 64px;
    }
}

.pairing-cells__cell--filled {
    border-color: #768af4;
}

.pairing-error {
    text-align: center;
    font-size: 15px;
    color: #b23b3b;
    margin-top: 14px;
    min-height: 20px;
}
</style>
