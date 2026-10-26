<script setup>
import { ref, watch, onMounted, onBeforeUnmount } from 'vue';
import axios from 'axios';

import PairingScreen from './PairingScreen.vue';
import WelcomeScreen from './WelcomeScreen.vue';
import PhoneInputScreen from './PhoneInputScreen.vue';
import CodeVerifyScreen from './CodeVerifyScreen.vue';
import AccessGrantedScreen from './AccessGrantedScreen.vue';
import PhoneNotFoundScreen from './PhoneNotFoundScreen.vue';
import DisabledScreen from './DisabledScreen.vue';
import ManualPhotoScreen from './ManualPhotoScreen.vue';
import IdleOverlay from './IdleOverlay.vue';
import { useCamera, pickSharpest } from './useCamera';

const TOKEN_KEY = 'guest_terminal_token';
const IDLE_TIMEOUT_MS = 90000;
const IDLE_WARN_AFTER_MS = 80000;
const MAX_PHOTOS = 8;
const RECHECK_INTERVAL_MS = 5000;

const screen = ref('loading');
const deviceName = ref('');
const currentPhone = ref('');
const guest = ref(null);
const phoneError = ref('');
const phoneSending = ref(false);
const recallSending = ref(false);
const codeErrorNonce = ref(0);
const codeRestartNonce = ref(0);

const camera = useCamera();
const video = camera.video;
const photos = ref([]);

const api = axios.create({ baseURL: '/api/v1/guest-terminal' });

api.interceptors.request.use((config) => {
    const token = localStorage.getItem(TOKEN_KEY);

    if (token) {
        config.headers['X-Device-Token'] = token;
    }

    return config;
});

api.interceptors.response.use(
    (response) => response,
    (error) => {
        const status = error.response ? error.response.status : 0;
        const message = error.response && error.response.data ? error.response.data.message : '';

        if (status === 401) {
            error.handled = true;
            forgetDevice();
        } else if (status === 403 && message === 'Устройство деактивировано') {
            error.handled = true;
            markDisabled();
        }

        return Promise.reject(error);
    }
);

function forgetDevice() {
    stopHeartbeat();
    localStorage.removeItem(TOKEN_KEY);
    camera.stop();
    photos.value = [];
    guest.value = null;
    screen.value = 'pairing';
}

function markDisabled() {
    camera.stop();
    photos.value = [];
    guest.value = null;
    screen.value = 'disabled';
    startHeartbeat();
}

async function loadConfig() {
    try {
        const { data } = await api.get('/config');

        deviceName.value = data.device.name;
        screen.value = 'welcome';
        startHeartbeat();
    } catch (e) {
        if (screen.value === 'loading') {
            setTimeout(loadConfig, 5000);
        }
    }
}

async function checkStatus() {
    try {
        const { data } = await api.get('/config');

        if (screen.value === 'loading' || screen.value === 'disabled') {
            deviceName.value = data.device.name;
            screen.value = 'welcome';
        }
    } catch (e) {}
}

function resetToWelcome() {
    clearIdleTimers();
    camera.stop();
    photos.value = [];
    guest.value = null;
    currentPhone.value = '';
    phoneError.value = '';
    screen.value = 'welcome';
}

async function capturePhoto() {
    const shot = await camera.capture();

    if (shot && photos.value.length < MAX_PHOTOS) {
        photos.value.push(shot);
    }
}

function onPaired(token) {
    localStorage.setItem(TOKEN_KEY, token);

    loadConfig();
}

function onWelcomeStart() {
    photos.value = [];
    camera.start();
    screen.value = 'phone';
}

async function onPhoneSubmit(digits) {
    if (phoneSending.value) {
        return;
    }

    phoneSending.value = true;
    phoneError.value = '';
    currentPhone.value = digits;

    try {
        await api.post('/guests/auth', { phone: '7' + digits });

        screen.value = 'code';
    } catch (e) {
        if (e.handled) {
            return;
        }

        const status = e.response ? e.response.status : 0;

        if (status === 429) {
            phoneError.value = 'Слишком много попыток. Попробуйте позже.';
            return;
        }

        if (status > 0) {
            screen.value = 'notfound';
        }
    } finally {
        phoneSending.value = false;
    }
}

