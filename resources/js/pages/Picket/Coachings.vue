<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, store, update } from '@/routes/picket/coachings';

type CoachingRow = {
    id: number;
    student_id: number;
    nis: string | null;
    student_name: string | null;
    classroom_name: string | null;
    coaching_type_name: string | null;
    scheduled_date: string;
    status: string;
    status_label: string;
    notes: string | null;
    handler_name: string | null;
    completed_at: string | null;
};
type StudentOption = { id: number; nis: string; name: string; classroom_name: string | null };
type TypeOption = { id: number; name: string };
type StatusOption = { value: string; label: string };

const props = defineProps<{
    coachings: PaginatedData<CoachingRow>;
    today: string;
    coachingTypes: TypeOption[];
    students: StudentOption[];
    statusOptions: StatusOption[];
    filters: { search?: string; status?: string; date?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pembinaan Piket', href: index() }],
    },
});

const search = ref(props.filters.search ?? '');
const filterStatus = ref(props.filters.status ?? '');
const filterDate = ref(props.filters.date ?? '');

const createModalOpen = ref(false);
const updateModalOpen = ref(false);
const activeRow = ref<CoachingRow | null>(null);

const createForm = useForm({
    student_id: props.students[0]?.id ?? ('' as number | ''),
    coaching_type_id: props.coachingTypes[0]?.id ?? ('' as number | ''),
    scheduled_date: props.today,
    notes: '',
});

const updateForm = useForm({
    status: 'completed',
    notes: '',
});

const applyFilter = () => {
    router.get(
        index().url,
        {
            search: search.value || undefined,
            status: filterStatus.value || undefined,
            date: filterDate.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};

const openUpdate = (row: CoachingRow) => {
    activeRow.value = row;
    updateForm.status = row.status;
    updateForm.notes = row.notes ?? '';
    updateForm.clearErrors();
    updateModalOpen.value = true;
};

const submitCreate = () => {
    createForm.post(store().url, {
        onSuccess: () => {
            createModalOpen.value = false;
        },
    });
};

const submitUpdate = () => {
    if (!activeRow.value) {
        return;
    }
    updateForm.patch(update(activeRow.value.id).url, {
        onSuccess: () => {
            updateModalOpen.value = false;
        },
    });
};
</script>

<template>
    <Head title="Pembinaan Piket" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Pembinaan Piket" description="Daftar siswa yang mengikuti kegiatan pembinaan saat istirahat" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <form @submit.prevent="applyFilter" class="flex flex-wrap items-center gap-2">
                    <Input v-model="search" class="w-48 sm:w-56" placeholder="Cari nama atau NIS..." />
                    <Input v-model="filterDate" type="date" class="w-40" />
                    <select v-model="filterStatus" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                        <option value="">Semua Status</option>
                        <option v-for="s in statusOptions" :key="s.value" :value="s.value">{{ s.label }}</option>
                    </select>
                    <Button type="submit" variant="outline">Filter</Button>
                </form>
                <PaginationControls v-if="coachings.data.length > 0" :paginator="coachings" compact />
            </div>

            <Button @click="createModalOpen = true">
                <Plus class="mr-1.5 h-4 w-4" />
                Tambah Pembinaan
            </Button>
        </div>

        <EmptyState
            v-if="coachings.data.length === 0"
            title="Belum ada jadwal pembinaan"
            description="Pembinaan otomatis muncul saat siswa terlambat atau dapat ditambahkan secara manual."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Tanggal</th>
                            <th class="px-4 py-3 font-medium">Siswa</th>
                            <th class="px-4 py-3 font-medium">Kelas</th>
                            <th class="px-4 py-3 font-medium">Kegiatan</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium">Catatan</th>
                            <th class="px-4 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="row in coachings.data" :key="row.id">
                            <td class="px-4 py-3 font-mono text-xs">{{ row.scheduled_date }}</td>
                            <td class="px-4 py-3">
                                <p class="font-medium">{{ row.student_name ?? '-' }}</p>
                                <p class="font-mono text-xs text-muted-foreground">{{ row.nis }}</p>
                            </td>
                            <td class="px-4 py-3">{{ row.classroom_name ?? '-' }}</td>
                            <td class="px-4 py-3">{{ row.coaching_type_name ?? '-' }}</td>
                            <td class="px-4 py-3">
                                <Badge :variant="row.status === 'completed' ? 'default' : 'secondary'">
                                    {{ row.status_label }}
                                </Badge>
                            </td>
                            <td class="px-4 py-3 text-xs text-muted-foreground">{{ row.notes ?? '-' }}</td>
                            <td class="px-4 py-3 text-right">
                                <Button size="sm" variant="ghost" @click="openUpdate(row)">
                                    <Pencil class="h-3.5 w-3.5" />
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationControls :paginator="coachings" />
        </template>
    </div>

    <Dialog :open="createModalOpen" @update:open="createModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Tambah Pembinaan Manual</DialogTitle>
            </DialogHeader>
            <form @submit.prevent="submitCreate" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="pc_stu">Siswa</Label>
                    <select id="pc_stu" v-model="createForm.student_id" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm" required>
                        <option v-for="s in students" :key="s.id" :value="s.id">
                            {{ s.nis }} · {{ s.name }} ({{ s.classroom_name ?? '-' }})
                        </option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <Label for="pc_type">Kegiatan</Label>
                    <select id="pc_type" v-model="createForm.coaching_type_id" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm" required>
                        <option v-for="t in coachingTypes" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <Label for="pc_date">Tanggal</Label>
                    <Input id="pc_date" v-model="createForm.scheduled_date" type="date" required />
                </div>
                <div class="grid gap-1.5">
                    <Label for="pc_notes">Catatan</Label>
                    <Input id="pc_notes" v-model="createForm.notes" placeholder="Catatan singkat..." />
                    <InputError :message="createForm.errors.notes" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="createModalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="createForm.processing">Simpan</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <Dialog :open="updateModalOpen" @update:open="updateModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Catat Pelaksanaan Pembinaan</DialogTitle>
                <DialogDescription>{{ activeRow?.student_name }} — {{ activeRow?.coaching_type_name }}</DialogDescription>
            </DialogHeader>
            <form @submit.prevent="submitUpdate" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="pu_status">Status</Label>
                    <select id="pu_status" v-model="updateForm.status" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                        <option v-for="s in statusOptions" :key="s.value" :value="s.value">{{ s.label }}</option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <Label for="pu_notes">Catatan Pelaksanaan</Label>
                    <Input id="pu_notes" v-model="updateForm.notes" placeholder="Siswa mengikuti kegiatan dengan tertib" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="updateModalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="updateForm.processing">Simpan</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
