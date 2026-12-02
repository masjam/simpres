<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { index, store } from '@/routes/admin/students/promote';

type ClassroomOption = {
    id: number;
    grade_level: number;
    name: string;
    academic_year?: { id: number; name: string; is_active: boolean };
};

type StudentRow = {
    id: number;
    nis: string;
    name: string;
    gender: string;
};

const props = defineProps<{
    classrooms: ClassroomOption[];
    students: StudentRow[];
    sourceClassroomId: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Kenaikan Kelas & Kelulusan', href: index() }],
    },
});

const page = usePage();
const flashStatus = computed(() => (page.props.flash as { status?: string } | undefined)?.status);
const selectedSource = ref<string>(props.sourceClassroomId ? String(props.sourceClassroomId) : '');

const form = useForm({
    student_ids: props.students.map((s) => s.id),
    graduate: false,
    target_classroom_id: '' as string | number,
});

const loadSourceStudents = () => {
    router.get(index().url, { source_classroom_id: selectedSource.value || undefined });
};

const toggleAll = (checked: boolean) => {
    form.student_ids = checked ? props.students.map((s) => s.id) : [];
};

const toggleStudent = (id: number) => {
    const idx = form.student_ids.indexOf(id);
    if (idx === -1) {
        form.student_ids.push(id);
    } else {
        form.student_ids.splice(idx, 1);
    }
};

const submit = () => {
    form.transform((data) => ({
        ...data,
        target_classroom_id: data.graduate || data.target_classroom_id === '' ? null : Number(data.target_classroom_id),
    })).post(store().url);
};
</script>

<template>
    <Head title="Kenaikan Kelas & Kelulusan" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Kenaikan Kelas & Kelulusan Massal"
            description="Pindahkan siswa ke kelas pada tahun ajaran berikutnya atau tandai lulus secara massal"
        />

        <div
            v-if="flashStatus"
            class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-700 dark:text-emerald-300"
        >
            {{ flashStatus }}
        </div>

        <div class="flex flex-wrap items-end gap-4 rounded-xl border border-border bg-card p-4">
            <div class="grid min-w-64 gap-1.5">
                <Label for="source_classroom">Pilih Kelas Asal</Label>
                <select
                    id="source_classroom"
                    v-model="selectedSource"
                    class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                >
                    <option value="">-- Pilih kelas --</option>
                    <option v-for="c in classrooms" :key="c.id" :value="String(c.id)">
                        {{ c.name }} ({{ c.academic_year?.name }})
                    </option>
                </select>
            </div>
            <Button type="button" variant="outline" @click="loadSourceStudents">
                Tampilkan Siswa
            </Button>
        </div>

        <EmptyState
            v-if="students.length === 0"
            title="Tidak ada siswa ditampilkan"
            description="Pilih kelas asal yang memiliki siswa aktif untuk memproses kenaikan kelas atau kelulusan."
        />

        <form v-else @submit.prevent="submit" class="space-y-4">
            <div class="grid gap-4 rounded-xl border border-border bg-card p-4 md:grid-cols-3 md:items-end">
                <div class="flex items-center gap-2">
                    <input id="graduate" v-model="form.graduate" type="checkbox" class="h-4 w-4" />
                    <Label for="graduate">Tandai sebagai Lulus (Kelas 6)</Label>
                </div>

                <div v-if="!form.graduate" class="grid gap-1.5">
                    <Label for="target_classroom_id">Kelas Tujuan</Label>
                    <select
                        id="target_classroom_id"
                        v-model="form.target_classroom_id"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                        required
                    >
                        <option value="">-- Pilih kelas tujuan --</option>
                        <option v-for="c in classrooms" :key="c.id" :value="c.id">
                            {{ c.name }} ({{ c.academic_year?.name }})
                        </option>
                    </select>
                    <InputError :message="form.errors.target_classroom_id" />
                </div>

                <Button type="submit" :disabled="form.processing || form.student_ids.length === 0">
                    Proses {{ form.student_ids.length }} Siswa
                </Button>
            </div>

            <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="w-10 px-4 py-3">
                                <input
                                    type="checkbox"
                                    :checked="form.student_ids.length === students.length"
                                    @change="(e: Event) => toggleAll((e.target as HTMLInputElement).checked)"
                                />
                            </th>
                            <th class="px-4 py-3 font-medium">NIS</th>
                            <th class="px-4 py-3 font-medium">Nama Lengkap</th>
                            <th class="px-4 py-3 font-medium">L/P</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="s in students" :key="s.id">
                            <td class="px-4 py-2.5">
                                <input
                                    type="checkbox"
                                    :checked="form.student_ids.includes(s.id)"
                                    @change="toggleStudent(s.id)"
                                />
                            </td>
                            <td class="px-4 py-2.5 font-mono text-xs">{{ s.nis }}</td>
                            <td class="px-4 py-2.5 font-medium">{{ s.name }}</td>
                            <td class="px-4 py-2.5">{{ s.gender }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </form>
    </div>
</template>
