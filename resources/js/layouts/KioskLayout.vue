<script setup lang="ts">
import { Lock, Wifi, WifiOff } from '@lucide/vue';

defineProps<{
    deviceName: string;
    deviceLocation?: string | null;
    isOnline: boolean;
    modeLabel: string;
    clockTime: string;
    clockDate: string;
}>();

const emit = defineEmits<{
    openModePin: [];
}>();
</script>

<template>
    <div
        class="relative flex min-h-screen w-full flex-col justify-between overflow-hidden bg-gradient-to-br from-sky-400 via-cyan-300 to-amber-200 p-4 text-slate-900 select-none md:p-6"
    >
        <!-- Decorative playful shapes -->
        <div class="pointer-events-none absolute -top-20 -left-20 h-64 w-64 rounded-full bg-white/25 blur-2xl" />
        <div class="pointer-events-none absolute -right-16 -bottom-20 h-72 w-72 rounded-full bg-amber-300/40 blur-2xl" />

        <!-- Top status bar -->
        <header class="relative z-10 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white/85 px-5 py-3 shadow-sm backdrop-blur">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-sky-500 text-xl font-black text-white shadow">
                    S
                </div>
                <div>
                    <p class="text-base font-extrabold tracking-tight text-slate-900">{{ deviceName }}</p>
                    <p v-if="deviceLocation" class="text-xs font-medium text-slate-500">{{ deviceLocation }}</p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <button
                    type="button"
                    @click.stop="emit('openModePin')"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-sky-200 bg-sky-50 px-3.5 py-2 text-xs font-bold text-sky-800 transition hover:bg-sky-100"
                >
                    <Lock class="h-3.5 w-3.5" />
                    Mode: {{ modeLabel }}
                </button>

                <div
                    class="inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-xs font-bold"
                    :class="isOnline ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                >
                    <Wifi v-if="isOnline" class="h-3.5 w-3.5" />
                    <WifiOff v-else class="h-3.5 w-3.5" />
                    {{ isOnline ? 'Online' : 'Offline' }}
                </div>

                <div class="rounded-xl bg-slate-900 px-4 py-1.5 text-right text-white">
                    <p class="font-mono text-lg leading-tight font-bold">{{ clockTime }}</p>
                    <p class="text-[11px] font-medium text-sky-200">{{ clockDate }}</p>
                </div>
            </div>
        </header>

        <!-- Main landscape content -->
        <main class="relative z-10 my-auto flex flex-1 items-center justify-center py-4">
            <slot />
        </main>

        <!-- Bottom footer -->
        <footer class="relative z-10 flex items-center justify-between text-xs font-semibold text-slate-700/80">
            <span>Tempelkan Kartu Pelajar RFID pada alat pembaca untuk presensi</span>
            <slot name="footer-actions" />
        </footer>
    </div>
</template>
