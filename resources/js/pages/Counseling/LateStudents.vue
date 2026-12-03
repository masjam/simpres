<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { MessageSquarePlus } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { lateStudents } from '@/routes/counseling';
import { store as storeNote } from '@/routes/counseling/notes';

type StudentRow = {
    id: number;
    nis: string;
    name: string;
    late_count: number;
    total_late_minutes: number | null;
    notes_count: number;
    active_enrollment?: { classroom?: { name: string } | null } | null;
};

const props = defineProps<{
    students: PaginatedData<StudentRow>;
    filters: { search?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Siswa Sering Terlambat (BK)', href: lateStudents() }],
    },
});

const search = ref(props.filters.search ?? '');
const noteModalOpen = ref(false);
const activeStudent = ref<StudentRow | null>(null);

const noteForm = useForm({
    student_id: '' as number | '',
    note: '',
});

const applyFilter = () => {
    router.get(lateStudents().url, { search: search.value || undefined }, { preserveState: true, replace: true });
};

const openNoteModal = (row: StudentRow) => {
    activeStudent.value = row;
    noteForm.student_id = row.id;
    noteForm.note = '';
    noteForm.clearErrors();
    noteModalOpen.value = true;
};

const submitNote = () => {
    noteForm.post(storeNote().url, {
        onSuccess: () => {
            noteModalOpen.value = false;
        },
    });
};
</script>

<template>
    <Head title="Siswa Sering Terlambat (BK)" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Siswa Sering Terlambat" description="Statistik frekuensi dan menit keterlambatan siswa untuk tindak lanjut BK" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <form @submit.prevent="applyFilter" class="flex flex-wrap items-center gap-2">
                    <Input v-model="search" class="w-52 sm:w-64" placeholder="Cari nama atau NIS..." />
                    <Button type="submit" variant="outline">Filter</Button>
                </form>
                <PaginationControls v-if="students.data.length > 0" :paginator="students" compact />
            </div>
        </div>

        <EmptyState
            v-if="students.data.length === 0"
            title="Belum ada data keterlambatan"
            description="Siswa yang tercatat terlambat akan muncul di sini beserta statistik menit keterlambatan."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">NIS</th>
                            <th class="px-4 py-3 font-medium">Nama Siswa</th>
                            <th class="px-4 py-3 font-medium">Kelas</th>
                            <th class="px-4 py-3 font-medium">Frekuensi</th>
                            <th class="px-4 py-3 font-medium">Total Menit</th>
                            <th class="px-4 py-3 font-medium">Catatan BK</th>
                            <th class="px-4 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="item in students.data" :key="item.id">
                            <td class="px-4 py-3 font-mono text-xs">{{ item.nis }}</td>
                            <td class="px-4 py-3 font-medium">{{ item.name }}</td>
                            <td class="px-4 py-3">{{ item.active_enrollment?.classroom?.name ?? '-' }}</td>
                            <td class="px-4 py-3">
                                <Badge variant="secondary">{{ item.late_count }}x</Badge>
                            </td>
                            <td class="px-4 py-3">{{ item.total_late_minutes ?? 0 }} menit</td>
                            <td class="px-4 py-3">{{ item.notes_count }} catatan</td>
                            <td class="px-4 py-3 text-right">
                                <Button size="sm" variant="outline" @click="openNoteModal(item)">
                                    <MessageSquarePlus class="mr-1.5 h-3.5 w-3.5" />
                                    Tindak Lanjut
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationControls :paginator="students" />
        </template>
    </div>

    <Dialog :open="noteModalOpen" @update:open="noteModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Catatan Tindak Lanjut BK</DialogTitle>
                <DialogDescription>{{ activeStudent?.name }} (NIS {{ activeStudent?.nis }})</DialogDescription>
            </DialogHeader>
            <form @submit.prevent="submitNote" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="bk_note">Catatan Konseling</Label>
                    <Input id="bk_note" v-model="noteForm.note" required placeholder="Hasil diskusi dengan siswa/orang tua..." />
                    <InputError :message="noteForm.errors.note" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="noteModalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="noteForm.processing">Simpan Catatan</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
