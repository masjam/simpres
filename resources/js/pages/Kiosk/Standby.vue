<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Camera, CameraOff, CheckCircle2, AlertTriangle, XCircle, Sparkles, Volume2 } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    useKioskOfflineQueue,
    type BootstrapHoliday,
    type BootstrapSchedule,
    type BootstrapSpecialSchedule,
    type BootstrapStudent,
} from '@/composables/useKioskOfflineQueue';
import { useKioskPickupAnnouncer, type KioskPickupItem } from '@/composables/useKioskPickupAnnouncer';
import { useKioskSound } from '@/composables/useKioskSound';
import KioskLayout from '@/layouts/KioskLayout.vue';

type TapResponse = {
    uuid: string;
    result: string;
    result_label: string;
    message: string;
    warning: boolean;
    tapped_at: string;
    student: {
        id: number;
        name: string;
        nickname: string;
        classroom_name: string | null;
    } | null;
    attendance: {
        status: string;
        status_label: string;
        late_minutes: number;
        early_leave: boolean;
        not_checked_in: boolean;
        counts_toward_attendance: boolean;
    } | null;
};

const props = defineProps<{
    device: {
        id: number;
        name: string;
        location: string | null;
    };
    isLocalEnv: boolean;
}>();

const { playSuccess, playWarning, playError } = useKioskSound();
const {
    pendingCount,
    failedCount,
    isSyncing,
    refreshCounts,
    saveBootstrapCache,
    loadBootstrapCache,
    enqueueTap,
    markPhotoConfirmed,
    markItemFailed,
    syncPendingTaps,
} = useKioskOfflineQueue();

const isOnline = ref(typeof navigator !== 'undefined' ? navigator.onLine : true);
const isFullscreen = ref(false);
const userExitedFullscreen = ref(false);
const clockOffsetMs = ref(0);
const clockOffsetSeconds = ref(0);
const nowMs = ref(Date.now());
const mode = ref<'auto' | 'in' | 'out'>('auto');

const rfidInput = ref('');
const rfidInputRef = ref<HTMLInputElement | null>(null);
const processingTap = ref(false);
let globalKeyBuffer = '';
let globalKeyTimer: ReturnType<typeof setTimeout> | null = null;
const students = ref<BootstrapStudent[]>([]);
const schedules = ref<BootstrapSchedule[]>([]);
const specialSchedules = ref<BootstrapSpecialSchedule[]>([]);
const holidays = ref<BootstrapHoliday[]>([]);

const videoRef = ref<HTMLVideoElement | null>(null);
const canvasRef = ref<HTMLCanvasElement | null>(null);
const cameraReady = ref(false);
const cameraError = ref<string | null>(null);
let mediaStream: MediaStream | null = null;

const tapResult = ref<(TapResponse & { photoUrl: string | null; tone: 'success' | 'warning' | 'error' }) | null>(null);
let resultResetTimer: ReturnType<typeof setTimeout> | null = null;
let clockInterval: ReturnType<typeof setInterval> | null = null;
let bootstrapInterval: ReturnType<typeof setInterval> | null = null;
let syncInterval: ReturnType<typeof setInterval> | null = null;
let pickupInterval: ReturnType<typeof setInterval> | null = null;

const { currentAnnouncement, enqueue: enqueuePickups } = useKioskPickupAnnouncer();
const activePickups = ref<KioskPickupItem[]>([]);

const fetchPickupQueue = async () => {
    if (!isOnline.value) {
        return;
    }

    try {
        const res = await fetch('/api/kiosk/pickups', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) {
            return;
        }
        const data = (await res.json()) as { pickups?: KioskPickupItem[] };
        const items = Array.isArray(data.pickups) ? data.pickups : [];
        activePickups.value = items;
        if (items.length > 0) {
            enqueuePickups(items);
        }
    } catch {
        // Ignore transient network errors when polling pickup queue
    }
};

const pinModalOpen = ref(false);
const pinInput = ref('');
const pinError = ref<string | null>(null);
const pinVerified = ref(false);
const verifyingPin = ref(false);

const simModalOpen = ref(false);
const simUid = ref('');

const syncedNow = computed(() => new Date(nowMs.value + clockOffsetMs.value));

