<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index } from '@/routes/admin/audit-logs';

type LogRow = {
    id: number;
    description: string;
    subject_type: string;
    subject_id: number | null;
    causer_name: string;
    properties: Record<string, unknown>;
    created_at: string | null;
};

const props = defineProps<{
    logs: PaginatedData<LogRow>;
    filters: { search?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Log Aktivitas', href: index() }],
    },
});

const search = ref(props.filters.search ?? '');

const applyFilter = () => {
    router.get(index().url, { search: search.value || undefined }, { preserveState: true, replace: true });
};
</script>

<template>
    <Head title="Log Aktivitas" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Log Aktivitas & Audit" description="Riwayat perubahan data presensi, pembinaan, dan master data" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <form @submit.prevent="applyFilter" class="flex flex-wrap items-center gap-2">
                    <Input v-model="search" class="w-52 sm:w-64" placeholder="Cari deskripsi, model, atau aktor..." />
                    <Button type="submit" variant="outline">Filter</Button>
                </form>
                <PaginationControls v-if="logs.data.length > 0" :paginator="logs" compact />
            </div>
        </div>

        <EmptyState
            v-if="logs.data.length === 0"
            title="Belum ada log aktivitas"
            description="Perubahan data sistem akan tercatat otomatis di sini."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Waktu</th>
                            <th class="px-4 py-3 font-medium">Aktor</th>
                            <th class="px-4 py-3 font-medium">Objek</th>
                            <th class="px-4 py-3 font-medium">Aksi</th>
                            <th class="px-4 py-3 font-medium">Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="log in logs.data" :key="log.id">
                            <td class="px-4 py-3 font-mono text-xs">{{ log.created_at ?? '-' }}</td>
                            <td class="px-4 py-3 font-medium">{{ log.causer_name }}</td>
                            <td class="px-4 py-3">
                                <Badge variant="outline">{{ log.subject_type }} #{{ log.subject_id ?? '-' }}</Badge>
                            </td>
                            <td class="px-4 py-3">{{ log.description }}</td>
                            <td class="max-w-md truncate px-4 py-3 font-mono text-xs text-muted-foreground">
                                {{ JSON.stringify(log.properties) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationControls :paginator="logs" />
        </template>
    </div>
</template>
