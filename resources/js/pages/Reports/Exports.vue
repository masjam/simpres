<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Download, RefreshCw } from '@lucide/vue';
import { onBeforeUnmount, onMounted } from 'vue';
import Heading from '@/components/Heading.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { download, index } from '@/routes/reports/exports';

type ExportRow = {
    id: number;
    type: string;
    format: string;
    paper_size: string | null;
    status: string;
    file_name: string | null;
    error_message: string | null;
    created_at: string;
};

const props = defineProps<{
    exports: PaginatedData<ExportRow>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Riwayat Ekspor Laporan', href: index() }],
    },
});

const typeLabel = (t: string) =>
    ({
        daily: 'Laporan Harian',
        monthly: 'Matriks Bulanan',
        late_history: 'Riwayat Terlambat',
        coaching: 'Rekap Pembinaan',
    })[t] ?? t;

let pollTimer: ReturnType<typeof setInterval> | null = null;

onMounted(() => {
    pollTimer = setInterval(() => {
        const hasPending = props.exports.data.some((e) => e.status === 'pending' || e.status === 'processing');
        if (hasPending) {
            router.reload({ only: ['exports'] });
        }
    }, 4000);
});

onBeforeUnmount(() => {
    if (pollTimer) {
        clearInterval(pollTimer);
    }
});
</script>

<template>
    <Head title="Riwayat Ekspor Laporan" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <Heading title="Riwayat Ekspor Laporan" description="Unduh hasil ekspor PDF dan Excel yang diproses di antrean" />
            <Button size="sm" variant="outline" @click="router.reload({ only: ['exports'] })">
                <RefreshCw class="mr-1.5 h-3.5 w-3.5" />
                Segarkan
            </Button>
        </div>

        <EmptyState
            v-if="exports.data.length === 0"
            title="Belum ada riwayat ekspor"
            description="Gunakan tombol Ekspor PDF atau Excel pada halaman laporan untuk membuat unduhan."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Jenis Laporan</th>
                            <th class="px-4 py-3 font-medium">Format</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium">Nama File</th>
                            <th class="px-4 py-3 text-right font-medium">Unduh</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="item in exports.data" :key="item.id">
                            <td class="px-4 py-3 font-medium">{{ typeLabel(item.type) }}</td>
                            <td class="px-4 py-3 uppercase">
                                {{ item.format }}
                                <span v-if="item.format === 'pdf' && item.paper_size" class="text-xs text-muted-foreground">
                                    ({{ item.paper_size }})
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <Badge
                                    :variant="
                                        item.status === 'completed'
                                            ? 'default'
                                            : item.status === 'failed'
                                              ? 'destructive'
                                              : 'secondary'
                                    "
                                >
                                    {{ item.status }}
                                </Badge>
                                <p v-if="item.error_message" class="mt-1 text-xs text-destructive">{{ item.error_message }}</p>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs">{{ item.file_name ?? '-' }}</td>
                            <td class="px-4 py-3 text-right">
                                <Button v-if="item.status === 'completed'" as-child size="sm" variant="outline">
                                    <a :href="download(item.id).url">
                                        <Download class="mr-1.5 h-3.5 w-3.5" />
                                        Unduh
                                    </a>
                                </Button>
                                <span v-else class="text-xs text-muted-foreground">Menunggu...</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationControls :paginator="exports" />
        </template>
    </div>
</template>
