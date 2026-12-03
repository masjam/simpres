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
import { destroy, index, store, update } from '@/routes/admin/classrooms';

type AcademicYearOption = { id: number; name: string; is_active: boolean };
type TeacherOption = { id: number; name: string };
type ClassroomRow = {
    id: number;
    academic_year_id: number;
    grade_level: number;
    name: string;
    homeroom_teacher_id: number | null;
    enrollments_count: number;
    academic_year?: { id: number; name: string };
    homeroom_teacher?: { id: number; name: string } | null;
};

const props = defineProps<{
    classrooms: PaginatedData<ClassroomRow>;
    academicYears: AcademicYearOption[];
    selectedAcademicYearId: number | null;
    teachers: TeacherOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Kelas & Rombel', href: index() }],
    },
});

const modalOpen = ref(false);
const editingId = ref<number | null>(null);
const deleteTarget = ref<ClassroomRow | null>(null);

const form = useForm({
    academic_year_id: props.selectedAcademicYearId ?? props.academicYears[0]?.id ?? '',
    grade_level: 1,
    name: '',
    homeroom_teacher_id: '' as number | string,
});

const openCreate = () => {
    editingId.value = null;
    form.reset('name', 'homeroom_teacher_id');
    form.academic_year_id = props.selectedAcademicYearId ?? props.academicYears[0]?.id ?? '';
    form.clearErrors();
    modalOpen.value = true;
};

const openEdit = (item: ClassroomRow) => {
    editingId.value = item.id;
    form.academic_year_id = item.academic_year_id;
    form.grade_level = item.grade_level;
    form.name = item.name;
    form.homeroom_teacher_id = item.homeroom_teacher_id ?? '';
    form.clearErrors();
    modalOpen.value = true;
};

const submit = () => {
    const payload = {
        ...form.data(),
        homeroom_teacher_id: form.homeroom_teacher_id === '' ? null : Number(form.homeroom_teacher_id),
    };

    if (editingId.value !== null) {
        form.transform(() => payload).put(update(editingId.value).url, { onSuccess: () => { modalOpen.value = false; } });
    } else {
        form.transform(() => payload).post(store().url, { onSuccess: () => { modalOpen.value = false; } });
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
    <Head title="Kelas & Rombel" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Kelas & Rombel" description="Kelola tingkat kelas, nama rombel, dan wali kelas" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <PaginationControls v-if="classrooms.data.length > 0" :paginator="classrooms" compact />
            <div v-else />
            <Button @click="openCreate">
                <Plus class="mr-1.5 h-4 w-4" />
                Tambah Kelas
            </Button>
        </div>

        <EmptyState
            v-if="classrooms.data.length === 0"
            title="Belum ada kelas"
            description="Tambahkan rombel untuk tahun ajaran aktif."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Kelas</th>
                        <th class="px-4 py-3 font-medium">Tingkat</th>
                        <th class="px-4 py-3 font-medium">Tahun Ajaran</th>
                        <th class="px-4 py-3 font-medium">Wali Kelas</th>
                        <th class="px-4 py-3 font-medium">Siswa Aktif</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="item in classrooms.data" :key="item.id">
                        <td class="px-4 py-3 font-medium">{{ item.name }}</td>
                        <td class="px-4 py-3">Tingkat {{ item.grade_level }}</td>
                        <td class="px-4 py-3 text-muted-foreground">{{ item.academic_year?.name }}</td>
                        <td class="px-4 py-3">{{ item.homeroom_teacher?.name ?? '-' }}</td>
                        <td class="px-4 py-3 text-muted-foreground">{{ item.enrollments_count }} siswa</td>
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

            <PaginationControls :paginator="classrooms" />
        </template>
    </div>

    <Dialog :open="modalOpen" @update:open="modalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ editingId !== null ? 'Edit Kelas' : 'Tambah Kelas' }}</DialogTitle>
            </DialogHeader>
            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid gap-1.5">
                    <Label for="academic_year_id">Tahun Ajaran</Label>
                    <select
                        id="academic_year_id"
                        v-model="form.academic_year_id"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                        required
                    >
                        <option v-for="y in academicYears" :key="y.id" :value="y.id">{{ y.name }}</option>
                    </select>
                    <InputError :message="form.errors.academic_year_id" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="grade_level">Tingkat</Label>
                    <select
                        id="grade_level"
                        v-model.number="form.grade_level"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                        required
                    >
                        <option v-for="g in 6" :key="g" :value="g">Kelas {{ g }}</option>
                    </select>
                    <InputError :message="form.errors.grade_level" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="name">Nama Rombel</Label>
                    <Input id="name" v-model="form.name" placeholder="3C" required />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="homeroom_teacher_id">Wali Kelas</Label>
                    <select
                        id="homeroom_teacher_id"
                        v-model="form.homeroom_teacher_id"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                    >
                        <option value="">-- Belum ditentukan --</option>
                        <option v-for="t in teachers" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                    <InputError :message="form.errors.homeroom_teacher_id" />
                </div>
                <DialogFooter>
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
        title="Hapus Kelas"
        :description="`Yakin ingin menghapus kelas ${deleteTarget?.name ?? ''}?`"
        confirm-label="Hapus"
        @update:open="(val) => { if (!val) deleteTarget = null; }"
        @confirm="confirmDelete"
    />
</template>
