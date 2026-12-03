<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Download, FileSpreadsheet, KeyRound, Pencil, Plus, ScanLine, Trash2, UserCheck } from '@lucide/vue';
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
import { exportMethod as exportActivationCodes } from '@/routes/admin/classrooms/activation-codes';
import { index as parentsIndex } from '@/routes/admin/parents';
import { status as rfidStatusRoute } from '@/routes/admin/rfid-cards';
import { index as rfidBulkIndex } from '@/routes/admin/rfid-cards/bulk';
import { activationCode, destroy, index, store, update } from '@/routes/admin/students';
import { index as importIndex } from '@/routes/admin/students/import';

type ClassroomOption = { id: number; name: string; grade_level: number };
type StatusOption = { value: string; label: string };
type StudentRow = {
    id: number;
    nis: string;
    nisn: string | null;
    name: string;
    nickname: string | null;
    pronunciation_name: string | null;
    birth_date: string;
    gender: string;
    status: string;
    parents_count?: number;
    active_enrollment?: { classroom?: { id: number; name: string } | null } | null;
    active_rfid_card?: { id: number; uid: string; status: string } | null;
};

const props = defineProps<{
    students: PaginatedData<StudentRow>;
    classrooms: ClassroomOption[];
    statusOptions: StatusOption[];
    filters: { search?: string; classroom_id?: string; status?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Data Siswa', href: index() }],
    },
});

const page = usePage();
const modalOpen = ref(false);
const editingId = ref<number | null>(null);
const editingActiveCardId = ref<number | null>(null);
const deleteTarget = ref<StudentRow | null>(null);
const exportCodeModalOpen = ref(false);
const exportClassroomId = ref<number | string>(props.filters.classroom_id || props.classrooms[0]?.id || '');
const activationModal = ref<{ student_name: string; nis: string; code: string; expires_at: string } | null>(null);
const search = ref(props.filters.search ?? '');
const filterClassroom = ref(props.filters.classroom_id ?? '');

watch(
    () => page.props.flash as {
        issued_activation?: { student_name: string; nis: string; code: string; expires_at: string };
    } | undefined,
    (flash) => {
        if (flash?.issued_activation) {
            activationModal.value = flash.issued_activation;
        }
    },
    { immediate: true },
);

const form = useForm({
    nis: '',
    nisn: '',
    name: '',
    nickname: '',
    pronunciation_name: '',
    birth_date: '',
    gender: 'L',
    classroom_id: props.classrooms[0]?.id ?? '',
    status: 'active',
    rfid_uid: '',
});

const statusLabel = (value: string) =>
    props.statusOptions.find((s) => s.value === value)?.label ?? value;

const openCreate = () => {
    editingId.value = null;
    editingActiveCardId.value = null;
    form.reset('nis', 'nisn', 'name', 'nickname', 'pronunciation_name', 'birth_date', 'rfid_uid');
    form.classroom_id = props.classrooms[0]?.id ?? '';
    form.status = 'active';
    form.clearErrors();
    modalOpen.value = true;
};

const openEdit = (item: StudentRow) => {
    editingId.value = item.id;
    editingActiveCardId.value = item.active_rfid_card?.id ?? null;
    form.nis = item.nis;
    form.nisn = item.nisn ?? '';
    form.name = item.name;
    form.nickname = item.nickname ?? '';
    form.pronunciation_name = item.pronunciation_name ?? '';
    form.birth_date = item.birth_date.slice(0, 10);
    form.gender = item.gender;
    form.status = item.status;
    form.classroom_id = item.active_enrollment?.classroom?.id ?? props.classrooms[0]?.id ?? '';
    form.rfid_uid = item.active_rfid_card?.uid ?? '';
    form.clearErrors();
    modalOpen.value = true;
};

const deactivateCurrentCard = () => {
    if (editingActiveCardId.value === null) {
        return;
    }

    router.patch(
        rfidStatusRoute(editingActiveCardId.value).url,
        { status: 'inactive' },
        {
            preserveScroll: true,
            onSuccess: () => {
                editingActiveCardId.value = null;
                form.rfid_uid = '';
                modalOpen.value = false;
            },
        },
    );
};

const submit = () => {
    if (editingId.value !== null) {
        form.put(update(editingId.value).url, { onSuccess: () => { modalOpen.value = false; } });
    } else {
        form.post(store().url, { onSuccess: () => { modalOpen.value = false; } });
    }
};

const confirmDelete = () => {
    if (!deleteTarget.value) {
        return;
    }
    router.delete(destroy(deleteTarget.value.id).url, {
        onFinish: () => {
            deleteTarget.value = null;
        },
    });
};

