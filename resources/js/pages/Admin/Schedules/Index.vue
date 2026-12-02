<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, index, store } from '@/routes/admin/schedules';

type ScheduleRow = {
    id: number;
    day_of_week: number;
    grade_level: number;
    check_in_start: string;
    on_time_until: string;
    late_tolerance_minutes: number;
    check_out_start: string;
    check_out_end: string;
    is_active: boolean;
};

defineProps<{
    schedules: ScheduleRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Jadwal Presensi', href: index() }],
    },
});

const dayLabels: Record<number, string> = {
    1: 'Senin',
    2: 'Selasa',
    3: 'Rabu',
    4: 'Kamis',
    5: 'Jumat',
    6: 'Sabtu',
    7: 'Minggu',
};

const page = usePage();
const flashStatus = computed(() => (page.props.flash as { status?: string } | undefined)?.status);

const form = useForm({
    day_of_week: 1,
    grade_level: 1,
    check_in_start: '06:00',
    on_time_until: '07:00',
    late_tolerance_minutes: 5,
    check_out_start: '12:00',
    check_out_end: '13:30',
    is_active: true,
});

const submit = () => {
    form.post(store().url);
};
</script>

<template>
    <Head title="Jadwal Presensi" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Jadwal Presensi Reguler"
            description="Atur jam masuk, batas tepat waktu, toleransi keterlambatan, dan jendela pulang per hari & tingkat kelas"
        />

        <div
            v-if="flashStatus"
            class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-700 dark:text-emerald-300"
        >
            {{ flashStatus }}
        </div>

        <form @submit.prevent="submit" class="grid gap-4 rounded-xl border border-border bg-card p-4 md:grid-cols-4">
            <div class="grid gap-1.5">
                <Label for="day_of_week">Hari</Label>
                <select
                    id="day_of_week"
                    v-model.number="form.day_of_week"
                    class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                >
                    <option v-for="(label, num) in dayLabels" :key="num" :value="Number(num)">{{ label }}</option>
                </select>
                <InputError :message="form.errors.day_of_week" />
            </div>
            <div class="grid gap-1.5">
                <Label for="grade_level">Tingkat Kelas</Label>
                <select
                    id="grade_level"
                    v-model.number="form.grade_level"
                    class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                >
                    <option v-for="g in 6" :key="g" :value="g">Kelas {{ g }}</option>
                </select>
                <InputError :message="form.errors.grade_level" />
            </div>
            <div class="grid gap-1.5">
                <Label for="check_in_start">Mulai Tap Masuk</Label>
                <Input id="check_in_start" v-model="form.check_in_start" type="time" required />
                <InputError :message="form.errors.check_in_start" />
            </div>
            <div class="grid gap-1.5">
                <Label for="on_time_until">Batas Tepat Waktu</Label>
                <Input id="on_time_until" v-model="form.on_time_until" type="time" required />
                <InputError :message="form.errors.on_time_until" />
            </div>
            <div class="grid gap-1.5">
                <Label for="late_tolerance_minutes">Toleransi (menit)</Label>
                <Input id="late_tolerance_minutes" v-model.number="form.late_tolerance_minutes" type="number" min="0" max="120" required />
                <InputError :message="form.errors.late_tolerance_minutes" />
            </div>
            <div class="grid gap-1.5">
                <Label for="check_out_start">Jendela Pulang Mulai</Label>
                <Input id="check_out_start" v-model="form.check_out_start" type="time" required />
                <InputError :message="form.errors.check_out_start" />
            </div>
            <div class="grid gap-1.5">
                <Label for="check_out_end">Jadwal Pulang Selesai</Label>
                <Input id="check_out_end" v-model="form.check_out_end" type="time" required />
                <InputError :message="form.errors.check_out_end" />
            </div>
            <div class="flex items-end">
                <Button type="submit" :disabled="form.processing" class="w-full">
                    <Plus class="mr-1.5 h-4 w-4" />
                    Simpan Jadwal
                </Button>
            </div>
        </form>

        <EmptyState
            v-if="schedules.length === 0"
            title="Belum ada jadwal presensi"
            description="Tambahkan jadwal masuk dan pulang per hari dan tingkat kelas."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Hari</th>
                        <th class="px-4 py-3 font-medium">Tingkat</th>
                        <th class="px-4 py-3 font-medium">Masuk</th>
                        <th class="px-4 py-3 font-medium">Toleransi</th>
                        <th class="px-4 py-3 font-medium">Pulang</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="item in schedules" :key="item.id">
                        <td class="px-4 py-3 font-medium">{{ dayLabels[item.day_of_week] }}</td>
                        <td class="px-4 py-3">Kelas {{ item.grade_level }}</td>
                        <td class="px-4 py-3 font-mono text-xs">
                            {{ item.check_in_start.slice(0, 5) }} - {{ item.on_time_until.slice(0, 5) }}
                        </td>
                        <td class="px-4 py-3">{{ item.late_tolerance_minutes }} menit</td>
                        <td class="px-4 py-3 font-mono text-xs">
                            {{ item.check_out_start.slice(0, 5) }} - {{ item.check_out_end.slice(0, 5) }}
                        </td>
                        <td class="px-4 py-3">
                            <Badge :variant="item.is_active ? 'default' : 'secondary'">
                                {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                            </Badge>
                        </td>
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
    </div>
</template>
