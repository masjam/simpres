import { ref } from 'vue';

export type BootstrapStudent = {
    student_id: number;
    uid: string;
    name: string;
    nickname: string;
    classroom_name: string | null;
    grade_level: number | null;
};

export type BootstrapSchedule = {
    id: number;
    day_of_week: number;
    grade_level: number;
    check_in_start: string;
    on_time_until: string;
    late_tolerance_minutes: number;
    check_out_start: string;
    check_out_end: string;
};

export type BootstrapSpecialSchedule = {
    id: number;
    date: string;
    grade_level: number | null;
    name: string;
    check_in_start: string;
    on_time_until: string;
    late_tolerance_minutes: number;
    check_out_start: string;
    check_out_end: string;
};

export type BootstrapHoliday = {
    id: number;
    date: string;
    name: string;
    grade_level: number | null;
};

export type BootstrapCachePayload = {
    students: BootstrapStudent[];
    schedules: BootstrapSchedule[];
    special_schedules: BootstrapSpecialSchedule[];
    holidays: BootstrapHoliday[];
    clockOffsetMs: number;
    clockOffsetSeconds: number;
    cachedAt: number;
};

export type QueuedTapItem = {
    uuid: string;
    uid: string;
    tapped_at: string;
    clock_offset_seconds: number;
    mode: 'auto' | 'in' | 'out';
    photoBlob: Blob | null;
    tapSynced: boolean;
    photoSynced: boolean;
    failed: boolean;
    retryCount: number;
    lastError: string | null;
    createdAt: number;
};

const DB_NAME = 'sim_kiosk_db';
const DB_VERSION = 1;
const STORE_BOOTSTRAP = 'bootstrap';
const STORE_TAP_QUEUE = 'tapQueue';

function openDatabase(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
        if (typeof window === 'undefined' || !window.indexedDB) {
            reject(new Error('IndexedDB tidak tersedia'));
            return;
        }

        const request = window.indexedDB.open(DB_NAME, DB_VERSION);

        request.onupgradeneeded = () => {
            const db = request.result;
            if (!db.objectStoreNames.contains(STORE_BOOTSTRAP)) {
                db.createObjectStore(STORE_BOOTSTRAP);
            }
            if (!db.objectStoreNames.contains(STORE_TAP_QUEUE)) {
                db.createObjectStore(STORE_TAP_QUEUE, { keyPath: 'uuid' });
            }
        };

        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error ?? new Error('Gagal membuka IndexedDB'));
    });
}

