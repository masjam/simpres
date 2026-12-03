<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Download, Upload } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as studentsIndex } from '@/routes/admin/students';
import {
    index,
    preview as previewRoute,
    store,
    template as templateRoute,
} from '@/routes/admin/students/import';

type ValidRow = {
    row: number;
    nis: string;
    nisn: string | null;
    name: string;
    nickname: string | null;
    pronunciation_name: string | null;
    birth_date: string;
    gender: string;
    classroom_id: number;
    classroom_name: string;
    rfid_uid: string | null;
};

type ErrorRow = {
    row: number;
    nis: string;
    name: string;
    messages: string[];
};

const props = defineProps<{
    preview?: {
        valid_rows: ValidRow[];
        errors: ErrorRow[];
        total_rows: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Data Siswa', href: studentsIndex() },
            { title: 'Impor Siswa', href: index() },
        ],
    },
});

const uploadForm = useForm<{ file: File | null }>({
    file: null,
});

const submitPreview = () => {
    uploadForm.post(previewRoute().url, { forceFormData: true });
};

const confirmImport = () => {
    if (!props.preview || props.preview.valid_rows.length === 0) {
        return;
    }

    router.post(store().url, {
        rows: props.preview.valid_rows,
    });
};
</script>

<template>
    <Head title="Impor Excel Siswa" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <Heading
                title="Impor Excel Siswa"
                description="NIS dan NISN dibaca sebagai teks agar angka nol di depan (leading zero) tetap terjaga"
            />
            <Button as-child variant="outline">
                <a :href="templateRoute().url">
                    <Download class="mr-2 h-4 w-4" />
                    Unduh Template Excel
                </a>
            </Button>
        </div>

        <form @submit.prevent="submitPreview" class="flex flex-wrap items-end gap-4 rounded-xl border border-border bg-card p-4">
            <div class="grid flex-1 gap-1.5">
                <Label for="file">Pilih File Excel (.xlsx / .xls / .csv)</Label>
                <Input
                    id="file"
                    type="file"
                    accept=".xlsx,.xls,.csv"
                    @change="(e: Event) => { uploadForm.file = (e.target as HTMLInputElement).files?.[0] ?? null; }"
                    required
                />
                <InputError :message="uploadForm.errors.file" />
            </div>
            <Button type="submit" :disabled="uploadForm.processing || !uploadForm.file">
                <Upload class="mr-2 h-4 w-4" />
                Pratinjau Data
            </Button>
        </form>

        <div v-if="preview" class="space-y-6">
            <div class="grid gap-4 md:grid-cols-3">
                <div class="rounded-xl border border-border bg-card p-4">
                    <p class="text-sm text-muted-foreground">Total Baris</p>
                    <p class="mt-1 text-2xl font-semibold">{{ preview.total_rows }}</p>
                </div>
                <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-4">
                    <p class="text-sm text-emerald-700 dark:text-emerald-300">Valid Siap Impor</p>
                    <p class="mt-1 text-2xl font-semibold text-emerald-700 dark:text-emerald-300">
                        {{ preview.valid_rows.length }}
                    </p>
                </div>
                <div class="rounded-xl border border-destructive/30 bg-destructive/10 p-4">
                    <p class="text-sm text-destructive">Baris Galat</p>
                    <p class="mt-1 text-2xl font-semibold text-destructive">
                        {{ preview.errors.length }}
                    </p>
                </div>
            </div>

            <div v-if="preview.errors.length > 0" class="overflow-x-auto rounded-xl border border-destructive/30 bg-card">
                <div class="border-b border-destructive/20 bg-destructive/10 px-4 py-2.5 text-sm font-medium text-destructive">
                    Laporan Galat (tidak akan diimpor)
                </div>
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-2.5">Baris</th>
                            <th class="px-4 py-2.5">NIS</th>
                            <th class="px-4 py-2.5">Nama</th>
                            <th class="px-4 py-2.5">Keterangan Galat</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="err in preview.errors" :key="err.row">
                            <td class="px-4 py-2.5">{{ err.row }}</td>
                            <td class="px-4 py-2.5 font-mono text-xs">{{ err.nis || '-' }}</td>
                            <td class="px-4 py-2.5">{{ err.name || '-' }}</td>
                            <td class="px-4 py-2.5 text-destructive">{{ err.messages.join(' ') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="preview.valid_rows.length > 0" class="space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold">Pratinjau Data Valid</h3>
                    <Button @click="confirmImport">
                        Impor {{ preview.valid_rows.length }} Siswa Valid
                    </Button>
                </div>
                <div class="overflow-x-auto rounded-xl border border-border bg-card">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                            <tr>
                                <th class="px-4 py-2.5">NIS</th>
                                <th class="px-4 py-2.5">Nama Lengkap</th>
                                <th class="px-4 py-2.5">Panggilan</th>
                                <th class="px-4 py-2.5">Tgl Lahir</th>
                                <th class="px-4 py-2.5">L/P</th>
                                <th class="px-4 py-2.5">Kelas</th>
                                <th class="px-4 py-2.5">UID RFID</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="row in preview.valid_rows" :key="row.row">
                                <td class="px-4 py-2.5 font-mono text-xs">{{ row.nis }}</td>
                                <td class="px-4 py-2.5 font-medium">{{ row.name }}</td>
                                <td class="px-4 py-2.5 text-muted-foreground">{{ row.nickname ?? '-' }}</td>
                                <td class="px-4 py-2.5">{{ row.birth_date }}</td>
                                <td class="px-4 py-2.5">{{ row.gender }}</td>
                                <td class="px-4 py-2.5">{{ row.classroom_name }}</td>
                                <td class="px-4 py-2.5 font-mono text-xs">{{ row.rfid_uid ?? '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>
