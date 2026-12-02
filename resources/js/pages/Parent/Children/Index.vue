<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { UserPlus } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index, link } from '@/routes/parent/children';

type ChildRow = {
    id: number;
    nis: string;
    name: string;
    nickname: string | null;
    status: string;
    active_enrollment?: { classroom?: { name: string } | null } | null;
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

        <EmptyState
            v-if="children.length === 0"
            title="Belum ada anak tertaut"
            description="Gunakan tombol Tautkan Anak Lain dengan kode aktivasi dari sekolah."
        />

        <div v-else class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            <div
                v-for="child in children"
                :key="child.id"
                class="flex flex-col justify-between gap-3 rounded-xl border border-border bg-card p-5"
            >
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-mono text-xs text-muted-foreground">NIS {{ child.nis }}</span>
                        <Badge variant="secondary">{{ child.active_enrollment?.classroom?.name ?? 'Belum ada kelas' }}</Badge>
                    </div>
                    <h2 class="mt-2 text-lg font-semibold text-foreground">{{ child.name }}</h2>
                    <p v-if="child.nickname" class="text-xs text-muted-foreground">
                        Panggilan: {{ child.nickname }}
                    </p>
                </div>
                <p class="text-xs text-muted-foreground">
                    Riwayat presensi harian dan tombol penjemputan akan tampil setelah Fase 2–5.
                </p>
            </div>
        </div>
    </div>
</template>
