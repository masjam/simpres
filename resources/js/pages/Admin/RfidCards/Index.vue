<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus, ScanLine, Trash2 } from '@lucide/vue';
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
import { destroy, index, status as statusRoute, store } from '@/routes/admin/rfid-cards';
import { index as bulkIndex } from '@/routes/admin/rfid-cards/bulk';

type StudentOption = { id: number; nis: string; name: string };
type StatusOption = { value: string; label: string };
type CardRow = {
    id: number;
    uid: string;
    status: string;
    issued_at: string | null;
    student?: {
        id: number;
        nis: string;
        name: string;
        active_enrollment?: { classroom?: { name: string } | null } | null;
    } | null;
};

const props = defineProps<{
    cards: PaginatedData<CardRow>;
    students: StudentOption[];
    statusOptions: StatusOption[];
    filters: { search?: string; status?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Kartu RFID', href: index() }],
    },
});

const modalOpen = ref(false);
const deleteTarget = ref<CardRow | null>(null);
const search = ref(props.filters.search ?? '');

const form = useForm({
    student_id: props.students[0]?.id ?? '',
    uid: '',
});

const openCreate = () => {
    form.reset('uid');
    form.clearErrors();
    modalOpen.value = true;
};

const submit = () => {
    form.post(store().url, {
        onSuccess: () => {
            modalOpen.value = false;
            form.reset('uid');
        },
    });
};

const changeStatus = (cardId: number, statusValue: string) => {
    router.patch(statusRoute(cardId).url, { status: statusValue });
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

const applySearch = () => {
    router.get(index().url, { search: search.value || undefined }, { preserveState: true, replace: true });
};
</script>

<template>
    <Head title="Kartu RFID" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            title="Kartu RFID Siswa"
            description="Format UID 10 digit (125 kHz). Maksimal 1 kartu aktif per siswa; kartu lama dapat diaktifkan kembali atau dihapus."
        />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <form @submit.prevent="applySearch" class="flex flex-wrap items-center gap-2">
                    <Input v-model="search" class="w-52 sm:w-60" placeholder="Cari UID, NIS, atau nama siswa..." />
                    <Button type="submit" variant="outline">Cari</Button>
                </form>
                <PaginationControls v-if="cards.data.length > 0" :paginator="cards" compact />
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button as-child variant="outline">
                    <Link :href="bulkIndex()">
                        <ScanLine class="mr-2 h-4 w-4" />
                        Pendaftaran Massal
                    </Link>
                </Button>
                <Button @click="openCreate">
                    <Plus class="mr-1.5 h-4 w-4" />
                    Daftarkan Kartu
                </Button>
            </div>
        </div>

        <EmptyState
            v-if="cards.data.length === 0"
            title="Belum ada kartu RFID"
            description="Daftarkan kartu RFID 10 digit melalui tombol Daftarkan Kartu atau Pendaftaran Massal."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">UID</th>
                        <th class="px-4 py-3 font-medium">NIS</th>
                        <th class="px-4 py-3 font-medium">Nama Siswa</th>
                        <th class="px-4 py-3 font-medium">Kelas</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Ubah Status / Hapus</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="card in cards.data" :key="card.id">
                        <td class="px-4 py-3 font-mono text-xs font-medium">{{ card.uid }}</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ card.student?.nis ?? '-' }}</td>
                        <td class="px-4 py-3 font-medium">{{ card.student?.name ?? '-' }}</td>
                        <td class="px-4 py-3">{{ card.student?.active_enrollment?.classroom?.name ?? '-' }}</td>
                        <td class="px-4 py-3">
                            <Badge :variant="card.status === 'active' ? 'default' : 'secondary'">
                                {{ statusOptions.find((s) => s.value === card.status)?.label ?? card.status }}
                            </Badge>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center gap-2">
                                <select
                                    :value="card.status"
                                    @change="(e: Event) => changeStatus(card.id, (e.target as HTMLSelectElement).value)"
                                    class="h-8 rounded-md border border-input bg-background px-2 text-xs"
                                >
                                    <option v-for="opt in statusOptions" :key="opt.value" :value="opt.value">
                                        {{ opt.label }}
                                    </option>
                                </select>
                                <Button size="sm" variant="ghost" class="text-destructive" @click="deleteTarget = card">
                                    <Trash2 class="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            </div>

            <PaginationControls :paginator="cards" />
        </template>
    </div>

    <Dialog :open="modalOpen" @update:open="modalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Daftarkan / Ganti Kartu RFID</DialogTitle>
            </DialogHeader>
            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid gap-1.5">
                    <Label for="student_id">Siswa</Label>
                    <select
                        id="student_id"
                        v-model="form.student_id"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                        required
                    >
                        <option v-for="s in students" :key="s.id" :value="s.id">
                            {{ s.nis }} - {{ s.name }}
                        </option>
                    </select>
                    <InputError :message="form.errors.student_id" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="uid">UID Kartu (10 digit)</Label>
                    <Input id="uid" v-model="form.uid" placeholder="0012345678" maxlength="10" required />
                    <InputError :message="form.errors.uid" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="modalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="form.processing">Simpan</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <ConfirmDialog
        :open="deleteTarget !== null"
        title="Hapus Kartu RFID"
        :description="`Yakin ingin menghapus kartu UID ${deleteTarget?.uid ?? ''}?`"
        confirm-label="Hapus"
        @update:open="(val) => { if (!val) deleteTarget = null; }"
        @confirm="confirmDelete"
    />
</template>
