<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, index, store, update } from '@/routes/admin/coaching-types';

type TypeRow = {
    id: number;
    name: string;
    description: string | null;
    is_active: boolean;
};

defineProps<{
    coachingTypes: PaginatedData<TypeRow>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Jenis Pembinaan', href: index() }],
    },
});

const modalOpen = ref(false);
const editingId = ref<number | null>(null);
const deleteTarget = ref<TypeRow | null>(null);

const form = useForm({
    name: '',
    description: '',
    is_active: true,
});

const openCreate = () => {
    editingId.value = null;
    form.reset('name', 'description');
    form.is_active = true;
    form.clearErrors();
    modalOpen.value = true;
};

const openEdit = (item: TypeRow) => {
    editingId.value = item.id;
    form.name = item.name;
    form.description = item.description ?? '';
    form.is_active = item.is_active;
    form.clearErrors();
    modalOpen.value = true;
};

const submit = () => {
    if (editingId.value !== null) {
        form.put(update(editingId.value).url, { onSuccess: () => { modalOpen.value = false; } });
    } else {
        form.post(store().url, { onSuccess: () => { modalOpen.value = false; } });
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
    <Head title="Jenis Pembinaan" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Jenis Pembinaan" description="Kelola jenis kegiatan pembinaan siswa yang mendidik saat istirahat" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <PaginationControls v-if="coachingTypes.data.length > 0" :paginator="coachingTypes" compact />
            <div v-else />
            <Button @click="openCreate">
                <Plus class="mr-1.5 h-4 w-4" />
                Tambah Jenis
            </Button>
        </div>

        <EmptyState
            v-if="coachingTypes.data.length === 0"
            title="Belum ada jenis pembinaan"
            description="Tambahkan kegiatan pembinaan seperti Mengaji 5 menit atau Membaca di perpustakaan."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Nama Kegiatan</th>
                            <th class="px-4 py-3 font-medium">Deskripsi</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="item in coachingTypes.data" :key="item.id">
                            <td class="px-4 py-3 font-medium">{{ item.name }}</td>
                            <td class="px-4 py-3 text-muted-foreground">{{ item.description ?? '-' }}</td>
                            <td class="px-4 py-3">
                                <Badge :variant="item.is_active ? 'default' : 'secondary'">
                                    {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                                </Badge>
                            </td>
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

            <PaginationControls :paginator="coachingTypes" />
        </template>
    </div>

    <Dialog :open="modalOpen" @update:open="modalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ editingId !== null ? 'Edit Jenis Pembinaan' : 'Tambah Jenis Pembinaan' }}</DialogTitle>
            </DialogHeader>
            <form @submit.prevent="submit" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="ct_name">Nama Kegiatan</Label>
                    <Input id="ct_name" v-model="form.name" required placeholder="Mengaji 5 menit di mushola" />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="ct_desc">Deskripsi (Opsional)</Label>
                    <Input id="ct_desc" v-model="form.description" placeholder="Keterangan singkat..." />
                    <InputError :message="form.errors.description" />
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-input" />
                    Aktif
                </label>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="modalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="form.processing">Simpan</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <ConfirmDialog
        :open="deleteTarget !== null"
        title="Hapus Jenis Pembinaan"
        :description="`Yakin ingin menghapus jenis pembinaan '${deleteTarget?.name ?? ''}'?`"
        confirm-label="Hapus"
        @update:open="(val) => { if (!val) deleteTarget = null; }"
        @confirm="confirmDelete"
    />
</template>
