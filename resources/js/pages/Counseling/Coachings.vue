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
import { coachings as coachingsIndex } from '@/routes/counseling';
import { store as storeNote } from '@/routes/counseling/notes';

type CoachingRow = {
    id: number;
    student_id: number;
    nis: string | null;
    student_name: string | null;
    classroom_name: string | null;
    coaching_type_name: string | null;
    scheduled_date: string;
    status: string;
    status_label: string;
    notes: string | null;
    handler_name: string | null;
};

type RecentNote = {
    id: number;
    student_name: string | null;
    nis: string | null;
    counselor_name: string | null;
    note: string;
    followed_up_at: string;
};

type StatusOption = { value: string; label: string };

const props = defineProps<{
    coachings: PaginatedData<CoachingRow>;
    recentNotes: RecentNote[];
    statusOptions: StatusOption[];
    filters: { search?: string; status?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Riwayat Pembinaan (BK)', href: coachingsIndex() }],
    },
});

const search = ref(props.filters.search ?? '');
const filterStatus = ref(props.filters.status ?? '');
const noteModalOpen = ref(false);
const activeRow = ref<CoachingRow | null>(null);

const noteForm = useForm({
    student_id: '' as number | '',
    coaching_id: '' as number | '',
    note: '',
});

const applyFilter = () => {
    router.get(
        coachingsIndex().url,
        {
            search: search.value || undefined,
            status: filterStatus.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};

const openNoteModal = (row: CoachingRow) => {
    activeRow.value = row;
    noteForm.student_id = row.student_id;
    noteForm.coaching_id = row.id;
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
    <Head title="Riwayat Pembinaan (BK)" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <div class="space-y-4">
            <Heading title="Riwayat Pembinaan Siswa" description="Pantau pelaksanaan pembinaan dan catat tindak lanjut BK" />

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <form @submit.prevent="applyFilter" class="flex flex-wrap items-center gap-2">
                        <Input v-model="search" class="w-48 sm:w-56" placeholder="Cari nama atau NIS..." />
                        <select v-model="filterStatus" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                            <option value="">Semua Status</option>
                            <option v-for="s in statusOptions" :key="s.value" :value="s.value">{{ s.label }}</option>
                        </select>
                        <Button type="submit" variant="outline">Filter</Button>
                    </form>
                    <PaginationControls v-if="coachings.data.length > 0" :paginator="coachings" compact />
                </div>
            </div>

            <EmptyState
                v-if="coachings.data.length === 0"
                title="Belum ada riwayat pembinaan"
                description="Riwayat pembinaan siswa akan muncul di sini."
            />

            <template v-else>
                <div class="overflow-x-auto rounded-xl border border-border bg-card">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                            <tr>
                                <th class="px-4 py-3 font-medium">Tanggal</th>
                                <th class="px-4 py-3 font-medium">Siswa</th>
                                <th class="px-4 py-3 font-medium">Kelas</th>
                                <th class="px-4 py-3 font-medium">Kegiatan</th>
                                <th class="px-4 py-3 font-medium">Status</th>
                                <th class="px-4 py-3 text-right font-medium">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="row in coachings.data" :key="row.id">
                                <td class="px-4 py-3 font-mono text-xs">{{ row.scheduled_date }}</td>
                                <td class="px-4 py-3 font-medium">{{ row.student_name ?? '-' }}</td>
                                <td class="px-4 py-3">{{ row.classroom_name ?? '-' }}</td>
                                <td class="px-4 py-3">{{ row.coaching_type_name ?? '-' }}</td>
                                <td class="px-4 py-3">
                                    <Badge variant="secondary">{{ row.status_label }}</Badge>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Button size="sm" variant="outline" @click="openNoteModal(row)">
                                        <MessageSquarePlus class="mr-1.5 h-3.5 w-3.5" />
                                        Catatan BK
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <PaginationControls :paginator="coachings" />
            </template>
        </div>

        <div v-if="recentNotes.length > 0" class="space-y-3">
            <h2 class="text-sm font-semibold">Catatan Tindak Lanjut BK Terbaru</h2>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-2.5 font-medium">Waktu</th>
                            <th class="px-4 py-2.5 font-medium">Siswa</th>
                            <th class="px-4 py-2.5 font-medium">Konselor</th>
                            <th class="px-4 py-2.5 font-medium">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="n in recentNotes" :key="n.id">
                            <td class="px-4 py-2.5 font-mono text-xs">{{ n.followed_up_at }}</td>
                            <td class="px-4 py-2.5 font-medium">{{ n.student_name ?? '-' }}</td>
                            <td class="px-4 py-2.5 text-muted-foreground">{{ n.counselor_name ?? '-' }}</td>
                            <td class="px-4 py-2.5">{{ n.note }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <Dialog :open="noteModalOpen" @update:open="noteModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Catatan Tindak Lanjut BK</DialogTitle>
                <DialogDescription>{{ activeRow?.student_name }} — {{ activeRow?.coaching_type_name }}</DialogDescription>
            </DialogHeader>
            <form @submit.prevent="submitNote" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="bkc_note">Catatan Konseling</Label>
                    <Input id="bkc_note" v-model="noteForm.note" required />
                    <InputError :message="noteForm.errors.note" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="noteModalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="noteForm.processing">Simpan</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
