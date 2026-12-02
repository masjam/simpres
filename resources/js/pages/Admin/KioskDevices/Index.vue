<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { KeyRound, Plus, ShieldOff, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    destroy,
    index,
    regenerateToken,
    revoke,
    store,
} from '@/routes/admin/kiosk-devices';

type DeviceRow = {
    id: number;
    name: string;
    location: string | null;
    is_active: boolean;
    is_paired: boolean;
    last_seen_at: string | null;
    revoked_at: string | null;
};

defineProps<{
    devices: DeviceRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Perangkat Kiosk', href: index() }],
    },
});

const page = usePage();
const flash = computed(() => page.props.flash as {
    status?: string;
    issued_pairing?: { device_name: string; pairing_code: string };
} | undefined);

const form = useForm({
    name: '',
    location: '',
});

const submit = () => {
    form.post(store().url, { onSuccess: () => form.reset() });
};
</script>

<template>
    <Head title="Perangkat Kiosk" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Perangkat Kiosk"
            description="Daftarkan komputer kiosk dan terbitkan kode pemasangan sekali pakai (/kiosk/pair)"
        />

        <div
            v-if="flash?.status"
            class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-700 dark:text-emerald-300"
        >
            {{ flash.status }}
        </div>

        <div
            v-if="flash?.issued_pairing"
            class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-4 text-sm"
        >
            <p class="font-semibold text-amber-800 dark:text-amber-300">
                Kode Pemasangan Sekali Pakai untuk {{ flash.issued_pairing.device_name }}
            </p>
            <p class="mt-1 text-muted-foreground">
                Salin kode ini sekarang dan masukkan di halaman <code>/kiosk/pair</code> pada komputer kiosk (berlaku 24 jam):
            </p>
            <p class="mt-2 inline-block rounded-lg bg-background px-4 py-2 font-mono text-xl font-bold tracking-widest">
                {{ flash.issued_pairing.pairing_code }}
            </p>
        </div>

        <form @submit.prevent="submit" class="grid gap-4 rounded-xl border border-border bg-card p-4 md:grid-cols-3 md:items-end">
            <div class="grid gap-1.5">
                <Label for="name">Nama Perangkat</Label>
                <Input id="name" v-model="form.name" placeholder="Kiosk Gerbang Utama" required />
                <InputError :message="form.errors.name" />
            </div>
            <div class="grid gap-1.5">
                <Label for="location">Lokasi</Label>
                <Input id="location" v-model="form.location" placeholder="Lobi Depan" />
                <InputError :message="form.errors.location" />
            </div>
            <Button type="submit" :disabled="form.processing">
                <Plus class="mr-1.5 h-4 w-4" />
                Daftarkan Perangkat
            </Button>
        </form>

        <EmptyState
            v-if="devices.length === 0"
            title="Belum ada perangkat kiosk"
            description="Daftarkan perangkat kiosk untuk mendapatkan kode pemasangan."
        />

        <div v-else class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Nama</th>
                        <th class="px-4 py-3 font-medium">Lokasi</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 font-medium">Terakhir Aktif</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="d in devices" :key="d.id">
                        <td class="px-4 py-3 font-medium">{{ d.name }}</td>
                        <td class="px-4 py-3 text-muted-foreground">{{ d.location ?? '-' }}</td>
                        <td class="px-4 py-3">
                            <Badge v-if="!d.is_active || d.revoked_at" variant="destructive">Dicabut</Badge>
                            <Badge v-else-if="d.is_paired" variant="default">Terpasang</Badge>
                            <Badge v-else variant="secondary">Menunggu Pairing</Badge>
                        </td>
                        <td class="px-4 py-3 text-xs text-muted-foreground">{{ d.last_seen_at ?? '-' }}</td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    @click="router.post(regenerateToken(d.id).url)"
                                >
                                    <KeyRound class="mr-1 h-3.5 w-3.5" />
                                    Kode Baru
                                </Button>
                                <Button
                                    v-if="d.is_active && !d.revoked_at"
                                    size="sm"
                                    variant="outline"
                                    class="text-destructive"
                                    @click="router.post(revoke(d.id).url)"
                                >
                                    <ShieldOff class="mr-1 h-3.5 w-3.5" />
                                    Cabut
                                </Button>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    class="text-destructive"
                                    @click="router.delete(destroy(d.id).url)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