const clockTime = computed(() =>
    syncedNow.value.toLocaleTimeString('id-ID', {
        timeZone: 'Asia/Jakarta',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
    }),
);

const clockDate = computed(() =>
    syncedNow.value.toLocaleDateString('id-ID', {
        timeZone: 'Asia/Jakarta',
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }),
);

const greeting = computed(() => {
    const hour = Number(
        syncedNow.value.toLocaleTimeString('en-GB', {
            timeZone: 'Asia/Jakarta',
            hour: '2-digit',
            hour12: false,
        }),
    );

    if (hour < 11) {
        return 'Selamat Pagi!';
    }
    if (hour < 15) {
        return 'Selamat Siang!';
    }

    return 'Selamat Sore!';
});

const modeLabel = computed(() => {
    if (mode.value === 'in') {
        return 'Masuk';
    }
    if (mode.value === 'out') {
        return 'Pulang';
    }

    return 'Otomatis';
});

const focusRfidInput = () => {
    if (pinModalOpen.value || simModalOpen.value) {
        return;
    }
    nextTick(() => {
        rfidInputRef.value?.focus();
    });
};

const requestFullscreen = async () => {
    if (typeof document === 'undefined' || document.fullscreenElement) {
        return;
    }
    try {
        await document.documentElement.requestFullscreen();
    } catch {
        // Browser may require a direct user gesture before entering fullscreen
    }
};

const toggleFullscreen = async () => {
    if (typeof document === 'undefined') {
        return;
    }
    if (document.fullscreenElement) {
        userExitedFullscreen.value = true;
        await document.exitFullscreen().catch(() => undefined);
    } else {
        userExitedFullscreen.value = false;
        await requestFullscreen();
    }
    focusRfidInput();
};

const handleScreenClick = () => {
    focusRfidInput();
    if (!userExitedFullscreen.value && typeof document !== 'undefined' && !document.fullscreenElement) {
        void requestFullscreen();
    }
};

const handleFullscreenChange = () => {
    isFullscreen.value = typeof document !== 'undefined' && Boolean(document.fullscreenElement);
};

const fetchBootstrap = async () => {
    try {
        const res = await fetch('/api/kiosk/bootstrap', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) {
            return;
        }
        const data = await res.json();
        const serverMs = Date.parse(data.server_time);
        if (!Number.isNaN(serverMs)) {
            clockOffsetMs.value = serverMs - Date.now();
            clockOffsetSeconds.value = Math.round((Date.now() - serverMs) / 1000);
        }
        students.value = data.students ?? [];
        schedules.value = data.schedules ?? [];
        specialSchedules.value = data.special_schedules ?? [];
        holidays.value = data.holidays ?? [];

        await saveBootstrapCache({
            students: students.value,
            schedules: schedules.value,
            special_schedules: specialSchedules.value,
            holidays: holidays.value,
            clockOffsetMs: clockOffsetMs.value,
            clockOffsetSeconds: clockOffsetSeconds.value,
            cachedAt: Date.now(),
        });

        await syncPendingTaps();
    } catch {
        const cached = await loadBootstrapCache();
        if (cached) {
            students.value = cached.students;
            schedules.value = cached.schedules;
            specialSchedules.value = cached.special_schedules;
            holidays.value = cached.holidays;
            clockOffsetMs.value = cached.clockOffsetMs;
            clockOffsetSeconds.value = cached.clockOffsetSeconds;
        }
    }
};

const startCamera = async () => {
    if (typeof navigator === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
        cameraError.value = 'Browser tidak mendukung akses kamera.';
        return;
    }

    try {
        mediaStream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } },
            audio: false,
        });
        if (videoRef.value) {
            videoRef.value.srcObject = mediaStream;
            await videoRef.value.play();
            cameraReady.value = true;
            cameraError.value = null;
        }
    } catch {
        cameraReady.value = false;
        cameraError.value = 'Kamera tidak tersedia — presensi tetap tercatat tanpa foto.';
    }
};

