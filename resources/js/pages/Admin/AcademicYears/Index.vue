<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { CheckCircle2, Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    activate,
    destroy,
    index,
    store,
    update,
} from '@/routes/admin/academic-years';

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

const page = usePage();
const flashStatus = computed(() => (page.props.flash as { status?: string } | undefined)?.status);
const editingId = ref<number | null>(null);

const form = useForm({
    name: '',
    start_date: '',
    end_date: '',
});

const startEdit = (item: AcademicYearRow) => {
    editingId.value = item.id;
    form.name = item.name;
    form.start_date = item.start_date.slice(0, 10);
    form.end_date = item.end_date.slice(0, 10);
};

const cancelEdit = () => {
    editingId.value = null;
    form.reset();
    form.clearErrors();
};

const submit = () => {
    if (editingId.value !== null) {
        form.put(update(editingId.value).url, {
            onSuccess: () => cancelEdit(),
        });
    } else {
        form.post(store().url, {
            onSuccess: () => form.reset(),
        });
    }
};

const activateYear = (id: number) => {
    router.post(activate(id).url);
};

const removeYear = (id: number) => {
    if (confirm('Hapus tahun ajaran ini?')) {
        router.delete(destroy(id).url);
    }
};
</script>

<template>
    <Head title="Tahun Ajaran" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Tahun Ajaran"
            description="Kelola periode tahun ajaran sekolah dan aktifkan tahun ajaran berjalan"
        />

        <div
            v-if="flashStatus"
            class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-700 dark:text-emerald-300"
        >
            {{ flashStatus }}
        </div>

        <form
            @submit.prevent="submit"
            class="grid gap-4 rounded-xl border border-border bg-card p-4 md:grid-cols-4 md:items-end"
        >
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
            <div class="flex gap-2">
                <Button type="submit" :disabled="form.processing" class="flex-1">
                    <Plus v-if="editingId === null" class="mr-1.5 h-4 w-4" />
                    {{ editingId !== null ? 'Perbarui' : 'Tambah' }}
                </Button>
                <Button v-if="editingId !== null" type="button" variant="outline" @click="cancelEdit">
                    Batal
                </Button>
            </div>
        </form>

        <EmptyState
            v-if="academicYears.data.length === 0"
            title="Belum ada tahun ajaran"
            description="Tambahkan tahun ajaran pertama melalui formulir di atas."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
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
                                    @click="activateYear(item.id)"
                                >
                                    <CheckCircle2 class="mr-1 h-3.5 w-3.5" />
                                    Aktifkan
                                </Button>
                                <Button size="sm" variant="ghost" @click="startEdit(item)">
                                    <Pencil class="h-3.5 w-3.5" />
                                </Button>
                                <Button
                                    v-if="!item.is_active"
                                    size="sm"
                                    variant="ghost"
                                    class="text-destructive"
                                    @click="removeYear(item.id)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <PaginationControls v-if="academicYears.data.length > 0" :paginator="academicYears" />
    </div>
</template>
