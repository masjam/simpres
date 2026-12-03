<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Download, KeyRound, RotateCcw } from '@lucide/vue';
import { ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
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
import { exportMethod } from '@/routes/admin/classrooms/activation-codes';
import { index, resetPin } from '@/routes/admin/parents';
import { activationCode, index as studentsIndex } from '@/routes/admin/students';

type ChildItem = {
    id: number;
    nis: string;
    name: string;
    active_enrollment?: { classroom?: { name: string } | null } | null;
};

type ParentRow = {
    id: number;
    name: string;
    phone: string | null;
    pin_locked_until: string | null;
    children: ChildItem[];
};

type UnlinkedStudent = {
    id: number;
    nis: string;
    name: string;
    activation_code_expires_at: string | null;
    active_enrollment?: { classroom?: { name: string } | null } | null;
};

const props = defineProps<{
    parents: PaginatedData<ParentRow>;
    classrooms: { id: number; name: string }[];
    unlinkedStudents: PaginatedData<UnlinkedStudent>;
    filters: { search?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Data Siswa', href: studentsIndex() },
            { title: 'Akun Keluarga & Aktivasi', href: index() },
        ],
    },
});

const page = usePage();
const search = ref(props.filters.search ?? '');
const selectedClassroom = ref<number | string>(props.classrooms[0]?.id ?? '');
const resetTarget = ref<ParentRow | null>(null);
const activationModal = ref<{ student_name: string; nis: string; code: string; expires_at: string } | null>(null);
const pinModal = ref<{ parent_name: string; pin: string } | null>(null);

watch(
    () => page.props.flash as {
        issued_activation?: { student_name: string; nis: string; code: string; expires_at: string };
        issued_pin?: { parent_name: string; pin: string };
    } | undefined,
    (flash) => {
        if (flash?.issued_activation) {
            activationModal.value = flash.issued_activation;
        }
        if (flash?.issued_pin) {
            pinModal.value = flash.issued_pin;
        }
    },
    { immediate: true },
);

const confirmResetPin = () => {
    if (!resetTarget.value) {
        return;
    }
    router.post(resetPin(resetTarget.value.id).url, {}, {
        onFinish: () => {
            resetTarget.value = null;
        },
    });
};

const applySearch = () => {
    router.get(index().url, { search: search.value || undefined }, { preserveState: true, replace: true });
};
</script>

