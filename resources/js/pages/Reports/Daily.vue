<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { daily, exportMethod as exportReport } from '@/routes/reports';

type ClassroomOption = { id: number; name: string };
type Row = {
    student_id: number;
    nis: string;
    name: string;
    classroom_name: string;
    status: string;
    status_label: string;
    check_in_at: string | null;
    check_out_at: string | null;
    late_minutes: number;
    late_excused: boolean;
    notes: string | null;
};

const props = defineProps<{
    report: {
        date: string;
        summary: Record<string, number>;
        rows: Row[];
    };
    classrooms: ClassroomOption[];
    selectedClassroomId: number | null;
    canSelectAllClassrooms: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Laporan Harian', href: daily() }],
    },
});

const date = ref(props.report.date);
const classroomId = ref(props.selectedClassroomId ? String(props.selectedClassroomId) : '');

const applyFilter = () => {
    router.get(
        daily().url,
        {
            date: date.value,
            classroom_id: classroomId.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};

const requestExport = (format: 'pdf' | 'excel', paperSize?: 'a4' | 'f4') => {
    router.post(exportReport().url, {
        type: 'daily',
        format,
        paper_size: paperSize,
        date: date.value,
        classroom_id: classroomId.value ? Number(classroomId.value) : null,
    });
};
</script>

<template>
    <Head title="Laporan Presensi Harian" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Laporan Presensi Harian" :description="`Rekap kehadiran tanggal ${report.date}`" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <form @submit.prevent="applyFilter" class="flex flex-wrap items-center gap-2">
                <Input v-model="date" type="date" class="w-44" />
                <select v-model="classroomId" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                    <option v-if="canSelectAllClassrooms" value="">Semua Kelas</option>
                    <option v-for="c in classrooms" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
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

        <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <div class="rounded-xl border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Total</p>
                <p class="mt-1 text-xl font-semibold">{{ report.summary.total ?? 0 }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Hadir</p>
                <p class="mt-1 text-xl font-semibold text-emerald-600">{{ report.summary.present ?? 0 }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Terlambat</p>
                <p class="mt-1 text-xl font-semibold text-amber-600">{{ report.summary.late ?? 0 }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Sakit / Izin</p>
                <p class="mt-1 text-xl font-semibold">{{ (report.summary.sick ?? 0) + (report.summary.excused ?? 0) }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Alpa</p>
                <p class="mt-1 text-xl font-semibold text-destructive">{{ report.summary.absent ?? 0 }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Belum Hadir</p>
                <p class="mt-1 text-xl font-semibold text-muted-foreground">{{ report.summary.not_present_yet ?? 0 }}</p>
            </div>
        </div>

        <EmptyState
            v-if="report.rows.length === 0"
            title="Tidak ada data siswa"
            description="Belum ada siswa aktif pada filter yang dipilih."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">NIS</th>
                        <th class="px-4 py-3 font-medium">Nama Siswa</th>
                        <th class="px-4 py-3 font-medium">Kelas</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 font-medium">Masuk</th>
                        <th class="px-4 py-3 font-medium">Pulang</th>
                        <th class="px-4 py-3 font-medium">Catatan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="row in report.rows" :key="row.student_id">
                        <td class="px-4 py-3 font-mono text-xs">{{ row.nis }}</td>
                        <td class="px-4 py-3 font-medium">{{ row.name }}</td>
                        <td class="px-4 py-3">{{ row.classroom_name }}</td>
                        <td class="px-4 py-3">
                            <Badge :variant="row.status === 'not_present_yet' ? 'outline' : 'secondary'">
                                {{ row.status_label }}
                                <template v-if="row.late_minutes > 0"> ({{ row.late_minutes }}m)</template>
                            </Badge>
                        </td>
                        <td class="px-4 py-3 font-mono text-xs">{{ row.check_in_at ?? '-' }}</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ row.check_out_at ?? '-' }}</td>
                        <td class="px-4 py-3 text-xs text-muted-foreground">{{ row.notes ?? '-' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
