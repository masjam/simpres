<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, index, store } from '@/routes/admin/special-schedules';

type SpecialScheduleRow = {
    id: number;
    date: string;
    grade_level: number | null;
    name: string;
    check_in_start: string;
    on_time_until: string;
    late_tolerance_minutes: number;
    check_out_start: string;
    check_out_end: string;
};

defineProps<{
    specialSchedules: PaginatedData<SpecialScheduleRow>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Jadwal Khusus', href: index() }],
    },
});

const page = usePage();
const flashStatus = computed(() => (page.props.flash as { status?: string } | undefined)?.status);

const form = useForm({
    date: '',
    grade_level: '' as string | number,
    name: '',
    check_in_start: '06:30',
    on_time_until: '07:30',
    late_tolerance_minutes: 5,
    check_out_start: '10:00',
    check_out_end: '11:30',
    is_active: true,
});

const submit = () => {
    form.transform((data) => ({
        ...data,
        grade_level: data.grade_level === '' ? null : Number(data.grade_level),
    })).post(store().url, { onSuccess: () => form.reset('date', 'name') });
};
</script>

<template>
    <Head title="Jadwal Khusus" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Jadwal Khusus per Tanggal"
            description="Atur jam masuk/pulang khusus untuk tanggal tertentu (mis. ujian atau kegiatan sekolah)"
        />

        <div
            v-if="flashStatus"
            class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-700 dark:text-emerald-300"
        >
            {{ flashStatus }}
        </div>

        <form @submit.prevent="submit" class="grid gap-4 rounded-xl border border-border bg-card p-4 md:grid-cols-4">
            <div class="grid gap-1.5">
                <Label for="date">Tanggal</Label>
                <Input id="date" v-model="form.date" type="date" required />
                <InputError :message="form.errors.date" />
            </div>
            <div class="grid gap-1.5">
                <Label for="grade_level">Tingkat Kelas</Label>
                <select
                    id="grade_level"
                    v-model="form.grade_level"
                    class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                >
                    <option value="">Semua Tingkat</option>
                    <option v-for="g in 6" :key="g" :value="g">Kelas {{ g }}</option>
                </select>
                <InputError :message="form.errors.grade_level" />
            </div>
            <div class="grid gap-1.5 md:col-span-2">
                <Label for="name">Keterangan Kegiatan</Label>
                <Input id="name" v-model="form.name" placeholder="Contoh: Penilaian Akhir Semester" required />
                <InputError :message="form.errors.name" />
            </div>
            <div class="grid gap-1.5">
                <Label for="check_in_start">Mulai Masuk</Label>
                <Input id="check_in_start" v-model="form.check_in_start" type="time" required />
                <InputError :message="form.errors.check_in_start" />
            </div>
            <div class="grid gap-1.5">
                <Label for="on_time_until">Batas Tepat Waktu</Label>
                <Input id="on_time_until" v-model="form.on_time_until" type="time" required />
                <InputError :message="form.errors.on_time_until" />
            </div>
            <div class="grid gap-1.5">
                <Label for="check_out_start">Pulang Mulai</Label>
                <Input id="check_out_start" v-model="form.check_out_start" type="time" required />
                <InputError :message="form.errors.check_out_start" />
            </div>
            <div class="grid gap-1.5">
                <Label for="check_out_end">Pulang Selesai</Label>
                <Input id="check_out_end" v-model="form.check_out_end" type="time" required />
                <InputError :message="form.errors.check_out_end" />
            </div>
            <div class="md:col-span-4">
                <Button type="submit" :disabled="form.processing">
                    <Plus class="mr-1.5 h-4 w-4" />
                    Tambah Jadwal Khusus
                </Button>
            </div>
        </form>

        <EmptyState
            v-if="specialSchedules.data.length === 0"
            title="Belum ada jadwal khusus"
            description="Tambahkan jadwal khusus bila ada perubahan jam sekolah pada tanggal tertentu."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Tanggal</th>
                        <th class="px-4 py-3 font-medium">Tingkat</th>
                        <th class="px-4 py-3 font-medium">Keterangan</th>
                        <th class="px-4 py-3 font-medium">Jam Masuk</th>
                        <th class="px-4 py-3 font-medium">Jam Pulang</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="item in specialSchedules.data" :key="item.id">
                        <td class="px-4 py-3 font-mono text-xs">{{ item.date.slice(0, 10) }}</td>
                        <td class="px-4 py-3">{{ item.grade_level ? `Kelas ${item.grade_level}` : 'Semua Tingkat' }}</td>
                        <td class="px-4 py-3 font-medium">{{ item.name }}</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ item.check_in_start.slice(0, 5) }} - {{ item.on_time_until.slice(0, 5) }}</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ item.check_out_start.slice(0, 5) }} - {{ item.check_out_end.slice(0, 5) }}</td>
                        <td class="px-4 py-3 text-right">
                            <Button
                                size="sm"
                                variant="ghost"
                                class="text-destructive"
                                @click="router.delete(destroy(item.id).url)"
                            >
                                <Trash2 class="h-3.5 w-3.5" />
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <PaginationControls v-if="specialSchedules.data.length > 0" :paginator="specialSchedules" />
    </div>
</template>
