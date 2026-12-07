<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { Check, X } from '@lucide/vue';
import { onMounted, onUnmounted, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cancel, confirm, index } from '@/routes/picket/pickups';

type PickupRow = {
    id: number;
    student_name: string | null;
    nickname: string | null;
    nis: string | null;
    classroom_name: string | null;
    parent_name: string | null;
    status: string;
    status_label: string;
    requested_at: string;
    picked_up_at: string | null;
    confirmer_name: string | null;
};

type StatusOption = { value: string; label: string };

const props = defineProps<{
    today: string;
    pickups: PaginatedData<PickupRow>;
    statusOptions: StatusOption[];
    filters: { status?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Antrean Penjemputan', href: index() }],
    },
});

const filterStatus = ref(props.filters.status ?? '');

useEcho('school.pickups', ['PickupCalled', 'PickupConfirmed'], () => {
    router.reload({ only: ['pickups'] });
});

let fallbackTimer: ReturnType<typeof setInterval> | null = null;

onMounted(() => {
    fallbackTimer = setInterval(() => {
        if (!document.hidden) {
            router.reload({ only: ['pickups'] });
        }
    }, 15_000);
});

onUnmounted(() => {
    if (fallbackTimer) {
        clearInterval(fallbackTimer);
    }
});

const applyFilter = () => {
    router.get(index().url, { status: filterStatus.value || undefined }, { preserveState: true, replace: true });
};

const confirmPickup = (id: number) => {
    router.patch(confirm(id).url, {}, { preserveScroll: true });
};

const cancelPickup = (id: number) => {
    router.patch(cancel(id).url, {}, { preserveScroll: true });
};
</script>

<template>
    <Head title="Antrean Penjemputan" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Antrean Penjemputan" :description="`Daftar panggilan penjemputan siswa tanggal ${today}`" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <form @submit.prevent="applyFilter" class="flex items-center gap-2">
                    <select v-model="filterStatus" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                        <option value="">Semua Status</option>
                        <option v-for="s in statusOptions" :key="s.value" :value="s.value">{{ s.label }}</option>
                    </select>
                    <Button type="submit" variant="outline">Filter</Button>
                </form>
                <PaginationControls v-if="pickups.data.length > 0" :paginator="pickups" compact />
            </div>
        </div>

        <EmptyState
            v-if="pickups.data.length === 0"
            title="Belum ada panggilan penjemputan hari ini"
            description="Permintaan penjemputan dari akun keluarga akan tampil di sini."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Waktu</th>
                            <th class="px-4 py-3 font-medium">Siswa</th>
                            <th class="px-4 py-3 font-medium">Kelas</th>
                            <th class="px-4 py-3 font-medium">Orang Tua</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium">Dijemput</th>
                            <th class="px-4 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="row in pickups.data" :key="row.id">
                            <td class="px-4 py-3 font-mono text-xs">{{ row.requested_at }}</td>
                            <td class="px-4 py-3 font-medium">{{ row.student_name ?? '-' }}</td>
                            <td class="px-4 py-3">{{ row.classroom_name ?? '-' }}</td>
                            <td class="px-4 py-3 text-muted-foreground">{{ row.parent_name ?? '-' }}</td>
                            <td class="px-4 py-3">
                                <Badge :variant="row.status === 'picked_up' ? 'default' : 'secondary'">
                                    {{ row.status_label }}
                                </Badge>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs">{{ row.picked_up_at ?? '-' }}</td>
                            <td class="px-4 py-3 text-right">
                                <div v-if="row.status === 'waiting' || row.status === 'called'" class="inline-flex items-center gap-1">
                                    <Button size="sm" variant="outline" title="Konfirmasi Sudah Dijemput" @click="confirmPickup(row.id)">
                                        <Check class="h-3.5 w-3.5 text-emerald-600" />
                                    </Button>
                                    <Button size="sm" variant="outline" title="Batalkan" @click="cancelPickup(row.id)">
                                        <X class="h-3.5 w-3.5 text-destructive" />
                                    </Button>
                                </div>
                                <span v-else class="text-xs text-muted-foreground">{{ row.confirmer_name ?? '-' }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationControls :paginator="pickups" />
        </template>
    </div>
</template>
