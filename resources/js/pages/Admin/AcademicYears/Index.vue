<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { CheckCircle2, Pencil, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { activate, destroy, index, store, update } from '@/routes/admin/academic-years';

type AcademicYearRow = {
    id: number;
    name: string;
    start_date: string;
    end_date: string;
    is_active: boolean;
    semesters_count: number;
    classrooms_count: number;
};

defineProps<{
    academicYears: PaginatedData<AcademicYearRow>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Tahun Ajaran', href: index() }],
    },
});

const modalOpen = ref(false);
const editingId = ref<number | null>(null);
const deleteTarget = ref<AcademicYearRow | null>(null);

const form = useForm({
    name: '',
    start_date: '',
    end_date: '',
});

const openCreate = () => {
    editingId.value = null;
    form.reset();
    form.clearErrors();
    modalOpen.value = true;
};

const openEdit = (item: AcademicYearRow) => {
    editingId.value = item.id;
    form.name = item.name;
    form.start_date = item.start_date.slice(0, 10);
    form.end_date = item.end_date.slice(0, 10);
    form.clearErrors();
    modalOpen.value = true;
};

const submit = () => {
    if (editingId.value !== null) {
        form.put(update(editingId.value).url, {
            onSuccess: () => {
                modalOpen.value = false;
                form.reset();
            },
        });
    } else {
        form.post(store().url, {
            onSuccess: () => {
                modalOpen.value = false;
                form.reset();
            },
        });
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
    <Head title="Tahun Ajaran" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            title="Tahun Ajaran"
            description="Kelola periode tahun ajaran sekolah dan aktifkan tahun ajaran berjalan"
        />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <PaginationControls v-if="academicYears.data.length > 0" :paginator="academicYears" compact />
            <div v-else />
            <Button @click="openCreate">
                <Plus class="mr-1.5 h-4 w-4" />
                Tambah Tahun Ajaran
            </Button>
        </div>

        <EmptyState
            v-if="academicYears.data.length === 0"
            title="Belum ada tahun ajaran"
            description="Tambahkan tahun ajaran pertama dengan menekan tombol Tambah Tahun Ajaran."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Tahun Ajaran</th>
                        <th class="px-4 py-3 font-medium">Periode</th>
                        <th class="px-4 py-3 font-medium">Kelas</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="item in academicYears.data" :key="item.id">
                        <td class="px-4 py-3 font-medium text-foreground">{{ item.name }}</td>
                        <td class="px-4 py-3 text-muted-foreground">
                            {{ item.start_date.slice(0, 10) }} s.d. {{ item.end_date.slice(0, 10) }}
                        </td>
                        <td class="px-4 py-3 text-muted-foreground">{{ item.classrooms_count }} kelas</td>
                        <td class="px-4 py-3">
                            <Badge v-if="item.is_active" variant="default">Aktif</Badge>
                            <Badge v-else variant="secondary">Nonaktif</Badge>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <Button
                                    v-if="!item.is_active"
                                    size="sm"
                                    variant="outline"
                                    @click="router.post(activate(item.id).url)"
                                >
                                    <CheckCircle2 class="mr-1 h-3.5 w-3.5" />
                                    Aktifkan
                                </Button>
                                <Button size="sm" variant="ghost" @click="openEdit(item)">
                                    <Pencil class="h-3.5 w-3.5" />
                                </Button>
                                <Button
                                    v-if="!item.is_active"
                                    size="sm"
                                    variant="ghost"
                                    class="text-destructive"
                                    @click="deleteTarget = item"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            </div>

            <PaginationControls :paginator="academicYears" />
        </template>
    </div>

    <Dialog :open="modalOpen" @update:open="modalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ editingId !== null ? 'Edit Tahun Ajaran' : 'Tambah Tahun Ajaran' }}</DialogTitle>
            </DialogHeader>
            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid gap-1.5">
                    <Label for="name">Nama Tahun Ajaran</Label>
                    <Input id="name" v-model="form.name" placeholder="2026/2027" required />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="start_date">Tanggal Mulai</Label>
                    <Input id="start_date" v-model="form.start_date" type="date" required />
                    <InputError :message="form.errors.start_date" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="end_date">Tanggal Selesai</Label>
                    <Input id="end_date" v-model="form.end_date" type="date" required />
                    <InputError :message="form.errors.end_date" />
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
        title="Hapus Tahun Ajaran"
        :description="`Yakin ingin menghapus tahun ajaran ${deleteTarget?.name ?? ''}? Tindakan ini tidak dapat dibatalkan.`"
        confirm-label="Hapus"
        @update:open="(val) => { if (!val) deleteTarget = null; }"
        @confirm="confirmDelete"
    />
</template>