async function onRecall() {
    if (recallSending.value) {
        return;
    }

    recallSending.value = true;

    try {
        await api.post('/guests/auth', { phone: '7' + currentPhone.value });

        codeRestartNonce.value++;
    } catch (e) {
        codeErrorNonce.value++;
    } finally {
        recallSending.value = false;
    }
}

function onCodeBack() {
    photos.value = [];
    phoneError.value = '';
    screen.value = 'phone';
}

async function onCodeSubmit(code) {
    try {
        const { data } = await api.post('/guests/confirm', {
            phone: '7' + currentPhone.value,
            code,
        });

        if (data.status === 'accepted') {
            guest.value = data.guest_data;

            if (photos.value.length && !pickSharpest(photos.value).length) {
                screen.value = 'manual';

                return;
            }

            screen.value = 'granted';
            uploadPhotos(data.guest_data.id);
        } else {
            codeErrorNonce.value++;
        }
    } catch (e) {
        codeErrorNonce.value++;
    }
}

function onManualCapture(shot) {
    photos.value = [shot];
    screen.value = 'granted';
    uploadPhotos(guest.value.id);
}

function onNotFoundBack() {
    photos.value = [];
    screen.value = 'phone';
}

function onManualSkip() {
    screen.value = 'granted';
}

async function uploadPhotos(guestId) {
    const picked = pickSharpest(photos.value);

    if (!picked.length) {
        return;
    }

    try {
        await api.post(`/guests/${guestId}/photos`, {
            photos: picked.map((shot) => ({ photo: shot.photo })),
        });
    } catch (e) {}
}

let idleTimer = null;
let warnTimer = null;
let countdownTimer = null;
let heartbeatTimer = null;

const idleWarning = ref(false);
const idleCountdown = ref(0);

function stopIdleWarning() {
    if (countdownTimer) {
        clearInterval(countdownTimer);
        countdownTimer = null;
    }

    idleWarning.value = false;
}

function startIdleWarning() {
    idleWarning.value = true;
    idleCountdown.value = Math.ceil((IDLE_TIMEOUT_MS - IDLE_WARN_AFTER_MS) / 1000);

    countdownTimer = setInterval(() => {
        idleCountdown.value--;

        if (idleCountdown.value <= 0) {
            resetToWelcome();
        }
    }, 1000);
}

function clearIdleTimers() {
    clearTimeout(idleTimer);
    clearTimeout(warnTimer);
    stopIdleWarning();
}

function scheduleIdle() {
    if (['welcome', 'pairing', 'disabled', 'loading'].includes(screen.value)) {
        clearIdleTimers();

        return;
    }

    clearTimeout(idleTimer);
    clearTimeout(warnTimer);
    idleTimer = setTimeout(resetToWelcome, IDLE_TIMEOUT_MS);
    warnTimer = setTimeout(startIdleWarning, IDLE_WARN_AFTER_MS);
}

function onUserActivity() {
    clearIdleTimers();
    scheduleIdle();
}

watch(screen, () => {
    scheduleIdle();
});

function startHeartbeat() {
    if (heartbeatTimer) {
        return;
    }

    heartbeatTimer = setInterval(checkStatus, RECHECK_INTERVAL_MS);
}

function stopHeartbeat() {
    if (heartbeatTimer) {
        clearInterval(heartbeatTimer);
        heartbeatTimer = null;
    }
}

onMounted(() => {
    window.addEventListener('pointerdown', onUserActivity, true);
    window.addEventListener('keydown', onUserActivity, true);

    if (!localStorage.getItem(TOKEN_KEY)) {
        screen.value = 'pairing';

        return;
    }

    loadConfig();
});

