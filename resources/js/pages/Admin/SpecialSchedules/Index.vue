<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, index, store, update } from '@/routes/admin/special-schedules';

type SpecialScheduleRow = {
    id: number;
    date: string;
    grade_level: number | null;
    name: string;
    check_in_start: string;
    on_time_until: string;
    late_tolerance_minutes: number;
    check_out_start: string;
    check_out_end: string;
};

defineProps<{
    specialSchedules: PaginatedData<SpecialScheduleRow>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Jadwal Khusus', href: index() }],
    },
});

const modalOpen = ref(false);
const editingId = ref<number | null>(null);
const deleteTarget = ref<SpecialScheduleRow | null>(null);

const form = useForm({
    date: '',
    grade_level: '' as string | number,
    name: '',
    check_in_start: '06:30',
    on_time_until: '07:30',
    late_tolerance_minutes: 5,
    check_out_start: '10:00',
    check_out_end: '11:30',
    is_active: true,
});

const openCreate = () => {
    editingId.value = null;
    form.reset('date', 'name');
    form.grade_level = '';
    form.clearErrors();
    modalOpen.value = true;
};

const openEdit = (item: SpecialScheduleRow) => {
    editingId.value = item.id;
    form.date = item.date.slice(0, 10);
    form.grade_level = item.grade_level ?? '';
    form.name = item.name;
    form.check_in_start = item.check_in_start.slice(0, 5);
    form.on_time_until = item.on_time_until.slice(0, 5);
    form.late_tolerance_minutes = item.late_tolerance_minutes;
    form.check_out_start = item.check_out_start.slice(0, 5);
    form.check_out_end = item.check_out_end.slice(0, 5);
    form.clearErrors();
    modalOpen.value = true;
};

const submit = () => {
    const transformer = (data: typeof form) => ({
        ...data,
        grade_level: data.grade_level === '' ? null : Number(data.grade_level),
    });

    if (editingId.value !== null) {
        form.transform(transformer).put(update(editingId.value).url, { onSuccess: () => { modalOpen.value = false; } });
    } else {
        form.transform(transformer).post(store().url, { onSuccess: () => { modalOpen.value = false; } });
    }
};

const confirmDelete = () => {
    if (!deleteTarget.value) {
        return;
    }
    router.delete(destroy(deleteTarget.value.id).url, {
        onFinish: () => {
            deleteTarget.value = null;
        },
    });
};
</script>

<template>
    <Head title="Jadwal Khusus" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            title="Jadwal Khusus per Tanggal"
            description="Atur jam masuk/pulang khusus untuk tanggal tertentu (mis. ujian atau kegiatan sekolah)"
        />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <PaginationControls v-if="specialSchedules.data.length > 0" :paginator="specialSchedules" compact />
            <div v-else />
            <Button @click="openCreate">
                <Plus class="mr-1.5 h-4 w-4" />
                Tambah Jadwal Khusus
            </Button>
        </div>

        <EmptyState
            v-if="specialSchedules.data.length === 0"
            title="Belum ada jadwal khusus"
            description="Tambahkan jadwal khusus bila ada perubahan jam sekolah pada tanggal tertentu."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Tanggal</th>
                        <th class="px-4 py-3 font-medium">Tingkat</th>
                        <th class="px-4 py-3 font-medium">Keterangan</th>
                        <th class="px-4 py-3 font-medium">Jam Masuk</th>
                        <th class="px-4 py-3 font-medium">Jam Pulang</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="item in specialSchedules.data" :key="item.id">
                        <td class="px-4 py-3 font-mono text-xs">{{ item.date.slice(0, 10) }}</td>
                        <td class="px-4 py-3">{{ item.grade_level ? `Kelas ${item.grade_level}` : 'Semua Tingkat' }}</td>
                        <td class="px-4 py-3 font-medium">{{ item.name }}</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ item.check_in_start.slice(0, 5) }} - {{ item.on_time_until.slice(0, 5) }}</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ item.check_out_start.slice(0, 5) }} - {{ item.check_out_end.slice(0, 5) }}</td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <Button size="sm" variant="ghost" @click="openEdit(item)">
                                    <Pencil class="h-3.5 w-3.5" />
                                </Button>
                                <Button size="sm" variant="ghost" class="text-destructive" @click="deleteTarget = item">
                                    <Trash2 class="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            </div>

            <PaginationControls :paginator="specialSchedules" />
        </template>
    </div>

    <Dialog :open="modalOpen" @update:open="modalOpen = $event">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{ editingId !== null ? 'Edit Jadwal Khusus' : 'Tambah Jadwal Khusus' }}</DialogTitle>
            </DialogHeader>
            <form @submit.prevent="submit" class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-1.5">
                    <Label for="date">Tanggal</Label>
                    <Input id="date" v-model="form.date" type="date" required />
                    <InputError :message="form.errors.date" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="grade_level">Tingkat Kelas</Label>
                    <select
                        id="grade_level"
                        v-model="form.grade_level"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                    >
                        <option value="">Semua Tingkat</option>
                        <option v-for="g in 6" :key="g" :value="g">Kelas {{ g }}</option>
                    </select>
                    <InputError :message="form.errors.grade_level" />
                </div>
                <div class="grid gap-1.5 sm:col-span-2">
                    <Label for="name">Keterangan Kegiatan</Label>
                    <Input id="name" v-model="form.name" placeholder="Contoh: Penilaian Akhir Semester" required />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="check_in_start">Mulai Masuk</Label>
                    <Input id="check_in_start" v-model="form.check_in_start" type="time" required />
                    <InputError :message="form.errors.check_in_start" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="on_time_until">Batas Tepat Waktu</Label>
                    <Input id="on_time_until" v-model="form.on_time_until" type="time" required />
                    <InputError :message="form.errors.on_time_until" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="check_out_start">Pulang Mulai</Label>
                    <Input id="check_out_start" v-model="form.check_out_start" type="time" required />
                    <InputError :message="form.errors.check_out_start" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="check_out_end">Pulang Selesai</Label>
                    <Input id="check_out_end" v-model="form.check_out_end" type="time" required />
                    <InputError :message="form.errors.check_out_end" />
                </div>
                <DialogFooter class="sm:col-span-2">
                    <Button type="button" variant="outline" @click="modalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="form.processing">
                        {{ editingId !== null ? 'Perbarui' : 'Simpan' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <ConfirmDialog
        :open="deleteTarget !== null"
        title="Hapus Jadwal Khusus"
        :description="`Yakin ingin menghapus jadwal khusus '${deleteTarget?.name ?? ''}'?`"
        confirm-label="Hapus"
        @update:open="(val) => { if (!val) deleteTarget = null; }"
        @confirm="confirmDelete"
    />
</template>
