<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, link } from '@/routes/parent/children';
import { store } from '@/routes/parent/children/link';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Anak Saya', href: index() },
            { title: 'Tautkan Anak', href: link() },
        ],
    },
});

const form = useForm({
    nis: '',
    birth_date: '',
    activation_code: '',
});

const submit = () => {
    form.post(store().url);
};
</script>

<template>
    <Head title="Tautkan Anak" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Tautkan Anak Berikutnya"
            description="Masukkan NIS, tanggal lahir, dan kode aktivasi sekali pakai untuk menambahkan anak ke akun keluarga ini"
        />

        <form @submit.prevent="submit" class="max-w-md space-y-4 rounded-xl border border-border bg-card p-5">
            <InputError :message="(form.errors as Record<string, string>).activation" />

            <div class="grid gap-1.5">
                <Label for="nis">NIS Anak</Label>
                <Input id="nis" v-model="form.nis" placeholder="001235" required />
                <InputError :message="form.errors.nis" />
            </div>

            <div class="grid gap-1.5">
                <Label for="birth_date">Tanggal Lahir Anak</Label>
                <Input id="birth_date" v-model="form.birth_date" type="date" required />
                <InputError :message="form.errors.birth_date" />
            </div>

            <div class="grid gap-1.5">
                <Label for="activation_code">Kode Aktivasi Sekolah</Label>
                <Input id="activation_code" v-model="form.activation_code" class="font-mono uppercase" required />
                <InputError :message="form.errors.activation_code" />
            </div>

            <Button type="submit" :disabled="form.processing">Tautkan Anak</Button>
        </form>
    </div>
</template>