onBeforeUnmount(() => {
    clearIdleTimers();
    stopHeartbeat();
    window.removeEventListener('pointerdown', onUserActivity, true);
    window.removeEventListener('keydown', onUserActivity, true);
    camera.stop();
});
</script>

<template>
    <div class="terminal">
        <video ref="video" class="terminal__camera" playsinline muted></video>

        <PairingScreen v-if="screen === 'pairing'" @paired="onPaired" />
        <WelcomeScreen v-else-if="screen === 'welcome'" @start="onWelcomeStart" />
        <DisabledScreen v-else-if="screen === 'disabled'" @retry="loadConfig" />
        <PhoneInputScreen
            v-else-if="screen === 'phone'"
            :error="phoneError"
            :sending="phoneSending"
            @capture="capturePhoto"
            @submit="onPhoneSubmit"
        />
        <CodeVerifyScreen
            v-else-if="screen === 'code'"
            :phone="currentPhone"
            :error-nonce="codeErrorNonce"
            :restart-nonce="codeRestartNonce"
            :sending="recallSending"
            @capture="capturePhoto"
            @submit="onCodeSubmit"
            @recall="onRecall"
            @back="onCodeBack"
        />
        <AccessGrantedScreen
            v-else-if="screen === 'granted'"
            :guest="guest"
            @done="resetToWelcome"
        />
        <ManualPhotoScreen
            v-else-if="screen === 'manual'"
            :camera="camera"
            @captured="onManualCapture"
            @skip="onManualSkip"
        />
        <PhoneNotFoundScreen
            v-else-if="screen === 'notfound'"
            :phone="currentPhone"
            @back="onNotFoundBack"
        />

        <div v-else class="terminal__loading">Загрузка…</div>

        <IdleOverlay v-if="idleWarning" :seconds="idleCountdown" />
    </div>
</template>

<style>
@font-face {
    font-family: 'Mulish';
    src: url('/fonts/Mulish-Regular.ttf') format('truetype');
    font-weight: 400;
    font-display: swap;
}

@font-face {
    font-family: 'Mulish';
    src: url('/fonts/Mulish-SemiBold.ttf') format('truetype');
    font-weight: 600;
    font-display: swap;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html,
body {
    height: 100%;
    overflow: hidden;
}

body {
    font-family: 'Mulish', 'Segoe UI', sans-serif;
    color: #1e1e1e;
    background: #fff;
    touch-action: manipulation;
    -webkit-user-select: none;
    user-select: none;
}

.terminal {
    position: relative;
    width: 100%;
    height: 100dvh;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}

.terminal__camera {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
    pointer-events: none;
}

.terminal__loading {
    font-size: 20px;
    color: #7f7f9d;
}

.terminal-screen {
    width: 100%;
    max-width: 560px;
    height: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 24px;
}

.terminal-screen__title {
    text-align: center;
    font-size: 24px;
    font-weight: 600;
    color: #222;
}

.terminal-screen__subtitle {
    text-align: center;
    font-size: 16px;
    color: #666;
    margin-top: 6px;
}

.terminal-bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-top: 20px;
}

.terminal-btn-ghost {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    min-height: 48px;
    padding: 0 20px;
    background: #f9fafc;
    border: 2px solid #c7d0d8;
    border-radius: 24px;
    font-family: inherit;
    font-size: 16px;
    color: #333;
    cursor: pointer;
}

.terminal-btn-ghost:hover {
    background: #eef1f6;
}

.terminal-btn-primary {
    width: 100%;
    min-height: 64px;
    border: none;
    border-radius: 32px;
    background: linear-gradient(#7e92f8, #768af4, #6972f0);
    font-family: inherit;
    font-size: 20px;
    font-weight: 600;
    color: #fff;
    cursor: pointer;
}

.terminal-btn-primary:disabled {
    background: #ccc;
    color: #666;
    cursor: default;
}

.terminal-btn-primary:not(:disabled):active {
    background: linear-gradient(#6d81e6, #667ae0, #5a62d8);
}
</style>
