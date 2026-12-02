<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { dashboard } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dasbor',
                href: dashboard(),
            },
        ],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const roles = computed(() => (page.props.auth as { roles?: string[] }).roles ?? []);
</script>

<template>
    <Head title="Dasbor" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-xl font-semibold tracking-tight text-foreground">
                Selamat datang, {{ user?.name }}
            </h1>
            <p class="text-sm text-muted-foreground">
                Peran aktif:
                <span class="font-medium text-foreground">
                    {{ roles.length > 0 ? roles.join(', ') : 'Pengguna' }}
                </span>
            </p>
        </div>

        <EmptyState
            title="Fondasi sistem siap digunakan"
            description="Data master, presensi kiosk, dan laporan akan tampil di sini setelah Fase 1–4 diaktifkan."
        />
    </div>
</template>
