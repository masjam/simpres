<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { watch } from 'vue';
import { toast } from 'vue-sonner';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const page = usePage();

watch(
    () => (page.props.flash as { status?: string } | undefined)?.status,
    (status) => {
        if (status) {
            toast.success(status);
        }
    },
    { immediate: true },
);

watch(
    () => page.props.errors as Record<string, string> | undefined,
    (errors) => {
        if (!errors) {
            return;
        }
        for (const key of ['academic_year', 'semester', 'classroom', 'teacher', 'sync']) {
            if (errors[key]) {
                toast.error(errors[key]);
            }
        }
    },
);
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <slot />
        </AppContent>
        <Toaster rich-colors position="top-right" />
    </AppShell>
</template>
