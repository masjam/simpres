<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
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
import { destroy, index, store, update } from '@/routes/admin/coaching-rules';

type TypeOption = { id: number; name: string };
type TriggerOption = { value: string; label: string };
type RuleRow = {
    id: number;
    coaching_type_id: number;
    trigger_type: string;
    threshold_count: number;
    period_days: number;
    is_active: boolean;
    coaching_type?: { id: number; name: string } | null;
};

const props = defineProps<{
    coachingRules: PaginatedData<RuleRow>;
    coachingTypes: TypeOption[];
    triggerOptions: TriggerOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Aturan Pembinaan', href: index() }],
    },
});

const modalOpen = ref(false);
const editingId = ref<number | null>(null);
const deleteTarget = ref<RuleRow | null>(null);

const form = useForm({
    coaching_type_id: props.coachingTypes[0]?.id ?? ('' as number | ''),
    trigger_type: props.triggerOptions[0]?.value ?? 'every_late',
    threshold_count: 1,
    period_days: 1,
    is_active: true,
});

const triggerLabel = (val: string) =>
    props.triggerOptions.find((t) => t.value === val)?.label ?? val;

const openCreate = () => {
    editingId.value = null;
    form.coaching_type_id = props.coachingTypes[0]?.id ?? '';
    form.trigger_type = props.triggerOptions[0]?.value ?? 'every_late';
    form.threshold_count = 1;
    form.period_days = 1;
    form.is_active = true;
    form.clearErrors();
    modalOpen.value = true;
};

const openEdit = (item: RuleRow) => {
    editingId.value = item.id;
    form.coaching_type_id = item.coaching_type_id;
    form.trigger_type = item.trigger_type;
    form.threshold_count = item.threshold_count;
    form.period_days = item.period_days;
    form.is_active = item.is_active;
    form.clearErrors();
    modalOpen.value = true;
};

const submit = () => {
    if (editingId.value !== null) {
        form.put(update(editingId.value).url, { onSuccess: () => { modalOpen.value = false; } });
    } else {
        form.post(store().url, { onSuccess: () => { modalOpen.value = false; } });
    }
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
</script>

<template>
    <Head title="Aturan Pembinaan" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Aturan Pembinaan" description="Atur pemicu otomatis pembinaan berdasarkan keterlambatan siswa" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <PaginationControls v-if="coachingRules.data.length > 0" :paginator="coachingRules" compact />
            <div v-else />
            <Button @click="openCreate">
                <Plus class="mr-1.5 h-4 w-4" />
                Tambah Aturan
            </Button>
        </div>

        <EmptyState
            v-if="coachingRules.data.length === 0"
            title="Belum ada aturan pembinaan"
            description="Tambahkan aturan pemicu pembinaan otomatis."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Jenis Pembinaan</th>
                            <th class="px-4 py-3 font-medium">Pemicu</th>
                            <th class="px-4 py-3 font-medium">Ambang Batas</th>
                            <th class="px-4 py-3 font-medium">Periode</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="item in coachingRules.data" :key="item.id">
                            <td class="px-4 py-3 font-medium">{{ item.coaching_type?.name ?? '-' }}</td>
                            <td class="px-4 py-3">{{ triggerLabel(item.trigger_type) }}</td>
                            <td class="px-4 py-3">{{ item.threshold_count }}x</td>
                            <td class="px-4 py-3">{{ item.period_days }} hari</td>
                            <td class="px-4 py-3">
                                <Badge :variant="item.is_active ? 'default' : 'secondary'">
                                    {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                                </Badge>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <Button size="sm" variant="ghost" @click="openEdit(item)">
                                        <Pencil class="h-3.5 w-3.5" />
                                    </Button>
                                    <Button size="sm" variant="ghost" class="text-destructive" @click="deleteTarget = item">
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationControls :paginator="coachingRules" />
        </template>
    </div>

    <Dialog :open="modalOpen" @update:open="modalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ editingId !== null ? 'Edit Aturan Pembinaan' : 'Tambah Aturan Pembinaan' }}</DialogTitle>
            </DialogHeader>
            <form @submit.prevent="submit" class="grid gap-3">
                <div class="grid gap-1.5">
                    <Label for="cr_type">Jenis Pembinaan</Label>
                    <select id="cr_type" v-model="form.coaching_type_id" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm" required>
                        <option v-for="t in coachingTypes" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <Label for="cr_trigger">Pemicu</Label>
                    <select id="cr_trigger" v-model="form.trigger_type" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                        <option v-for="t in triggerOptions" :key="t.value" :value="t.value">{{ t.label }}</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="grid gap-1.5">
                        <Label for="cr_thresh">Minimal Kejadian</Label>
                        <Input id="cr_thresh" v-model.number="form.threshold_count" type="number" min="1" required />
                        <InputError :message="form.errors.threshold_count" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="cr_period">Periode (Hari)</Label>
                        <Input id="cr_period" v-model.number="form.period_days" type="number" min="1" required />
                        <InputError :message="form.errors.period_days" />
                    </div>
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-input" />
                    Aktif
                </label>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="modalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="form.processing">Simpan</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <ConfirmDialog
        :open="deleteTarget !== null"
        title="Hapus Aturan Pembinaan"
        confirm-label="Hapus"
        description="Yakin ingin menghapus aturan pembinaan ini?"
        @update:open="(val) => { if (!val) deleteTarget = null; }"
        @confirm="confirmDelete"
    />
</template>
