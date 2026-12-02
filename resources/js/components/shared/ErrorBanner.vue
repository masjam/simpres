<script setup lang="ts">
import { AlertCircle } from '@lucide/vue';

withDefaults(
    defineProps<{
        title?: string;
        message: string;
    }>(),
    {
        title: 'Terjadi kesalahan',
    },
);
</script>

<template>
    <div
        role="alert"
        class="flex items-start gap-3 rounded-xl border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive"
    >
        <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
        <div class="min-w-0 flex-1">
            <p class="font-medium">{{ title }}</p>
            <p class="mt-0.5 text-destructive/90">{{ message }}</p>
        </div>
    </div>
</template>
