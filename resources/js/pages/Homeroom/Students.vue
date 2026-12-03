<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index as studentsIndex } from '@/routes/homeroom/students';

type ClassroomOption = { id: number; name: string; grade_level: number };
type StudentRow = {
    id: number;
    nis: string;
    name: string;
    nickname: string | null;
    gender: string;
    active_enrollment?: { classroom?: { id: number; name: string } | null } | null;
    active_rfid_card?: { uid: string } | null;
};

const props = defineProps<{
    classrooms: ClassroomOption[];
    selectedClassroomId: number | null;
    students: PaginatedData<StudentRow>;
    filters: { search?: string; classroom_id?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Siswa Kelas Saya', href: studentsIndex() }],
    },
});

const search = ref(props.filters.search ?? '');
const classroomId = ref(String(props.selectedClassroomId ?? ''));

const applyFilter = () => {
    router.get(
        studentsIndex().url,
        {
            search: search.value || undefined,
            classroom_id: classroomId.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};
</script>

<template>
    <Head title="Siswa Kelas Saya" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Siswa Kelas Saya" description="Daftar siswa aktif pada kelas perwalian Anda" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <form @submit.prevent="applyFilter" class="flex flex-wrap items-center gap-2">
                    <Input v-model="search" class="w-52 sm:w-64" placeholder="Cari nama atau NIS..." />
                    <select
                        v-if="classrooms.length > 1"
                        v-model="classroomId"
                        class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm"
                    >
                        <option v-for="c in classrooms" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                    </select>
                    <Button type="submit" variant="outline">Filter</Button>
                </form>
                <PaginationControls v-if="students.data.length > 0" :paginator="students" compact />
            </div>
        </div>

        <EmptyState
            v-if="students.data.length === 0"
            title="Belum ada siswa"
            description="Belum ada siswa aktif pada kelas perwalian Anda."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">NIS</th>
                            <th class="px-4 py-3 font-medium">Nama Lengkap</th>
                            <th class="px-4 py-3 font-medium">Panggilan</th>
                            <th class="px-4 py-3 font-medium">Kelas</th>
                            <th class="px-4 py-3 font-medium">Kartu RFID</th>
                            <th class="px-4 py-3 font-medium">L/P</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="item in students.data" :key="item.id">
                            <td class="px-4 py-3 font-mono text-xs">{{ item.nis }}</td>
                            <td class="px-4 py-3 font-medium">{{ item.name }}</td>
                            <td class="px-4 py-3 text-muted-foreground">{{ item.nickname ?? '-' }}</td>
                            <td class="px-4 py-3">{{ item.active_enrollment?.classroom?.name ?? '-' }}</td>
                            <td class="px-4 py-3 font-mono text-xs">{{ item.active_rfid_card?.uid ?? 'Belum ada' }}</td>
                            <td class="px-4 py-3">{{ item.gender }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationControls :paginator="students" />
        </template>
    </div>
</template>
