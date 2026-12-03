<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { FilePlus2 } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { excused, index as attendanceIndex } from '@/routes/teacher/attendance';

type ClassroomOption = { id: number; name: string };
type Row = {
    student_id: number;
    nis: string;
    name: string;
    status: string;
    status_label: string;
    notes: string | null;
};

const props = defineProps<{
    classrooms: ClassroomOption[];
    selectedClassroomId: number | null;
    date: string;
    rows: Row[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Kelas Ditugaskan', href: attendanceIndex() }],
    },
});

const selectedDate = ref(props.date);
const selectedClassroom = ref(String(props.selectedClassroomId ?? ''));
const modalOpen = ref(false);
const activeRow = ref<Row | null>(null);

const form = useForm<{
    student_id: number | '';
    date: string;
    status: string;
    notes: string;
    attachment: File | null;
}>({
    student_id: '',
    date: props.date,
    status: 'sick',
    notes: '',
    attachment: null,
});

const applyFilter = () => {
    router.get(
        attendanceIndex().url,
        {
            date: selectedDate.value,
            classroom_id: selectedClassroom.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};

const openExcused = (row: Row) => {
    activeRow.value = row;
    form.student_id = row.student_id;
    form.date = selectedDate.value;
    form.status = 'sick';
    form.notes = '';
    form.attachment = null;
    form.clearErrors();
    modalOpen.value = true;
};

const submit = () => {
    form.post(excused().url, {
        forceFormData: true,
        onSuccess: () => {
            modalOpen.value = false;
        },
    });
};
</script>

<template>
    <Head title="Presensi Kelas Ditugaskan" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Presensi Kelas Ditugaskan" description="Input keterangan Sakit atau Izin untuk siswa pada kelas yang ditugaskan" />

        <form @submit.prevent="applyFilter" class="flex flex-wrap items-center gap-2">
            <Input v-model="selectedDate" type="date" class="w-44" />
            <select
                v-if="classrooms.length > 0"
                v-model="selectedClassroom"
                class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm"
            >
                <option v-for="c in classrooms" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
            </select>
            <Button type="submit" variant="outline">Tampilkan</Button>
        </form>

        <EmptyState
            v-if="rows.length === 0"
            title="Belum ada siswa"
            description="Belum ada kelas atau siswa aktif yang ditugaskan kepada Anda."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">NIS</th>
                        <th class="px-4 py-3 font-medium">Nama Siswa</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 font-medium">Catatan</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="row in rows" :key="row.student_id">
                        <td class="px-4 py-3 font-mono text-xs">{{ row.nis }}</td>
                        <td class="px-4 py-3 font-medium">{{ row.name }}</td>
                        <td class="px-4 py-3">
                            <Badge :variant="row.status === 'not_present_yet' ? 'outline' : 'secondary'">
                                {{ row.status_label }}
                            </Badge>
                        </td>
                        <td class="px-4 py-3 text-xs text-muted-foreground">{{ row.notes ?? '-' }}</td>
                        <td class="px-4 py-3 text-right">
                            <Button size="sm" variant="outline" @click="openExcused(row)">
                                <FilePlus2 class="mr-1.5 h-3.5 w-3.5" />
                                Sakit / Izin
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <Dialog :open="modalOpen" @update:open="modalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Input Sakit / Izin</DialogTitle>
                <DialogDescription>{{ activeRow?.name }} ({{ selectedDate }})</DialogDescription>
            </DialogHeader>
            <form @submit.prevent="submit" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="t_status">Keterangan</Label>
                    <select id="t_status" v-model="form.status" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                        <option value="sick">Sakit</option>
                        <option value="excused">Izin</option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <Label for="t_notes">Catatan / Alasan</Label>
                    <Input id="t_notes" v-model="form.notes" required />
                    <InputError :message="form.errors.notes" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="t_file">Lampiran (Opsional)</Label>
                    <Input
                        id="t_file"
                        type="file"
                        accept=".jpg,.jpeg,.png,.pdf"
                        @change="(e: Event) => { form.attachment = (e.target as HTMLInputElement).files?.[0] ?? null; }"
                    />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="modalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="form.processing">Simpan</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
