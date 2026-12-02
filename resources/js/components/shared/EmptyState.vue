<script setup lang="ts">
import { Inbox } from '@lucide/vue';

withDefaults(
    defineProps<{
        title?: string;
        description?: string;
    }>(),
    {
        title: 'Belum ada data',
        description: 'Data yang Anda cari belum tersedia saat ini.',
    },
);
</script>

<template>
    <div
        class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-card/40 px-6 py-12 text-center"
    >
        <div
            class="mb-3 flex h-11 w-11 items-center justify-center rounded-full bg-muted text-muted-foreground"
        >
            <Inbox class="h-5 w-5" />
        </div>
        <h3 class="text-sm font-semibold text-foreground">
            {{ title }}
        </h3>
        <p class="mt-1 max-w-sm text-sm text-muted-foreground">
            {{ description }}
        </p>
        <div v-if="$slots.action" class="mt-4">
            <slot name="action" />
        </div>
    </div>
</template>
