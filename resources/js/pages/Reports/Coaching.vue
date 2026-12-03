<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { coaching, exportMethod as exportReport } from '@/routes/reports';

type ClassroomOption = { id: number; name: string };
type StatusOption = { value: string; label: string };
type Row = {
    id: number;
    scheduled_date: string;
    nis: string;
    student_name: string;
    classroom_name: string;
    coaching_type_name: string;
    status: string;
    status_label: string;
    handler_name: string;
    notes: string | null;
};

const props = defineProps<{
    report: {
        start_date: string;
        end_date: string;
        summary: Record<string, number>;
        rows: Row[];
    };
    classrooms: ClassroomOption[];
    selectedClassroomId: number | null;
    selectedStatus: string | null;
    statusOptions: StatusOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Rekap Pembinaan', href: coaching() }],
    },
});

const startDate = ref(props.report.start_date);
const endDate = ref(props.report.end_date);
const classroomId = ref(props.selectedClassroomId ? String(props.selectedClassroomId) : '');
const status = ref(props.selectedStatus ?? '');

const applyFilter = () => {
    router.get(
        coaching().url,
        {
            start_date: startDate.value,
            end_date: endDate.value,
            classroom_id: classroomId.value || undefined,
            status: status.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};

const requestExport = (format: 'pdf' | 'excel', paperSize?: 'a4' | 'f4') => {
    router.post(exportReport().url, {
        type: 'coaching',
        format,
        paper_size: paperSize,
        start_date: startDate.value,
        end_date: endDate.value,
        classroom_id: classroomId.value ? Number(classroomId.value) : null,
        status: status.value || null,
    });
};
</script>

<template>
    <Head title="Rekap Pembinaan" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Rekap Pembinaan Siswa" :description="`Periode ${report.start_date} s.d. ${report.end_date}`" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <form @submit.prevent="applyFilter" class="flex flex-wrap items-center gap-2">
                <Input v-model="startDate" type="date" class="w-40" />
                <Input v-model="endDate" type="date" class="w-40" />
                <select v-model="classroomId" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                    <option value="">Semua Kelas</option>
                    <option v-for="c in classrooms" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                </select>
                <select v-model="status" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                    <option value="">Semua Status</option>
                    <option v-for="s in statusOptions" :key="s.value" :value="s.value">{{ s.label }}</option>
                </select>
                <Button type="submit" variant="outline">Tampilkan</Button>
            </form>

            <div class="flex flex-wrap items-center gap-2">
                <Button size="sm" variant="outline" @click="requestExport('pdf', 'a4')">
                    <Download class="mr-1.5 h-3.5 w-3.5" />
                    PDF A4
                </Button>
                <Button size="sm" variant="outline" @click="requestExport('pdf', 'f4')">
                    <Download class="mr-1.5 h-3.5 w-3.5" />
                    PDF F4
                </Button>
                <Button size="sm" variant="outline" @click="requestExport('excel')">
                    <Download class="mr-1.5 h-3.5 w-3.5" />
                    Excel
                </Button>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-5">
            <div class="rounded-xl border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Total</p>
                <p class="mt-1 text-xl font-semibold">{{ report.summary.total ?? 0 }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Menunggu</p>
                <p class="mt-1 text-xl font-semibold text-amber-600">{{ report.summary.pending ?? 0 }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Selesai</p>
                <p class="mt-1 text-xl font-semibold text-emerald-600">{{ report.summary.completed ?? 0 }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Tidak Hadir</p>
                <p class="mt-1 text-xl font-semibold text-destructive">{{ report.summary.absent ?? 0 }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Dibatalkan</p>
                <p class="mt-1 text-xl font-semibold text-muted-foreground">{{ report.summary.cancelled ?? 0 }}</p>
            </div>
        </div>

        <EmptyState
            v-if="report.rows.length === 0"
            title="Belum ada data pembinaan"
            description="Tidak ada catatan pembinaan pada periode yang dipilih."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Tanggal</th>
                        <th class="px-4 py-3 font-medium">NIS</th>
                        <th class="px-4 py-3 font-medium">Nama Siswa</th>
                        <th class="px-4 py-3 font-medium">Kelas</th>
                        <th class="px-4 py-3 font-medium">Kegiatan</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 font-medium">Petugas</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="row in report.rows" :key="row.id">
                        <td class="px-4 py-3 font-mono text-xs">{{ row.scheduled_date }}</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ row.nis }}</td>
                        <td class="px-4 py-3 font-medium">{{ row.student_name }}</td>
                        <td class="px-4 py-3">{{ row.classroom_name }}</td>
                        <td class="px-4 py-3">{{ row.coaching_type_name }}</td>
                        <td class="px-4 py-3"><Badge variant="secondary">{{ row.status_label }}</Badge></td>
                        <td class="px-4 py-3 text-muted-foreground">{{ row.handler_name }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
