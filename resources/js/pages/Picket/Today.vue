<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check, ClipboardList, MessageSquareWarning, Plus, RefreshCw, X } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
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
import { today as picketToday } from '@/routes/picket';
import {
    confirmEarlyLeave,
    confirmNotCheckedIn,
    lateReason,
    manual,
} from '@/routes/picket/attendance';

type ClassroomOption = { id: number; name: string };
type StudentOption = { id: number; nis: string; name: string; classroom_name: string | null };
type Option = { value: string; label: string };
type AttendanceRow = {
    id: number;
    student_id: number;
    nis: string | null;
    student_name: string | null;
    classroom_name: string | null;
    status: string;
    status_label: string;
    check_in_at: string | null;
    check_out_at: string | null;
    late_minutes: number;
    late_reason_type: string | null;
    late_reason_label: string | null;
    late_reason_note: string | null;
    early_leave: boolean;
    early_leave_status: string | null;
    not_checked_in: boolean;
    not_checked_in_status: string | null;
};

const props = defineProps<{
    today: string;
    lastUpdated: string;
    attendances: PaginatedData<AttendanceRow>;
    classrooms: ClassroomOption[];
    students: StudentOption[];
    summary: {
        total_students: number;
        present: number;
        late: number;
        sick_excused: number;
        pending_confirmations: number;
    };
    statusOptions: Option[];
    lateReasonOptions: Option[];
    filters: { search?: string; classroom_id?: string; status?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pantauan Piket Hari Ini', href: picketToday() }],
    },
});

const search = ref(props.filters.search ?? '');
const filterClassroom = ref(props.filters.classroom_id ?? '');
const filterStatus = ref(props.filters.status ?? '');
const autoPoll = ref(true);
let pollTimer: ReturnType<typeof setInterval> | null = null;

const manualModalOpen = ref(false);
const lateReasonModalOpen = ref(false);
const rejectNotCheckedInModalOpen = ref(false);
const activeRow = ref<AttendanceRow | null>(null);

const manualForm = useForm({
    student_id: props.students[0]?.id ?? ('' as number | ''),
    date: props.today,
    status: 'present',
    check_in_at: '',
    check_out_at: '',
    notes: '',
});

const lateReasonForm = useForm({
    late_reason_type: props.lateReasonOptions[0]?.value ?? 'overslept',
    late_reason_note: '',
});

const rejectForm = useForm({
    decision: 'rejected',
    final_status: 'absent',
    note: '',
});

const refreshData = () => {
    router.reload({
        only: ['attendances', 'summary', 'lastUpdated'],
    });
};

