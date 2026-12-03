<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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

const page = usePage();
const flashStatus = computed(() => (page.props.flash as { status?: string } | undefined)?.status);
const editingId = ref<number | null>(null);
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

const startEdit = (item: TeacherRow) => {
    editingId.value = item.id;
    form.name = item.name;
    form.email = item.email;
    form.phone = item.phone ?? '';
    form.password = '';
    form.is_active = item.is_active;
    form.roles = item.roles.map((r) => r.name);
    form.classroom_ids = item.assigned_classrooms.map((c) => c.id);
};

const cancelEdit = () => {
    editingId.value = null;
    form.reset();
    form.roles = ['teacher'];
    form.classroom_ids = [];
    form.clearErrors();
};

const submit = () => {
    if (editingId.value !== null) {
        form.put(update(editingId.value).url, { onSuccess: () => cancelEdit() });
    } else {
        form.post(store().url, {
            onSuccess: () => {
                form.reset();
                form.roles = ['teacher'];
                form.classroom_ids = [];
            },
        });
    }
};

const applySearch = () => {
    router.get(index().url, { search: search.value || undefined }, { preserveState: true, replace: true });
};
</script>

<template>
    <Head title="Guru & Staf" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading title="Guru & Staf" description="Kelola akun guru, wali kelas, guru piket, BK, dan penugasan kelas" />

        <div
            v-if="flashStatus"
            class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-700 dark:text-emerald-300"
        >
            {{ flashStatus }}
        </div>

        <form @submit.prevent="submit" class="space-y-4 rounded-xl border border-border bg-card p-4">
            <div class="grid gap-4 md:grid-cols-4">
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
                    <Label for="password">
                        Kata Sandi {{ editingId !== null ? '(opsional)' : '' }}
                    </Label>
                    <Input id="password" v-model="form.password" type="password" :required="editingId === null" />
                    <InputError :message="form.errors.password" />
                </div>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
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
                    <div class="flex flex-wrap gap-1.5">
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
            </div>

            <div class="flex gap-2">
                <Button type="submit" :disabled="form.processing">
                    <Plus v-if="editingId === null" class="mr-1.5 h-4 w-4" />
                    {{ editingId !== null ? 'Perbarui Guru/Staf' : 'Tambah Guru/Staf' }}
                </Button>
                <Button v-if="editingId !== null" type="button" variant="outline" @click="cancelEdit">
                    Batal
                </Button>
            </div>
        </form>

        <form @submit.prevent="applySearch" class="flex max-w-sm gap-2">
            <Input v-model="search" placeholder="Cari nama atau email..." />
            <Button type="submit" variant="outline">Cari</Button>
        </form>

        <EmptyState
            v-if="teachers.data.length === 0"
            title="Belum ada data guru/staf"
            description="Tambahkan akun guru atau staf melalui formulir di atas."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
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
                                <Button size="sm" variant="ghost" @click="startEdit(item)">
                                    <Pencil class="h-3.5 w-3.5" />
                                </Button>
                                <Button
                                    v-if="item.is_active"
                                    size="sm"
                                    variant="ghost"
                                    class="text-destructive"
                                    @click="router.delete(destroy(item.id).url)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <PaginationControls v-if="teachers.data.length > 0" :paginator="teachers" />
    </div>
</template>
