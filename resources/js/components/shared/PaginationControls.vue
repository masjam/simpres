<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { Button } from '@/components/ui/button';

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type PaginatedData<T = unknown> = {
    data: T[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
};

defineProps<{
    paginator: PaginatedData;
}>();

const formatLabel = (label: string): string => {
    if (label.includes('Previous') || label.includes('&laquo;')) {
        return 'Sebelumnya';
    }
    if (label.includes('Next') || label.includes('&raquo;')) {
        return 'Berikutnya';
    }

    return label;
};
</script>

<template>
    <div
        v-if="paginator.total > 0"
        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card px-4 py-3 text-sm"
    >
        <p class="text-muted-foreground">
            Menampilkan
            <span class="font-medium text-foreground">{{ paginator.from ?? 0 }}</span>
            –
            <span class="font-medium text-foreground">{{ paginator.to ?? 0 }}</span>
            dari
            <span class="font-medium text-foreground">{{ paginator.total.toLocaleString('id-ID') }}</span>
            data
        </p>

        <nav v-if="paginator.last_page > 1" aria-label="Navigasi halaman" class="flex flex-wrap items-center gap-1">
            <template v-for="(link, idx) in paginator.links" :key="idx">
                <Button
                    v-if="link.url"
                    as-child
                    size="sm"
                    :variant="link.active ? 'default' : 'outline'"
                >
                    <Link :href="link.url" preserve-scroll preserve-state>
                        <ChevronLeft v-if="idx === 0" class="mr-1 h-3.5 w-3.5" />
                        <span>{{ formatLabel(link.label) }}</span>
                        <ChevronRight v-if="idx === paginator.links.length - 1" class="ml-1 h-3.5 w-3.5" />
                    </Link>
                </Button>
                <Button
                    v-else
                    size="sm"
                    variant="outline"
                    disabled
                >
                    <ChevronLeft v-if="idx === 0" class="mr-1 h-3.5 w-3.5" />
                    <span>{{ formatLabel(link.label) }}</span>
                    <ChevronRight v-if="idx === paginator.links.length - 1" class="ml-1 h-3.5 w-3.5" />
                </Button>
            </template>
        </nav>
    </div>
</template>