const applyFilter = () => {
    router.get(
        picketToday().url,
        {
            search: search.value || undefined,
            classroom_id: filterClassroom.value || undefined,
            status: filterStatus.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};

const openManualModal = () => {
    manualForm.reset('check_in_at', 'check_out_at', 'notes');
    manualForm.student_id = props.students[0]?.id ?? '';
    manualForm.date = props.today;
    manualForm.status = 'present';
    manualForm.clearErrors();
    manualModalOpen.value = true;
};

const submitManual = () => {
    manualForm.post(manual().url, {
        onSuccess: () => {
            manualModalOpen.value = false;
        },
    });
};

const openLateReasonModal = (row: AttendanceRow) => {
    activeRow.value = row;
    lateReasonForm.late_reason_type = row.late_reason_type ?? props.lateReasonOptions[0]?.value ?? 'overslept';
    lateReasonForm.late_reason_note = row.late_reason_note ?? '';
    lateReasonForm.clearErrors();
    lateReasonModalOpen.value = true;
};

const submitLateReason = () => {
    if (!activeRow.value) {
        return;
    }
    lateReasonForm.patch(lateReason(activeRow.value.id).url, {
        onSuccess: () => {
            lateReasonModalOpen.value = false;
        },
    });
};

const handleEarlyLeave = (row: AttendanceRow, decision: 'confirmed' | 'rejected') => {
    router.patch(confirmEarlyLeave(row.id).url, { decision }, { preserveScroll: true });
};

const handleConfirmNotCheckedIn = (row: AttendanceRow) => {
    router.patch(confirmNotCheckedIn(row.id).url, { decision: 'confirmed' }, { preserveScroll: true });
};

const openRejectNotCheckedIn = (row: AttendanceRow) => {
    activeRow.value = row;
    rejectForm.decision = 'rejected';
    rejectForm.final_status = 'absent';
    rejectForm.note = '';
    rejectForm.clearErrors();
    rejectNotCheckedInModalOpen.value = true;
};

const submitRejectNotCheckedIn = () => {
    if (!activeRow.value) {
        return;
    }
    rejectForm.patch(confirmNotCheckedIn(activeRow.value.id).url, {
        onSuccess: () => {
            rejectNotCheckedInModalOpen.value = false;
        },
    });
};

onMounted(() => {
    pollTimer = setInterval(() => {
        if (autoPoll.value && !manualModalOpen.value && !lateReasonModalOpen.value && !rejectNotCheckedInModalOpen.value) {
            refreshData();
        }
    }, 15000);
});

onBeforeUnmount(() => {
    if (pollTimer) {
        clearInterval(pollTimer);
    }
});
</script>

<template>
    <Head title="Pantauan Piket Hari Ini" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <Heading
                title="Pantauan Piket Hari Ini"
                :description="`Tanggal ${today} · Pembaruan otomatis tiap 15 detik (terakhir ${lastUpdated})`"
            />
            <div class="flex items-center gap-2">
                <Button size="sm" variant="outline" @click="autoPoll = !autoPoll">
                    {{ autoPoll ? 'Polling: Aktif' : 'Polling: Jeda' }}
                </Button>
                <Button size="sm" variant="outline" @click="refreshData">
                    <RefreshCw class="mr-1.5 h-3.5 w-3.5" />
                    Segarkan
                </Button>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="rounded-xl border border-border bg-card p-3.5">
                <p class="text-xs text-muted-foreground">Total Siswa Aktif</p>
                <p class="mt-1 text-2xl font-semibold">{{ summary.total_students }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3.5">
                <p class="text-xs text-muted-foreground">Hadir</p>
                <p class="mt-1 text-2xl font-semibold text-emerald-600">{{ summary.present }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3.5">
                <p class="text-xs text-muted-foreground">Terlambat</p>
                <p class="mt-1 text-2xl font-semibold text-amber-600">{{ summary.late }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3.5">
                <p class="text-xs text-muted-foreground">Sakit / Izin</p>
                <p class="mt-1 text-2xl font-semibold">{{ summary.sick_excused }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-3.5">
                <p class="text-xs text-muted-foreground">Perlu Konfirmasi</p>
                <p class="mt-1 text-2xl font-semibold text-destructive">{{ summary.pending_confirmations }}</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <form @submit.prevent="applyFilter" class="flex flex-wrap items-center gap-2">
                    <Input v-model="search" class="w-48 sm:w-56" placeholder="Cari nama atau NIS..." />
                    <select v-model="filterClassroom" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                        <option value="">Semua Kelas</option>
                        <option v-for="c in classrooms" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                    </select>
                    <select v-model="filterStatus" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                        <option value="">Semua Status</option>
                        <option v-for="s in statusOptions" :key="s.value" :value="s.value">{{ s.label }}</option>
                    </select>
                    <Button type="submit" variant="outline">Filter</Button>
                </form>
                <PaginationControls v-if="attendances.data.length > 0" :paginator="attendances" compact />
            </div>

            <Button @click="openManualModal">
                <Plus class="mr-1.5 h-4 w-4" />
                Input Manual
            </Button>
        </div>

        <EmptyState
            v-if="attendances.data.length === 0"
            title="Belum ada catatan presensi hari ini"
            description="Catatan tap kiosk atau input manual akan muncul di sini secara berkala."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">NIS</th>
                            <th class="px-4 py-3 font-medium">Nama Siswa</th>
                            <th class="px-4 py-3 font-medium">Kelas</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium">Masuk</th>
                            <th class="px-4 py-3 font-medium">Pulang</th>
                            <th class="px-4 py-3 font-medium">Alasan Terlambat</th>
                            <th class="px-4 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="row in attendances.data" :key="row.id">
                            <td class="px-4 py-3 font-mono text-xs">{{ row.nis ?? '-' }}</td>
                            <td class="px-4 py-3 font-medium">{{ row.student_name ?? '-' }}</td>
                            <td class="px-4 py-3">{{ row.classroom_name ?? '-' }}</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1">
                                    <Badge variant="secondary">
                                        {{ row.status_label }}
                                        <template v-if="row.late_minutes > 0"> ({{ row.late_minutes }}m)</template>
                                    </Badge>
                                    <Badge v-if="row.early_leave_status === 'pending'" variant="destructive">Pulang Cepat?</Badge>
                                    <Badge v-if="row.not_checked_in_status === 'pending'" variant="destructive">Tidak Tap Masuk?</Badge>
                                </div>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs">{{ row.check_in_at ?? '-' }}</td>
                            <td class="px-4 py-3 font-mono text-xs">{{ row.check_out_at ?? '-' }}</td>
                            <td class="px-4 py-3 text-xs text-muted-foreground">
                                {{ row.late_reason_label ?? '-' }}
                                <span v-if="row.late_reason_note"> — {{ row.late_reason_note }}</span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-1">
                                    <template v-if="row.early_leave_status === 'pending'">
                                        <Button size="sm" variant="outline" title="Setujui Pulang Cepat" @click="handleEarlyLeave(row, 'confirmed')">
                                            <Check class="h-3.5 w-3.5 text-emerald-600" />
                                        </Button>
                                        <Button size="sm" variant="outline" title="Tolak Pulang Cepat" @click="handleEarlyLeave(row, 'rejected')">
                                            <X class="h-3.5 w-3.5 text-destructive" />
                                        </Button>
                                    </template>

                                    <template v-if="row.not_checked_in_status === 'pending'">
                                        <Button size="sm" variant="outline" title="Konfirmasi Hadir" @click="handleConfirmNotCheckedIn(row)">
                                            <Check class="h-3.5 w-3.5 text-emerald-600" />
                                        </Button>
                                        <Button size="sm" variant="outline" title="Tolak Tidak Tap Masuk" @click="openRejectNotCheckedIn(row)">
                                            <X class="h-3.5 w-3.5 text-destructive" />
                                        </Button>
                                    </template>

                                    <Button
                                        v-if="row.status === 'late'"
                                        size="sm"
                                        variant="ghost"
                                        title="Catat Alasan Terlambat"
                                        @click="openLateReasonModal(row)"
                                    >
                                        <MessageSquareWarning class="h-3.5 w-3.5 text-amber-600" />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationControls :paginator="attendances" />
        </template>
    </div>

    <!-- Modal Input Manual -->
    <Dialog :open="manualModalOpen" @update:open="manualModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Input Presensi Manual</DialogTitle>
                <DialogDescription>Kolom yang diisi akan dikunci agar tidak tertimpa sinkronisasi offline.</DialogDescription>
            </DialogHeader>
            <form @submit.prevent="submitManual" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="pm_student">Siswa</Label>
                    <select id="pm_student" v-model="manualForm.student_id" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm" required>
                        <option v-for="s in students" :key="s.id" :value="s.id">
                            {{ s.nis }} · {{ s.name }} ({{ s.classroom_name ?? '-' }})
                        </option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <Label for="pm_status">Status</Label>
                    <select id="pm_status" v-model="manualForm.status" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                        <option v-for="s in statusOptions" :key="s.value" :value="s.value">{{ s.label }}</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="grid gap-1.5">
                        <Label for="pm_in">Jam Masuk</Label>
                        <Input id="pm_in" v-model="manualForm.check_in_at" type="time" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="pm_out">Jam Pulang</Label>
                        <Input id="pm_out" v-model="manualForm.check_out_at" type="time" />
                    </div>
                </div>
                <div class="grid gap-1.5">
                    <Label for="pm_notes">Alasan / Catatan (Wajib)</Label>
                    <Input id="pm_notes" v-model="manualForm.notes" required placeholder="Misal: Kartu tertinggal di rumah" />
                    <InputError :message="manualForm.errors.notes" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="manualModalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="manualForm.processing">Simpan</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <!-- Modal Alasan Terlambat -->
    <Dialog :open="lateReasonModalOpen" @update:open="lateReasonModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Alasan Terlambat</DialogTitle>
                <DialogDescription>{{ activeRow?.student_name }}</DialogDescription>
            </DialogHeader>
            <form @submit.prevent="submitLateReason" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="lr_type">Kategori Alasan</Label>
                    <select id="lr_type" v-model="lateReasonForm.late_reason_type" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                        <option v-for="r in lateReasonOptions" :key="r.value" :value="r.value">{{ r.label }}</option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <Label for="lr_note">Keterangan Tambahan (Opsional)</Label>
                    <Input id="lr_note" v-model="lateReasonForm.late_reason_note" placeholder="Detail singkat..." />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="lateReasonModalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="lateReasonForm.processing">Simpan</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <!-- Modal Tolak Tidak Tap Masuk -->
    <Dialog :open="rejectNotCheckedInModalOpen" @update:open="rejectNotCheckedInModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Tolak Tidak Tap Masuk</DialogTitle>
                <DialogDescription>{{ activeRow?.student_name }} — jam pulang akan dikosongkan. Tentukan status akhir dan alasan.</DialogDescription>
            </DialogHeader>
            <form @submit.prevent="submitRejectNotCheckedIn" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="pr_status">Status Akhir</Label>
                    <select id="pr_status" v-model="rejectForm.final_status" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                        <option v-for="s in statusOptions" :key="s.value" :value="s.value">{{ s.label }}</option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <Label for="pr_note">Alasan Penolakan (Wajib)</Label>
                    <Input id="pr_note" v-model="rejectForm.note" required />
                    <InputError :message="rejectForm.errors.note" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="rejectNotCheckedInModalOpen = false">Batal</Button>
                    <Button type="submit" variant="destructive" :disabled="rejectForm.processing">Tolak & Simpan</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