const capturePhotoBlob = (): Promise<{ blob: Blob | null; previewUrl: string | null }> =>
    new Promise((resolve) => {
        if (!cameraReady.value || !videoRef.value || !canvasRef.value) {
            resolve({ blob: null, previewUrl: null });
            return;
        }

        const video = videoRef.value;
        const canvas = canvasRef.value;
        canvas.width = video.videoWidth || 480;
        canvas.height = video.videoHeight || 360;
        const ctx = canvas.getContext('2d');
        if (!ctx) {
            resolve({ blob: null, previewUrl: null });
            return;
        }

        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        canvas.toBlob(
            (blob) => {
                const previewUrl = blob ? URL.createObjectURL(blob) : null;
                resolve({ blob, previewUrl });
            },
            'image/jpeg',
            0.82,
        );
    });

const uploadPhotoWithQueueTracking = async (uuid: string, blob: Blob) => {
    try {
        const formData = new FormData();
        formData.append('photo', blob, `${uuid}.jpg`);
        const res = await fetch(`/api/kiosk/tap/${uuid}/photo`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            body: formData,
        });

        if (res.ok) {
            const data = (await res.json()) as { photo_uploaded?: boolean };
            if (data.photo_uploaded) {
                await markPhotoConfirmed(uuid);
                return;
            }
        }

        await markItemFailed(uuid, `Gagal unggah foto (HTTP ${res.status})`);
    } catch {
        await markItemFailed(uuid, 'Gagal mengunggah foto ke server.');
    }
};

const showTapResultCard = (
    payload: TapResponse & { photoUrl: string | null; tone: 'success' | 'warning' | 'error' },
) => {
    if (tapResult.value?.photoUrl) {
        URL.revokeObjectURL(tapResult.value.photoUrl);
    }

    tapResult.value = payload;

    if (payload.tone === 'success') {
        playSuccess();
    } else if (payload.tone === 'warning') {
        playWarning();
    } else {
        playError();
    }

    if (resultResetTimer) {
        clearTimeout(resultResetTimer);
    }
    resultResetTimer = setTimeout(() => {
        if (tapResult.value?.photoUrl) {
            URL.revokeObjectURL(tapResult.value.photoUrl);
        }
        tapResult.value = null;
    }, 4500);
};

const handleOfflineTap = async (
    uuid: string,
    uid: string,
    tappedAt: string,
    blob: Blob | null,
    previewUrl: string | null,
) => {
    await enqueueTap({
        uuid,
        uid,
        tapped_at: tappedAt,
        clock_offset_seconds: clockOffsetSeconds.value,
        mode: mode.value,
        photoBlob: blob,
    });

    const cachedStudent = students.value.find((s) => s.uid === uid) ?? null;

    showTapResultCard({
        uuid,
        result: cachedStudent ? 'offline_queued' : 'offline_unknown',
        result_label: 'Tersimpan Offline',
        message: cachedStudent
            ? 'Tersimpan di antrean offline — akan disinkronkan otomatis saat terhubung.'
            : 'Kartu tidak ada di cache offline — tetap diantrekan untuk verifikasi server.',
        warning: !cachedStudent,
        tapped_at: tappedAt,
        student: cachedStudent
            ? {
                  id: cachedStudent.student_id,
                  name: cachedStudent.name,
                  nickname: cachedStudent.nickname,
                  classroom_name: cachedStudent.classroom_name,
              }
            : null,
        attendance: null,
        photoUrl: previewUrl,
        tone: cachedStudent ? 'success' : 'warning',
    });
};

const resolveTone = (data: TapResponse): 'success' | 'warning' | 'error' => {
    if (data.result === 'unknown_card' || data.result === 'inactive_card') {
        return 'error';
    }
    if (data.warning || data.attendance?.status === 'late') {
        return 'warning';
    }

    return 'success';
};

const generateUuid = (): string => {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0;
        const v = c === 'x' ? r : (r & 0x3) | 0x8;
        return v.toString(16);
    });
};

