export function useKioskSound() {
    const playTone = (frequencies: number[], duration = 0.12, type: OscillatorType = 'sine') => {
        if (typeof window === 'undefined') {
            return;
        }

        const AudioCtx = window.AudioContext || (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
        if (!AudioCtx) {
            return;
        }

        try {
            const ctx = new AudioCtx();
            let startTime = ctx.currentTime;

            frequencies.forEach((freq) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = type;
                osc.frequency.setValueAtTime(freq, startTime);
                gain.gain.setValueAtTime(0.18, startTime);
                gain.gain.exponentialRampToValueAtTime(0.001, startTime + duration);

                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(startTime);
                osc.stop(startTime + duration);
                startTime += duration * 0.9;
            });
        } catch {
            // Ignore audio errors when browser blocks autoplay before user gesture
        }
    };

    const playSuccess = () => playTone([523.25, 659.25, 783.99], 0.11, 'triangle');
    const playWarning = () => playTone([440, 349.23], 0.16, 'sine');
    const playError = () => playTone([220, 174.61], 0.18, 'sawtooth');

    return {
        playSuccess,
        playWarning,
        playError,
    };
}
