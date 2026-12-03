<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, update } from '@/routes/admin/settings';

const props = defineProps<{
    setting: {
        school_name: string;
        school_address: string | null;
        school_phone: string | null;
        principal_name: string | null;
        principal_nip: string | null;
        pdf_paper_size: string;
        photo_retention_days: number;
        pickup_open_minutes_before_dismissal: number;
        pickup_cooldown_minutes: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pengaturan Sekolah', href: index() }],
    },
});

const form = useForm({
    school_name: props.setting.school_name,
    school_address: props.setting.school_address ?? '',
    school_phone: props.setting.school_phone ?? '',
    principal_name: props.setting.principal_name ?? '',
    principal_nip: props.setting.principal_nip ?? '',
    pdf_paper_size: props.setting.pdf_paper_size,
    photo_retention_days: props.setting.photo_retention_days,
    pickup_open_minutes_before_dismissal: props.setting.pickup_open_minutes_before_dismissal,
    pickup_cooldown_minutes: props.setting.pickup_cooldown_minutes,
});

const submit = () => {
    form.put(update().url);
};
</script>

<template>
    <Head title="Pengaturan Sekolah" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Pengaturan Sekolah & Kop PDF"
            description="Atur identitas sekolah untuk kop laporan PDF, ukuran kertas default, retensi foto, dan aturan penjemputan"
        />

        <form @submit.prevent="submit" class="grid max-w-2xl gap-4 rounded-xl border border-border bg-card p-6 sm:grid-cols-2">
            <div class="grid gap-1.5 sm:col-span-2">
                <Label for="school_name">Nama Sekolah</Label>
                <Input id="school_name" v-model="form.school_name" required />
                <InputError :message="form.errors.school_name" />
            </div>

            <div class="grid gap-1.5 sm:col-span-2">
                <Label for="school_address">Alamat Sekolah</Label>
                <Input id="school_address" v-model="form.school_address" placeholder="Jl. Pendidikan No. 1" />
                <InputError :message="form.errors.school_address" />
            </div>

            <div class="grid gap-1.5">
                <Label for="school_phone">Telepon Sekolah</Label>
                <Input id="school_phone" v-model="form.school_phone" placeholder="(021) 123456" />
                <InputError :message="form.errors.school_phone" />
            </div>

            <div class="grid gap-1.5">
                <Label for="pdf_paper_size">Ukuran Kertas PDF Default</Label>
                <select id="pdf_paper_size" v-model="form.pdf_paper_size" class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm">
                    <option value="a4">A4 Lanskap</option>
                    <option value="f4">F4 / Folio Lanskap</option>
                </select>
                <InputError :message="form.errors.pdf_paper_size" />
            </div>

            <div class="grid gap-1.5">
                <Label for="principal_name">Nama Kepala Sekolah</Label>
                <Input id="principal_name" v-model="form.principal_name" placeholder="Drs. Ahmad, M.Pd" />
                <InputError :message="form.errors.principal_name" />
            </div>

            <div class="grid gap-1.5">
                <Label for="principal_nip">NIP Kepala Sekolah</Label>
                <Input id="principal_nip" v-model="form.principal_nip" placeholder="19700101 199503 1 001" />
                <InputError :message="form.errors.principal_nip" />
            </div>

            <div class="grid gap-1.5">
                <Label for="photo_retention_days">Retensi Foto Kiosk (Hari)</Label>
                <Input id="photo_retention_days" v-model.number="form.photo_retention_days" type="number" min="7" max="3650" required />
                <InputError :message="form.errors.photo_retention_days" />
            </div>

            <div class="grid gap-1.5">
                <Label for="pickup_open">Buka Penjemputan (Menit Sebelum Pulang)</Label>
                <Input id="pickup_open" v-model.number="form.pickup_open_minutes_before_dismissal" type="number" min="5" max="180" required />
                <InputError :message="form.errors.pickup_open_minutes_before_dismissal" />
            </div>

            <div class="grid gap-1.5 sm:col-span-2">
                <Label for="pickup_cooldown">Jeda Anti-Spam Penjemputan (Menit)</Label>
                <Input id="pickup_cooldown" v-model.number="form.pickup_cooldown_minutes" type="number" min="1" max="60" required />
                <InputError :message="form.errors.pickup_cooldown_minutes" />
            </div>

            <div class="sm:col-span-2">
                <Button type="submit" :disabled="form.processing">Simpan Pengaturan</Button>
            </div>
        </form>
    </div>
</template>