const processTap = async (rawUid: string) => {
    const uid = rawUid.trim();
    if (!uid || processingTap.value) {
        return;
    }

    processingTap.value = true;
    rfidInput.value = '';
    globalKeyBuffer = '';

    const uuid = generateUuid();
    const tappedAt = new Date(Date.now() + clockOffsetMs.value).toISOString();
    const { blob, previewUrl } = await capturePhotoBlob();

    try {
        if (!isOnline.value) {
            await handleOfflineTap(uuid, uid, tappedAt, blob, previewUrl);
            return;
        }

        const res = await fetch('/api/kiosk/tap', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
            body: JSON.stringify({
                uuid,
                uid,
                tapped_at: tappedAt,
                clock_offset_seconds: clockOffsetSeconds.value,
                mode: mode.value,
            }),
        });

        if (res.status >= 500) {
            await handleOfflineTap(uuid, uid, tappedAt, blob, previewUrl);
            return;
        }

        if (!res.ok) {
            const errBody = await res.json().catch(() => ({}));
            showTapResultCard({
                uuid,
                result: 'error',
                result_label: res.status === 401 ? 'Perangkat Belum Terotorisasi' : 'Tap Gagal',
                message:
                    errBody.message ??
                    (res.status === 401
                        ? 'Token perangkat kiosk tidak valid atau telah dicabut. Silakan pairing ulang.'
                        : `Gagal memproses tap (HTTP ${res.status}).`),
                warning: false,
                tapped_at: tappedAt,
                student: null,
                attendance: null,
                photoUrl: previewUrl,
                tone: 'error',
            });
            return;
        }

        const data: TapResponse = await res.json();
        const tone = resolveTone(data);

        showTapResultCard({
            ...data,
            photoUrl: previewUrl,
            tone,
        });

        if (blob) {
            await enqueueTap({
                uuid: data.uuid,
                uid,
                tapped_at: tappedAt,
                clock_offset_seconds: clockOffsetSeconds.value,
                mode: mode.value,
                photoBlob: blob,
                tapSynced: true,
            });
            void uploadPhotoWithQueueTracking(data.uuid, blob);
        }
    } catch {
        await handleOfflineTap(uuid, uid, tappedAt, blob, previewUrl);
    } finally {
        processingTap.value = false;
        focusRfidInput();
    }
};

const handleRfidSubmit = () => {
    void processTap(rfidInput.value);
};

const openModePinModal = () => {
    pinInput.value = '';
    pinError.value = null;
    pinVerified.value = false;
    pinModalOpen.value = true;
};

const submitPin = async () => {
    pinError.value = null;
    verifyingPin.value = true;

    try {
        const res = await fetch('/api/kiosk/verify-pin', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
            body: JSON.stringify({ pin: pinInput.value }),
        });

        if (!res.ok) {
            const err = await res.json().catch(() => ({}));
            pinError.value = err.message ?? 'PIN petugas tidak valid.';
            return;
        }

        pinVerified.value = true;
    } finally {
        verifyingPin.value = false;
    }
};

const selectMode = (nextMode: 'auto' | 'in' | 'out') => {
    mode.value = nextMode;
    pinModalOpen.value = false;
    focusRfidInput();
};

const submitSimulation = () => {
    if (!simUid.value.trim()) {
        return;
    }
    const uid = simUid.value.trim();
    simModalOpen.value = false;
    void processTap(uid);
};

const handleOnline = () => {
    isOnline.value = true;
    void fetchBootstrap();
    void syncPendingTaps();
};

const handleOffline = () => {
    isOnline.value = false;
};

const handleGlobalKeydown = (e: KeyboardEvent) => {
    if (pinModalOpen.value || simModalOpen.value) {
        return;
    }

    if (document.activeElement === rfidInputRef.value) {
        return;
    }

    if (e.key === 'Enter') {
        if (globalKeyBuffer.trim() !== '') {
            e.preventDefault();
            const uid = globalKeyBuffer.trim();
            globalKeyBuffer = '';
            void processTap(uid);
        }
        return;
    }

    if (e.key.length === 1 && /^[0-9a-zA-Z]$/.test(e.key)) {
        globalKeyBuffer += e.key;
        if (globalKeyTimer) {
            clearTimeout(globalKeyTimer);
        }
        globalKeyTimer = setTimeout(() => {
            globalKeyBuffer = '';
        }, 1500);
    }
};