const applyFilter = () => {
    router.get(
        index().url,
        {
            search: search.value || undefined,
            classroom_id: filterClassroom.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};
</script>

<template>
    <Head title="Data Siswa" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading title="Data Siswa" description="Kelola data induk siswa, nama panggilan, dan penempatan kelas" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <form @submit.prevent="applyFilter" class="flex flex-wrap items-center gap-2">
                    <Input v-model="search" class="w-52 sm:w-64" placeholder="Cari nama, NIS, NISN, atau UID RFID..." />
                    <select
                        v-model="filterClassroom"
                        class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm"
                    >
                        <option value="">Semua Kelas</option>
                        <option v-for="c in classrooms" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                    </select>
                    <Button type="submit" variant="outline">Filter</Button>
                </form>
                <PaginationControls v-if="students.data.length > 0" :paginator="students" compact />
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button as-child variant="outline">
                    <Link :href="parentsIndex()">
                        <UserCheck class="mr-2 h-4 w-4" />
                        Akun Keluarga
                    </Link>
                </Button>
                <Button v-if="classrooms.length > 0" variant="outline" @click="exportCodeModalOpen = true">
                    <Download class="mr-2 h-4 w-4" />
                    Unduh Kode Aktivasi
                </Button>
                <Button as-child variant="outline">
                    <Link :href="rfidBulkIndex()">
                        <ScanLine class="mr-2 h-4 w-4" />
                        Daftar Kartu Massal
                    </Link>
                </Button>
                <Button as-child variant="outline">
                    <Link :href="importIndex()">
                        <FileSpreadsheet class="mr-2 h-4 w-4" />
                        Impor Excel Siswa
                    </Link>
                </Button>
                <Button @click="openCreate">
                    <Plus class="mr-1.5 h-4 w-4" />
                    Tambah Siswa
                </Button>
            </div>
        </div>

        <EmptyState
            v-if="students.data.length === 0"
            title="Belum ada data siswa"
            description="Tambahkan siswa melalui tombol Tambah Siswa atau Impor Excel Siswa."
        />

        <template v-else>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">NIS</th>
                        <th class="px-4 py-3 font-medium">Nama Lengkap</th>
                        <th class="px-4 py-3 font-medium">Panggilan</th>
                        <th class="px-4 py-3 font-medium">Kelas</th>
                        <th class="px-4 py-3 font-medium">Kartu RFID</th>
                        <th class="px-4 py-3 font-medium">Akun Keluarga</th>
                        <th class="px-4 py-3 font-medium">L/P</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="item in students.data" :key="item.id">
                        <td class="px-4 py-3 font-mono text-xs">{{ item.nis }}</td>
                        <td class="px-4 py-3 font-medium">{{ item.name }}</td>
                        <td class="px-4 py-3 text-muted-foreground">{{ item.nickname ?? '-' }}</td>
                        <td class="px-4 py-3">{{ item.active_enrollment?.classroom?.name ?? '-' }}</td>
                        <td class="px-4 py-3 font-mono text-xs">
                            <span v-if="item.active_rfid_card">{{ item.active_rfid_card.uid }}</span>
                            <span v-else class="font-sans text-muted-foreground">Belum ada</span>
                        </td>
                        <td class="px-4 py-3">
                            <Badge v-if="(item.parents_count ?? 0) > 0" variant="default">Tertaut</Badge>
                            <Badge v-else variant="outline">Belum Tertaut</Badge>
                        </td>
                        <td class="px-4 py-3">{{ item.gender }}</td>
                        <td class="px-4 py-3">
                            <Badge variant="secondary">{{ statusLabel(item.status) }}</Badge>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    title="Terbitkan Kode Aktivasi Akun Keluarga"
                                    @click="router.post(activationCode(item.id).url, {}, { preserveScroll: true })"
                                >
                                    <KeyRound class="h-3.5 w-3.5" />
                                </Button>
                                <Button size="sm" variant="ghost" @click="openEdit(item)">
                                    <Pencil class="h-3.5 w-3.5" />
                                </Button>
                                <Button size="sm" variant="ghost" class="text-destructive" @click="deleteTarget = item">
                                    <Trash2 class="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            </div>

            <PaginationControls :paginator="students" />
        </template>
    </div>

    <Dialog :open="modalOpen" @update:open="modalOpen = $event">
        <DialogContent class="sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>{{ editingId !== null ? 'Edit Data Siswa' : 'Tambah Siswa' }}</DialogTitle>
            </DialogHeader>
            <form @submit.prevent="submit" class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-1.5">
                    <Label for="nis">NIS</Label>
                    <Input id="nis" v-model="form.nis" placeholder="001234" required />
                    <InputError :message="form.errors.nis" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="nisn">NISN</Label>
                    <Input id="nisn" v-model="form.nisn" placeholder="0134567890" />
                    <InputError :message="form.errors.nisn" />
                </div>
                <div class="grid gap-1.5 sm:col-span-2">
                    <Label for="name">Nama Lengkap</Label>
                    <Input id="name" v-model="form.name" placeholder="Muhammad Afnan" required />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="nickname">Nama Panggilan</Label>
                    <Input id="nickname" v-model="form.nickname" placeholder="Afnan" />
                    <InputError :message="form.errors.nickname" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="pronunciation_name">Ejaan Pengucapan</Label>
                    <Input id="pronunciation_name" v-model="form.pronunciation_name" placeholder="Afnan" />
                    <InputError :message="form.errors.pronunciation_name" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="birth_date">Tanggal Lahir</Label>
                    <Input id="birth_date" v-model="form.birth_date" type="date" required />
                    <InputError :message="form.errors.birth_date" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="gender">Jenis Kelamin</Label>
                    <select
                        id="gender"
                        v-model="form.gender"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                    >
                        <option value="L">Laki-laki (L)</option>
                        <option value="P">Perempuan (P)</option>
                    </select>
                    <InputError :message="form.errors.gender" />
                </div>
                <div class="grid gap-1.5 sm:col-span-2">
                    <Label for="classroom_id">Kelas</Label>
                    <select
                        id="classroom_id"
                        v-model="form.classroom_id"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                        required
                    >
                        <option v-for="c in classrooms" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                    <InputError :message="form.errors.classroom_id" />
                </div>
                <div class="grid gap-1.5 sm:col-span-2">
                    <div class="flex items-center justify-between gap-2">
                        <Label for="rfid_uid">UID Kartu RFID (10 Digit, Opsional)</Label>
                        <Button
                            v-if="editingId !== null && editingActiveCardId !== null"
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="h-7 px-2 text-xs text-destructive hover:text-destructive"
                            @click="deactivateCurrentCard"
                        >
                            Nonaktifkan Kartu Saat Ini
                        </Button>
                    </div>
                    <Input
                        id="rfid_uid"
                        v-model="form.rfid_uid"
                        inputmode="numeric"
                        maxlength="10"
                        placeholder="Tap kartu RFID atau ketik 10 digit UID (misal 0012345678)"
                    />
                    <p class="text-xs text-muted-foreground">
                        {{
                            editingId !== null
                                ? 'Isi UID baru untuk mengganti kartu aktif, atau biarkan kosong untuk mempertahankan kartu yang ada.'
                                : 'Boleh dikosongkan jika kartu belum tersedia.'
                        }}
                    </p>
                    <InputError :message="form.errors.rfid_uid" />
                </div>
                <DialogFooter class="sm:col-span-2">
                    <Button type="button" variant="outline" @click="modalOpen = false">Batal</Button>
                    <Button type="submit" :disabled="form.processing">
                        {{ editingId !== null ? 'Perbarui' : 'Simpan' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <ConfirmDialog
        :open="deleteTarget !== null"
        title="Hapus Data Siswa"
        :description="`Yakin ingin menghapus data siswa ${deleteTarget?.name ?? ''} (NIS ${deleteTarget?.nis ?? ''})?`"
        confirm-label="Hapus"
        @update:open="(val) => { if (!val) deleteTarget = null; }"
        @confirm="confirmDelete"
    />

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

    <Dialog :open="exportCodeModalOpen" @update:open="exportCodeModalOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Unduh Kode Aktivasi per Kelas</DialogTitle>
                <DialogDescription>
                    Menerbitkan kode aktivasi baru untuk siswa yang belum menautkan akun keluarga pada kelas terpilih.
                </DialogDescription>
            </DialogHeader>
            <div class="grid gap-1.5">
                <Label for="export_classroom_id">Pilih Kelas</Label>
                <select
                    id="export_classroom_id"
                    v-model="exportClassroomId"
                    class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
                >
                    <option v-for="c in classrooms" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
            </div>
            <DialogFooter>
                <Button type="button" variant="outline" @click="exportCodeModalOpen = false">Batal</Button>
                <Button v-if="exportClassroomId" as-child @click="exportCodeModalOpen = false">
                    <a :href="exportActivationCodes(Number(exportClassroomId)).url">
                        <Download class="mr-1.5 h-4 w-4" />
                        Unduh Excel Kode
                    </a>
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
