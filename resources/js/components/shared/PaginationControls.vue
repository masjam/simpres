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
};

const props = withDefaults(
    defineProps<{
        paginator: PaginatedData;
        perPageParam?: string;
        pageParam?: string;
    }>(),
    {
        perPageParam: 'per_page',
        pageParam: 'page',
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

const changePerPage = (value: string) => {
    const params = new URLSearchParams(window.location.search);
    params.set(props.perPageParam, value);
    params.set(props.pageParam, '1');

    router.get(`${window.location.pathname}?${params.toString()}`, {}, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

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
        <div class="flex flex-wrap items-center gap-3">
            <p class="text-muted-foreground">
                Menampilkan
                <span class="font-medium text-foreground">{{ paginator.from ?? 0 }}</span>
                –
                <span class="font-medium text-foreground">{{ paginator.to ?? 0 }}</span>
                dari
                <span class="font-medium text-foreground">{{ paginator.total.toLocaleString('id-ID') }}</span>
                data
            </p>

            <div class="flex items-center gap-1.5">
                <span class="text-xs text-muted-foreground">Baris:</span>
                <select
                    :value="currentPerPage"
                    aria-label="Jumlah baris per halaman"
                    class="h-8 rounded-md border border-input bg-background px-2 text-xs text-foreground"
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
        </div>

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