onMounted(async () => {
    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);
    window.addEventListener('keydown', handleGlobalKeydown);
    document.addEventListener('fullscreenchange', handleFullscreenChange);

    if ('serviceWorker' in navigator) {
        void navigator.serviceWorker.register('/sw.js').catch(() => undefined);
    }

    void requestFullscreen();

    const cached = await loadBootstrapCache();
    if (cached) {
        students.value = cached.students;
        schedules.value = cached.schedules;
        specialSchedules.value = cached.special_schedules;
        holidays.value = cached.holidays;
        clockOffsetMs.value = cached.clockOffsetMs;
        clockOffsetSeconds.value = cached.clockOffsetSeconds;
    }
    await refreshCounts();

    clockInterval = setInterval(() => {
        nowMs.value = Date.now();
    }, 1000);

    bootstrapInterval = setInterval(() => {
        if (isOnline.value) {
            void fetchBootstrap();
        }
    }, 5 * 60 * 1000);

    syncInterval = setInterval(() => {
        if (isOnline.value && pendingCount.value > 0) {
            void syncPendingTaps();
        }
    }, 30 * 1000);

    pickupInterval = setInterval(() => {
        if (isOnline.value) {
            void fetchPickupQueue();
        }
    }, 5_000);

    if (isOnline.value) {
        void fetchBootstrap();
        void fetchPickupQueue();
    }
    void startCamera();
    focusRfidInput();
});

onBeforeUnmount(() => {
    window.removeEventListener('online', handleOnline);
    window.removeEventListener('offline', handleOffline);
    window.removeEventListener('keydown', handleGlobalKeydown);
    document.removeEventListener('fullscreenchange', handleFullscreenChange);
    if (globalKeyTimer) {
        clearTimeout(globalKeyTimer);
    }
    if (clockInterval) {
        clearInterval(clockInterval);
    }
    if (bootstrapInterval) {
        clearInterval(bootstrapInterval);
    }
    if (syncInterval) {
        clearInterval(syncInterval);
    }
    if (pickupInterval) {
        clearInterval(pickupInterval);
    }
    if (resultResetTimer) {
        clearTimeout(resultResetTimer);
    }
    if (mediaStream) {
        mediaStream.getTracks().forEach((t) => t.stop());
    }
});
</script>

