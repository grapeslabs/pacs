import { ref } from 'vue';

const SHARPNESS_SCALE_WIDTH = 160;
const SHARPNESS_SCALE_HEIGHT = 120;
const DETECT_SCALE_WIDTH = 480;
const DETECT_SCALE_HEIGHT = 360;
const DETECTOR_INPUT_SIZE = 320;
const DETECTOR_SCORE = 0.3;
const MIN_SHARPNESS_RATIO = 0.35;

export function useCamera() {
    const video = ref(null);
    const stream = ref(null);
    const sharpnessCanvas = document.createElement('canvas');
    const detectCanvas = document.createElement('canvas');

    let faceapi = null;
    let detectorReady = false;
    let detectorLoading = null;

    function loadDetector() {
        if (detectorReady) {
            return Promise.resolve(true);
        }

        if (!detectorLoading) {
            detectorLoading = import('@vladmandic/face-api')
                .then(async (mod) => {
                    await mod.nets.tinyFaceDetector.loadFromUri('/models');
                    faceapi = mod;
                    detectorReady = true;
                    return true;
                })
                .catch(() => {
                    detectorLoading = null;
                    return false;
                });
        }

        return detectorLoading;
    }

    async function detectFaces() {
        if (!detectorReady) {
            return null;
        }

        try {
            const result = await faceapi.detectAllFaces(
                detectCanvas,
                new faceapi.TinyFaceDetectorOptions({ inputSize: DETECTOR_INPUT_SIZE, scoreThreshold: DETECTOR_SCORE })
            );

            return result.length;
        } catch (e) {
            return null;
        }
    }

    function drawDetectFrame() {
        detectCanvas.width = DETECT_SCALE_WIDTH;
        detectCanvas.height = DETECT_SCALE_HEIGHT;
        detectCanvas.getContext('2d').drawImage(video.value, 0, 0, DETECT_SCALE_WIDTH, DETECT_SCALE_HEIGHT);
    }

    async function start() {
        if (stream.value) {
            return;
        }

        try {
            stream.value = await navigator.mediaDevices.getUserMedia({
                video: { width: { ideal: 640 }, height: { ideal: 480 } },
                audio: false,
            });

            if (video.value) {
                video.value.srcObject = stream.value;
                await video.value.play().catch(() => {});
            }

            loadDetector();
        } catch (e) {
            stream.value = null;
        }
    }

    function stop() {
        if (stream.value) {
            stream.value.getTracks().forEach((track) => track.stop());
            stream.value = null;
        }

        if (video.value) {
            video.value.srcObject = null;
        }
    }

    function computeSharpness(canvas) {
        const ctx = canvas.getContext('2d');

        if (!ctx) {
            return 0;
        }

        ctx.drawImage(video.value, 0, 0, SHARPNESS_SCALE_WIDTH, SHARPNESS_SCALE_HEIGHT);

        const { data } = ctx.getImageData(0, 0, SHARPNESS_SCALE_WIDTH, SHARPNESS_SCALE_HEIGHT);
        const gray = new Float32Array(SHARPNESS_SCALE_WIDTH * SHARPNESS_SCALE_HEIGHT);

        for (let i = 0; i < gray.length; i++) {
            gray[i] = 0.299 * data[i * 4] + 0.587 * data[i * 4 + 1] + 0.114 * data[i * 4 + 2];
        }

        let sum = 0;
        let count = 0;

        for (let y = 1; y < SHARPNESS_SCALE_HEIGHT - 1; y++) {
            for (let x = 1; x < SHARPNESS_SCALE_WIDTH - 1; x++) {
                const i = y * SHARPNESS_SCALE_WIDTH + x;
                const lap = 4 * gray[i] - gray[i - 1] - gray[i + 1] - gray[i - SHARPNESS_SCALE_WIDTH] - gray[i + SHARPNESS_SCALE_WIDTH];

                sum += lap * lap;
                count++;
            }
        }

        return count ? sum / count : 0;
    }

    async function capture() {
        if (!stream.value || !video.value || !video.value.videoWidth) {
            return null;
        }

        try {
            const canvas = document.createElement('canvas');

            canvas.width = video.value.videoWidth;
            canvas.height = video.value.videoHeight;

            const ctx = canvas.getContext('2d');

            ctx.drawImage(video.value, 0, 0);

            const sharpness = computeSharpness(sharpnessCanvas);

            drawDetectFrame();

            const faces = await detectFaces();

            const dataUrl = canvas.toDataURL('image/jpeg', 0.75);

            return {
                photo: dataUrl.slice(dataUrl.indexOf(',') + 1),
                sharpness,
                faces,
                manual: false,
            };
        } catch (e) {
            return null;
        }
    }

    async function hasFace() {
        if (!stream.value || !video.value || !video.value.videoWidth) {
            return null;
        }

        drawDetectFrame();

        const faces = await detectFaces();

        return faces === null ? null : faces > 0;
    }

    return { video, stream, start, stop, capture, hasFace };
}

export function pickSharpest(shots) {
    if (!shots.length) {
        return [];
    }

    const bySharpness = (list) => {
        const sorted = [...list].sort((a, b) => b.sharpness - a.sharpness);
        const best = sorted[0].sharpness;
        const picked = best > 0 ? sorted.filter((shot) => shot.sharpness >= best * MIN_SHARPNESS_RATIO) : [];

        return picked.length ? picked : [sorted[0]];
    };

    const withFaces = shots.filter((shot) => shot.faces !== null && shot.faces > 0);

    if (withFaces.length) {
        return bySharpness(withFaces);
    }

    if (shots.some((shot) => shot.faces !== null)) {
        const manual = shots.filter((shot) => shot.manual);

        return manual.length ? bySharpness(manual) : [];
    }

    return bySharpness(shots);
}
