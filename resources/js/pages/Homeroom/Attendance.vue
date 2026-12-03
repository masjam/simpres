<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check, FilePlus2, Pencil, ShieldCheck, X } from '@lucide/vue';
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
import {
    confirmEarlyLeave,
    confirmNotCheckedIn,
    excuseLate,
    excused,
    index as attendanceIndex,
    manual,
    update,
} from '@/routes/homeroom/attendance';

type ClassroomOption = { id: number; name: string; grade_level: number };
type StatusOption = { value: string; label: string };
type AttendanceRow = {
    student_id: number;
    nis: string;
    name: string;
    attendance_id: number | null;
    status: string;
    status_label: string;
    check_in_at: string | null;
    check_out_at: string | null;
    late_minutes: number;
    late_excused: boolean;
    early_leave: boolean;
    early_leave_status: string | null;
    not_checked_in: boolean;
    not_checked_in_status: string | null;
    notes: string | null;
};

const props = defineProps<{
    classrooms: ClassroomOption[];
    selectedClassroomId: number | null;
    date: string;
    rows: AttendanceRow[];
    statusOptions: StatusOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Presensi Kelas', href: attendanceIndex() }],
    },
});

const selectedDate = ref(props.date);
const selectedClassroom = ref(String(props.selectedClassroomId ?? ''));

const excusedModalOpen = ref(false);
const manualModalOpen = ref(false);
const excuseLateModalOpen = ref(false);
const rejectNotCheckedInModalOpen = ref(false);
const activeRow = ref<AttendanceRow | null>(null);

