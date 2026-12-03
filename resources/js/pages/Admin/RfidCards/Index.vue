<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Plus, ScanLine, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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

const page = usePage();
const flashStatus = computed(() => (page.props.flash as { status?: string } | undefined)?.status);
const search = ref(props.filters.search ?? '');

const form = useForm({
    student_id: props.students[0]?.id ?? '',
    uid: '',
});

const submit = () => {
    form.post(store().url, {
        onSuccess: () => form.reset('uid'),
    });
};

const changeStatus = (cardId: number, statusValue: string) => {
    router.patch(statusRoute(cardId).url, { status: statusValue });
};

const applySearch = () => {
    router.get(index().url, { search: search.value || undefined }, { preserveState: true, replace: true });
};
</script>

<template>
    <Head title="Kartu RFID" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <Heading
                title="Kartu RFID Siswa"
                description="Format UID 10 digit (125 kHz). Maksimal 1 kartu aktif per siswa; kartu lama dapat diaktifkan kembali atau dihapus."
            />
            <Button as-child variant="outline">
                <Link :href="bulkIndex()">
                    <ScanLine class="mr-2 h-4 w-4" />
                    Pendaftaran Massal
                </Link>
            </Button>
        </div>

        <div
            v-if="flashStatus"
            class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-700 dark:text-emerald-300"
        >
            {{ flashStatus }}
        </div>

        <form @submit.prevent="submit" class="grid gap-4 rounded-xl border border-border bg-card p-4 md:grid-cols-3 md:items-end">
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
            <Button type="submit" :disabled="form.processing">
                <Plus class="mr-1.5 h-4 w-4" />
                Daftarkan / Ganti Kartu
            </Button>
        </form>

        <form @submit.prevent="applySearch" class="flex max-w-sm gap-2">
            <Input v-model="search" placeholder="Cari UID, NIS, atau nama siswa..." />
            <Button type="submit" variant="outline">Cari</Button>
        </form>

        <EmptyState
            v-if="cards.data.length === 0"
            title="Belum ada kartu RFID"
            description="Daftarkan kartu RFID 10 digit untuk siswa melalui formulir di atas atau pendaftaran massal."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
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
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    class="text-destructive"
                                    @click="router.delete(destroy(card.id).url)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <PaginationControls v-if="cards.data.length > 0" :paginator="cards" />
    </div>
</template>