<template>
    <Head title="Akun Keluarga & Aktivasi" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Akun Keluarga & Kode Aktivasi"
            description="Terbitkan kode aktivasi sekali pakai per siswa/kelas, pantau akun keluarga, dan reset PIN orang tua"
        />

        <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-border bg-card p-4">
            <div class="space-y-1">
                <h2 class="text-sm font-semibold">Ekspor Kode Aktivasi per Kelas</h2>
                <p class="text-xs text-muted-foreground">
                    Menerbitkan kode aktivasi baru untuk siswa yang belum menautkan akun keluarga pada kelas terpilih.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <select
                    v-model="selectedClassroom"
                    class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm"
                >
                    <option v-for="c in classrooms" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
                <Button v-if="selectedClassroom" as-child variant="outline">
                    <a :href="exportMethod(Number(selectedClassroom)).url">
                        <Download class="mr-1.5 h-4 w-4" />
                        Unduh Excel Kode
                    </a>
                </Button>
            </div>
        </div>

        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-sm font-semibold">Daftar Akun Keluarga Aktif</h2>
                <div class="flex flex-wrap items-center gap-2">
                    <form @submit.prevent="applySearch" class="flex gap-2">
                        <Input v-model="search" placeholder="Cari nama orang tua atau NIS anak..." class="w-64" />
                        <Button type="submit" variant="outline">Cari</Button>
                    </form>
                    <PaginationControls v-if="parents.data.length > 0" :paginator="parents" compact />
                </div>
            </div>

            <EmptyState
                v-if="parents.data.length === 0"
                title="Belum ada akun keluarga aktif"
                description="Akun keluarga akan muncul setelah orang tua melakukan aktivasi di /parent-activate."
            />

            <template v-else>
                <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Nama Orang Tua</th>
                            <th class="px-4 py-3 font-medium">No. HP</th>
                            <th class="px-4 py-3 font-medium">Anak Tertaut</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="p in parents.data" :key="p.id">
                            <td class="px-4 py-3 font-medium">{{ p.name }}</td>
                            <td class="px-4 py-3 text-muted-foreground">{{ p.phone ?? '-' }}</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    <Badge v-for="c in p.children" :key="c.id" variant="secondary">
                                        {{ c.nis }} · {{ c.name }} ({{ c.active_enrollment?.classroom?.name ?? '-' }})
                                    </Badge>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <Badge v-if="p.pin_locked_until" variant="destructive">Terkunci</Badge>
                                <Badge v-else variant="default">Aktif</Badge>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <Button size="sm" variant="outline" @click="resetTarget = p">
                                    <RotateCcw class="mr-1 h-3.5 w-3.5" />
                                    Reset PIN
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                </div>

                <PaginationControls :paginator="parents" />
            </template>
        </div>

        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-sm font-semibold">Siswa Belum Terhubung ke Akun Keluarga</h2>
                <PaginationControls
                    v-if="unlinkedStudents.data.length > 0"
                    :paginator="unlinkedStudents"
                    per-page-param="unlinked_per_page"
                    page-param="unlinked_page"
                    compact
                />
            </div>
            <div v-if="unlinkedStudents.data.length > 0" class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-2.5 font-medium">NIS</th>
                            <th class="px-4 py-2.5 font-medium">Nama Siswa</th>
                            <th class="px-4 py-2.5 font-medium">Kelas</th>
                            <th class="px-4 py-2.5 text-right font-medium">Kode Aktivasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="s in unlinkedStudents.data" :key="s.id">
                            <td class="px-4 py-2.5 font-mono text-xs">{{ s.nis }}</td>
                            <td class="px-4 py-2.5 font-medium">{{ s.name }}</td>
                            <td class="px-4 py-2.5">{{ s.active_enrollment?.classroom?.name ?? '-' }}</td>
                            <td class="px-4 py-2.5 text-right">
                                <Button size="sm" variant="outline" @click="router.post(activationCode(s.id).url)">
                                    <KeyRound class="mr-1 h-3.5 w-3.5" />
                                    Terbitkan Kode
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationControls
                v-if="unlinkedStudents.data.length > 0"
                :paginator="unlinkedStudents"
                per-page-param="unlinked_per_page"
                page-param="unlinked_page"
            />
        </div>
    </div>

    <Dialog :open="activationModal !== null" @update:open="(val) => { if (!val) activationModal = null; }">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Kode Aktivasi Sekali Pakai</DialogTitle>
                <DialogDescription>
                    Serahkan kode ini kepada orang tua <strong>{{ activationModal?.student_name }}</strong> (NIS {{ activationModal?.nis }}). Berlaku hingga {{ activationModal?.expires_at }}.
                </DialogDescription>
            </DialogHeader>
            <div class="rounded-xl border border-amber-500/40 bg-amber-500/10 py-4 text-center">
                <p class="font-mono text-2xl font-bold tracking-widest text-foreground">
                    {{ activationModal?.code }}
                </p>
            </div>
            <DialogFooter>
                <Button @click="activationModal = null">Tutup</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <Dialog :open="pinModal !== null" @update:open="(val) => { if (!val) pinModal = null; }">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>PIN Sementara Baru</DialogTitle>
                <DialogDescription>
                    Salin dan serahkan PIN sementara 6 digit ini kepada <strong>{{ pinModal?.parent_name }}</strong>.
                </DialogDescription>
            </DialogHeader>
            <div class="rounded-xl border border-amber-500/40 bg-amber-500/10 py-4 text-center">
                <p class="font-mono text-2xl font-bold tracking-widest text-foreground">
                    {{ pinModal?.pin }}
                </p>
            </div>
            <DialogFooter>
                <Button @click="pinModal = null">Tutup</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <ConfirmDialog
        :open="resetTarget !== null"
        title="Reset PIN Akun Keluarga"
        :description="`Yakin ingin mereset PIN untuk ${resetTarget?.name ?? ''}? PIN lama akan diganti dengan PIN sementara baru dan kunci login dicabut.`"
        confirm-label="Ya, Reset PIN"
        :destructive="false"
        @update:open="(val) => { if (!val) resetTarget = null; }"
        @confirm="confirmResetPin"
    />
</template>
