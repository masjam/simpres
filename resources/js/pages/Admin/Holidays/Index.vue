<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { CalendarRange, Plus, RefreshCw, Trash2 } from '@lucide/vue';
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
import { destroy, index, range, store, sync } from '@/routes/admin/holidays';

type HolidayRow = {
    id: number;
    ids: number[];
    start_date: string;
    end_date: string;
    name: string;
    grade_level: number | null;
    notes: string | null;
};

defineProps<{
    holidays: PaginatedData<HolidayRow>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Hari Libur', href: index() }],
    },
});

const singleModalOpen = ref(false);
const rangeModalOpen = ref(false);
const syncModalOpen = ref(false);
const deleteTarget = ref<HolidayRow | null>(null);

const form = useForm({
    date: '',
    name: '',
    grade_level: '' as string | number,
    notes: '',
});

const syncForm = useForm({
    year: new Date().getFullYear(),
    national_only: true,
});

const rangeForm = useForm({
    start_date: '',
    end_date: '',
    name: '',
    grade_level: '' as string | number,
});

const submit = () => {
    form.transform((data) => ({
        ...data,
        grade_level: data.grade_level === '' ? null : Number(data.grade_level),
    })).post(store().url, {
        onSuccess: () => {
            singleModalOpen.value = false;
            form.reset('date', 'name', 'notes');
        },
    });
};

const submitRange = () => {
    rangeForm.transform((data) => ({
        ...data,
        grade_level: data.grade_level === '' ? null : Number(data.grade_level),
    })).post(range().url, {
        onSuccess: () => {
            rangeModalOpen.value = false;
            rangeForm.reset('start_date', 'end_date', 'name');
        },
    });
};

const submitSync = () => {
    syncForm.post(sync().url, {
        onSuccess: () => {
            syncModalOpen.value = false;
        },
    });
};

const confirmDelete = () => {
    if (!deleteTarget.value) {
        return;
    }
    router.delete(destroy(deleteTarget.value.id).url, {
        data: { ids: deleteTarget.value.ids },
        onFinish: () => {
            deleteTarget.value = null;
        },
    });
};
</script>

