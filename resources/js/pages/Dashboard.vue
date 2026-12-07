<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as picketCoachingsIndex } from '@/routes/picket/coachings';
import { today as picketToday } from '@/routes/picket';
import { daily as dailyReport, monthly as monthlyReport } from '@/routes/reports';

type TrendDay = {
    date: string;
    label: string;
    present: number;
    late: number;
    absent: number;
};

const props = defineProps<{
    today: string;
    stats: {
        total_students: number;
        present: number;
        late: number;
        sick_excused: number;
        absent: number;
        pending_confirmations: number;
        pending_coachings: number;
    };
    trend: TrendDay[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dasbor', href: dashboard() }],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const roles = computed(() => (page.props.auth as { roles?: string[] }).roles ?? []);
const canViewReports = computed(() =>
    roles.value.some((r) => ['admin', 'principal', 'homeroom_teacher'].includes(r)),
);
const canViewPicket = computed(() =>
    roles.value.some((r) => ['admin', 'picket_teacher'].includes(r)),
);

const maxTrendTotal = computed(() => {
    const totals = props.trend.map((t) => t.present + t.late + t.absent);
    return Math.max(1, ...totals);
});
</script>

<template>
    <Head title="Dasbor" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <Heading
                :title="`Selamat datang, ${user?.name ?? ''}`"
                :description="`Ringkasan presensi tanggal ${today}`"
            />
            <div class="flex flex-wrap items-center gap-2">
                <Button v-if="canViewPicket" as-child variant="outline">
                    <Link :href="picketToday()">Pantauan Piket</Link>
                </Button>
                <Button v-if="canViewPicket" as-child variant="outline">
                    <Link :href="picketCoachingsIndex()">Pembinaan Piket</Link>
                </Button>
                <Button v-if="canViewReports" as-child variant="outline">
                    <Link :href="dailyReport()">Laporan Harian</Link>
                </Button>
                <Button v-if="canViewReports" as-child>
                    <Link :href="monthlyReport()">Matriks Bulanan</Link>
                </Button>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <div class="rounded-xl border border-border bg-card p-4">
                <p class="text-xs text-muted-foreground">Total Siswa</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">{{ stats.total_students }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-4">
                <p class="text-xs text-muted-foreground">Hadir</p>
                <p class="mt-1 text-2xl font-semibold text-emerald-600 tabular-nums">{{ stats.present }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-4">
                <p class="text-xs text-muted-foreground">Terlambat</p>
                <p class="mt-1 text-2xl font-semibold text-amber-600 tabular-nums">{{ stats.late }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-4">
                <p class="text-xs text-muted-foreground">Sakit / Izin</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">{{ stats.sick_excused }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-4">
                <p class="text-xs text-muted-foreground">Alpa</p>
                <p class="mt-1 text-2xl font-semibold text-destructive tabular-nums">{{ stats.absent }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-4">
                <p class="text-xs text-muted-foreground">Perlu Konfirmasi / Pembinaan</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ stats.pending_confirmations }} / {{ stats.pending_coachings }}
                </p>
            </div>
        </div>

        <div class="rounded-xl border border-border bg-card p-5">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold">Tren Kehadiran 7 Hari Terakhir</h2>
                    <p class="text-xs text-muted-foreground">Perbandingan jumlah Hadir, Terlambat, dan Alpa per hari efektif</p>
                </div>
                <div class="flex items-center gap-4 text-xs text-muted-foreground">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-2.5 w-2.5 rounded-sm bg-emerald-500" /> Hadir
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-2.5 w-2.5 rounded-sm bg-amber-500" /> Terlambat
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-2.5 w-2.5 rounded-sm bg-rose-500" /> Alpa
                    </span>
                </div>
            </div>

            <div class="grid grid-cols-7 items-end gap-3 pt-4">
                <div v-for="day in trend" :key="day.date" class="flex flex-col items-center gap-2">
                    <div class="flex h-36 w-full max-w-12 flex-col justify-end gap-0.5 overflow-hidden rounded-md bg-muted/40 p-1">
                        <div
                            v-if="day.absent > 0"
                            class="w-full rounded-sm bg-rose-500 transition-all"
                            :style="{ height: `${Math.max(4, Math.round((day.absent / maxTrendTotal) * 100))}%` }"
                            :title="`Alpa: ${day.absent}`"
                        />
                        <div
                            v-if="day.late > 0"
                            class="w-full rounded-sm bg-amber-500 transition-all"
                            :style="{ height: `${Math.max(4, Math.round((day.late / maxTrendTotal) * 100))}%` }"
                            :title="`Terlambat: ${day.late}`"
                        />
                        <div
                            v-if="day.present > 0"
                            class="w-full rounded-sm bg-emerald-500 transition-all"
                            :style="{ height: `${Math.max(4, Math.round((day.present / maxTrendTotal) * 100))}%` }"
                            :title="`Hadir: ${day.present}`"
                        />
                    </div>
                    <div class="text-center">
                        <p class="text-xs font-medium">{{ day.label }}</p>
                        <p class="text-[11px] text-muted-foreground">{{ day.present + day.late }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
