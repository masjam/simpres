<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Check, Clock } from '@lucide/vue';
import { ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { lateReason } from '@/routes/picket/attendance';
import { index as lateStudentsIndex, mushollaQuran } from '@/routes/picket/late-students';

type ClassroomOption = { id: number; name: string };
type Option = { value: string; label: string };
type LateStudentRow = {
    id: number;
    student_id: number;
    nis: string | null;
    student_name: string | null;
    classroom_name: string | null;
    check_in_at: string | null;
    late_minutes: number;
    musholla_quran_done: boolean;
    late_reason_type: string | null;
    late_reason_label: string | null;
    late_reason_note: string | null;
};

const props = defineProps<{
    today: string;
    lateStudents: PaginatedData<LateStudentRow>;
    classrooms: ClassroomOption[];
    lateReasonOptions: Option[];
    filters: { search?: string; classroom_id?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Siswa Terlambat Hari Ini', href: lateStudentsIndex() }],
    },
});

const search = ref(props.filters.search ?? '');
const filterClassroom = ref(props.filters.classroom_id ?? '');

const selectedReason = ref<Record<number, string>>({});
const manualNote = ref<Record<number, string>>({});
const busyId = ref<number | null>(null);

watch(
    () => props.lateStudents.data,
    (rows) => {
        const nextReasons: Record<number, string> = {};
        const nextNotes: Record<number, string> = {};
        for (const row of rows) {
            nextReasons[row.id] = row.late_reason_type ?? '';
            nextNotes[row.id] = row.late_reason_note ?? '';
        }
        selectedReason.value = nextReasons;
        manualNote.value = nextNotes;
    },
    { immediate: true },
);

function applyFilter(): void {
    router.get(
        lateStudentsIndex().url,
        {
            search: search.value || undefined,
            classroom_id: filterClassroom.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function toggleMusholla(row: LateStudentRow): void {
    busyId.value = row.id;
    router.patch(
        mushollaQuran(row.id).url,
        { completed: !row.musholla_quran_done },
        {
            preserveScroll: true,
            onFinish: () => {
                busyId.value = null;
            },
        },
    );
}

function onReasonChange(row: LateStudentRow, value: string): void {
    selectedReason.value[row.id] = value;
    if (!value || value === 'other') {
        return;
    }

    saveReason(row.id, value, null);
}

function saveManualReason(row: LateStudentRow): void {
    const note = (manualNote.value[row.id] ?? '').trim();
    if (!note) {
        return;
    }
    saveReason(row.id, 'other', note);
}

function saveReason(attendanceId: number, reasonType: string, note: string | null): void {
    busyId.value = attendanceId;
    router.patch(
        lateReason(attendanceId).url,
        {
            late_reason_type: reasonType,
            late_reason_note: note,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                busyId.value = null;
            },
        },
    );
}
</script>

<template>
    <Head title="Siswa Terlambat Hari Ini" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            title="Siswa Terlambat Hari Ini"
            :description="`Pantau pembinaan mengaji 5 menit di musholah dan alasan keterlambatan tanggal ${today}`"
        />

        <form @submit.prevent="applyFilter" class="flex flex-wrap items-center gap-2">
            <Input v-model="search" placeholder="Cari nama atau NIS..." class="w-56" />
            <select v-model="filterClassroom" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                <option value="">Semua Kelas</option>
                <option v-for="cls in classrooms" :key="cls.id" :value="cls.id">{{ cls.name }}</option>
            </select>
            <Button type="submit" variant="secondary">Terapkan</Button>
        </form>

        <EmptyState
            v-if="lateStudents.data.length === 0"
            title="Tidak ada siswa terlambat hari ini"
            description="Belum ada siswa yang tercatat terlambat untuk filter saat ini."
        />

        <div v-else class="overflow-hidden rounded-xl border border-border bg-card">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b border-border bg-muted/40 text-left text-xs text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Siswa</th>
                            <th class="px-4 py-3 font-medium">Kelas</th>
                            <th class="px-4 py-3 font-medium">Jam Masuk</th>
                            <th class="px-4 py-3 font-medium">Mengaji 5 Menit di Musholah</th>
                            <th class="px-4 py-3 font-medium">Alasan Terlambat</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="row in lateStudents.data" :key="row.id" class="hover:bg-muted/20">
                            <td class="px-4 py-3">
                                <p class="font-medium text-foreground">{{ row.student_name }}</p>
                                <p class="font-mono text-xs text-muted-foreground">{{ row.nis }}</p>
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">{{ row.classroom_name ?? '-' }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2 tabular-nums">
                                    <span>{{ row.check_in_at ?? '-' }}</span>
                                    <Badge variant="outline" class="border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300">
                                        <Clock class="mr-1 h-3 w-3" />
                                        +{{ row.late_minutes }} mnt
                                    </Badge>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <label class="inline-flex cursor-pointer items-center gap-2.5 select-none">
                                    <input
                                        type="checkbox"
                                        :checked="row.musholla_quran_done"
                                        :disabled="busyId === row.id"
                                        class="h-4 w-4 rounded border-input text-primary focus:ring-primary"
                                        @change="toggleMusholla(row)"
                                    />
                                    <Badge
                                        variant="outline"
                                        :class="
                                            row.musholla_quran_done
                                                ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                                : 'border-slate-500/30 bg-slate-500/10 text-slate-600 dark:text-slate-300'
                                        "
                                    >
                                        <Check v-if="row.musholla_quran_done" class="mr-1 h-3 w-3" />
                                        {{ row.musholla_quran_done ? 'Sudah' : 'Belum' }}
                                    </Badge>
                                </label>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-col gap-2">
                                    <select
                                        :value="selectedReason[row.id] ?? ''"
                                        :disabled="busyId === row.id"
                                        class="flex h-9 w-56 rounded-md border border-input bg-background px-3 py-1 text-sm"
                                        @change="onReasonChange(row, ($event.target as HTMLSelectElement).value)"
                                    >
                                        <option value="" disabled>Pilih alasan terlambat...</option>
                                        <option v-for="opt in lateReasonOptions" :key="opt.value" :value="opt.value">
                                            {{ opt.label }}
                                        </option>
                                    </select>

                                    <div v-if="selectedReason[row.id] === 'other'" class="flex items-center gap-2">
                                        <Input
                                            v-model="manualNote[row.id]"
                                            placeholder="Isi alasan manual..."
                                            class="h-8 w-48 text-xs"
                                            @keydown.enter.prevent="saveManualReason(row)"
                                        />
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="secondary"
                                            class="h-8 px-2.5 text-xs"
                                            :disabled="busyId === row.id || !(manualNote[row.id] ?? '').trim()"
                                            @click="saveManualReason(row)"
                                        >
                                            Simpan
                                        </Button>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <PaginationControls :data="lateStudents" />
    </div>
</template>
