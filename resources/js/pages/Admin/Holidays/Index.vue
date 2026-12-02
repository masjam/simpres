<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Plus, RefreshCw, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, index, range, store, sync } from '@/routes/admin/holidays';

type HolidayRow = {
    id: number;
    ids: number[];
    start_date: string;
    end_date: string;
    name: string;
    grade_level: number | null;
    notes: string | null;
};

defineProps<{
    holidays: { data: HolidayRow[] };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Hari Libur', href: index() }],
    },
});

const page = usePage();
const flashStatus = computed(() => (page.props.flash as { status?: string } | undefined)?.status);

const form = useForm({
    date: '',
    name: '',
    grade_level: '' as string | number,
    notes: '',
});

const syncForm = useForm({
    year: new Date().getFullYear(),
    national_only: true,
});

const rangeForm = useForm({
    start_date: '',
    end_date: '',
    name: '',
    grade_level: '' as string | number,
});

const submit = () => {
    form.transform((data) => ({
        ...data,
        grade_level: data.grade_level === '' ? null : Number(data.grade_level),
    })).post(store().url, { onSuccess: () => form.reset('date', 'name', 'notes') });
};

const submitSync = () => {
    syncForm.post(sync().url);
};

const submitRange = () => {
    rangeForm.transform((data) => ({
        ...data,
        grade_level: data.grade_level === '' ? null : Number(data.grade_level),
    })).post(range().url, { onSuccess: () => rangeForm.reset('start_date', 'end_date', 'name') });
};
</script>

<template>
    <Head title="Hari Libur" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Hari Libur"
            description="Hari Sabtu libur secara default. Tambahkan hari libur manual atau sinkronkan kalender libur nasional Indonesia."
        />

        <div
            v-if="flashStatus"
            class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-700 dark:text-emerald-300"
        >
            {{ flashStatus }}
        </div>

        <form
            @submit.prevent="submitSync"
            class="flex flex-wrap items-end justify-between gap-4 rounded-xl border border-border bg-card p-4"
        >
            <div class="space-y-1">
                <h2 class="text-sm font-semibold text-foreground">Sinkronisasi Kalender Libur Indonesia</h2>
                <p class="text-xs text-muted-foreground">
                    Mengambil daftar hari libur nasional Indonesia secara otomatis untuk semua tingkat kelas.
                </p>
                <InputError :message="(syncForm.errors as Record<string, string>).sync" />
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div class="grid gap-1">
                    <Label for="sync_year" class="text-xs">Tahun</Label>
                    <Input
                        id="sync_year"
                        v-model.number="syncForm.year"
                        type="number"
                        min="2020"
                        max="2050"
                        class="w-28"
                        required
                    />
                </div>
                <label class="mt-4 flex items-center gap-2 text-xs text-muted-foreground">
                    <input v-model="syncForm.national_only" type="checkbox" class="h-4 w-4" />
                    Hanya libur nasional
                </label>
                <Button type="submit" variant="outline" class="mt-4" :disabled="syncForm.processing">
                    <RefreshCw class="mr-1.5 h-4 w-4" :class="{ 'animate-spin': syncForm.processing }" />
                    Sinkronkan
                </Button>
            </div>
        </form>

        <form @submit.prevent="submit" class="grid gap-4 rounded-xl border border-border bg-card p-4 md:grid-cols-4 md:items-end">
            <div class="grid gap-1.5">
                <Label for="date">Tanggal (1 Hari)</Label>
                <Input id="date" v-model="form.date" type="date" required />
                <InputError :message="form.errors.date" />
            </div>
            <div class="grid gap-1.5">
                <Label for="name">Nama Hari Libur</Label>
                <Input id="name" v-model="form.name" placeholder="Contoh: Hari Pendidikan Nasional" required />
                <InputError :message="form.errors.name" />
            </div>
            <div class="grid gap-1.5">
                <Label for="grade_level">Berlaku Untuk</Label>
                <select
                    id="grade_level"
                    v-model="form.grade_level"
                    class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                >
                    <option value="">Semua Tingkat</option>
                    <option v-for="g in 6" :key="g" :value="g">Khusus Kelas {{ g }}</option>
                </select>
                <InputError :message="form.errors.grade_level" />
            </div>
            <Button type="submit" :disabled="form.processing">
                <Plus class="mr-1.5 h-4 w-4" />
                Tambah Hari Libur
            </Button>
        </form>

        <form @submit.prevent="submitRange" class="grid gap-4 rounded-xl border border-border bg-card p-4 md:grid-cols-5 md:items-end">
            <div class="grid gap-1.5">
                <Label for="range_start">Libur Semester: Mulai</Label>
                <Input id="range_start" v-model="rangeForm.start_date" type="date" required />
                <InputError :message="rangeForm.errors.start_date" />
            </div>
            <div class="grid gap-1.5">
                <Label for="range_end">Sampai Tanggal</Label>
                <Input id="range_end" v-model="rangeForm.end_date" type="date" required />
                <InputError :message="rangeForm.errors.end_date" />
            </div>
            <div class="grid gap-1.5">
                <Label for="range_name">Keterangan</Label>
                <Input id="range_name" v-model="rangeForm.name" placeholder="Contoh: Libur Semester Ganjil" required />
                <InputError :message="rangeForm.errors.name" />
            </div>
            <div class="grid gap-1.5">
                <Label for="range_grade">Berlaku Untuk</Label>
                <select
                    id="range_grade"
                    v-model="rangeForm.grade_level"
                    class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                >
                    <option value="">Semua Tingkat</option>
                    <option v-for="g in 6" :key="g" :value="g">Khusus Kelas {{ g }}</option>
                </select>
                <InputError :message="rangeForm.errors.grade_level" />
            </div>
            <Button type="submit" variant="secondary" :disabled="rangeForm.processing">
                <Plus class="mr-1.5 h-4 w-4" />
                Simpan Libur Semester
            </Button>
        </form>

        <EmptyState
            v-if="holidays.data.length === 0"
            title="Belum ada hari libur tambahan"
            description="Tambahkan daftar hari libur di luar hari Sabtu dan Minggu atau klik Sinkronkan."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Tanggal</th>
                        <th class="px-4 py-3 font-medium">Keterangan</th>
                        <th class="px-4 py-3 font-medium">Cakupan</th>
                        <th class="px-4 py-3 font-medium">Sumber</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="item in holidays.data" :key="item.id">
                        <td class="px-4 py-3 font-mono text-xs">
                            {{ item.start_date === item.end_date ? item.start_date : `${item.start_date} s.d. ${item.end_date}` }}
                        </td>
                        <td class="px-4 py-3 font-medium">{{ item.name }}</td>
                        <td class="px-4 py-3">{{ item.grade_level ? `Kelas ${item.grade_level}` : 'Semua Tingkat' }}</td>
                        <td class="px-4 py-3 text-xs text-muted-foreground">{{ item.notes ?? 'Manual' }}</td>
                        <td class="px-4 py-3 text-right">
                            <Button
                                size="sm"
                                variant="ghost"
                                class="text-destructive"
                                @click="router.delete(destroy(item.id).url, { data: { ids: item.ids } })"
                            >
                                <Trash2 class="h-3.5 w-3.5" />
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
