<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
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
    per_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url?: string | null;
    next_page_url?: string | null;
};

const props = withDefaults(
    defineProps<{
        paginator: PaginatedData;
        perPageParam?: string;
        pageParam?: string;
        compact?: boolean;
    }>(),
    {
        perPageParam: 'per_page',
        pageParam: 'page',
        compact: false,
    },
);

const page = usePage();

const currentPerPage = computed(() => {
    const queryString = page.url.includes('?') ? page.url.split('?')[1] : '';
    const param = new URLSearchParams(queryString).get(props.perPageParam);

    if (param === 'all') {
        return 'all';
    }

    if (param !== null && ['10', '15', '25', '50', '100'].includes(param)) {
        return param;
    }

    if (props.paginator.per_page >= props.paginator.total && props.paginator.total > 100) {
        return 'all';
    }

    return String(props.paginator.per_page);
});

const prevUrl = computed(() => props.paginator.prev_page_url ?? props.paginator.links[0]?.url ?? null);
const nextUrl = computed(
    () => props.paginator.next_page_url ?? props.paginator.links[props.paginator.links.length - 1]?.url ?? null,
);

const visiblePages = computed<number[]>(() => {
    const totalPages = props.paginator.last_page;
    if (totalPages <= 1) {
        return [];
    }

    const maxButtons = 5;
    if (totalPages <= maxButtons) {
        return Array.from({ length: totalPages }, (_, i) => i + 1);
    }

    const start = Math.max(1, Math.min(props.paginator.current_page - 2, totalPages - maxButtons + 1));

    return Array.from({ length: maxButtons }, (_, i) => start + i);
});

const pageUrl = (pageNumber: number): string => {
    const queryString = page.url.includes('?') ? page.url.split('?')[1] : '';
    const params = new URLSearchParams(queryString);
    params.set(props.pageParam, String(pageNumber));

    return `${page.url.split('?')[0]}?${params.toString()}`;
};

const changePerPage = (value: string) => {
    const queryString = page.url.includes('?') ? page.url.split('?')[1] : '';
    const params = new URLSearchParams(queryString);
    params.set(props.perPageParam, value);
    params.set(props.pageParam, '1');

    router.get(`${page.url.split('?')[0]}?${params.toString()}`, {}, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};
</script>

<template>
    <div v-if="compact" class="flex items-center gap-2 text-sm">
        <span class="text-xs text-muted-foreground">Baris:</span>
        <select
            :value="currentPerPage"
            aria-label="Jumlah baris per halaman"
            class="h-9 rounded-md border border-input bg-background px-2.5 text-sm text-foreground"
            @change="(e: Event) => changePerPage((e.target as HTMLSelectElement).value)"
        >
            <option value="10">10</option>
            <option value="15">15</option>
            <option value="25">25</option>
            <option value="50">50</option>
            <option value="100">100</option>
            <option value="all">Semua</option>
        </select>
    </div>

    <div
        v-else-if="paginator.total > 0"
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
            <Button v-if="prevUrl" as-child size="sm" variant="outline">
                <Link :href="prevUrl" preserve-scroll preserve-state>
                    <ChevronLeft class="mr-1 h-3.5 w-3.5" />
                    Sebelumnya
                </Link>
            </Button>
            <Button v-else size="sm" variant="outline" disabled>
                <ChevronLeft class="mr-1 h-3.5 w-3.5" />
                Sebelumnya
            </Button>

            <Button
                v-for="num in visiblePages"
                :key="num"
                as-child
                size="sm"
                :variant="num === paginator.current_page ? 'default' : 'outline'"
            >
                <Link :href="pageUrl(num)" preserve-scroll preserve-state>
                    {{ num }}
                </Link>
            </Button>

            <Button v-if="nextUrl" as-child size="sm" variant="outline">
                <Link :href="nextUrl" preserve-scroll preserve-state>
                    Berikutnya
                    <ChevronRight class="ml-1 h-3.5 w-3.5" />
                </Link>
            </Button>
            <Button v-else size="sm" variant="outline" disabled>
                Berikutnya
                <ChevronRight class="ml-1 h-3.5 w-3.5" />
            </Button>
        </nav>
    </div>
</template>
