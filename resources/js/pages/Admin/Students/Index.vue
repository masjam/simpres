<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { FileSpreadsheet, Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, index, store, update } from '@/routes/admin/students';
import { index as importIndex } from '@/routes/admin/students/import';

type ClassroomOption = { id: number; name: string; grade_level: number };
type StatusOption = { value: string; label: string };
type StudentRow = {
    id: number;
    nis: string;
    nisn: string | null;
    name: string;
    nickname: string | null;
    pronunciation_name: string | null;
    birth_date: string;
    gender: string;
    status: string;
    active_enrollment?: { classroom?: { id: number; name: string } | null } | null;
};

const props = defineProps<{
    students: PaginatedData<StudentRow>;
    classrooms: ClassroomOption[];
    statusOptions: StatusOption[];
    filters: { search?: string; classroom_id?: string; status?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Data Siswa', href: index() }],
    },
});

const page = usePage();
const flashStatus = computed(() => (page.props.flash as { status?: string } | undefined)?.status);
const editingId = ref<number | null>(null);
const search = ref(props.filters.search ?? '');
const filterClassroom = ref(props.filters.classroom_id ?? '');

const form = useForm({
    nis: '',
    nisn: '',
    name: '',
    nickname: '',
    pronunciation_name: '',
    birth_date: '',
    gender: 'L',
    classroom_id: props.classrooms[0]?.id ?? '',
    status: 'active',
});

const statusLabel = (value: string) =>
    props.statusOptions.find((s) => s.value === value)?.label ?? value;

const startEdit = (item: StudentRow) => {
    editingId.value = item.id;
    form.nis = item.nis;
    form.nisn = item.nisn ?? '';
    form.name = item.name;
    form.nickname = item.nickname ?? '';
    form.pronunciation_name = item.pronunciation_name ?? '';
    form.birth_date = item.birth_date.slice(0, 10);
    form.gender = item.gender;
    form.status = item.status;
    form.classroom_id = item.active_enrollment?.classroom?.id ?? props.classrooms[0]?.id ?? '';
};

const cancelEdit = () => {
    editingId.value = null;
    form.reset('nis', 'nisn', 'name', 'nickname', 'pronunciation_name', 'birth_date');
    form.clearErrors();
};

const submit = () => {
    if (editingId.value !== null) {
        form.put(update(editingId.value).url, { onSuccess: () => cancelEdit() });
    } else {
        form.post(store().url, {
            onSuccess: () => form.reset('nis', 'nisn', 'name', 'nickname', 'pronunciation_name', 'birth_date'),
        });
    }
};

const applyFilter = () => {
    router.get(
        index().url,
        {
            search: search.value || undefined,
            classroom_id: filterClassroom.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};
</script>

<template>
    <Head title="Data Siswa" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <Heading title="Data Siswa" description="Kelola data induk siswa, nama panggilan, dan penempatan kelas" />
            <Button as-child variant="outline">
                <Link :href="importIndex()">
                    <FileSpreadsheet class="mr-2 h-4 w-4" />
                    Impor Excel Siswa
                </Link>
            </Button>
        </div>

        <div
            v-if="flashStatus"
            class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-700 dark:text-emerald-300"
        >
            {{ flashStatus }}
        </div>

        <form @submit.prevent="submit" class="grid gap-4 rounded-xl border border-border bg-card p-4 md:grid-cols-4">
            <div class="grid gap-1.5">
                <Label for="nis">NIS</Label>
                <Input id="nis" v-model="form.nis" placeholder="001234" required />
                <InputError :message="form.errors.nis" />
            </div>
            <div class="grid gap-1.5">
                <Label for="nisn">NISN</Label>
                <Input id="nisn" v-model="form.nisn" placeholder="0134567890" />
                <InputError :message="form.errors.nisn" />
            </div>
            <div class="grid gap-1.5">
                <Label for="name">Nama Lengkap</Label>
                <Input id="name" v-model="form.name" placeholder="Muhammad Afnan" required />
                <InputError :message="form.errors.name" />
            </div>
            <div class="grid gap-1.5">
                <Label for="nickname">Nama Panggilan</Label>
                <Input id="nickname" v-model="form.nickname" placeholder="Afnan" />
                <InputError :message="form.errors.nickname" />
            </div>
            <div class="grid gap-1.5">
                <Label for="pronunciation_name">Ejaan Pengucapan</Label>
                <Input id="pronunciation_name" v-model="form.pronunciation_name" placeholder="Afnan" />
                <InputError :message="form.errors.pronunciation_name" />
            </div>
            <div class="grid gap-1.5">
                <Label for="birth_date">Tanggal Lahir</Label>
                <Input id="birth_date" v-model="form.birth_date" type="date" required />
                <InputError :message="form.errors.birth_date" />
            </div>
            <div class="grid gap-1.5">
                <Label for="gender">Jenis Kelamin</Label>
                <select
                    id="gender"
                    v-model="form.gender"
                    class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                >
                    <option value="L">Laki-laki (L)</option>
                    <option value="P">Perempuan (P)</option>
                </select>
                <InputError :message="form.errors.gender" />
            </div>
            <div class="grid gap-1.5">
                <Label for="classroom_id">Kelas</Label>
                <select
                    id="classroom_id"
                    v-model="form.classroom_id"
                    class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                    required
                >
                    <option v-for="c in classrooms" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
                <InputError :message="form.errors.classroom_id" />
            </div>
            <div class="flex gap-2 md:col-span-4">
                <Button type="submit" :disabled="form.processing">
                    <Plus v-if="editingId === null" class="mr-1.5 h-4 w-4" />
                    {{ editingId !== null ? 'Perbarui Siswa' : 'Tambah Siswa' }}
                </Button>
                <Button v-if="editingId !== null" type="button" variant="outline" @click="cancelEdit">
                    Batal
                </Button>
            </div>
        </form>

        <form @submit.prevent="applyFilter" class="flex flex-wrap gap-2">
            <Input v-model="search" class="max-w-xs" placeholder="Cari nama, NIS, atau NISN..." />
            <select
                v-model="filterClassroom"
                class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm"
            >
                <option value="">Semua Kelas</option>
                <option v-for="c in classrooms" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
            </select>
            <Button type="submit" variant="outline">Filter</Button>
        </form>

        <EmptyState
            v-if="students.data.length === 0"
            title="Belum ada data siswa"
            description="Tambahkan siswa secara manual atau gunakan fitur Impor Excel Siswa."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">NIS</th>
                        <th class="px-4 py-3 font-medium">Nama Lengkap</th>
                        <th class="px-4 py-3 font-medium">Panggilan</th>
                        <th class="px-4 py-3 font-medium">Kelas</th>
                        <th class="px-4 py-3 font-medium">L/P</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="item in students.data" :key="item.id">
                        <td class="px-4 py-3 font-mono text-xs">{{ item.nis }}</td>
                        <td class="px-4 py-3 font-medium">{{ item.name }}</td>
                        <td class="px-4 py-3 text-muted-foreground">{{ item.nickname ?? '-' }}</td>
                        <td class="px-4 py-3">{{ item.active_enrollment?.classroom?.name ?? '-' }}</td>
                        <td class="px-4 py-3">{{ item.gender }}</td>
                        <td class="px-4 py-3">
                            <Badge variant="secondary">{{ statusLabel(item.status) }}</Badge>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <Button size="sm" variant="ghost" @click="startEdit(item)">
                                    <Pencil class="h-3.5 w-3.5" />
                                </Button>
                                <Button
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

        <PaginationControls v-if="students.data.length > 0" :paginator="students" />
    </div>
</template>
