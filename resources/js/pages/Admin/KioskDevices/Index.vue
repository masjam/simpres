<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { KeyRound, Plus, ShieldOff, Trash2 } from '@lucide/vue';
import { ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PaginationControls, { type PaginatedData } from '@/components/shared/PaginationControls.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, index, regenerateToken, revoke, store } from '@/routes/admin/kiosk-devices';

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
    devices: PaginatedData<DeviceRow>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Perangkat Kiosk', href: index() }],
    },
});

const page = usePage();
const modalOpen = ref(false);
const confirmAction = ref<{ type: 'revoke' | 'delete'; device: DeviceRow } | null>(null);
const pairingModal = ref<{ device_name: string; pairing_code: string } | null>(null);

watch(
    () => (page.props.flash as { issued_pairing?: { device_name: string; pairing_code: string } } | undefined)?.issued_pairing,
    (issued) => {
        if (issued) {
            pairingModal.value = issued;
        }
    },
    { immediate: true },
);

const form = useForm({
    name: '',
    location: '',
});

const submit = () => {
    form.post(store().url, {
        onSuccess: () => {
            modalOpen.value = false;
            form.reset();
        },
    });
};

const runConfirmAction = () => {
    if (!confirmAction.value) {
        return;
    }

    const { type, device } = confirmAction.value;
    if (type === 'revoke') {
        router.post(revoke(device.id).url, {}, { onFinish: () => { confirmAction.value = null; } });
    } else {
        router.delete(destroy(device.id).url, { onFinish: () => { confirmAction.value = null; } });
    }
};
</script>

<template>
    <Head title="Perangkat Kiosk" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            title="Perangkat Kiosk"
            description="Daftarkan komputer kiosk dan terbitkan kode pemasangan sekali pakai (/kiosk/pair)"
        />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <PaginationControls v-if="devices.data.length > 0" :paginator="devices" compact />
            <div v-else />
            <Button @click="modalOpen = true">
                <Plus class="mr-1.5 h-4 w-4" />
                Daftarkan Perangkat
            </Button>
        </div>

        <EmptyState
            v-if="devices.data.length === 0"
            title="Belum ada perangkat kiosk"
            description="Daftarkan perangkat kiosk untuk mendapatkan kode pemasangan."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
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
                        <tr v-for="d in devices.data" :key="d.id">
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
                                    <Button size="sm" variant="outline" @click="router.post(regenerateToken(d.id).url)">
                                        <KeyRound class="mr-1 h-3.5 w-3.5" />
                                        Kode Baru
                                    </Button>
                                    <Button
                                        v-if="d.is_active && !d.revoked_at"
                                        size="sm"
                                        variant="outline"
                                        class="text-destructive"
                                        @click="confirmAction = { type: 'revoke', device: d }"
                                    >
                                        <ShieldOff class="mr-1 h-3.5 w-3.5" />
                                        Cabut
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        class="text-destructive"
                                        @click="confirmAction = { type: 'delete', device: d }"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationControls :paginator="devices" />
        </template>
    </div>

    <Dialog :open="modalOpen" @update:open="modalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Daftarkan Perangkat Kiosk</DialogTitle>
            </DialogHeader>
            <form @submit.prevent="submit" class="space-y-4">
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
                <DialogFooter>
                    <Button type="button" variant="outline" @click="modalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="form.processing">Simpan & Terbitkan Kode</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <Dialog :open="pairingModal !== null" @update:open="(val) => { if (!val) pairingModal = null; }">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Kode Pemasangan Sekali Pakai</DialogTitle>
                <DialogDescription>
                    Masukkan kode ini pada halaman <code>/kiosk/pair</code> di perangkat <strong>{{ pairingModal?.device_name }}</strong> (berlaku 24 jam).
                </DialogDescription>
            </DialogHeader>
            <div class="rounded-xl border border-amber-500/40 bg-amber-500/10 py-4 text-center">
                <p class="font-mono text-2xl font-bold tracking-widest text-foreground">
                    {{ pairingModal?.pairing_code }}
                </p>
            </div>
            <DialogFooter>
                <Button @click="pairingModal = null">Tutup</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <ConfirmDialog
        :open="confirmAction !== null"
        :title="confirmAction?.type === 'revoke' ? 'Cabut Akses Kiosk' : 'Hapus Perangkat Kiosk'"
        :description="
            confirmAction?.type === 'revoke'
                ? `Yakin ingin mencabut akses perangkat '${confirmAction?.device.name}'? Kiosk tidak akan bisa mengirim presensi sampai dipasangkan ulang.`
                : `Yakin ingin menghapus perangkat '${confirmAction?.device.name}'?`
        "
        :confirm-label="confirmAction?.type === 'revoke' ? 'Cabut Akses' : 'Hapus'"
        @update:open="(val) => { if (!val) confirmAction = null; }"
        @confirm="runConfirmAction"
    />
</template>