const excusedForm = useForm<{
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

const manualForm = useForm({
    student_id: '' as number | '',
    date: props.date,
    status: 'present',
    check_in_at: '',
    check_out_at: '',
    notes: '',
});

const excuseLateForm = useForm({
    reason: '',
});

const rejectNotCheckedInForm = useForm({
    decision: 'rejected',
    final_status: 'absent',
    note: '',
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

const openExcusedModal = (row: AttendanceRow) => {
    activeRow.value = row;
    excusedForm.student_id = row.student_id;
    excusedForm.date = selectedDate.value;
    excusedForm.status = 'sick';
    excusedForm.notes = '';
    excusedForm.attachment = null;
    excusedForm.clearErrors();
    excusedModalOpen.value = true;
};

const submitExcused = () => {
    excusedForm.post(excused().url, {
        forceFormData: true,
        onSuccess: () => {
            excusedModalOpen.value = false;
        },
    });
};

const openManualModal = (row: AttendanceRow) => {
    activeRow.value = row;
    manualForm.student_id = row.student_id;
    manualForm.date = selectedDate.value;
    manualForm.status = row.status === 'not_present_yet' ? 'present' : row.status;
    manualForm.check_in_at = row.check_in_at ?? '';
    manualForm.check_out_at = row.check_out_at ?? '';
    manualForm.notes = row.notes ?? '';
    manualForm.clearErrors();
    manualModalOpen.value = true;
};

const submitManual = () => {
    if (activeRow.value?.attendance_id) {
        manualForm.put(update(activeRow.value.attendance_id).url, {
            onSuccess: () => {
                manualModalOpen.value = false;
            },
        });
    } else {
        manualForm.post(manual().url, {
            onSuccess: () => {
                manualModalOpen.value = false;
            },
        });
    }
};

const openExcuseLateModal = (row: AttendanceRow) => {
    activeRow.value = row;
    excuseLateForm.reset();
    excuseLateForm.clearErrors();
    excuseLateModalOpen.value = true;
};

const submitExcuseLate = () => {
    if (!activeRow.value?.attendance_id) {
        return;
    }
    excuseLateForm.patch(excuseLate(activeRow.value.attendance_id).url, {
        onSuccess: () => {
            excuseLateModalOpen.value = false;
        },
    });
};

const handleEarlyLeave = (row: AttendanceRow, decision: 'confirmed' | 'rejected') => {
    if (!row.attendance_id) {
        return;
    }
    router.patch(confirmEarlyLeave(row.attendance_id).url, { decision }, { preserveScroll: true });
};

const confirmNotCheckedInOk = (row: AttendanceRow) => {
    if (!row.attendance_id) {
        return;
    }
    router.patch(confirmNotCheckedIn(row.attendance_id).url, { decision: 'confirmed' }, { preserveScroll: true });
};

const openRejectNotCheckedIn = (row: AttendanceRow) => {
    activeRow.value = row;
    rejectNotCheckedInForm.decision = 'rejected';
    rejectNotCheckedInForm.final_status = 'absent';
    rejectNotCheckedInForm.note = '';
    rejectNotCheckedInForm.clearErrors();
    rejectNotCheckedInModalOpen.value = true;
};

const submitRejectNotCheckedIn = () => {
    if (!activeRow.value?.attendance_id) {
        return;
    }
    rejectNotCheckedInForm.patch(confirmNotCheckedIn(activeRow.value.attendance_id).url, {
        onSuccess: () => {
            rejectNotCheckedInModalOpen.value = false;
        },
    });
};
</script>

<template>
    <Head title="Presensi Kelas" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Presensi Kelas" description="Pantau kehadiran siswa, input Sakit/Izin, koreksi manual, dan konfirmasi pulang cepat" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <form @submit.prevent="applyFilter" class="flex flex-wrap items-center gap-2">
                <Input v-model="selectedDate" type="date" class="w-44" />
                <select
                    v-if="classrooms.length > 1"
                    v-model="selectedClassroom"
                    class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm"
                >
                    <option v-for="c in classrooms" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                </select>
                <Button type="submit" variant="outline">Tampilkan</Button>
            </form>
        </div>

        <EmptyState
            v-if="rows.length === 0"
            title="Belum ada siswa"
            description="Belum ada siswa aktif pada kelas perwalian Anda."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">NIS</th>
                        <th class="px-4 py-3 font-medium">Nama Siswa</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 font-medium">Masuk</th>
                        <th class="px-4 py-3 font-medium">Pulang</th>
                        <th class="px-4 py-3 font-medium">Catatan</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="row in rows" :key="row.student_id">
                        <td class="px-4 py-3 font-mono text-xs">{{ row.nis }}</td>
                        <td class="px-4 py-3 font-medium">{{ row.name }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <Badge :variant="row.status === 'not_present_yet' ? 'outline' : 'secondary'">
                                    {{ row.status_label }}
                                    <template v-if="row.late_minutes > 0"> ({{ row.late_minutes }}m)</template>
                                </Badge>
                                <Badge v-if="row.late_excused" variant="default">Terlambat Sah</Badge>
                                <Badge v-if="row.early_leave_status === 'pending'" variant="destructive">Pulang Cepat?</Badge>
                                <Badge v-if="row.not_checked_in_status === 'pending'" variant="destructive">Tidak Tap Masuk?</Badge>
                            </div>
                        </td>
                        <td class="px-4 py-3 font-mono text-xs">{{ row.check_in_at ?? '-' }}</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ row.check_out_at ?? '-' }}</td>
                        <td class="px-4 py-3 text-xs text-muted-foreground">{{ row.notes ?? '-' }}</td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex flex-wrap items-center justify-end gap-1">
                                <template v-if="row.early_leave_status === 'pending'">
                                    <Button size="sm" variant="outline" title="Setujui Pulang Cepat" @click="handleEarlyLeave(row, 'confirmed')">
                                        <Check class="h-3.5 w-3.5 text-emerald-600" />
                                    </Button>
                                    <Button size="sm" variant="outline" title="Tolak Pulang Cepat" @click="handleEarlyLeave(row, 'rejected')">
                                        <X class="h-3.5 w-3.5 text-destructive" />
                                    </Button>
                                </template>

                                <template v-if="row.not_checked_in_status === 'pending'">
                                    <Button size="sm" variant="outline" title="Konfirmasi Hadir" @click="confirmNotCheckedInOk(row)">
                                        <Check class="h-3.5 w-3.5 text-emerald-600" />
                                    </Button>
                                    <Button size="sm" variant="outline" title="Tolak Tidak Tap Masuk" @click="openRejectNotCheckedIn(row)">
                                        <X class="h-3.5 w-3.5 text-destructive" />
                                    </Button>
                                </template>

                                <Button
                                    v-if="row.attendance_id && row.status === 'late' && !row.late_excused"
                                    size="sm"
                                    variant="ghost"
                                    title="Kecualikan Terlambat"
                                    @click="openExcuseLateModal(row)"
                                >
                                    <ShieldCheck class="h-3.5 w-3.5 text-sky-600" />
                                </Button>

                                <Button size="sm" variant="ghost" title="Input Sakit/Izin" @click="openExcusedModal(row)">
                                    <FilePlus2 class="h-3.5 w-3.5" />
                                </Button>

                                <Button size="sm" variant="ghost" title="Koreksi Presensi" @click="openManualModal(row)">
                                    <Pencil class="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Sakit / Izin -->
    <Dialog :open="excusedModalOpen" @update:open="excusedModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Input Sakit / Izin</DialogTitle>
                <DialogDescription>{{ activeRow?.name }} ({{ selectedDate }})</DialogDescription>
            </DialogHeader>
            <form @submit.prevent="submitExcused" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="exc_status">Keterangan</Label>
                    <select id="exc_status" v-model="excusedForm.status" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                        <option value="sick">Sakit</option>
                        <option value="excused">Izin</option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <Label for="exc_notes">Catatan / Alasan</Label>
                    <Input id="exc_notes" v-model="excusedForm.notes" required placeholder="Misal: Demam, surat dokter terlampir" />
                    <InputError :message="excusedForm.errors.notes" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="exc_file">Lampiran Surat (Opsional, JPG/PNG/PDF)</Label>
                    <Input
                        id="exc_file"
                        type="file"
                        accept=".jpg,.jpeg,.png,.pdf"
                        @change="(e: Event) => { excusedForm.attachment = (e.target as HTMLInputElement).files?.[0] ?? null; }"
                    />
                    <InputError :message="excusedForm.errors.attachment" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="excusedModalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="excusedForm.processing">Simpan</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <!-- Modal Koreksi Manual -->
    <Dialog :open="manualModalOpen" @update:open="manualModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Koreksi Presensi</DialogTitle>
                <DialogDescription>{{ activeRow?.name }} ({{ selectedDate }})</DialogDescription>
            </DialogHeader>
            <form @submit.prevent="submitManual" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="man_status">Status</Label>
                    <select id="man_status" v-model="manualForm.status" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                        <option v-for="s in statusOptions" :key="s.value" :value="s.value">{{ s.label }}</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="grid gap-1.5">
                        <Label for="man_in">Jam Masuk</Label>
                        <Input id="man_in" v-model="manualForm.check_in_at" type="time" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="man_out">Jam Pulang</Label>
                        <Input id="man_out" v-model="manualForm.check_out_at" type="time" />
                    </div>
                </div>
                <div class="grid gap-1.5">
                    <Label for="man_notes">Alasan Koreksi (Wajib)</Label>
                    <Input id="man_notes" v-model="manualForm.notes" required placeholder="Alasan perubahan status/jam" />
                    <InputError :message="manualForm.errors.notes" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="manualModalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="manualForm.processing">Simpan Koreksi</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <!-- Modal Pengecualian Terlambat -->
    <Dialog :open="excuseLateModalOpen" @update:open="excuseLateModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Pengecualian Keterlambatan</DialogTitle>
                <DialogDescription>{{ activeRow?.name }} — pembinaan terkait akan dibatalkan otomatis.</DialogDescription>
            </DialogHeader>
            <form @submit.prevent="submitExcuseLate" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="exc_late_reason">Alasan Sah</Label>
                    <Input id="exc_late_reason" v-model="excuseLateForm.reason" required placeholder="Misal: Izin ke puskesmas pagi" />
                    <InputError :message="excuseLateForm.errors.reason" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="excuseLateModalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="excuseLateForm.processing">Konfirmasi Pengecualian</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <!-- Modal Tolak Tidak Tap Masuk -->
    <Dialog :open="rejectNotCheckedInModalOpen" @update:open="rejectNotCheckedInModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Tolak Tidak Tap Masuk</DialogTitle>
                <DialogDescription>{{ activeRow?.name }} — jam pulang akan dikosongkan. Tentukan status akhir dan alasan.</DialogDescription>
            </DialogHeader>
            <form @submit.prevent="submitRejectNotCheckedIn" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="rej_status">Status Akhir</Label>
                    <select id="rej_status" v-model="rejectNotCheckedInForm.final_status" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                        <option v-for="s in statusOptions" :key="s.value" :value="s.value">{{ s.label }}</option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <Label for="rej_note">Alasan Penolakan (Wajib)</Label>
                    <Input id="rej_note" v-model="rejectNotCheckedInForm.note" required placeholder="Jelaskan alasan penolakan" />
                    <InputError :message="rejectNotCheckedInForm.errors.note" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="rejectNotCheckedInModalOpen = false">Batal</Button>
                    <Button type="submit" variant="destructive" :disabled="rejectNotCheckedInForm.processing">Tolak & Simpan</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
