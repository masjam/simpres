<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { exportMethod as exportReport, lateHistory } from '@/routes/reports';

type ClassroomOption = { id: number; name: string };
type Row = {
    student_id: number;
    nis: string;
    name: string;
    classroom_name: string;
    late_count: number;
    total_minutes: number;
    excused_count: number;
    last_late_date: string;
};

const props = defineProps<{
    report: {
        start_date: string;
        end_date: string;
        summary: { total_incidents: number; total_minutes: number; unique_students: number };
        rows: Row[];
    };
    classrooms: ClassroomOption[];
    selectedClassroomId: number | null;
    canSelectAllClassrooms: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Riwayat Terlambat', href: lateHistory() }],
    },
});

const startDate = ref(props.report.start_date);
const endDate = ref(props.report.end_date);
const classroomId = ref(props.selectedClassroomId ? String(props.selectedClassroomId) : '');

const applyFilter = () => {
    router.get(
        lateHistory().url,
        {
            start_date: startDate.value,
            end_date: endDate.value,
            classroom_id: classroomId.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};

const requestExport = (format: 'pdf' | 'excel', paperSize?: 'a4' | 'f4') => {
    router.post(exportReport().url, {
        type: 'late_history',
        format,
        paper_size: paperSize,
        start_date: startDate.value,
        end_date: endDate.value,
        classroom_id: classroomId.value ? Number(classroomId.value) : null,
    });
};
</script>

<template>
    <Head title="Riwayat Keterlambatan" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Riwayat Keterlambatan" :description="`Periode ${report.start_date} s.d. ${report.end_date}`" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <form @submit.prevent="applyFilter" class="flex flex-wrap items-center gap-2">
                <Input v-model="startDate" type="date" class="w-40" />
                <Input v-model="endDate" type="date" class="w-40" />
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

        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-xl border border-border bg-card p-3.5">
                <p class="text-xs text-muted-foreground">Total Kejadian Terlambat</p>
                <p class="mt-1 text-2xl font-semibold">{{ report.summary.total_incidents }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3.5">
                <p class="text-xs text-muted-foreground">Total Akumulasi Menit</p>
                <p class="mt-1 text-2xl font-semibold">{{ report.summary.total_minutes }} menit</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3.5">
                <p class="text-xs text-muted-foreground">Jumlah Siswa</p>
                <p class="mt-1 text-2xl font-semibold">{{ report.summary.unique_students }}</p>
            </div>
        </div>

        <EmptyState
            v-if="report.rows.length === 0"
            title="Tidak ada keterlambatan"
            description="Tidak ada catatan keterlambatan pada periode yang dipilih."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">NIS</th>
                        <th class="px-4 py-3 font-medium">Nama Siswa</th>
                        <th class="px-4 py-3 font-medium">Kelas</th>
                        <th class="px-4 py-3 font-medium">Jumlah</th>
                        <th class="px-4 py-3 font-medium">Total Menit</th>
                        <th class="px-4 py-3 font-medium">Dikecualikan</th>
                        <th class="px-4 py-3 font-medium">Terakhir Terlambat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="row in report.rows" :key="row.student_id">
                        <td class="px-4 py-3 font-mono text-xs">{{ row.nis }}</td>
                        <td class="px-4 py-3 font-medium">{{ row.name }}</td>
                        <td class="px-4 py-3">{{ row.classroom_name }}</td>
                        <td class="px-4 py-3"><Badge variant="secondary">{{ row.late_count }}x</Badge></td>
                        <td class="px-4 py-3">{{ row.total_minutes }} menit</td>
                        <td class="px-4 py-3">{{ row.excused_count }}x</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ row.last_late_date }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
