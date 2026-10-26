<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue';

const props = defineProps({
    camera: { type: Object, required: true },
});

const emit = defineEmits(['captured', 'skip']);

const videoEl = ref(null);
const faceInFrame = ref(null);
let pollTimer = null;
let polling = false;

onMounted(() => {
    if (videoEl.value && props.camera.stream.value) {
        videoEl.value.srcObject = props.camera.stream.value;
        videoEl.value.play().catch(() => {});
    }

    pollTimer = setInterval(async () => {
        if (polling) {
            return;
        }

        polling = true;

        try {
            faceInFrame.value = await props.camera.hasFace();
        } finally {
            polling = false;
        }
    }, 700);
});

onBeforeUnmount(() => {
    clearInterval(pollTimer);
});

async function shoot() {
    const shot = await props.camera.capture();

    if (!shot) {
        emit('skip');

        return;
    }

    shot.manual = true;
    emit('captured', shot);
}
</script>

<template>
    <div class="terminal-screen">
        <div class="terminal-screen__title">Не удалось распознать лицо</div>
        <div class="terminal-screen__subtitle">Встаньте в кадр и коснитесь кнопки - мы сделаем фото вручную</div>

        <div class="manual-preview" :class="{ 'manual-preview--ok': faceInFrame === true }">
            <video ref="videoEl" class="manual-preview__video" playsinline muted autoplay></video>

            <div class="manual-preview__status">
                <span v-if="faceInFrame === true">Лицо в кадре</span>
                <span v-else>Ищем лицо в кадре…</span>
            </div>
        </div>

        <button
            type="button"
            class="terminal-btn-primary manual-shoot"
            :disabled="faceInFrame !== true"
            @click="shoot"
        >Сделать фото</button>
    </div>
</template>

<style scoped>
.manual-preview {
    position: relative;
    width: 100%;
    max-width: 420px;
    margin-top: 24px;
    border-radius: 18px;
    overflow: hidden;
    border: 3px solid #c7d0d8;
    background: #1e1e2e;
}

.manual-preview--ok {
    border-color: #3fae6a;
}

.manual-preview__video {
    display: block;
    width: 100%;
    aspect-ratio: 4 / 3;
    object-fit: cover;
    transform: scaleX(-1);
}

.manual-preview__status {
    position: absolute;
    left: 50%;
    bottom: 12px;
    transform: translateX(-50%);
    padding: 6px 16px;
    border-radius: 16px;
    background: rgba(30, 30, 46, 0.72);
    font-size: 14px;
    color: #fff;
    white-space: nowrap;
}

.manual-preview--ok .manual-preview__status {
    background: rgba(38, 132, 77, 0.85);
}

.manual-shoot {
    margin-top: 24px;
}
</style>
