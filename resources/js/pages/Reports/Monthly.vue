<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { exportMethod as exportReport, monthly } from '@/routes/reports';

type ClassroomOption = { id: number; name: string };
type DayMeta = { day: number; date: string; day_label: string; is_holiday: boolean; holiday_name: string | null };
type Cell = { code: string; check_in: string | null; check_out: string | null; counts: boolean };
type Row = {
    student_id: number;
    nis: string;
    name: string;
    classroom_name: string;
    cells: Record<number, Cell>;
    totals: { present: number; late: number; sick: number; excused: number; absent: number };
    attendance_rate: number;
};

const props = defineProps<{
    report: {
        year: number;
        month: number;
        month_label: string;
        effective_school_days: number;
        days: DayMeta[];
        rows: Row[];
    };
    classrooms: ClassroomOption[];
    selectedClassroomId: number | null;
    canSelectAllClassrooms: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Matriks Bulanan', href: monthly() }],
    },
});

const year = ref(props.report.year);
const month = ref(props.report.month);
const classroomId = ref(props.selectedClassroomId ? String(props.selectedClassroomId) : '');

const months = [
    { value: 1, label: 'Januari' },
    { value: 2, label: 'Februari' },
    { value: 3, label: 'Maret' },
    { value: 4, label: 'April' },
    { value: 5, label: 'Mei' },
    { value: 6, label: 'Juni' },
    { value: 7, label: 'Juli' },
    { value: 8, label: 'Agustus' },
    { value: 9, label: 'September' },
    { value: 10, label: 'Oktober' },
    { value: 11, label: 'November' },
    { value: 12, label: 'Desember' },
];

const applyFilter = () => {
    router.get(
        monthly().url,
        {
            year: year.value,
            month: month.value,
            classroom_id: classroomId.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};

const requestExport = (format: 'pdf' | 'excel', paperSize?: 'a4' | 'f4') => {
    router.post(exportReport().url, {
        type: 'monthly',
        format,
        paper_size: paperSize,
        year: year.value,
        month: month.value,
        classroom_id: classroomId.value ? Number(classroomId.value) : null,
    });
};
</script>

<template>
    <Head title="Matriks Presensi Bulanan" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            title="Matriks Presensi Bulanan"
            :description="`${report.month_label} · Hari efektif sekolah: ${report.effective_school_days} hari (hari libur/Sabtu tanpa jadwal tidak dihitung)`"
        />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <form @submit.prevent="applyFilter" class="flex flex-wrap items-center gap-2">
                <select v-model.number="month" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                    <option v-for="m in months" :key="m.value" :value="m.value">{{ m.label }}</option>
                </select>
                <input
                    v-model.number="year"
                    type="number"
                    min="2024"
                    max="2100"
                    class="flex h-9 w-24 rounded-md border border-input bg-background px-3 py-1 text-sm"
                />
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

        <EmptyState
            v-if="report.rows.length === 0"
            title="Tidak ada data siswa"
            description="Belum ada siswa aktif pada kelas yang dipilih."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="sticky left-0 z-10 bg-muted/90 px-3 py-2 font-medium">Siswa</th>
                        <th
                            v-for="d in report.days"
                            :key="d.day"
                            class="min-w-10 px-1.5 py-2 text-center font-medium"
                            :class="{ 'bg-rose-500/15 text-rose-700 dark:text-rose-300': d.is_holiday }"
                            :title="d.holiday_name ?? d.date"
                        >
                            <div>{{ d.day }}</div>
                            <div class="text-[10px]">{{ d.day_label }}</div>
                        </th>
                        <th class="px-2 py-2 text-center font-medium">H</th>
                        <th class="px-2 py-2 text-center font-medium">T</th>
                        <th class="px-2 py-2 text-center font-medium">S</th>
                        <th class="px-2 py-2 text-center font-medium">I</th>
                        <th class="px-2 py-2 text-center font-medium">A</th>
                        <th class="px-2 py-2 text-right font-medium">%</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="row in report.rows" :key="row.student_id">
                        <td class="sticky left-0 z-10 bg-card px-3 py-2 whitespace-nowrap">
                            <p class="font-medium">{{ row.name }}</p>
                            <p class="text-[10px] text-muted-foreground">{{ row.nis }} · {{ row.classroom_name }}</p>
                        </td>
                        <td
                            v-for="d in report.days"
                            :key="d.day"
                            class="px-1.5 py-2 text-center"
                            :class="{ 'bg-rose-500/10': d.is_holiday }"
                        >
                            <div class="font-semibold">{{ row.cells[d.day]?.code ?? '-' }}</div>
                            <div v-if="row.cells[d.day]?.check_in" class="text-[9px] text-muted-foreground">
                                {{ row.cells[d.day].check_in }}
                            </div>
                        </td>
                        <td class="px-2 py-2 text-center font-semibold text-emerald-600">{{ row.totals.present }}</td>
                        <td class="px-2 py-2 text-center font-semibold text-amber-600">{{ row.totals.late }}</td>
                        <td class="px-2 py-2 text-center">{{ row.totals.sick }}</td>
                        <td class="px-2 py-2 text-center">{{ row.totals.excused }}</td>
                        <td class="px-2 py-2 text-center font-semibold text-destructive">{{ row.totals.absent }}</td>
                        <td class="px-2 py-2 text-right font-semibold">{{ row.attendance_rate }}%</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
