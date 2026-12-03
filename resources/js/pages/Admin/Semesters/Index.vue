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
} from '@/routes/admin/semesters';

type AcademicYearOption = { id: number; name: string; is_active: boolean };
type SemesterRow = {
    id: number;
    academic_year_id: number;
    number: number;
    start_date: string;
    end_date: string;
    is_active: boolean;
    academic_year?: AcademicYearOption;
};

const props = defineProps<{
    semesters: PaginatedData<SemesterRow>;
    academicYears: AcademicYearOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Semester', href: index() }],
    },
});

const page = usePage();
const flashStatus = computed(() => (page.props.flash as { status?: string } | undefined)?.status);
const editingId = ref<number | null>(null);

const form = useForm({
    academic_year_id: props.academicYears.find((y) => y.is_active)?.id ?? props.academicYears[0]?.id ?? '',
    number: 1,
    start_date: '',
    end_date: '',
});

const startEdit = (item: SemesterRow) => {
    editingId.value = item.id;
    form.academic_year_id = item.academic_year_id;
    form.number = item.number;
    form.start_date = item.start_date.slice(0, 10);
    form.end_date = item.end_date.slice(0, 10);
};

const cancelEdit = () => {
    editingId.value = null;
    form.reset('start_date', 'end_date');
    form.clearErrors();
};

const submit = () => {
    if (editingId.value !== null) {
        form.put(update(editingId.value).url, { onSuccess: () => cancelEdit() });
    } else {
        form.post(store().url, { onSuccess: () => form.reset('start_date', 'end_date') });
    }
};
</script>

<template>
    <Head title="Semester" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading title="Semester" description="Kelola semester ganjil dan genap pada setiap tahun ajaran" />

        <div
            v-if="flashStatus"
            class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-700 dark:text-emerald-300"
        >
            {{ flashStatus }}
        </div>

        <form
            @submit.prevent="submit"
            class="grid gap-4 rounded-xl border border-border bg-card p-4 md:grid-cols-5 md:items-end"
        >
            <div class="grid gap-1.5">
                <Label for="academic_year_id">Tahun Ajaran</Label>
                <select
                    id="academic_year_id"
                    v-model="form.academic_year_id"
                    class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                    required
                >
                    <option v-for="y in academicYears" :key="y.id" :value="y.id">
                        {{ y.name }} {{ y.is_active ? '(Aktif)' : '' }}
                    </option>
                </select>
                <InputError :message="form.errors.academic_year_id" />
            </div>
            <div class="grid gap-1.5">
                <Label for="number">Semester</Label>
                <select
                    id="number"
                    v-model.number="form.number"
                    class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                    required
                >
                    <option :value="1">1 (Ganjil)</option>
                    <option :value="2">2 (Genap)</option>
                </select>
                <InputError :message="form.errors.number" />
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
            v-if="semesters.data.length === 0"
            title="Belum ada semester"
            description="Tambahkan semester setelah tahun ajaran dibuat."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Tahun Ajaran</th>
                        <th class="px-4 py-3 font-medium">Semester</th>
                        <th class="px-4 py-3 font-medium">Periode</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="item in semesters.data" :key="item.id">
                        <td class="px-4 py-3 font-medium">{{ item.academic_year?.name }}</td>
                        <td class="px-4 py-3">Semester {{ item.number }}</td>
                        <td class="px-4 py-3 text-muted-foreground">
                            {{ item.start_date.slice(0, 10) }} s.d. {{ item.end_date.slice(0, 10) }}
                        </td>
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
                                <Button size="sm" variant="ghost" @click="startEdit(item)">
                                    <Pencil class="h-3.5 w-3.5" />
                                </Button>
                                <Button
                                    v-if="!item.is_active"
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

        <PaginationControls v-if="semesters.data.length > 0" :paginator="semesters" />
    </div>
</template>
