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
import { destroy, index, store, update } from '@/routes/admin/teachers';

type RoleOption = { value: string; label: string };
type ClassroomOption = { id: number; name: string; grade_level: number };
type TeacherRow = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    is_active: boolean;
    roles: { id: number; name: string }[];
    assigned_classrooms: ClassroomOption[];
};

const props = defineProps<{
    teachers: PaginatedData<TeacherRow>;
    classrooms: ClassroomOption[];
    roleOptions: RoleOption[];
    filters: { search?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Guru & Staf', href: index() }],
    },
});

const modalOpen = ref(false);
const editingId = ref<number | null>(null);
const deactivateTarget = ref<TeacherRow | null>(null);
const search = ref(props.filters.search ?? '');

const form = useForm({
    name: '',
    email: '',
    phone: '',
    password: '',
    is_active: true,
    roles: ['teacher'] as string[],
    classroom_ids: [] as number[],
});

const roleLabel = (roleName: string) =>
    props.roleOptions.find((r) => r.value === roleName)?.label ?? roleName;

const toggleRole = (roleValue: string) => {
    const idx = form.roles.indexOf(roleValue);
    if (idx === -1) {
        form.roles.push(roleValue);
    } else if (form.roles.length > 1) {
        form.roles.splice(idx, 1);
    }
};

const toggleClassroom = (id: number) => {
    const idx = form.classroom_ids.indexOf(id);
    if (idx === -1) {
        form.classroom_ids.push(id);
    } else {
        form.classroom_ids.splice(idx, 1);
    }
};

const openCreate = () => {
    editingId.value = null;
    form.reset();
    form.roles = ['teacher'];
    form.classroom_ids = [];
    form.clearErrors();
    modalOpen.value = true;
};

const openEdit = (item: TeacherRow) => {
    editingId.value = item.id;
    form.name = item.name;
    form.email = item.email;
    form.phone = item.phone ?? '';
    form.password = '';
    form.is_active = item.is_active;
    form.roles = item.roles.map((r) => r.name);
    form.classroom_ids = item.assigned_classrooms.map((c) => c.id);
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

const confirmDeactivate = () => {
    if (!deactivateTarget.value) {
        return;
    }
    router.delete(destroy(deactivateTarget.value.id).url, {
        onFinish: () => {
            deactivateTarget.value = null;
        },
    });
};

const applySearch = () => {
    router.get(index().url, { search: search.value || undefined }, { preserveState: true, replace: true });
};
</script>

<template>
    <Head title="Guru & Staf" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Guru & Staf" description="Kelola akun guru, wali kelas, guru piket, BK, dan penugasan kelas" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <form @submit.prevent="applySearch" class="flex flex-wrap items-center gap-2">
                    <Input v-model="search" class="w-52 sm:w-60" placeholder="Cari nama atau email..." />
                    <Button type="submit" variant="outline">Cari</Button>
                </form>
                <PaginationControls v-if="teachers.data.length > 0" :paginator="teachers" compact />
            </div>

            <Button @click="openCreate">
                <Plus class="mr-1.5 h-4 w-4" />
                Tambah Guru / Staf
            </Button>
        </div>

        <EmptyState
            v-if="teachers.data.length === 0"
            title="Belum ada data guru/staf"
            description="Tambahkan akun guru atau staf melalui tombol Tambah Guru / Staf."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Nama</th>
                        <th class="px-4 py-3 font-medium">Email</th>
                        <th class="px-4 py-3 font-medium">Peran</th>
                        <th class="px-4 py-3 font-medium">Kelas Ditugaskan</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="item in teachers.data" :key="item.id">
                        <td class="px-4 py-3 font-medium">{{ item.name }}</td>
                        <td class="px-4 py-3 text-muted-foreground">{{ item.email }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                <Badge v-for="r in item.roles" :key="r.id" variant="secondary">
                                    {{ roleLabel(r.name) }}
                                </Badge>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-muted-foreground">
                            {{ item.assigned_classrooms.map((c) => c.name).join(', ') || '-' }}
                        </td>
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
                                <Button
                                    v-if="item.is_active"
                                    size="sm"
                                    variant="ghost"
                                    class="text-destructive"
                                    @click="deactivateTarget = item"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            </div>

            <PaginationControls :paginator="teachers" />
        </template>
    </div>

    <Dialog :open="modalOpen" @update:open="modalOpen = $event">
        <DialogContent class="sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>{{ editingId !== null ? 'Edit Guru / Staf' : 'Tambah Guru / Staf' }}</DialogTitle>
            </DialogHeader>
            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <Label for="name">Nama Lengkap</Label>
                        <Input id="name" v-model="form.name" required />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="email">Email</Label>
                        <Input id="email" v-model="form.email" type="email" required />
                        <InputError :message="form.errors.email" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="phone">No. HP</Label>
                        <Input id="phone" v-model="form.phone" placeholder="0812..." />
                        <InputError :message="form.errors.phone" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="password">Kata Sandi {{ editingId !== null ? '(opsional)' : '' }}</Label>
                        <Input id="password" v-model="form.password" type="password" :required="editingId === null" />
                        <InputError :message="form.errors.password" />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label>Peran (bisa lebih dari satu)</Label>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-for="r in roleOptions"
                            :key="r.value"
                            type="button"
                            size="sm"
                            :variant="form.roles.includes(r.value) ? 'default' : 'outline'"
                            @click="toggleRole(r.value)"
                        >
                            {{ r.label }}
                        </Button>
                    </div>
                    <InputError :message="form.errors.roles" />
                </div>

                <div class="grid gap-2">
                    <Label>Penugasan Kelas (opsional)</Label>
                    <div class="flex max-h-32 flex-wrap gap-1.5 overflow-y-auto">
                        <Button
                            v-for="c in classrooms"
                            :key="c.id"
                            type="button"
                            size="sm"
                            :variant="form.classroom_ids.includes(c.id) ? 'default' : 'outline'"
                            @click="toggleClassroom(c.id)"
                        >
                            {{ c.name }}
                        </Button>
                    </div>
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
        :open="deactivateTarget !== null"
        title="Nonaktifkan Akun Staf"
        :description="`Yakin ingin menonaktifkan akun ${deactivateTarget?.name ?? ''}?`"
        confirm-label="Nonaktifkan"
        @update:open="(val) => { if (!val) deactivateTarget = null; }"
        @confirm="confirmDeactivate"
    />
</template>
