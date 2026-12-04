import { ref } from 'vue';

export type KioskPickupItem = {
    id: number;
    nickname: string;
    classroom_name: string | null;
    status: string;
};

function playChimeFallback(): Promise<void> {
    return new Promise((resolve) => {
        try {
            const AudioCtx = window.AudioContext || (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
            if (!AudioCtx) {
                setTimeout(resolve, 600);
                return;
            }
            const ctx = new AudioCtx();
            const now = ctx.currentTime;

            const playTone = (freq: number, start: number, duration: number) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, start);
                gain.gain.setValueAtTime(0.001, start);
                gain.gain.exponentialRampToValueAtTime(0.18, start + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.001, start + duration);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(start);
                osc.stop(start + duration);
            };

            playTone(587.33, now, 0.22); // D5
            playTone(880, now + 0.2, 0.35); // A5

            setTimeout(() => {
                void ctx.close().catch(() => undefined);
                resolve();
            }, 650);
        } catch {
            setTimeout(resolve, 600);
        }
    });
}

function speakIndonesian(item: KioskPickupItem): Promise<void> {
    return new Promise((resolve) => {
        if (typeof window === 'undefined' || !('speechSynthesis' in window)) {
            void playChimeFallback().then(resolve);
            return;
        }

        const synth = window.speechSynthesis;
        const voices = synth.getVoices();
        const idVoice = voices.find((v) => v.lang.toLowerCase().startsWith('id'));

        if (voices.length > 0 && !idVoice) {
            void playChimeFallback().then(resolve);
            return;
        }

        const phrase = item.classroom_name
            ? `Panggilan penjemputan, ${item.nickname}, kelas ${item.classroom_name}.`
            : `Panggilan penjemputan, ${item.nickname}.`;

        const utterance = new SpeechSynthesisUtterance(phrase);
        utterance.lang = 'id-ID';
        if (idVoice) {
            utterance.voice = idVoice;
        }
        utterance.rate = 0.95;

        let settled = false;
        const finish = () => {
            if (!settled) {
                settled = true;
                resolve();
            }
        };

        utterance.onend = finish;
        utterance.onerror = () => {
            void playChimeFallback().then(finish);
        };

        // Safety timeout so a hung speech engine never blocks the queue
        setTimeout(finish, 8_000);

        synth.speak(utterance);
    });
}

export function useKioskPickupAnnouncer() {
    const queue: KioskPickupItem[] = [];
    const announcedIds = new Set<number>();
    const currentAnnouncement = ref<KioskPickupItem | null>(null);
    let processing = false;

    async function processQueue(): Promise<void> {
        if (processing) {
            return;
        }
        processing = true;

        while (queue.length > 0) {
            const next = queue.shift();
            if (!next) {
                continue;
            }
            currentAnnouncement.value = next;
            await speakIndonesian(next);
            await new Promise((r) => setTimeout(r, 350));
        }

        currentAnnouncement.value = null;
        processing = false;
    }

    function enqueue(items: KioskPickupItem[]): void {
        let added = false;
        for (const item of items) {
            if (announcedIds.has(item.id)) {
                continue;
            }
            announcedIds.add(item.id);
            queue.push(item);
            added = true;
        }
        if (added) {
            void processQueue();
        }
    }

    function reset(): void {
        queue.length = 0;
        announcedIds.clear();
        currentAnnouncement.value = null;
        if (typeof window !== 'undefined' && 'speechSynthesis' in window) {
            window.speechSynthesis.cancel();
        }
    }

    return {
        currentAnnouncement,
        enqueue,
        reset,
    };
}