<template>
    <Head title="Kiosk Presensi" />

    <div @click="handleScreenClick">
        <KioskLayout
            :device-name="device.name"
            :device-location="device.location"
            :is-online="isOnline"
            :mode-label="modeLabel"
            :clock-time="clockTime"
            :clock-date="clockDate"
            :pending-count="pendingCount"
            :failed-count="failedCount"
            :is-syncing="isSyncing"
            :is-fullscreen="isFullscreen"
            @open-mode-pin="openModePinModal"
            @sync-now="syncPendingTaps"
            @toggle-fullscreen="toggleFullscreen"
        >
            <!-- Auto-focused RFID keyboard listener -->
            <form @submit.prevent="handleRfidSubmit" class="pointer-events-none fixed top-0 left-0 h-1 w-1 opacity-0">
                <input
                    ref="rfidInputRef"
                    v-model="rfidInput"
                    type="text"
                    inputmode="numeric"
                    autocomplete="off"
                    aria-label="Input UID Kartu RFID"
                    @keydown.enter.prevent="handleRfidSubmit"
                    @blur="focusRfidInput"
                />
                <button type="submit" tabindex="-1" aria-hidden="true" />
            </form>

            <div
                v-if="activePickups.length > 0"
                class="mb-4 flex w-full max-w-5xl flex-wrap items-center gap-2 rounded-2xl border-2 border-amber-300/80 bg-amber-50/95 px-4 py-2.5 text-amber-950 shadow-md backdrop-blur"
            >
                <div class="inline-flex items-center gap-1.5 text-xs font-extrabold uppercase tracking-wide text-amber-800">
                    <Volume2 class="h-4 w-4 animate-pulse" />
                    <span>Panggilan Penjemputan</span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        v-for="item in activePickups.slice(0, 5)"
                        :key="item.id"
                        class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold transition"
                        :class="
                            currentAnnouncement?.id === item.id
                                ? 'bg-amber-500 text-white shadow-sm'
                                : 'bg-white text-amber-900 ring-1 ring-amber-300'
                        "
                    >
                        <span>{{ item.nickname }}</span>
                        <span v-if="item.classroom_name" class="opacity-80">· {{ item.classroom_name }}</span>
                    </span>
                </div>
            </div>

            <div class="grid w-full max-w-5xl items-center gap-6 md:grid-cols-12">
                <!-- Left: Webcam preview -->
                <div class="md:col-span-5">
                    <div class="overflow-hidden rounded-3xl border-4 border-white/80 bg-slate-900 shadow-xl">
                        <div class="relative aspect-[4/3] w-full">
                            <video
                                ref="videoRef"
                                autoplay
                                muted
                                playsinline
                                class="h-full w-full -scale-x-100 object-cover"
                                :class="{ 'opacity-0': !cameraReady }"
                            />
                            <div
                                v-if="!cameraReady"
                                class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-slate-800 p-4 text-center text-white"
                            >
                                <CameraOff class="h-10 w-10 text-amber-300" />
                                <p class="text-sm font-semibold">
                                    {{ cameraError ?? 'Menghubungkan kamera...' }}
                                </p>
                            </div>
                            <div
                                v-else
                                class="absolute top-3 left-3 inline-flex items-center gap-1.5 rounded-full bg-emerald-500/90 px-3 py-1 text-xs font-bold text-white"
                            >
                                <Camera class="h-3.5 w-3.5" />
                                Kamera Siap
                            </div>
                        </div>
                    </div>
                    <canvas ref="canvasRef" class="hidden" />
                </div>

                <!-- Right: Standby Greeting or Tap Result Card -->
                <div class="md:col-span-7">
                    <div
                        v-if="!tapResult"
                        class="flex flex-col items-center justify-center rounded-3xl border-4 border-white/85 bg-white/90 p-8 text-center shadow-xl backdrop-blur"
                    >
                        <!-- Friendly Original Mascot SVG -->
                        <div class="mb-4 animate-bounce">
                            <svg width="96" height="96" viewBox="0 0 96 96" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <circle cx="48" cy="48" r="44" fill="#38BDF8" />
                                <circle cx="48" cy="52" r="34" fill="#FEF08A" />
                                <circle cx="36" cy="46" r="6" fill="#0F172A" />
                                <circle cx="60" cy="46" r="6" fill="#0F172A" />
                                <circle cx="38" cy="44" r="2" fill="#FFFFFF" />
                                <circle cx="62" cy="44" r="2" fill="#FFFFFF" />
                                <path d="M36 60C40 67 56 67 60 60" stroke="#0F172A" stroke-width="4" stroke-linecap="round" />
                                <circle cx="28" cy="54" r="4" fill="#FB7185" fill-opacity="0.6" />
                                <circle cx="68" cy="54" r="4" fill="#FB7185" fill-opacity="0.6" />
                            </svg>
                        </div>
                        <p class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-4 py-1 text-sm font-extrabold text-amber-800">
                            <Sparkles class="h-4 w-4" />
                            {{ greeting }}
                        </p>
                        <h1 class="mt-3 text-3xl font-black tracking-tight text-slate-900 md:text-4xl">
                            Silakan Tap Kartu Pelajar
                        </h1>
                        <p class="mt-2 max-w-md text-base font-medium text-slate-600">
                            Tempelkan kartumu di alat pembaca dan tersenyumlah ke arah kamera.
                        </p>
                    </div>

                    <div
                        v-else
                        class="rounded-3xl border-4 p-7 shadow-xl transition-all"
                        :class="{
                            'border-emerald-400 bg-emerald-50 text-emerald-950': tapResult.tone === 'success',
                            'border-amber-400 bg-amber-50 text-amber-950': tapResult.tone === 'warning',
                            'border-rose-400 bg-rose-50 text-rose-950': tapResult.tone === 'error',
                        }"
                    >
                        <div class="flex flex-col items-center gap-5 sm:flex-row sm:items-start">
                            <div class="h-28 w-28 shrink-0 overflow-hidden rounded-2xl border-2 border-white bg-white shadow">
                                <img
                                    v-if="tapResult.photoUrl"
                                    :src="tapResult.photoUrl"
                                    alt="Foto siswa"
                                    class="h-full w-full -scale-x-100 object-cover"
                                />
                                <div v-else class="flex h-full w-full items-center justify-center bg-slate-100 text-3xl font-black text-slate-400">
                                    {{ tapResult.student?.nickname?.slice(0, 1) ?? '?' }}
                                </div>
                            </div>

                            <div class="flex-1 text-center sm:text-left">
                                <div class="flex flex-wrap items-center justify-center gap-2 sm:justify-start">
                                    <CheckCircle2 v-if="tapResult.tone === 'success'" class="h-7 w-7 text-emerald-600" />
                                    <AlertTriangle v-else-if="tapResult.tone === 'warning'" class="h-7 w-7 text-amber-600" />
                                    <XCircle v-else class="h-7 w-7 text-rose-600" />

                                    <span class="rounded-full bg-white/80 px-3 py-1 text-xs font-extrabold uppercase tracking-wide">
                                        {{ tapResult.attendance?.status_label ?? tapResult.result_label }}
                                    </span>
                                </div>

                                <h2 class="mt-2 text-2xl font-black tracking-tight md:text-3xl">
                                    {{ tapResult.student?.name ?? 'Kartu Tidak Dikenal' }}
                                </h2>
                                <p v-if="tapResult.student?.classroom_name" class="text-base font-bold opacity-80">
                                    Kelas {{ tapResult.student.classroom_name }}
                                </p>
                                <p class="mt-2 text-base font-semibold">
                                    {{ tapResult.message }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <template #footer-actions>
                <div class="flex items-center gap-2">
                    <Button
                        v-if="isLocalEnv"
                        type="button"
                        size="sm"
                        variant="secondary"
                        class="rounded-xl font-bold"
                        @click.stop="simModalOpen = true"
                    >
                        Simulasi Tap (Lokal)
                    </Button>
                </div>
            </template>
        </KioskLayout>
    </div>

    <!-- PIN Officer Mode Dialog -->
    <Dialog :open="pinModalOpen" @update:open="(val) => { pinModalOpen = val; if (!val) focusRfidInput(); }">
        <DialogContent class="sm:max-w-sm">
            <DialogHeader>
                <DialogTitle>Ubah Mode Kiosk</DialogTitle>
                <DialogDescription>
                    Masukkan PIN petugas untuk mengganti mode masuk/pulang.
                </DialogDescription>
            </DialogHeader>

            <form v-if="!pinVerified" @submit.prevent="submitPin" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="officer_pin">PIN Petugas</Label>
                    <Input
                        id="officer_pin"
                        v-model="pinInput"
                        type="password"
                        inputmode="numeric"
                        placeholder="Masukkan 4-8 digit PIN"
                        required
                    />
                    <p v-if="pinError" class="text-xs text-destructive">{{ pinError }}</p>
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="pinModalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="verifyingPin">Verifikasi</Button>
                </DialogFooter>
            </form>

            <div v-else class="grid gap-2">
                <Button variant="outline" @click="selectMode('auto')">Mode Otomatis (Sesuai Jadwal)</Button>
                <Button variant="outline" @click="selectMode('in')">Mode Masuk Saja</Button>
                <Button variant="outline" @click="selectMode('out')">Mode Pulang Saja</Button>
            </div>
        </DialogContent>
    </Dialog>

    <!-- Local Simulation Dialog -->
    <Dialog v-if="isLocalEnv" :open="simModalOpen" @update:open="(val) => { simModalOpen = val; if (!val) focusRfidInput(); }">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Simulasi Tap RFID (Lokal)</DialogTitle>
                <DialogDescription>
                    Pilih siswa terdaftar atau ketik UID 10 digit untuk menguji tap tanpa reader fisik.
                </DialogDescription>
            </DialogHeader>
            <form @submit.prevent="submitSimulation" class="grid gap-3">
                <div v-if="students.length > 0" class="grid gap-1.5">
                    <Label for="sim_student">Pilih Siswa</Label>
                    <select
                        id="sim_student"
                        v-model="simUid"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                    >
                        <option value="">-- Pilih Siswa --</option>
                        <option v-for="s in students.slice(0, 50)" :key="s.uid" :value="s.uid">
                            {{ s.name }} ({{ s.classroom_name ?? '-' }}) — {{ s.uid }}
                        </option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <Label for="sim_uid">Atau Ketik UID 10 Digit</Label>
                    <Input id="sim_uid" v-model="simUid" placeholder="0012345678" required />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="simModalOpen = false">Batal</Button>
                    <Button type="submit">Kirim Simulasi Tap</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