<template>
    <Head title="Hari Libur" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            title="Hari Libur"
            description="Hari Sabtu libur secara default. Tambahkan hari libur, libur semester, atau sinkronkan kalender Google ICS."
        />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <PaginationControls v-if="holidays.data.length > 0" :paginator="holidays" compact />
            <div v-else />
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" @click="syncModalOpen = true">
                    <RefreshCw class="mr-1.5 h-4 w-4" />
                    Sinkronkan Google ICS
                </Button>
                <Button variant="outline" @click="rangeModalOpen = true">
                    <CalendarRange class="mr-1.5 h-4 w-4" />
                    Libur Semester
                </Button>
                <Button @click="singleModalOpen = true">
                    <Plus class="mr-1.5 h-4 w-4" />
                    Tambah 1 Hari
                </Button>
            </div>
        </div>

        <EmptyState
            v-if="holidays.data.length === 0"
            title="Belum ada hari libur tambahan"
            description="Tambahkan hari libur melalui tombol di atas atau sinkronkan kalender libur Indonesia."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Tanggal</th>
                            <th class="px-4 py-3 font-medium">Keterangan</th>
                            <th class="px-4 py-3 font-medium">Cakupan</th>
                            <th class="px-4 py-3 font-medium">Sumber</th>
                            <th class="px-4 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="item in holidays.data" :key="item.id">
                            <td class="px-4 py-3 font-mono text-xs">
                                {{ item.start_date === item.end_date ? item.start_date : `${item.start_date} s.d. ${item.end_date}` }}
                            </td>
                            <td class="px-4 py-3 font-medium">{{ item.name }}</td>
                            <td class="px-4 py-3">{{ item.grade_level ? `Kelas ${item.grade_level}` : 'Semua Tingkat' }}</td>
                            <td class="px-4 py-3 text-xs text-muted-foreground">{{ item.notes ?? 'Manual' }}</td>
                            <td class="px-4 py-3 text-right">
                                <Button size="sm" variant="ghost" class="text-destructive" @click="deleteTarget = item">
                                    <Trash2 class="h-3.5 w-3.5" />
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationControls :paginator="holidays" />
        </template>
    </div>

    <Dialog :open="singleModalOpen" @update:open="singleModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Tambah Hari Libur (1 Hari)</DialogTitle>
            </DialogHeader>
            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid gap-1.5">
                    <Label for="date">Tanggal</Label>
                    <Input id="date" v-model="form.date" type="date" required />
                    <InputError :message="form.errors.date" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="name">Nama Hari Libur</Label>
                    <Input id="name" v-model="form.name" placeholder="Contoh: Hari Pendidikan Nasional" required />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="grade_level">Berlaku Untuk</Label>
                    <select
                        id="grade_level"
                        v-model="form.grade_level"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                    >
                        <option value="">Semua Tingkat</option>
                        <option v-for="g in 6" :key="g" :value="g">Khusus Kelas {{ g }}</option>
                    </select>
                    <InputError :message="form.errors.grade_level" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="singleModalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="form.processing">Simpan</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <Dialog :open="rangeModalOpen" @update:open="rangeModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Tambah Libur Semester</DialogTitle>
            </DialogHeader>
            <form @submit.prevent="submitRange" class="space-y-4">
                <div class="grid gap-1.5">
                    <Label for="range_start">Tanggal Mulai</Label>
                    <Input id="range_start" v-model="rangeForm.start_date" type="date" required />
                    <InputError :message="rangeForm.errors.start_date" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="range_end">Tanggal Selesai</Label>
                    <Input id="range_end" v-model="rangeForm.end_date" type="date" required />
                    <InputError :message="rangeForm.errors.end_date" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="range_name">Keterangan</Label>
                    <Input id="range_name" v-model="rangeForm.name" placeholder="Contoh: Libur Semester Ganjil" required />
                    <InputError :message="rangeForm.errors.name" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="range_grade">Berlaku Untuk</Label>
                    <select
                        id="range_grade"
                        v-model="rangeForm.grade_level"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                    >
                        <option value="">Semua Tingkat</option>
                        <option v-for="g in 6" :key="g" :value="g">Khusus Kelas {{ g }}</option>
                    </select>
                    <InputError :message="rangeForm.errors.grade_level" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="rangeModalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="rangeForm.processing">Simpan Libur Semester</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <Dialog :open="syncModalOpen" @update:open="syncModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Sinkronisasi Kalender Libur Indonesia</DialogTitle>
            </DialogHeader>
            <form @submit.prevent="submitSync" class="space-y-4">
                <div class="grid gap-1.5">
                    <Label for="sync_year">Tahun</Label>
                    <Input id="sync_year" v-model.number="syncForm.year" type="number" min="2020" max="2050" required />
                </div>
                <label class="flex items-center gap-2 text-sm text-muted-foreground">
                    <input v-model="syncForm.national_only" type="checkbox" class="h-4 w-4" />
                    Hanya libur nasional (lewati perayaan non-libur)
                </label>
                <InputError :message="(syncForm.errors as Record<string, string>).sync" />
                <DialogFooter>
                    <Button type="button" variant="outline" @click="syncModalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="syncForm.processing">
                        <RefreshCw class="mr-1.5 h-4 w-4" :class="{ 'animate-spin': syncForm.processing }" />
                        Sinkronkan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <ConfirmDialog
        :open="deleteTarget !== null"
        title="Hapus Hari Libur"
        :description="`Yakin ingin menghapus hari libur '${deleteTarget?.name ?? ''}'?`"
        confirm-label="Hapus"
        @update:open="(val) => { if (!val) deleteTarget = null; }"
        @confirm="confirmDelete"
    />
</template>
