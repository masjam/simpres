<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{
    device: {
        id: number;
        name: string;
        location: string | null;
    };
}>();
</script>

<template>
    <Head title="Kiosk Siaga" />

    <div class="flex min-h-screen flex-col items-center justify-center bg-background p-6 text-center">
        <div class="max-w-md space-y-3 rounded-2xl border border-border bg-card p-8">
            <p class="text-xs font-medium tracking-wide text-emerald-600 uppercase dark:text-emerald-400">
                Perangkat Terpasang
            </p>
            <h1 class="text-2xl font-bold text-foreground">{{ device.name }}</h1>
            <p v-if="device.location" class="text-sm text-muted-foreground">
                Lokasi: {{ device.location }}
            </p>
            <p class="pt-2 text-sm text-muted-foreground">
                Antarmuka presensi penuh dan mode offline akan diaktifkan pada Fase 2.
            </p>
        </div>
    </div>
</template>
