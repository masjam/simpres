<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';

withDefaults(
    defineProps<{
        rows?: number;
        columns?: number;
    }>(),
    {
        rows: 5,
        columns: 4,
    },
);
</script>

<template>
    <div class="w-full space-y-3 rounded-xl border border-border bg-card p-4">
        <div class="grid gap-3" :style="{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }">
            <Skeleton v-for="col in columns" :key="`head-${col}`" class="h-4 w-3/4" />
        </div>
        <div class="space-y-2.5 pt-2">
            <div
                v-for="row in rows"
                :key="`row-${row}`"
                class="grid gap-3"
                :style="{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }"
            >
                <Skeleton v-for="col in columns" :key="`cell-${row}-${col}`" class="h-4 w-full" />
            </div>
        </div>
    </div>
</template>
