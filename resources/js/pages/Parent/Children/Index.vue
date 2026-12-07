<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { BellRing, Clock, UserPlus } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index, link, pickup } from '@/routes/parent/children';

type ChildRow = {
    id: number;
    nis: string;
    name: string;
    nickname: string | null;
    status: string;
    active_enrollment?: { classroom?: { name: string } | null } | null;
    today_attendance: {
        status: string | null;
        status_label: string;
        check_in_at: string | null;
        check_out_at: string | null;
    };
    latest_pickup: {
        id: number;
        status: string;
        status_label: string;
        requested_at: string;
        picked_up_at: string | null;
    } | null;
    pickup_eligibility: {
        can_request: boolean;
        reason: string | null;
        opens_at: string | null;
        cooldown_until: string | null;
    };
};

defineProps<{
    children: ChildRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Anak Saya', href: index() }],
    },
});

const page = usePage();
const flashStatus = computed(() => (page.props.flash as { status?: string } | undefined)?.status);
const pickupError = computed(() => (page.props.errors as { pickup?: string } | undefined)?.pickup);
const userId = computed(() => (page.props.auth as { user?: { id?: number } } | undefined)?.user?.id);

const submittingId = ref<number | null>(null);
const lastSubmittedId = ref<number | null>(null);

if (userId.value) {
    useEcho(`parent.${userId.value}`, ['PickupCalled', 'PickupConfirmed'], () => {
        router.reload({ only: ['children'] });
    });
}

function requestPickup(studentId: number): void {
    submittingId.value = studentId;
    lastSubmittedId.value = studentId;
    router.post(
        pickup(studentId).url,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                lastSubmittedId.value = null;
            },
            onFinish: () => {
                submittingId.value = null;
            },
        },
    );
}

function attendanceBadgeClass(status: string | null): string {
    switch (status) {
        case 'present':
            return 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300';
        case 'late':
            return 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300';
        case 'sick':
        case 'excused':
            return 'border-sky-500/30 bg-sky-500/10 text-sky-700 dark:text-sky-300';
        case 'absent':
            return 'border-rose-500/30 bg-rose-500/10 text-rose-700 dark:text-rose-300';
        default:
            return '';
    }
}

function pickupBadgeClass(status: string): string {
    switch (status) {
        case 'called':
            return 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300';
        case 'picked_up':
            return 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300';
        case 'cancelled':
            return 'border-slate-500/30 bg-slate-500/10 text-slate-600 dark:text-slate-300';
        default:
            return '';
    }
}
</script>

<template>
    <Head title="Anak Saya" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <Heading title="Anak Saya" description="Daftar putra/putri yang terhubung ke akun keluarga Anda" />
            <Button as-child variant="outline">
                <Link :href="link()">
                    <UserPlus class="mr-2 h-4 w-4" />
                    Tautkan Anak Lain
                </Link>
            </Button>
        </div>

        <div
            v-if="flashStatus"
            class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-700 dark:text-emerald-300"
        >
            {{ flashStatus }}
        </div>

        <div
            v-if="pickupError && lastSubmittedId === null"
            class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm font-medium text-rose-700 dark:text-rose-300"
        >
            {{ pickupError }}
        </div>

        <EmptyState
            v-if="children.length === 0"
            title="Belum ada anak tertaut"
            description="Gunakan tombol Tautkan Anak Lain dengan kode aktivasi dari sekolah."
        />

        <div v-else class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            <div
                v-for="child in children"
                :key="child.id"
                class="flex flex-col justify-between gap-4 rounded-xl border border-border bg-card p-5"
            >
                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-mono text-xs text-muted-foreground">NIS {{ child.nis }}</span>
                        <Badge variant="secondary">{{ child.active_enrollment?.classroom?.name ?? 'Belum ada kelas' }}</Badge>
                    </div>
                    <div>
                        <h2 class="text-lg font-semibold text-foreground">{{ child.name }}</h2>
                        <p v-if="child.nickname" class="text-xs text-muted-foreground">
                            Panggilan: {{ child.nickname }}
                        </p>
                    </div>

                    <div class="space-y-2 rounded-lg border border-border/70 bg-muted/30 p-3 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-muted-foreground">Presensi Hari Ini</span>
                            <Badge variant="outline" :class="attendanceBadgeClass(child.today_attendance.status)">
                                {{ child.today_attendance.status_label }}
                            </Badge>
                        </div>
                        <div
                            v-if="child.today_attendance.check_in_at || child.today_attendance.check_out_at"
                            class="flex items-center gap-3 text-muted-foreground"
                        >
                            <Clock class="h-3.5 w-3.5 shrink-0" />
                            <span v-if="child.today_attendance.check_in_at">Masuk {{ child.today_attendance.check_in_at }}</span>
                            <span v-if="child.today_attendance.check_out_at">Pulang {{ child.today_attendance.check_out_at }}</span>
                        </div>

                        <div
                            v-if="child.latest_pickup"
                            class="flex items-center justify-between gap-2 border-t border-border/60 pt-2"
                        >
                            <div>
                                <span class="text-muted-foreground">Penjemputan</span>
                                <p class="text-[11px] text-muted-foreground">
                                    Diminta {{ child.latest_pickup.requested_at }}
                                    <template v-if="child.latest_pickup.picked_up_at">
                                        · Dijemput {{ child.latest_pickup.picked_up_at }}
                                    </template>
                                </p>
                            </div>
                            <Badge variant="outline" :class="pickupBadgeClass(child.latest_pickup.status)">
                                {{ child.latest_pickup.status_label }}
                            </Badge>
                        </div>
                    </div>
                </div>

                <div class="space-y-2">
                    <Button
                        type="button"
                        class="w-full"
                        :disabled="!child.pickup_eligibility.can_request || submittingId === child.id"
                        @click="requestPickup(child.id)"
                    >
                        <BellRing class="mr-2 h-4 w-4" />
                        {{ submittingId === child.id ? 'Mengirim panggilan...' : 'Saya sudah di sekolah' }}
                    </Button>
                    <p
                        v-if="pickupError && lastSubmittedId === child.id"
                        class="text-xs font-medium text-rose-600 dark:text-rose-400"
                    >
                        {{ pickupError }}
                    </p>
                    <p v-else-if="!child.pickup_eligibility.can_request && child.pickup_eligibility.reason" class="text-xs text-muted-foreground">
                        {{ child.pickup_eligibility.reason }}
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