export function useKioskOfflineQueue() {
    const pendingCount = ref(0);
    const failedCount = ref(0);
    const isSyncing = ref(false);

    const refreshCounts = async () => {
        try {
            const db = await openDatabase();
            const items = await new Promise<QueuedTapItem[]>((resolve, reject) => {
                const tx = db.transaction(STORE_TAP_QUEUE, 'readonly');
                const req = tx.objectStore(STORE_TAP_QUEUE).getAll();
                req.onsuccess = () => resolve((req.result as QueuedTapItem[]) ?? []);
                req.onerror = () => reject(req.error);
            });
            pendingCount.value = items.length;
            failedCount.value = items.filter((item) => item.failed).length;
        } catch {
            // Ignore when IndexedDB is unavailable in SSR/tests
        }
    };

    const saveBootstrapCache = async (payload: BootstrapCachePayload) => {
        try {
            const db = await openDatabase();
            await new Promise<void>((resolve, reject) => {
                const tx = db.transaction(STORE_BOOTSTRAP, 'readwrite');
                tx.objectStore(STORE_BOOTSTRAP).put(payload, 'current');
                tx.oncomplete = () => resolve();
                tx.onerror = () => reject(tx.error);
            });
        } catch {
            // Ignore cache write errors
        }
    };

    const loadBootstrapCache = async (): Promise<BootstrapCachePayload | null> => {
        try {
            const db = await openDatabase();
            return await new Promise<BootstrapCachePayload | null>((resolve, reject) => {
                const tx = db.transaction(STORE_BOOTSTRAP, 'readonly');
                const req = tx.objectStore(STORE_BOOTSTRAP).get('current');
                req.onsuccess = () => resolve((req.result as BootstrapCachePayload | undefined) ?? null);
                req.onerror = () => reject(req.error);
            });
        } catch {
            return null;
        }
    };

    const putQueueItem = async (item: QueuedTapItem) => {
        const db = await openDatabase();
        await new Promise<void>((resolve, reject) => {
            const tx = db.transaction(STORE_TAP_QUEUE, 'readwrite');
            if (item.tapSynced && item.photoSynced) {
                tx.objectStore(STORE_TAP_QUEUE).delete(item.uuid);
            } else {
                tx.objectStore(STORE_TAP_QUEUE).put(item);
            }
            tx.oncomplete = () => resolve();
            tx.onerror = () => reject(tx.error);
        });
    };

    const getQueueItem = async (uuid: string): Promise<QueuedTapItem | null> => {
        const db = await openDatabase();
        return await new Promise<QueuedTapItem | null>((resolve, reject) => {
            const tx = db.transaction(STORE_TAP_QUEUE, 'readonly');
            const req = tx.objectStore(STORE_TAP_QUEUE).get(uuid);
            req.onsuccess = () => resolve((req.result as QueuedTapItem | undefined) ?? null);
            req.onerror = () => reject(req.error);
        });
    };

    const getAllQueueItems = async (): Promise<QueuedTapItem[]> => {
        const db = await openDatabase();
        const items = await new Promise<QueuedTapItem[]>((resolve, reject) => {
            const tx = db.transaction(STORE_TAP_QUEUE, 'readonly');
            const req = tx.objectStore(STORE_TAP_QUEUE).getAll();
            req.onsuccess = () => resolve((req.result as QueuedTapItem[]) ?? []);
            req.onerror = () => reject(req.error);
        });

        return items.sort((a, b) => a.createdAt - b.createdAt);
    };

    const enqueueTap = async (params: {
        uuid: string;
        uid: string;
        tapped_at: string;
        clock_offset_seconds: number;
        mode: 'auto' | 'in' | 'out';
        photoBlob: Blob | null;
        tapSynced?: boolean;
        failed?: boolean;
        lastError?: string | null;
    }) => {
        const item: QueuedTapItem = {
            uuid: params.uuid,
            uid: params.uid,
            tapped_at: params.tapped_at,
            clock_offset_seconds: params.clock_offset_seconds,
            mode: params.mode,
            photoBlob: params.photoBlob,
            tapSynced: params.tapSynced ?? false,
            photoSynced: params.photoBlob === null,
            failed: params.failed ?? false,
            retryCount: params.failed ? 1 : 0,
            lastError: params.lastError ?? null,
            createdAt: Date.now(),
        };

        await putQueueItem(item);
        await refreshCounts();
    };

    const markTapConfirmed = async (uuid: string) => {
        const item = await getQueueItem(uuid);
        if (!item) {
            return;
        }
        item.tapSynced = true;
        item.failed = false;
        item.lastError = null;
        await putQueueItem(item);
        await refreshCounts();
    };

    const markPhotoConfirmed = async (uuid: string) => {
        const item = await getQueueItem(uuid);
        if (!item) {
            return;
        }
        item.photoSynced = true;
        item.failed = false;
        item.lastError = null;
        await putQueueItem(item);
        await refreshCounts();
    };

    const markItemFailed = async (uuid: string, errorMessage: string) => {
        const item = await getQueueItem(uuid);
        if (!item) {
            return;
        }
        item.failed = true;
        item.retryCount += 1;
        item.lastError = errorMessage;
        await putQueueItem(item);
        await refreshCounts();
    };

    const syncPendingTaps = async () => {
        if (isSyncing.value || (typeof navigator !== 'undefined' && !navigator.onLine)) {
            return;
        }

        isSyncing.value = true;

        try {
            const items = await getAllQueueItems();
            if (items.length === 0) {
                await refreshCounts();
                return;
            }

            const unsyncedTaps = items.filter((item) => !item.tapSynced);
            if (unsyncedTaps.length > 0) {
                try {
                    const res = await fetch('/api/kiosk/sync-offline', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                        },
                        body: JSON.stringify({
                            taps: unsyncedTaps.map((item) => ({
                                uuid: item.uuid,
                                uid: item.uid,
                                tapped_at: item.tapped_at,
                                clock_offset_seconds: item.clock_offset_seconds,
                                mode: item.mode,
                            })),
                        }),
                    });

                    if (res.ok) {
                        const data = (await res.json()) as { results?: Array<{ uuid: string }> };
                        const confirmedUuids = new Set((data.results ?? []).map((r) => r.uuid));

                        for (const item of unsyncedTaps) {
                            if (confirmedUuids.has(item.uuid)) {
                                await markTapConfirmed(item.uuid);
                            } else {
                                await markItemFailed(item.uuid, 'UUID tidak dikonfirmasi server.');
                            }
                        }
                    } else {
                        for (const item of unsyncedTaps) {
                            await markItemFailed(item.uuid, `HTTP ${res.status}`);
                        }
                    }
                } catch {
                    for (const item of unsyncedTaps) {
                        await markItemFailed(item.uuid, 'Gagal menghubungi server.');
                    }
                }
            }

            const updatedItems = await getAllQueueItems();
            const pendingPhotos = updatedItems.filter(
                (item) => item.tapSynced && !item.photoSynced && item.photoBlob !== null,
            );

            for (const item of pendingPhotos) {
                if (!item.photoBlob) {
                    await markPhotoConfirmed(item.uuid);
                    continue;
                }

                try {
                    const formData = new FormData();
                    formData.append('photo', item.photoBlob, `${item.uuid}.jpg`);

                    const photoRes = await fetch(`/api/kiosk/tap/${item.uuid}/photo`, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' },
                        body: formData,
                    });

                    if (photoRes.ok) {
                        const photoData = (await photoRes.json()) as { photo_uploaded?: boolean };
                        if (photoData.photo_uploaded) {
                            await markPhotoConfirmed(item.uuid);
                        } else {
                            await markItemFailed(item.uuid, 'Konfirmasi foto tidak valid.');
                        }
                    } else {
                        await markItemFailed(item.uuid, `Gagal unggah foto (HTTP ${photoRes.status})`);
                    }
                } catch {
                    await markItemFailed(item.uuid, 'Gagal mengunggah foto ke server.');
                }
            }
        } finally {
            isSyncing.value = false;
            await refreshCounts();
        }
    };

    return {
        pendingCount,
        failedCount,
        isSyncing,
        refreshCounts,
        saveBootstrapCache,
        loadBootstrapCache,
        enqueueTap,
        markTapConfirmed,
        markPhotoConfirmed,
        markItemFailed,
        syncPendingTaps,
    };
}
